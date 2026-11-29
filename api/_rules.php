<?php
// _rules.php - HELPER: validation + the KEY FEATURE (actor availability). Never called directly.
require_once __DIR__ . '/_db.php';

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

const USER_ROLES           = ['director', 'cast'];
const USER_STATUSES        = ['active', 'inactive'];
const PRODUCTION_STATUSES  = ['planning', 'in_rehearsal', 'showing', 'finished'];
const REHEARSAL_STATUSES   = ['scheduled', 'completed', 'cancelled'];
const ATTENDANCE_STATUSES  = ['present', 'late', 'absent', 'excused'];

// ---------- small helpers ----------

function as_text($v): string
{
    return is_scalar($v) ? trim((string) $v) : '';
}

// Positive whole number or null.
function parse_id($v): ?int
{
    if (!is_scalar($v) || is_bool($v)) {
        return null;
    }
    $n = filter_var($v, FILTER_VALIDATE_INT);
    return ($n === false || $n < 1) ? null : $n;
}

function clean_text($value, int $max, bool $required, string $key, string $label, array &$errors): ?string
{
    $text = as_text($value);
    if ($text === '') {
        if ($required) {
            $errors[$key] = $label . ' is required';
        }
        return null;
    }
    if (mb_strlen($text) > $max) {
        $errors[$key] = $label . ' must be at most ' . $max . ' characters';
        return null;
    }
    return $text;
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

// Accepts "HH:MM" or "HH:MM:SS", returns "HH:MM:SS" or null if invalid.
function normalize_time(string $t): ?string
{
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $t, $m)) {
        return null;
    }
    return $m[1] . ':' . $m[2] . ':' . ($m[3] ?? '00');
}

// $table is always a fixed name written in our own code, never user input.
function exists_in(string $table, int $id): bool
{
    $stmt = db()->prepare('SELECT 1 FROM `' . $table . '` WHERE id = ?');
    $stmt->execute([$id]);
    return (bool) $stmt->fetchColumn();
}

function is_active_cast_user(int $id): bool
{
    $stmt = db()->prepare("SELECT 1 FROM users WHERE id = ? AND role = 'cast' AND status = 'active'");
    $stmt->execute([$id]);
    return (bool) $stmt->fetchColumn();
}

// Reads a date + start + end from $d. Adds errors, returns [date, start, end] (null when invalid).
function read_slot(array $d, string $dateKey, array &$errors): array
{
    $date = as_text($d[$dateKey] ?? '');
    if (!valid_date($date)) {
        $errors[$dateKey] = 'Use a real date in the format YYYY-MM-DD';
        $date = null;
    }
    $start = normalize_time(as_text($d['start_time'] ?? ''));
    if ($start === null) {
        $errors['start_time'] = 'Use the format HH:MM (24-hour)';
    }
    $end = normalize_time(as_text($d['end_time'] ?? ''));
    if ($end === null) {
        $errors['end_time'] = 'Use the format HH:MM (24-hour)';
    }
    // Rule: it must end after it starts.
    if ($start !== null && $end !== null && $end <= $start) {
        $errors['end_time'] = 'End time must be after the start time';
    }
    return [$date, $start, $end];
}

function validation_failed(array $errors): void
{
    fail(422, 'Validation failed', ['errors' => $errors]);
}

// ---------- KEY FEATURE: actors needed for a scene + availability ----------

// The actors needed for a scene (cast assigned to that scene).
function scene_actors(int $sceneId): array
{
    $stmt = db()->prepare(
        'SELECT ca.id AS cast_assignment_id, ca.role_name, u.id AS user_id, u.name AS actor_name
         FROM scene_cast sc
         JOIN cast_assignments ca ON ca.id = sc.cast_assignment_id
         JOIN users u ON u.id = ca.user_id
         WHERE sc.scene_id = ?
         ORDER BY ca.role_name'
    );
    $stmt->execute([$sceneId]);
    return $stmt->fetchAll();
}

