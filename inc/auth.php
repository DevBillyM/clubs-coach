<?php
// Who is logged in, plus a check that forms were sent from this site.
require_once __DIR__ . '/app.php';
if (PHP_SAPI !== 'cli') {
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-src https://www.youtube-nocookie.com; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_ORIGIN'])) {
        $o = parse_url($_SERVER['HTTP_ORIGIN']); $from = ($o['host'] ?? '') . (isset($o['port']) ? ':' . $o['port'] : '');
        if (strcasecmp($from, $_SERVER['HTTP_HOST'] ?? '') !== 0) { http_response_code(403); exit('Blocked: that form came from another site.'); }
    }
    session_name('clubs_coach');
    session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 30)); ini_set('session.use_strict_mode', '1');
    if (isset($_COOKIE['clubs_coach'])) session_start(['read_and_close' => true]);
}
function me(): ?array { // the logged in user with his squad, or null
    static $me = false;
    if ($me !== false) return $me;
    if (empty($_SESSION['user'])) return $me = null;
    $u = q('SELECT u.id, u.email, u.pass, u.squad_id, s.name AS squad, s.invite, s.kit, s.emails, p.id AS player_id, p.name AS player
        FROM users u JOIN squads s ON s.id=u.squad_id LEFT JOIN squad_players p ON p.user_id=u.id WHERE u.id=?', [$_SESSION['user']])->fetch();
    // Changing the password logs out every other device
    return $me = $u && hash_equals(substr(hash('sha256', $u['pass']), 0, 16), (string)($_SESSION['check'] ?? '')) ? $u : null;
}
function log_in(int $id): void {
    session_status() === PHP_SESSION_ACTIVE || session_start();
    session_regenerate_id(true);
    $_SESSION = ['user' => $id, 'check' => substr(hash('sha256', q('SELECT pass FROM users WHERE id=?', [$id])->fetchColumn()), 0, 16)];
    session_write_close();
}
function log_out(): void { session_status() === PHP_SESSION_ACTIVE || session_start(); $_SESSION = []; session_destroy(); }
function need_login(): array {
    $me = me(); if ($me) return $me;
    header('Location: account.php?go=' . rawurlencode(basename($_SERVER['SCRIPT_NAME']))); exit;
}
function roster(int $squad): array { return q('SELECT * FROM squad_players WHERE squad_id=? AND hidden=0 ORDER BY id', [$squad])->fetchAll(); }
