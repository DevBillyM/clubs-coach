<?php
// Shared helpers: database, paths, ffmpeg, labels.
is_file(__DIR__ . '/../config.php') || exit('Copy config.sample.php to config.php first.');
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Europe/London');
define('ROOT', dirname(__DIR__));
define('STORE', ROOT . '/storage/reviews');
define('UPLOADS', ROOT . '/storage/uploads');
putenv('TMPDIR=' . UPLOADS); // XAMPP on a Mac can't write to the usual temp folder, so everything uses ours
define('MODEL_DIR', PHP_OS_FAMILY === 'Darwin' ? 'models/local' : 'models/live'); // your Mac and the server use different models

const SCHEMA = 3;
defined('LIVE_SECONDS') || define('LIVE_SECONDS', 60); // length of each piece of a live stream sent to Gemini
defined('SETUP_KEY') || define('SETUP_KEY', '');       // opens setup.php on a live site
defined('AI') || define('AI', 'gemini');               // gemini or local
defined('LOCAL_URL') || define('LOCAL_URL', 'http://127.0.0.1:8199/v1/chat/completions');
defined('LOCAL_FPS') || define('LOCAL_FPS', 1);        // stills a second your own model looks at
defined('LIVE_HOURS') || define('LIVE_HOURS', 6);      // a live session stops itself after this

const POSITIONS = ['GK','RB','CB','LB','CDM','CM','CAM','RM','LM','RW','LW','ST'];
const ARROWS = ['' => 'Not sure', 'red' => 'Red', 'blue' => 'Blue', 'yellow' => 'Yellow', 'green' => 'Green',
    'orange' => 'Orange', 'purple' => 'Purple', 'pink' => 'Pink', 'cyan' => 'Light blue'];

// What to press. Default PlayStation controls. The AI picks a key from this list and never invents a button.
const BUTTONS = [
    'pass'          => ['Pass', ['cross']],
    'driven_pass'   => ['Driven pass', ['R1', 'cross']],
    'through_ball'  => ['Through ball', ['triangle']],
    'lofted_through'=> ['Lofted through ball', ['L1', 'triangle']],
    'cross_or_lob'  => ['Cross or lob', ['square']],
    'shoot'         => ['Shoot', ['circle']],
    'finesse_shot'  => ['Finesse shot', ['R1', 'circle']],
    'shield'        => ['Hold it up', ['L2']],
    'turn_back'     => ['Turn back', ['LS']],
    'sprint'        => ['Sprint into space', ['LS', 'R2']],
    'find_space'    => ['Move into space', ['LS']],
    'hold_position' => ['Hold your position', ['LS']],
    'call_pass'     => ['Call for the pass', ['cross']],
    'call_through'  => ['Call for the through ball', ['triangle']],
    'jockey'        => ['Jockey', ['L2']],
    'fast_jockey'   => ['Sprint jockey', ['L2', 'R2']],
    'tackle'        => ['Tackle', ['circle']],
    'clear'         => ['Clear it', ['circle']],
    'dont_call'     => ["Don't call", []],
];

// Measured targets: key => [label, true if higher is better, unit]
const METRICS = [
    'retention'       => ['Ball kept', true, '%'],
    'losses'          => ['Times lost it', false, ''],
    'forward'         => ['Passes forward', true, '%'],
    'bad_calls'       => ['Calls that were never on', false, ''],
    'ignored_options' => ['Free teammates missed', false, ''],
    'out_of_position' => ['Times out of position', false, ''],
    'dived_in'        => ['Times dived in', false, ''],
];

function ai_ready(): bool { return AI === 'local' || GEMINI_KEY !== ''; }
function model_status(): int { // 200 ready, 503 still loading, 0 not running
    $ch = curl_init(preg_replace('~/v1/.*$~', '/health', LOCAL_URL)); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    curl_exec($ch); return curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
}
function model_missing(): string { // what stops the site starting the model itself, or '' if nothing does
    if (!preg_match('~^http://(127\.0\.0\.1|localhost):\d+/~', LOCAL_URL)) return "Your AI model isn't answering at " . LOCAL_URL . '. Start it there.';
    if (!function_exists('exec')) return "This hosting blocks PHP's exec, so it can't run a model.";
    if (!tool('llama-server')) return 'llama.cpp is missing. ' . (PHP_OS_FAMILY === 'Darwin' ? 'Run this in Terminal: brew install llama.cpp' : 'Install it on the server: github.com/ggml-org/llama.cpp');
    $f = array_map('basename', glob(ROOT . '/' . MODEL_DIR . '/*.gguf') ?: []); $eyes = count(array_filter($f, fn($x) => str_starts_with($x, 'mmproj')));
    return $eyes === 1 && count($f) === 2 ? '' : 'Put exactly two files in ' . ROOT . '/' . MODEL_DIR . ': the model .gguf and its mmproj .gguf. There are ' . count($f) . ' now.';
}
function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, $opt);
    } catch (PDOException $e) {
        if (DB_HOST !== 'localhost') throw $e;
        $pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', DB_USER, DB_PASS, $opt);
    }
    try {
        $pdo->exec('USE `' . DB_NAME . '`');
        if ((int)$pdo->query('SELECT v FROM schema_version')->fetchColumn() >= SCHEMA) return $pdo;
    } catch (PDOException) { }
    require __DIR__ . '/schema.php';
    return $pdo;
}
function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function clock($s): string { $s = max(0, (int)round($s)); return sprintf('%d:%02d', intdiv($s, 60), $s % 60); }
function is_token($t): bool { return is_string($t) && preg_match('/^[a-f0-9]{32}$/', $t) === 1; }
function json_out(array $d, int $code = 200): never {
    http_response_code($code); header('Content-Type: application/json'); echo json_encode($d); exit;
}
function find_review($token): ?array {
    return is_token($token) ? (q('SELECT * FROM reviews WHERE token=?', [$token])->fetch() ?: null) : null;
}
function review_dir(array $r): string { return STORE . '/' . $r['token']; }

