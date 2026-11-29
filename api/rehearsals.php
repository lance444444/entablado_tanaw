<?php
// rehearsals.php
//   GET    : any logged-in user. Cast members only see rehearsals they are called for.
//            List supports ?q= ?status= ?date= ?scene_id= ?production_id= ?page= ?per_page=
//   POST / PUT / DELETE : directors only.
//   POST / PUT are refused with 409 if an actor needed for the scene is unavailable.
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

$id = id_param();

const R_COLUMNS = 'r.id, r.scene_id, s.scene_number, s.title AS scene_title,
                   s.production_id, p.title AS production_title,
                   r.rehearsal_date, r.start_time, r.end_time, r.location, r.status, r.created_by';
const R_FROM = ' FROM rehearsals r
                 JOIN scenes s ON s.id = r.scene_id
                 JOIN productions p ON p.id = s.production_id';
// "called for" = the user plays a role that is needed in this rehearsal's scene
const CALLED_FOR = 'EXISTS (SELECT 1 FROM scene_cast sc
                            JOIN cast_assignments ca ON ca.id = sc.cast_assignment_id
                            WHERE sc.scene_id = r.scene_id AND ca.user_id = ?)';

function fetch_rehearsal(int $id): ?array
{
    $stmt = db()->prepare('SELECT ' . R_COLUMNS . R_FROM . ' WHERE r.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function is_called_for(int $sceneId, int $userId): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM scene_cast sc
         JOIN cast_assignments ca ON ca.id = sc.cast_assignment_id
         WHERE sc.scene_id = ? AND ca.user_id = ? LIMIT 1'
    );
    $stmt->execute([$sceneId, $userId]);
    return (bool) $stmt->fetchColumn();
}

// A rehearsal plus the actors needed and their attendance.
// Cast members only see the attendance of themselves.
function rehearsal_detail(array $row, array $viewer): array
{
    $actors = actors_with_attendance((int) $row['id'], (int) $row['scene_id']);
    if ($viewer['role'] !== 'director') {
        foreach ($actors as $i => $a) {
            if ((int) $a['user_id'] !== (int) $viewer['id']) {
                unset($actors[$i]['attendance_status']);
            }
        }
    }
    $row['actors'] = $actors;
    return $row;
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $me = require_login();
        $isDirector = $me['role'] === 'director';

        if ($id !== null) {
            $row = fetch_rehearsal($id);
            if (!$row) {
                fail(404, 'Rehearsal not found');
            }
            if (!$isDirector && !is_called_for((int) $row['scene_id'], (int) $me['id'])) {
                fail(403, 'You are not called for this rehearsal');
            }
            json_out(rehearsal_detail($row, $me));
        }

        $where = [];
        $params = [];
        if (!$isDirector) {
            $where[] = CALLED_FOR;
            $params[] = (int) $me['id'];
        }
        if (isset($_GET['status'])) {
            if (!in_array($_GET['status'], REHEARSAL_STATUSES, true)) {
                fail(400, 'Invalid status');
            }
            $where[] = 'r.status = ?';
            $params[] = $_GET['status'];
        }
        if (isset($_GET['date'])) {
            if (!valid_date(as_text($_GET['date']))) {
                fail(400, 'date must be YYYY-MM-DD');
            }
            $where[] = 'r.rehearsal_date = ?';
            $params[] = as_text($_GET['date']);
        }
        foreach (['scene_id' => 's.id', 'production_id' => 'p.id'] as $param => $col) {
            if (isset($_GET[$param])) {
                $n = parse_id($_GET[$param]);
                if ($n === null) {
                    fail(400, 'Invalid ' . $param);
                }
                $where[] = $col . ' = ?';
                $params[] = $n;
            }
        }
        $q = as_text($_GET['q'] ?? '');
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(s.title LIKE ? OR p.title LIKE ? OR r.location LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        // Pagination (default 20 per page). These two numbers are cast to int, so they are safe in the SQL.
        $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 20)));
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $stmt = db()->prepare('SELECT COUNT(*)' . R_FROM . $whereSql);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $stmt = db()->prepare(
            'SELECT ' . R_COLUMNS . R_FROM . $whereSql
            . ' ORDER BY r.rehearsal_date, r.start_time, r.id LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $stmt->execute($params);
        json_out([
            'data'        => $stmt->fetchAll(),
            'page'        => $page,
            'per_page'    => $perPage,
            'total'       => $total,
            'total_pages' => $totalPages,
        ]);

    case 'POST':
        $me = require_director();
        $d = validate_rehearsal(json_body());
        if ($d['status'] === 'scheduled') {
            // KEY FEATURE: refuse the time if any actor needed is unavailable (409).
            enforce_availability($d['scene_id'], $d['rehearsal_date'], $d['start_time'], $d['end_time']);
        }
        $stmt = db()->prepare(
            'INSERT INTO rehearsals (scene_id, rehearsal_date, start_time, end_time, location, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $d['scene_id'], $d['rehearsal_date'], $d['start_time'], $d['end_time'],
            $d['location'], $d['status'], $me['id'],
        ]);
        $row = fetch_rehearsal((int) db()->lastInsertId());
        json_out(rehearsal_detail($row, $me), 201);

    case 'PUT':
        $me = require_director();
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        $existing = fetch_rehearsal($id);
        if (!$existing) {
            fail(404, 'Rehearsal not found');
        }
        $d = validate_rehearsal(json_body(), $existing);
        if ($d['status'] === 'scheduled') {
            enforce_availability($d['scene_id'], $d['rehearsal_date'], $d['start_time'], $d['end_time']);
        }
        $stmt = db()->prepare(
            'UPDATE rehearsals
             SET scene_id = ?, rehearsal_date = ?, start_time = ?, end_time = ?, location = ?, status = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $d['scene_id'], $d['rehearsal_date'], $d['start_time'], $d['end_time'],
            $d['location'], $d['status'], $id,
        ]);
        json_out(rehearsal_detail(fetch_rehearsal($id), $me));

    case 'DELETE':
        require_director();
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        if (!fetch_rehearsal($id)) {
            fail(404, 'Rehearsal not found');
        }
        db()->prepare('DELETE FROM rehearsals WHERE id = ?')->execute([$id]);
        json_out(['ok' => true, 'message' => 'Rehearsal deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}