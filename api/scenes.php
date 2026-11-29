<?php
// scenes.php - directors only: full CRUD for the scenes of a production.
// Each scene lists the cast assignments (actors) it needs: send cast_assignment_ids: [1, 2].
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

require_director();
$id = id_param();

const S_SELECT = 'SELECT s.id, s.production_id, p.title AS production_title, s.scene_number, s.title, s.description
                  FROM scenes s JOIN productions p ON p.id = s.production_id';

function fetch_scene(int $id): ?array
{
    $stmt = db()->prepare(S_SELECT . ' WHERE s.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['cast'] = scene_actors((int) $row['id']);   // the actors needed
    return $row;
}

function scene_number_taken(int $productionId, int $number, ?int $exceptId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM scenes WHERE production_id = ? AND scene_number = ? AND id <> ?');
    $stmt->execute([$productionId, $number, $exceptId ?? 0]);
    return (bool) $stmt->fetchColumn();
}

function set_scene_cast(int $sceneId, array $castIds): void
{
    db()->prepare('DELETE FROM scene_cast WHERE scene_id = ?')->execute([$sceneId]);
    $stmt = db()->prepare('INSERT INTO scene_cast (scene_id, cast_assignment_id) VALUES (?, ?)');
    foreach ($castIds as $castId) {
        $stmt->execute([$sceneId, $castId]);
    }
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id !== null) {
            $row = fetch_scene($id);
            if (!$row) {
                fail(404, 'Scene not found');
            }
            json_out($row);
        }
        $sql = S_SELECT;
        $params = [];
        if (isset($_GET['production_id'])) {
            $pid = parse_id($_GET['production_id']);
            if ($pid === null) {
                fail(400, 'Invalid production_id');
            }
            $sql .= ' WHERE s.production_id = ?';
            $params[] = $pid;
        }
        $stmt = db()->prepare($sql . ' ORDER BY s.production_id, s.scene_number');
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as $i => $r) {
            $rows[$i]['cast'] = scene_actors((int) $r['id']);
        }
        json_out($rows);

    case 'POST':
        $in = json_body();
        $productionId = parse_id($in['production_id'] ?? null);
        if ($productionId === null || !exists_in('productions', $productionId)) {
            validation_failed(['production_id' => 'Production does not exist']);
        }
        $f = validate_scene_fields($in);
        $castIds = array_key_exists('cast_assignment_ids', $in)
            ? parse_cast_ids($in['cast_assignment_ids'], $productionId)
            : [];

        $number = $f['scene_number'];
        if ($number === null) {
            $stmt = db()->prepare('SELECT COALESCE(MAX(scene_number), 0) + 1 FROM scenes WHERE production_id = ?');
            $stmt->execute([$productionId]);
            $number = (int) $stmt->fetchColumn();
        } elseif (scene_number_taken($productionId, $number, null)) {
            fail(409, 'That scene number is already used in this production');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO scenes (production_id, scene_number, title, description) VALUES (?, ?, ?, ?)');
            $stmt->execute([$productionId, $number, $f['title'], $f['description']]);
            $newId = (int) $pdo->lastInsertId();
            set_scene_cast($newId, $castIds);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        json_out(fetch_scene($newId), 201);

    case 'PUT':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        $existing = fetch_scene($id);
        if (!$existing) {
            fail(404, 'Scene not found');
        }
        $in = json_body();
        $f = validate_scene_fields($in, [
            'scene_number' => $existing['scene_number'],
            'title'        => $existing['title'],
            'description'  => $existing['description'],
        ]);
        $productionId = (int) $existing['production_id'];
        $number = $f['scene_number'] ?? (int) $existing['scene_number'];
        if (scene_number_taken($productionId, $number, $id)) {
            fail(409, 'That scene number is already used in this production');
        }
        $replaceCast = array_key_exists('cast_assignment_ids', $in);
        $castIds = $replaceCast ? parse_cast_ids($in['cast_assignment_ids'], $productionId) : [];

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE scenes SET scene_number = ?, title = ?, description = ? WHERE id = ?');
            $stmt->execute([$number, $f['title'], $f['description'], $id]);
            if ($replaceCast) {
                set_scene_cast($id, $castIds);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        json_out(fetch_scene($id));

    case 'DELETE':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        if (!fetch_scene($id)) {
            fail(404, 'Scene not found');
        }
        db()->prepare('DELETE FROM scenes WHERE id = ?')->execute([$id]);
        json_out(['ok' => true, 'message' => 'Scene deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}