// Same list, with each actor's attendance for one rehearsal (null if not recorded yet).
function actors_with_attendance(int $rehearsalId, int $sceneId): array
{
    $stmt = db()->prepare(
        'SELECT ca.id AS cast_assignment_id, ca.role_name, u.id AS user_id, u.name AS actor_name,
                a.status AS attendance_status
         FROM scene_cast sc
         JOIN cast_assignments ca ON ca.id = sc.cast_assignment_id
         JOIN users u ON u.id = ca.user_id
         LEFT JOIN attendance a ON a.rehearsal_id = ? AND a.user_id = u.id
         WHERE sc.scene_id = ?
         ORDER BY ca.role_name'
    );
    $stmt->execute([$rehearsalId, $sceneId]);
    return $stmt->fetchAll();
}

// For each actor needed: is he/she free on that date and time?
// An actor is NOT free if an unavailable time on that date overlaps the rehearsal time.
function check_availability(int $sceneId, string $date, string $start, string $end): array
{
    $actors = scene_actors($sceneId);
    $stmt = db()->prepare(
        'SELECT start_time, end_time, reason FROM unavailability
         WHERE user_id = ? AND unavailable_date = ? AND start_time < ? AND end_time > ?
         ORDER BY start_time LIMIT 1'
    );
    foreach ($actors as $i => $actor) {
        $stmt->execute([$actor['user_id'], $date, $end, $start]);
        $conflict = $stmt->fetch();
        $actors[$i]['available'] = !$conflict;
        $actors[$i]['conflict'] = $conflict ?: null;
    }
    return $actors;
}

// Refuses the time (409) if ANY actor needed marked that time as unavailable.
function enforce_availability(int $sceneId, string $date, string $start, string $end): void
{
    $actors = check_availability($sceneId, $date, $start, $end);
    $parts = [];
    $unavailable = [];
    foreach ($actors as $a) {
        if (!$a['available']) {
            $c = $a['conflict'];
            $unavailable[] = $a;
            $parts[] = $a['actor_name'] . ' (' . $a['role_name'] . ') is unavailable from '
                     . substr($c['start_time'], 0, 5) . ' to ' . substr($c['end_time'], 0, 5);
        }
    }
    if ($unavailable) {
        fail(409, 'Cannot schedule this rehearsal: ' . implode('; ', $parts), ['unavailable' => $unavailable]);
    }
}

// Checks a list of cast_assignment ids: all must belong to the given production.
function parse_cast_ids($value, int $productionId): array
{
    $bad = ['cast_assignment_ids' => 'Must be a list of cast assignment ids of this production'];
    if (!is_array($value)) {
        validation_failed($bad);
    }
    $ids = [];
    foreach ($value as $v) {
        $id = parse_id($v);
        if ($id === null) {
            validation_failed($bad);
        }
        $ids[$id] = $id;
    }
    $ids = array_values($ids);
    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare('SELECT COUNT(*) FROM cast_assignments WHERE production_id = ? AND id IN (' . $marks . ')');
        $stmt->execute(array_merge([$productionId], $ids));
        if ((int) $stmt->fetchColumn() !== count($ids)) {
            validation_failed($bad);
        }
    }
    return $ids;
}

// ---------- validators (send 422 and stop if something is wrong) ----------

function validate_production(array $in, array $base = []): array
{
    $d = array_merge($base, array_intersect_key($in, array_flip(['title', 'description', 'status'])));
    $errors = [];
    $title  = clean_text($d['title'] ?? null, 150, true, 'title', 'Title', $errors);
    $desc   = clean_text($d['description'] ?? null, 5000, false, 'description', 'Description', $errors);
    $status = $d['status'] ?? 'planning';
    if (!is_string($status) || !in_array($status, PRODUCTION_STATUSES, true)) {
        $errors['status'] = 'Status must be one of: ' . implode(', ', PRODUCTION_STATUSES);
    }
    if ($errors) {
        validation_failed($errors);
    }
    return ['title' => $title, 'description' => $desc, 'status' => $status];
}

function validate_scene_fields(array $in, array $base = []): array
{
    $d = array_merge($base, array_intersect_key($in, array_flip(['scene_number', 'title', 'description'])));
    $errors = [];
    $title = clean_text($d['title'] ?? null, 150, true, 'title', 'Title', $errors);
    $desc  = clean_text($d['description'] ?? null, 5000, false, 'description', 'Description', $errors);
    $number = null;
    $raw = $d['scene_number'] ?? null;
    if ($raw !== null && $raw !== '') {
        $number = parse_id($raw);
        if ($number === null) {
            $errors['scene_number'] = 'Scene number must be a positive whole number';
        }
    }
    if ($errors) {
        validation_failed($errors);
    }
    return ['scene_number' => $number, 'title' => $title, 'description' => $desc];
}

