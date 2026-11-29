<?php
// availability.php - directors only. GET ?scene_id=1&rehearsal_date=2026-12-01&start_time=14:00&end_time=16:00
// Lists the actors needed for the scene and says who is free at that time.
// (React can call this BEFORE saving; rehearsals.php enforces the same rule on save.)
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

require_director();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    method_not_allowed(['GET']);
}

$errors = [];
$sceneId = parse_id($_GET['scene_id'] ?? null);
if ($sceneId === null) {
    $errors['scene_id'] = 'scene_id is required';
}
[$date, $start, $end] = read_slot($_GET, 'rehearsal_date', $errors);
if ($errors) {
    validation_failed($errors);
}
if (!exists_in('scenes', $sceneId)) {
    fail(404, 'Scene not found');
}

$actors = check_availability($sceneId, $date, $start, $end);
$allFree = true;
foreach ($actors as $a) {
    if (!$a['available']) {
        $allFree = false;
    }
}

json_out([
    'scene_id'       => $sceneId,
    'rehearsal_date' => $date,
    'start_time'     => $start,
    'end_time'       => $end,
    'actors'         => $actors,
    'all_available'  => $allFree,
]);