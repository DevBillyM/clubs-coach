<?php
// Shows what is ready and what is missing. Only opens on this computer.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/view.php';
if (!is_local()) { http_response_code(403); exit('Open this on the computer running the tool.'); }
$checks = [];
$add = function ($name, $ok, $good, $bad, $needed = true) use (&$checks) { $checks[] = [$name, $ok, $ok ? $good : $bad, $needed]; };
$add('PHP', PHP_VERSION_ID >= 80100, 'Version ' . PHP_VERSION, 'Needs PHP 8.1 or newer. This is ' . PHP_VERSION . '.');
$miss = array_filter(['curl', 'gd', 'pdo_mysql', 'mbstring', 'dom'], fn($x) => !extension_loaded($x));
$add('PHP extensions', !$miss && function_exists('imagettftext') && function_exists('exec'), 'All there', 'Missing: ' . (implode(', ', $miss) ?: 'FreeType in GD, or exec is switched off'));
try { db(); $ok = true; $why = ''; } catch (Throwable $e) { $ok = false; $why = $e->getMessage(); }
$add('Database', $ok, DB_NAME . ' is ready', "Can't connect. Start MySQL in XAMPP. $why");
@mkdir(ROOT . '/storage/fonts', 0777, true);
$w = is_writable(UPLOADS) && is_writable(STORE) && is_writable(ROOT . '/storage') && is_writable(ROOT . '/storage/fonts');
$add('Storage folder', $w, 'Writable', 'Run this in Terminal: chmod -R 777 "' . ROOT . '/storage"');
$add('ffmpeg', tool('ffmpeg') && tool('ffprobe'), tool('ffmpeg'), 'Run this in Terminal: brew install ffmpeg');
$cli = 0; exec(escapeshellarg(php_cli()) . ' -r ' . escapeshellarg('exit(extension_loaded("pdo_mysql")&&extension_loaded("gd")&&extension_loaded("curl")?0:1);'), $o, $cli);
$add('Background reviews', $cli === 0, php_cli(), 'The command line PHP at ' . php_cli() . " can't run the review.");
if (AI === 'local') { $up = @file_get_contents(preg_replace('~/v1/.*$~', '/health', LOCAL_URL), false, stream_context_create(['http' => ['timeout' => 3]])); $add('Your own AI model', $up !== false, 'Running at ' . LOCAL_URL, 'Not running. In Terminal: bash "' . ROOT . '/models/start.sh"'); }
else $add('Gemini key', GEMINI_KEY !== '', 'Added, using ' . GEMINI_MODEL, 'Get a free one at aistudio.google.com/apikey and put it in GEMINI_KEY in config.php');
$add('Python', (bool)tool('python3'), tool('python3'), 'Optional, for the deeper analysis. Run this in Terminal: brew install python', false);
$add('YouTube links and live matches', (bool)tool('yt-dlp'), tool('yt-dlp'), 'Optional. Run this in Terminal: brew install yt-dlp', false);
$add('Email', SMTP_HOST !== '', SMTP_HOST, 'Optional. Add your mail settings in config.php', false);
$test = '';
if (isset($_POST['test'])) {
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
<form method="post" class="take"><button class="btn btn-quiet" name="test" value="1"<?= !ai_ready() || !tool('ffmpeg') ? ' disabled' : '' ?>>Test the AI with a short clip</button></form>
<a class="btn btn-main" href="index.php">Review a match</a></main><?php page_end();