function validate_cast_assignment(array $in, array $base = []): array
{
    $d = array_merge($base, array_intersect_key($in, array_flip(['user_id', 'role_name'])));
    $errors = [];
    $userId = parse_id($d['user_id'] ?? null);
    if ($userId === null || !is_active_cast_user($userId)) {
        $errors['user_id'] = 'Actor must be an active cast member';
    }
    $role = clean_text($d['role_name'] ?? null, 100, true, 'role_name', 'Role name', $errors);
    if ($errors) {
        validation_failed($errors);
    }
    return ['user_id' => $userId, 'role_name' => $role];
}

function validate_rehearsal(array $in, array $base = []): array
{
    $allowed = ['scene_id', 'rehearsal_date', 'start_time', 'end_time', 'location', 'status'];
    $d = array_merge($base, array_intersect_key($in, array_flip($allowed)));
    $errors = [];

    $sceneId = parse_id($d['scene_id'] ?? null);
    if ($sceneId === null || !exists_in('scenes', $sceneId)) {
        $errors['scene_id'] = 'Scene does not exist';
    }
    [$date, $start, $end] = read_slot($d, 'rehearsal_date', $errors);
    $location = clean_text($d['location'] ?? null, 100, true, 'location', 'Location', $errors);
    $status = $d['status'] ?? 'scheduled';
    if (!is_string($status) || !in_array($status, REHEARSAL_STATUSES, true)) {
        $errors['status'] = 'Status must be one of: ' . implode(', ', REHEARSAL_STATUSES);
    }
    if ($errors) {
        validation_failed($errors);
    }
    return [
        'scene_id'       => $sceneId,
        'rehearsal_date' => $date,
        'start_time'     => $start,
        'end_time'       => $end,
        'location'       => $location,
        'status'         => $status,
    ];
}

function validate_unavailability(array $in, array $base = []): array
{
    $allowed = ['unavailable_date', 'start_time', 'end_time', 'reason'];
    $d = array_merge($base, array_intersect_key($in, array_flip($allowed)));
    $errors = [];
    [$date, $start, $end] = read_slot($d, 'unavailable_date', $errors);
    $reason = clean_text($d['reason'] ?? null, 200, false, 'reason', 'Reason', $errors);
    if ($errors) {
        validation_failed($errors);
    }
    return ['unavailable_date' => $date, 'start_time' => $start, 'end_time' => $end, 'reason' => $reason];
}

// $creating = true requires a password. On PUT pass the existing row as $base.
// Returns 'password_hash' = null when the password is not being changed.
function validate_user(array $in, bool $creating, array $base = []): array
{
    $allowed = ['name', 'email', 'password', 'role', 'status'];
    $d = array_merge($base, array_intersect_key($in, array_flip($allowed)));
    $errors = [];

    $name = clean_text($d['name'] ?? null, 100, true, 'name', 'Name', $errors);

    $email = strtolower(as_text($d['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors['email'] = 'A valid email is required (max 150 characters)';
    }

    $hash = null;
    if ($creating || array_key_exists('password', $in)) {
        $pw = is_string($in['password'] ?? null) ? $in['password'] : '';
        if (strlen($pw) < 8 || strlen($pw) > 72) {
            $errors['password'] = 'Password must be 8 to 72 characters';
        } else {
            $hash = password_hash($pw, PASSWORD_DEFAULT); // never store plain text
        }
    }

    $role = $d['role'] ?? 'cast';
    if (!is_string($role) || !in_array($role, USER_ROLES, true)) {
        $errors['role'] = 'Role must be one of: ' . implode(', ', USER_ROLES);
    }
    $status = $d['status'] ?? 'active';
    if (!is_string($status) || !in_array($status, USER_STATUSES, true)) {
        $errors['status'] = 'Status must be one of: ' . implode(', ', USER_STATUSES);
    }

    if ($errors) {
        validation_failed($errors);
    }
    return ['name' => $name, 'email' => $email, 'password_hash' => $hash, 'role' => $role, 'status' => $status];
}