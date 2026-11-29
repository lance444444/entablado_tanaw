<?php
// attendance.php - attendance per rehearsal
//   GET  ?rehearsal_id=1 : directors see every actor called; cast members see only themselves
//   POST (directors only): {"rehearsal_id": 1, "records": [{"user_id": 3, "status": "present"}, ...]}
//        saves (or updates) attendance for actors called for that rehearsal
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

function fetch_rehearsal_basic(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, scene_id, status FROM rehearsals WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $me = require_login();
        $rid = parse_id($_GET['rehearsal_id'] ?? null);
        if ($rid === null) {
            fail(400, 'rehearsal_id is required');
        }
        $rehearsal = fetch_rehearsal_basic($rid);
        if (!$rehearsal) {
            fail(404, 'Rehearsal not found');
        }
        $records = actors_with_attendance($rid, (int) $rehearsal['scene_id']);
        if ($me['role'] !== 'director') {
            $mine = [];
            foreach ($records as $r) {
                if ((int) $r['user_id'] === (int) $me['id']) {
                    $mine[] = $r;
                }
            }
            if (!$mine) {
                fail(403, 'You are not called for this rehearsal');
            }
            $records = $mine;
        }
        json_out(['rehearsal_id' => $rid, 'records' => $records]);

    case 'POST':
        require_director();
        $in = json_body();
        $rid = parse_id($in['rehearsal_id'] ?? null);
        if ($rid === null) {
            validation_failed(['rehearsal_id' => 'rehearsal_id is required']);
        }
        $rehearsal = fetch_rehearsal_basic($rid);
        if (!$rehearsal) {
            fail(404, 'Rehearsal not found');
        }
        if ($rehearsal['status'] === 'cancelled') {
            fail(409, 'Cannot record attendance for a cancelled rehearsal');
        }
        $records = $in['records'] ?? null;
        if (!is_array($records) || !$records) {
            validation_failed(['records' => 'records must be a non-empty list of {user_id, status}']);
        }

        $called = [];
        foreach (scene_actors((int) $rehearsal['scene_id']) as $a) {
            $called[(int) $a['user_id']] = true;
        }
        $errors = [];
        $clean = [];
        foreach ($records as $i => $rec) {
            if (!is_array($rec)) {
                $errors['records.' . $i] = 'Each record must be an object with user_id and status';
                continue;
            }
            $uid = parse_id($rec['user_id'] ?? null);
            $status = $rec['status'] ?? null;
            if ($uid === null || !isset($called[$uid])) {
                $errors['records.' . $i . '.user_id'] = 'This actor is not called for this rehearsal';
                continue;
            }
            if (!is_string($status) || !in_array($status, ATTENDANCE_STATUSES, true)) {
                $errors['records.' . $i . '.status'] = 'Status must be one of: ' . implode(', ', ATTENDANCE_STATUSES);
                continue;
            }
            $clean[] = [$uid, $status];
        }
        if ($errors) {
            validation_failed($errors);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO attendance (rehearsal_id, user_id, status) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status)'
            );
            foreach ($clean as $c) {
                $stmt->execute([$rid, $c[0], $c[1]]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        json_out([
            'rehearsal_id' => $rid,
            'records'      => actors_with_attendance($rid, (int) $rehearsal['scene_id']),
        ]);

    default:
        method_not_allowed(['GET', 'POST']);
}