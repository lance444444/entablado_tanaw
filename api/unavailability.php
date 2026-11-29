<?php
// unavailability.php - times an actor cannot rehearse.
//   Cast members: full CRUD, but only on their OWN times.
//   Directors: read-only (GET), they can see everyone's times.
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

$me = require_login();
$id = id_param();

const U_SELECT = 'SELECT un.id, un.user_id, u.name AS actor_name, un.unavailable_date,
                         un.start_time, un.end_time, un.reason
                  FROM unavailability un JOIN users u ON u.id = un.user_id';

function fetch_unavailable(int $id): ?array
{
    $stmt = db()->prepare(U_SELECT . ' WHERE un.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// A cast member can only touch their own rows (anything else looks like "not found").
function own_unavailable_or_404(int $id, array $me): array
{
    $row = fetch_unavailable($id);
    if (!$row || (int) $row['user_id'] !== (int) $me['id']) {
        fail(404, 'Unavailable time not found');
    }
    return $row;
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id !== null) {
            $row = fetch_unavailable($id);
            if (!$row || ($me['role'] === 'cast' && (int) $row['user_id'] !== (int) $me['id'])) {
                fail(404, 'Unavailable time not found');
            }
            json_out($row);
        }
        $where = [];
        $params = [];
        if ($me['role'] === 'cast') {
            $where[] = 'un.user_id = ?';
            $params[] = (int) $me['id'];
        } elseif (isset($_GET['user_id'])) {
            $uid = parse_id($_GET['user_id']);
            if ($uid === null) {
                fail(400, 'Invalid user_id');
            }
            $where[] = 'un.user_id = ?';
            $params[] = $uid;
        }
        $sql = U_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY un.unavailable_date, un.start_time';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        json_out($stmt->fetchAll());

    case 'POST':
        require_cast($me);
        $d = validate_unavailability(json_body());
        $stmt = db()->prepare(
            'INSERT INTO unavailability (user_id, unavailable_date, start_time, end_time, reason) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$me['id'], $d['unavailable_date'], $d['start_time'], $d['end_time'], $d['reason']]);
        json_out(fetch_unavailable((int) db()->lastInsertId()), 201);

    case 'PUT':
        require_cast($me);
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        $existing = own_unavailable_or_404($id, $me);
        $d = validate_unavailability(json_body(), $existing);
        $stmt = db()->prepare(
            'UPDATE unavailability SET unavailable_date = ?, start_time = ?, end_time = ?, reason = ? WHERE id = ?'
        );
        $stmt->execute([$d['unavailable_date'], $d['start_time'], $d['end_time'], $d['reason'], $id]);
        json_out(fetch_unavailable($id));

    case 'DELETE':
        require_cast($me);
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        own_unavailable_or_404($id, $me);
        db()->prepare('DELETE FROM unavailability WHERE id = ?')->execute([$id]);
        json_out(['ok' => true, 'message' => 'Unavailable time deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}