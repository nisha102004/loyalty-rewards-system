<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
$GLOBALS['cfg'] = require __DIR__ . '/../config/config.php';
require __DIR__ . '/CodeService.php';
require __DIR__ . '/RewardService.php';

function cfg(string $k) { return $GLOBALS['cfg'][$k] ?? null; }

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . cfg('DB_HOST') . ';port=' . cfg('DB_PORT') . ';dbname=' . cfg('DB_NAME') . ';charset=utf8mb4',
            cfg('DB_USER'), cfg('DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $pdo;
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; } // X-Forwarded-For is spoofable, so not trusted

function flash(?string $msg = null, string $type = 'ok'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}

function csrf_token(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $ok = isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
    if (!$ok) { http_response_code(403); exit('Invalid request (CSRF).'); }
}

function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    static $u = false;
    if ($u === false || ($u['id'] ?? 0) !== $_SESSION['uid']) {
        $st = db()->prepare('SELECT * FROM users WHERE id=?');
        $st->execute([$_SESSION['uid']]);
        $u = $st->fetch() ?: null;
    }
    if ($u && $u['is_blocked']) { session_destroy(); return null; }
    return $u;
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect(base_url() . 'login.php');
    return $u;
}
function require_admin(): array {
    $u = require_login();
    if ($u['role'] !== 'admin') { http_response_code(403); exit('Admins only.'); }
    return $u;
}
function base_url(): string {
    // works from / and from /admin/
    return str_ends_with(dirname($_SERVER['SCRIPT_NAME']), '/admin') ? '../' : '';
}

function layout_start(string $title, string $active = ''): void {
    $u = current_user(); $b = base_url();
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . e($title) . ' | LoyaltyLoop</title><link rel="stylesheet" href="' . $b . 'assets/style.css"></head><body>';
    echo '<header><a class="brand" href="' . $b . 'index.php">LoyaltyLoop</a><nav>';
    if ($u && $u['role'] === 'admin') {
        foreach (['index' => 'Dashboard', 'batches' => 'Code Batches', 'rewards' => 'Rewards', 'claims' => 'Claims', 'fraud' => 'Fraud Monitor', 'customers' => 'Customers'] as $k => $l)
            echo '<a class="' . ($active === $k ? 'on' : '') . '" href="' . ($b ? '' : 'admin/') . $k . '.php">' . $l . '</a>';
    } elseif ($u) {
        foreach (['dashboard' => 'My Points', 'rewards' => 'Rewards'] as $k => $l)
            echo '<a class="' . ($active === $k ? 'on' : '') . '" href="' . $b . $k . '.php">' . $l . '</a>';
    }
    if ($u) echo '<a href="' . $b . 'logout.php">Logout (' . e($u['name']) . ')</a>';
    else echo '<a href="' . $b . 'login.php">Login</a><a href="' . $b . 'register.php">Register</a>';
    echo '</nav></header><main>';
    if ($f = flash()) echo '<div class="flash ' . e($f[1]) . '">' . e($f[0]) . '</div>';
}
function layout_end(): void { echo '</main></body></html>'; }