// Everything a report needs, in one array.
function load_report(array $r): array {
    $players = q('SELECT * FROM players WHERE review_id=? ORDER BY id', [$r['id']])->fetchAll();
    $moments = q('SELECT * FROM moments WHERE review_id=? ORDER BY at_seconds', [$r['id']])->fetchAll();
    foreach ($players as &$p) {
        $p['report'] = json_decode($p['report_json'] ?? '', true) ?: [];
        $p['moments'] = [];
        foreach ($moments as $m) if ($m['player_id'] == $p['id']) $p['moments'][] = $m + ['data' => json_decode($m['data_json'], true)];
    }
    unset($p);
    return ['review' => $r, 'team' => json_decode($r['team_json'] ?? '', true) ?: [], 'players' => $players];
}

function tool(string $name): string { // ffmpeg or ffprobe
    static $found = [];
    if (isset($found[$name])) return $found[$name];
    $dirs = ['/opt/homebrew/bin', '/usr/local/bin', '/opt/local/bin', '/usr/bin'];
    if (FFMPEG !== '') array_unshift($dirs, dirname(FFMPEG));
    foreach ($dirs as $d) if (@is_executable("$d/$name")) return $found[$name] = "$d/$name";
    return $found[$name] = '';
}
// XAMPP sets library paths that break other programs, so clear them first.
function run(string $cmd): string {
    exec('unset DYLD_LIBRARY_PATH LD_LIBRARY_PATH; PATH=/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin:"$PATH"; export PATH; ' . $cmd . ' 2>&1', $out, $code);
    if ($code !== 0) throw new RuntimeException('Video tool failed: ' . substr(implode(' ', array_slice($out, -3)), 0, 300));
    return implode("\n", $out);
}
function ffmpeg(string $args): string { return run(escapeshellarg(tool('ffmpeg')) . ' -hide_banner -loglevel error -y ' . $args); }
function video_seconds(string $file): float {
    if (!tool('ffprobe')) return 0;
    try {
        $o = run(escapeshellarg(tool('ffprobe')) . ' -v error -select_streams v:0 -show_entries stream=codec_type:format=duration -of csv=p=0 ' . escapeshellarg($file));
    } catch (RuntimeException) { return 0; }
    if (!str_contains($o, 'video')) return 0;
    return preg_match('/^\d+(\.\d+)?$/m', $o, $m) ? (float)$m[0] : 0;
}
// Links we accept. YouTube becomes a clean address built from the video id, PlayStation must be a Sony host.
function sony_host(string $url): bool {
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    return parse_url($url, PHP_URL_SCHEME) === 'https' && preg_match('/(^|\.)(playstation\.com|playstation\.net|sonyentertainmentnetwork\.com)$/', $h) === 1;
}
function clean_link(string $url): ?string {
    $url = trim($url);
    if (preg_match('~^https?://(?:(?:www|m)\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/|live/|embed/)|youtu\.be/)([\w-]{11})(?![\w-])~i', $url, $m)) return 'https://www.youtube.com/watch?v=' . $m[1];
    return strlen($url) <= 1000 && filter_var($url, FILTER_VALIDATE_URL) && sony_host($url) ? $url : null;
}
function php_cli(): string {
    foreach ([PHP_BINDIR . '/php', '/Applications/XAMPP/xamppfiles/bin/php', '/usr/bin/php'] as $p) if (@is_executable($p)) return $p;
    return 'php';
}
function start_worker(int $id, string $script = 'worker.php'): void {
    background(escapeshellarg(php_cli()) . ' ' . escapeshellarg(ROOT . '/' . $script) . " $id", '>> ' . escapeshellarg(ROOT . '/storage/worker.log'));
}
function background(string $cmd, string $to): int { // keeps going after the page closes. Not nohup: it fails under XAMPP on a Mac
    exec("(trap '' HUP; exec $cmd) $to 2>&1 < /dev/null & echo $!", $o); return (int)($o[0] ?? 0);
}
function delete_dir(string $d): void {
    foreach (glob("$d/*") ?: [] as $f) is_dir($f) ? delete_dir($f) : @unlink($f);
    @rmdir($d);
}
function base_url(): string {
    if (APP_URL !== '') return rtrim(APP_URL, '/');
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
}
// One or more addresses split by commas, spaces or new lines. Returns null if any is wrong.
function emails(string $s): ?array {
    $list = array_values(array_unique(preg_split('/[\s,;]+/', trim($s), -1, PREG_SPLIT_NO_EMPTY)));
    foreach ($list as $a) if (strlen($a) > 90 || !filter_var($a, FILTER_VALIDATE_EMAIL)) return null;
    return count($list) > 11 ? null : $list;
}
// Saves a review and its players. Names on the squad's roster get linked, new names get added to it.
function make_review(array $f, array $players): array {
    $f += ['token' => bin2hex(random_bytes(16)), 'parent_id' => null, 'squad_id' => null, 'live_id' => null, 'kit' => '', 'email' => '', 'video' => '', 'source' => '', 'link' => '', 'duration' => 0, 'formation' => '', 'goals_for' => null, 'goals_against' => null];
    q('INSERT INTO reviews (' . implode(',', array_keys($f)) . ',created_at,updated_at) VALUES (' . implode(',', array_fill(0, count($f), '?')) . ',NOW(),NOW())', array_values($f));
    $id = (int)db()->lastInsertId();
    foreach ($players as [$name, $pos, $no, $arrow])
        q('INSERT INTO players (review_id,name,position,kit_no,arrow,squad_player_id) VALUES (?,?,?,?,?,?)', [$id, $name, $pos, $no, $arrow, $f['squad_id'] ? roster_id((int)$f['squad_id'], $name, $pos, $no, $arrow) : null]);
    @mkdir(STORE . '/' . $f['token'], 0777, true);
    return ['id' => $id, 'token' => $f['token']];
}
function roster_id(int $squad, string $name, string $pos, string $no = '', string $arrow = ''): int {
    $id = q('SELECT id FROM squad_players WHERE squad_id=? AND LOWER(name)=LOWER(?) ORDER BY hidden LIMIT 1', [$squad, $name])->fetchColumn();
    if ($id) { q('UPDATE squad_players SET hidden=0, arrow=IF(?<>\'\',?,arrow), kit_no=IF(?<>\'\',?,kit_no) WHERE id=?', [$arrow, $arrow, $no, $no, $id]); return (int)$id; }
    q('INSERT INTO squad_players (squad_id,name,position,kit_no,arrow) VALUES (?,?,?,?,?)', [$squad, $name, $pos, $no, $arrow]);
    return (int)db()->lastInsertId();
}
// Reads the player rows from a form. Returns the rows, or an error message.
function read_players($in): array|string {
    $players = []; $used = [];
    foreach (is_array($in) ? $in : [] as $p) {
        if (!is_array($p)) continue;
        $g = fn($k) => is_string($p[$k] ?? null) ? trim($p[$k]) : '';
        $name = mb_substr($g('name'), 0, 40);
        if ($name === '') continue;
        if (isset($used[mb_strtolower($name)]) || mb_strtolower($name) === 'ai') return "Each player needs a different name. Check $name.";
        $used[mb_strtolower($name)] = true;
        $players[] = [$name, in_array($g('position'), POSITIONS, true) ? $g('position') : 'CM', preg_replace('/\D/', '', substr($g('kit_no'), 0, 2)), isset(ARROWS[$g('arrow')]) ? $g('arrow') : '', (int)$g('id')];
    }
    return $players;
}
function delete_review(array $r): void {
    q('DELETE a FROM answers a JOIN moments m ON m.id=a.moment_id WHERE m.review_id=?', [$r['id']]);
    foreach (['events', 'moments', 'players'] as $t) q("DELETE FROM $t WHERE review_id=?", [$r['id']]);
    q('UPDATE ea_matches SET review_id=NULL WHERE review_id=?', [$r['id']]); q('UPDATE reviews SET parent_id=NULL WHERE parent_id=?', [$r['id']]); q('DELETE FROM reviews WHERE id=?', [$r['id']]);
    if (is_token($r['token'])) delete_dir(STORE . '/' . $r['token']);
    if ($r['video'] !== '') @unlink(UPLOADS . '/' . basename($r['video']));
}
function is_local(): bool { // someone at this computer, not a visitor coming through a proxy or tunnel
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && !isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !isset($_SERVER['HTTP_CF_CONNECTING_IP'])
        && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '') === 1;
}
