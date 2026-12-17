<?php
// Saves and loads checklist ticks for the Emergency supply plan.
require __DIR__ . '/config.php';

$days = 60 * 60 * 24 * 180; // stay logged in for about 6 months
ini_set('session.gc_maxlifetime', (string)$days);
session_set_cookie_params([
    'lifetime' => $days,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const PLANS = ['d3', 'week', 'month'];

function out(int $code, $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}
function body(): array {
    $b = json_decode(file_get_contents('php://input'), true);
    return is_array($b) ? $b : [];
}
function is_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }

$action = $_GET['action'] ?? '';

if ($action === 'login') {
    if (!is_post()) out(405, ['error' => 'Use POST']);
    if (SITE_PASSWORD === '') out(500, ['error' => 'Set SITE_PASSWORD in config.php first']);
    // A short password is easy to guess, so lock out after 5 wrong tries for 15 minutes.
    $lock = sys_get_temp_dir() . '/emplan_' . md5(__DIR__ . ($_SERVER['REMOTE_ADDR'] ?? '')) . '.json';
    $tries = is_file($lock) ? (json_decode((string)@file_get_contents($lock), true) ?: []) : [];
    $tries = array_values(array_filter($tries, fn($t) => $t > time() - 900));
    if (count($tries) >= 5) out(429, ['error' => 'Too many wrong tries']);
    $pw = body()['password'] ?? '';
    if (is_string($pw) && hash_equals(SITE_PASSWORD, $pw)) {
        @unlink($lock);
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        out(200, ['ok' => true]);
    }
    $tries[] = time();
    @file_put_contents($lock, json_encode($tries));
    sleep(1);
    out(401, ['error' => 'Wrong password']);
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    out(200, ['ok' => true]);
}

if (empty($_SESSION['ok'])) out(401, ['error' => 'Log in first']);

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (Throwable $e) {
    out(500, ['error' => 'Could not connect to the database. Check config.php.']);
}

if ($action === 'load') {
    $res = [];
    foreach (PLANS as $p) $res[$p] = new stdClass();
    foreach ($pdo->query('SELECT plan, ticks FROM plan_ticks') as $row) {
        if (!in_array($row['plan'], PLANS, true)) continue;
        $t = json_decode($row['ticks'], true);
        $res[$row['plan']] = (is_array($t) && $t) ? $t : new stdClass();
    }
    out(200, $res);
}

if ($action === 'save') {
    if (!is_post()) out(405, ['error' => 'Use POST']);
    $b = body();
    $plan = $b['plan'] ?? '';
    $ticks = $b['ticks'] ?? null;
    if (!in_array($plan, PLANS, true) || !is_array($ticks)) out(400, ['error' => 'Bad request']);
    $clean = [];
    foreach ($ticks as $id => $date) {
        if (is_string($id) && preg_match('/^[a-z0-9]{1,12}$/', $id)
            && is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $clean[$id] = $date;
        }
    }
    $st = $pdo->prepare('INSERT INTO plan_ticks (plan, ticks) VALUES (?, ?) ON DUPLICATE KEY UPDATE ticks = VALUES(ticks)');
    $st->execute([$plan, json_encode($clean ?: new stdClass())]);
    out(200, ['ok' => true]);
}

out(400, ['error' => 'Unknown action']);
