<?php
// Shows what is ready and what is missing. Opens freely on your own computer, and with SETUP_KEY on a live site.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/view.php';
$live = !is_local(); $seal = hash('sha256', 'setup' . SETUP_KEY);
if ($live && !hash_equals($seal, (string)($_SESSION['setup'] ?? ''))) {
    $wrong = false; $set = strlen(SETUP_KEY) >= 12;
    if ($set && is_string($_POST['key'] ?? null)) {
        if (hash_equals(SETUP_KEY, $_POST['key'])) { session_start(); session_regenerate_id(true); $_SESSION['setup'] = $seal; session_write_close(); header('Location: setup.php'); exit; }
        sleep(2); $wrong = true;
    }
    http_response_code(403); page_top('Setup'); ?>
<main class="container slim"><h1>Setup</h1><?php if (!$set): ?><p>Put a SETUP_KEY of 12 characters or more in config.php on the server, then reload this page.</p><?php else: ?>
<?php if ($wrong): ?><div class="note bad" role="alert">That's not the setup key.</div><?php endif ?>
<form method="post" class="stack"><div><label for="key">Setup key</label><input class="form-control" type="password" id="key" name="key" autocomplete="off" required><p class="hint">It's SETUP_KEY in config.php on the server.</p></div><button class="btn btn-main">Open setup</button></form><?php endif ?></main><?php page_end(); exit;
}
$mac = PHP_OS_FAMILY === 'Darwin'; $can = function_exists('exec');
$get = fn(string $m, string $l) => ($mac ? 'Run this in Terminal: ' : 'Run this on the server: ') . ($mac ? "brew install $m" : $l);
$checks = [];
$add = function ($name, $ok, $good, $bad, $needed = true) use (&$checks) { $checks[] = [$name, $ok, $ok ? $good : $bad, $needed]; };
$add('PHP', PHP_VERSION_ID >= 80100, 'Version ' . PHP_VERSION, 'Needs PHP 8.1 or newer. This is ' . PHP_VERSION . '.');
$miss = array_filter(['curl', 'gd', 'pdo_mysql', 'mbstring', 'dom'], fn($x) => !extension_loaded($x));
$add('PHP extensions', !$miss && function_exists('imagettftext'), 'All there', 'Missing: ' . (implode(', ', $miss) ?: 'FreeType in GD'));
$add('Running programs', $can, 'Allowed', "This hosting blocks PHP's exec, so reviews can't run here. Switch it on in the PHP settings, or use a VPS.");
try { db(); $ok = true; $why = ''; } catch (Throwable $e) { $ok = false; $why = $e->getMessage(); }
$add('Database', $ok, DB_NAME . ' is ready', ($live ? "Can't connect. Check the DB_ lines in config.php. " : "Can't connect. Start MySQL in XAMPP. ") . $why);
@mkdir(ROOT . '/storage/fonts', 0777, true);
$w = is_writable(UPLOADS) && is_writable(STORE) && is_writable(ROOT . '/storage') && is_writable(ROOT . '/storage/fonts');
$add('Storage folder', $w, 'Writable', $live ? 'The web server needs to be able to write to ' . ROOT . '/storage' : 'Run this in Terminal: chmod -R 777 "' . ROOT . '/storage"');
$add('ffmpeg', tool('ffmpeg') && tool('ffprobe'), tool('ffmpeg'), $get('ffmpeg', 'sudo apt install ffmpeg') . '. Or put its full path in FFMPEG in config.php');
$cli = 1; if ($can) exec(escapeshellarg(php_cli()) . ' -r ' . escapeshellarg('exit(extension_loaded("pdo_mysql")&&extension_loaded("gd")&&extension_loaded("curl")?0:1);'), $o, $cli);
$add('Background reviews', $cli === 0, php_cli(), 'The command line PHP at ' . php_cli() . " can't run the review.");
if (AI === 'local') { $up = @file_get_contents(preg_replace('~/v1/.*$~', '/health', LOCAL_URL), false, stream_context_create(['http' => ['timeout' => 3]])); $add('Your own AI model', $up !== false, 'Running at ' . LOCAL_URL, ($mac ? 'Not running. In Terminal' : 'Not running. On the server') . ': bash "' . ROOT . '/models/start.sh"'); }
else $add('Gemini key', GEMINI_KEY !== '', 'Added, using ' . GEMINI_MODEL, 'Get a free one at aistudio.google.com/apikey and put it in GEMINI_KEY in config.php');
$add('Python', (bool)tool('python3'), tool('python3'), 'Optional, for the deeper analysis. ' . $get('python', 'sudo apt install python3'), false);
$add('YouTube links and live matches', (bool)tool('yt-dlp'), tool('yt-dlp'), 'Optional. ' . $get('yt-dlp', 'sudo apt install pipx && sudo PIPX_BIN_DIR=/usr/local/bin pipx install yt-dlp'), false);
$add('Email', SMTP_HOST !== '', SMTP_HOST, 'Optional. Add your mail settings in config.php', false);
if ($live) { // things that only matter once it's online
    $add('Secure address', str_starts_with(base_url(), 'https://'), base_url(), 'Turn on SSL, then set APP_URL in config.php to the https address');
    $open = []; foreach (['inc/app.php', 'models/start.sh', 'storage/worker.log'] as $p) {
        $ch = curl_init(base_url() . "/$p"); curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 5]);
        curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); if ($c < 400) $open[] = $c ? $p : "$p (couldn't check)";
    }
    $add('Private folders', !$open, 'Blocked from the web', 'These open in a browser and should not: ' . implode(', ', $open) . '. The .htaccess files are being ignored');
    $add('Live database password', DB_USER !== 'root' && DB_PASS !== '', 'Set', 'Use its own database user with a password, not root');
}
$test = '';
if (isset($_POST['test']) && $can && tool('ffmpeg') && ai_ready()) {
    require __DIR__ . '/inc/ai.php';
    try { // a 3 second made-up clip, just to prove the AI answers and can see
        $f = tempnam(sys_get_temp_dir(), 'cc') . '.mp4'; ffmpeg('-f lavfi -i testsrc=size=640x360:rate=4 -t 3 -c:v libx264 -pix_fmt yuv420p ' . escapeshellarg($f));
        $a = ask_ai([['inlineData' => ['mimeType' => 'video/mp4', 'data' => base64_encode(file_get_contents($f))], 'videoMetadata' => ['fps' => SCAN_FPS]], ['text' => 'Return JSON only: {"seen": true if you received a video, "what": max 8 words on what it shows}']], fn($s) => sleep(min(5, $s)));
        @unlink($f); $test = !empty($a['seen']) ? 'It works. It saw: ' . ($a['what'] ?? 'the clip') : 'It answered but said it got no video.';
    } catch (Throwable $e) { $test = 'It failed. ' . $e->getMessage(); }
}
page_top('Setup'); ?>
<main class="container narrow py-5"><h1>Setup</h1><p class="lead">Everything marked Needed has to be ready before a review can run.</p>
<table class="table checks"><?php foreach ($checks as [$n, $ok, $msg, $need]): ?><tr><th scope="row"><?= e($n) ?></th><td><span class="state <?= $ok ? 'ok' : ($need ? 'no' : 'opt') ?>"><?= $ok ? 'Ready' : ($need ? 'Needed' : 'Off') ?></span></td><td class="msg"><?= e($msg) ?></td></tr><?php endforeach ?></table>
<?php if ($test): ?><div class="note" role="status"><?= e($test) ?></div><?php endif ?>
<form method="post" class="take"><button class="btn btn-quiet" name="test" value="1"<?= !ai_ready() || !$can || !tool('ffmpeg') ? ' disabled' : '' ?>>Test the AI with a short clip</button></form>
<a class="btn btn-main" href="index.php">Review a match</a></main><?php page_end();
