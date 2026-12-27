<?php
// Checks the form, saves the review and starts it in the background.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/formation.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Bad request.'], 400);
$txt = fn($k, $n) => mb_substr(trim(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''), 0, $n);
$fail = fn($m) => json_out(['error' => $m], 422);

$players = read_players($_POST['players'] ?? null); if (is_string($players)) $fail($players);
if (!$players) $fail('Add at least one player.');
if (count($players) > 11) $fail('11 players at most.');
$list = emails($txt('email', 1100)) ?? $fail('Check the email addresses. Up to 11, split by commas.');
$email = implode(', ', $list);
if ((int)q('SELECT COUNT(*) FROM reviews WHERE live_id IS NULL AND created_at >= CURDATE()')->fetchColumn() >= DAILY_REVIEWS) $fail("Today's " . DAILY_REVIEWS . ' reviews are used up. Come back tomorrow.');

$video = ''; $source = ''; $dur = 0; $up = $txt('upload', 32); $link = $txt('source', 1000);
if ($up !== '') {
    $video = "$up.video"; $file = UPLOADS . "/$video";
    if (!is_token($up) || !is_file($file)) $fail('The upload went missing. Add the video again.');
    if (!tool('ffmpeg') || !tool('ffprobe')) $fail('ffmpeg is missing on this computer. Open setup.php to see how to add it.');
    $dur = video_seconds($file);
    if ($dur < 3) { @unlink($file); $fail("That file isn't a video we can read. MP4, WebM and MOV all work."); }
    if ($dur > MAX_MINUTES * 60) { @unlink($file); $fail('That video is longer than ' . MAX_MINUTES . ' minutes. Upload one match at a time.'); }
} elseif ($link !== '') {
    $source = clean_link($link) ?? $fail('Paste a YouTube or PlayStation link.');
} else $fail('Add a video or paste a link.');

$parent = find_review($txt('next', 32)); $me = me();
if ($parent && $parent['squad_id'] && (int)$parent['squad_id'] !== (int)($me['squad_id'] ?? 0)) $parent = null;
$num = fn($k) => preg_match('/^\d{1,2}$/', $txt($k, 3)) ? (int)$txt($k, 3) : null;
$known = $num('goals_for') !== null && $num('goals_against') !== null;
$r = make_review(['parent_id' => $parent['id'] ?? null, 'squad_id' => $me['squad_id'] ?? null, 'title' => $txt('title', 100) ?: 'Match on ' . date('j F, H:i'), 'kit' => $txt('kit', 60),
    'email' => $email, 'video' => $video, 'source' => $source, 'link' => base_url(), 'duration' => $dur, 'formation' => isset(FORMATIONS[$txt('formation', 12)]) ? $txt('formation', 12) : '',
    'goals_for' => $known ? $num('goals_for') : null, 'goals_against' => $known ? $num('goals_against') : null], $players);
if ($me) q('UPDATE squads SET kit=?, emails=? WHERE id=?', [$txt('kit', 60), $email, $me['squad_id']]);
start_worker($r['id']);
json_out(['url' => 'report.php?id=' . $r['token']]);
