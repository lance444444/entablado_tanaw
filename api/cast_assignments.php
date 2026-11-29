<?php
// cast_assignments.php - directors only: full CRUD for casting (which actor plays which role)
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

require_director();
$id = id_param();

const CA_SELECT = 'SELECT ca.id, ca.production_id, p.title AS production_title, ca.user_id,
                          u.name AS actor_name, ca.role_name
                   FROM cast_assignments ca
                   JOIN productions p ON p.id = ca.production_id
                   JOIN users u ON u.id = ca.user_id';

function fetch_assignment(int $id): ?array
{
    $stmt = db()->prepare(CA_SELECT . ' WHERE ca.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function role_taken(int $productionId, string $roleName, ?int $exceptId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM cast_assignments WHERE production_id = ? AND role_name = ? AND id <> ?');
    $stmt->execute([$productionId, $roleName, $exceptId ?? 0]);
    return (bool) $stmt->fetchColumn();
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id !== null) {
            $row = fetch_assignment($id);
            if (!$row) {
                fail(404, 'Cast assignment not found');
            }
            json_out($row);
        }
        $where = [];
        $params = [];
        foreach (['production_id' => 'ca.production_id', 'user_id' => 'ca.user_id'] as $param => $col) {
            if (isset($_GET[$param])) {
                $n = parse_id($_GET[$param]);
                if ($n === null) {
                    fail(400, 'Invalid ' . $param);
                }
                $where[] = $col . ' = ?';
                $params[] = $n;
            }
        }
        $sql = CA_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY ca.production_id, ca.role_name';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        json_out($stmt->fetchAll());

    case 'POST':
        $in = json_body();
        $productionId = parse_id($in['production_id'] ?? null);
        if ($productionId === null || !exists_in('productions', $productionId)) {
            validation_failed(['production_id' => 'Production does not exist']);
        }
        $d = validate_cast_assignment($in);
        if (role_taken($productionId, $d['role_name'], null)) {
            fail(409, 'That role already has an actor in this production');
        }
        $stmt = db()->prepare('INSERT INTO cast_assignments (production_id, user_id, role_name) VALUES (?, ?, ?)');
        $stmt->execute([$productionId, $d['user_id'], $d['role_name']]);
        json_out(fetch_assignment((int) db()->lastInsertId()), 201);

    case 'PUT':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        $existing = fetch_assignment($id);
        if (!$existing) {
            fail(404, 'Cast assignment not found');
        }
        $d = validate_cast_assignment(json_body(), [
            'user_id'   => $existing['user_id'],
            'role_name' => $existing['role_name'],
        ]);
        if (role_taken((int) $existing['production_id'], $d['role_name'], $id)) {
            fail(409, 'That role already has an actor in this production');
        }
        $stmt = db()->prepare('UPDATE cast_assignments SET user_id = ?, role_name = ? WHERE id = ?');
        $stmt->execute([$d['user_id'], $d['role_name'], $id]);
        json_out(fetch_assignment($id));

    case 'DELETE':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        if (!fetch_assignment($id)) {
            fail(404, 'Cast assignment not found');
        }
        db()->prepare('DELETE FROM cast_assignments WHERE id = ?')->execute([$id]);
        json_out(['ok' => true, 'message' => 'Cast assignment deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}