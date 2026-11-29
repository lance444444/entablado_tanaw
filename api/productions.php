<?php
// productions.php - directors only: full CRUD for productions
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

$me = require_director();
$id = id_param();

const P_COLUMNS = 'p.id, p.title, p.description, p.status, p.created_by,
    (SELECT COUNT(*) FROM scenes s WHERE s.production_id = p.id) AS scene_count';

function fetch_production(int $id): ?array
{
    $stmt = db()->prepare('SELECT ' . P_COLUMNS . ' FROM productions p WHERE p.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['scene_count'] = (int) $row['scene_count'];
    return $row;
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id !== null) {
            $row = fetch_production($id);
            if (!$row) {
                fail(404, 'Production not found');
            }
            $stmt = db()->prepare('SELECT id, scene_number, title FROM scenes WHERE production_id = ? ORDER BY scene_number');
            $stmt->execute([$id]);
            $row['scenes'] = $stmt->fetchAll();
            json_out($row);
        }
        $where = [];
        $params = [];
        if (isset($_GET['status'])) {
            if (!in_array($_GET['status'], PRODUCTION_STATUSES, true)) {
                fail(400, 'Invalid status');
            }
            $where[] = 'p.status = ?';
            $params[] = $_GET['status'];
        }
        $q = as_text($_GET['q'] ?? '');
        if ($q !== '') {
            $where[] = 'p.title LIKE ?';
            $params[] = '%' . $q . '%';
        }
        $sql = 'SELECT ' . P_COLUMNS . ' FROM productions p'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY p.title';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as $i => $r) {
            $rows[$i]['scene_count'] = (int) $r['scene_count'];
        }
        json_out($rows);

    case 'POST':
        $d = validate_production(json_body());
        $stmt = db()->prepare('INSERT INTO productions (title, description, status, created_by) VALUES (?, ?, ?, ?)');
        $stmt->execute([$d['title'], $d['description'], $d['status'], $me['id']]);
        json_out(fetch_production((int) db()->lastInsertId()), 201);

    case 'PUT':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        $existing = fetch_production($id);
        if (!$existing) {
            fail(404, 'Production not found');
        }
        $d = validate_production(json_body(), $existing);
        $stmt = db()->prepare('UPDATE productions SET title = ?, description = ?, status = ? WHERE id = ?');
        $stmt->execute([$d['title'], $d['description'], $d['status'], $id]);
        json_out(fetch_production($id));

    case 'DELETE':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        if (!fetch_production($id)) {
            fail(404, 'Production not found');
        }
        // Its scenes, cast assignments and rehearsals are deleted with it (foreign keys).
        db()->prepare('DELETE FROM productions WHERE id = ?')->execute([$id]);
        json_out(['ok' => true, 'message' => 'Production deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}