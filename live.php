<?php
// Follow a live YouTube stream: tips as you play, and a full review emailed after every match.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/formation.php'; require __DIR__ . '/inc/view.php';
$me = need_login(); $sid = (int)$me['squad_id'];
$one = q("SELECT *, updated_at < NOW() - INTERVAL 7 MINUTE AS stale FROM lives WHERE squad_id=? AND status IN ('queued','running','stopping') ORDER BY id DESC LIMIT 1", [$sid])->fetch();
if ($one && $one['stale']) { q("UPDATE lives SET status='failed', error='The session stopped unexpectedly. Matches it already finished are safe.' WHERE id=?", [$one['id']]); $one = false; }
if (($_GET['do'] ?? '') === 'status') {
    $l = q('SELECT * FROM lives WHERE id=? AND squad_id=?', [(int)($_GET['id'] ?? 0), $sid])->fetch() ?: json_out(['error' => 'Not found.'], 404);
    json_out(['status' => $l['status'], 'step' => $l['step'], 'error' => $l['error'],
        'feed' => q('SELECT id, kind, player, body, DATE_FORMAT(created_at, "%H:%i") AS at FROM live_feed WHERE live_id=? AND id>? ORDER BY id LIMIT 60', [$l['id'], (int)($_GET['after'] ?? 0)])->fetchAll(),
        'games' => array_map(fn($r) => ['url' => 'report.php?id=' . $r['token'], 'title' => $r['title'], 'state' => $r['status'] === 'done' ? 'Review ready' . ($r['emails_sent'] ? ', emailed' : '') : ($r['status'] === 'failed' ? 'Paused, open to carry on' : 'Being reviewed')],
            q('SELECT token, title, status, emails_sent FROM reviews WHERE live_id=? ORDER BY id', [$l['id']])->fetchAll())]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fail = fn($m) => json_out(['error' => $m], 422); $txt = fn($k, $n) => mb_substr(trim(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''), 0, $n);
    if ($txt('do', 10) === 'stop') { q("UPDATE lives SET status='stopping' WHERE id=? AND squad_id=? AND status IN ('queued','running')", [(int)$txt('id', 10), $sid]); json_out(['ok' => true]); }
    if ($one) $fail('Your squad already has a live session running.');
    if (!ai_ready()) $fail('There is no Gemini key yet. Open setup.php to see what is missing.');
    if (!tool('ffmpeg') || !tool('ffprobe') || !tool('yt-dlp')) $fail('Live matches need ffmpeg and yt-dlp. Run: brew install ffmpeg yt-dlp');
    $src = clean_link($txt('source', 1000)); if (!$src || !str_starts_with($src, 'https://www.youtube.com/')) $fail('Paste the link to your YouTube live stream.');
    $players = read_players($_POST['players'] ?? null); if (is_string($players)) $fail($players); if (!$players || count($players) > 11) $fail('Add between 1 and 11 players.');
    $to = emails($txt('email', 1100)) ?? $fail('Check the email addresses. Up to 11, split by commas.');
    q('INSERT INTO lives (squad_id,source,emails,kit,formation,link,players_json,created_at,updated_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW())', [$sid, $src, implode(', ', $to), $txt('kit', 60), isset(FORMATIONS[$txt('formation', 12)]) ? $txt('formation', 12) : '', base_url(), json_encode($players)]);
    $id = (int)db()->lastInsertId(); q('UPDATE squads SET kit=?, emails=? WHERE id=?', [$txt('kit', 60), implode(', ', $to), $sid]);
    start_worker($id, 'live_worker.php'); json_out(['url' => "live.php?id=$id"]);
}
$show = $one ?: (isset($_GET['id']) ? q('SELECT * FROM lives WHERE id=? AND squad_id=?', [(int)$_GET['id'], $sid])->fetch() : null);
page_top('Live'); ?>
<main class="container page"><?php if ($show): $on = in_array($show['status'], ['queued', 'running', 'stopping'], true); ?>
<div id="live" data-id="<?= $show['id'] ?>"><h1><?= $on ? 'Watching live' : 'Session finished' ?></h1><p class="lead" id="step" aria-live="polite"><?= e($show['step'] ?: 'Connecting to the stream') ?></p><div class="note bad" id="error" role="alert" hidden></div>
<div class="watch"><div><iframe src="https://www.youtube-nocookie.com/embed/<?= e(substr($show['source'], -11)) ?>" title="Your live stream" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
<div class="take"><?php if ($on): ?><button class="btn btn-quiet" id="talk" aria-pressed="false">Read tips out loud</button><button class="btn btn-quiet" id="stop">Stop watching</button><?php else: ?><a class="btn btn-main" href="live.php">Start another</a><?php endif ?></div>
<h2>Matches</h2><ul class="matches" id="games"><li class="none">Each match shows up here at full time.</li></ul></div>
<section><h2>Tips</h2><p class="hint">Tips land about 2 minutes behind play.</p><ol class="feed" id="feed" aria-live="polite"><li class="none">Tips appear here once you kick off.</li></ol></section></div></div>
<?php else: ?><h1>Watch us live</h1><p class="lead">Paste your YouTube stream. You get tips as you play, and every match gets its own full review, emailed to everyone at full time.</p>
<form id="liveForm" class="lineup"><section><div class="stackish"><label for="source">Live stream link</label><input class="form-control" type="url" id="source" name="source" maxlength="1000" placeholder="https://www.youtube.com/live/..." required><p class="hint">Unlisted or Public. Keep this computer awake while you play.</p></div>
<h2>Who's playing?</h2><p class="hint wide">Remove anyone who isn't on tonight. Same names and arrow colours as in the game.</p><?php player_rows(array_slice(roster($sid), 0, 11) ?: blank_rows()) ?>
<div class="extra"><div><label for="kit">Our kit</label><input class="form-control" id="kit" name="kit" maxlength="60" placeholder="e.g. blue shirts, white shorts" value="<?= e($me['kit']) ?>"></div><div><label for="formation">Formation</label><?php formation_select() ?></div>
<div class="full"><label for="email">Email every match review to</label><input class="form-control" type="text" inputmode="email" id="email" name="email" maxlength="1000" placeholder="you@example.com, mate@example.com" value="<?= e($me['emails']) ?>"><?php if (SMTP_HOST === ''): ?><p class="hint">Email isn't set up yet, so reviews will only show on this site.</p><?php endif ?></div></div>
<div class="note bad" id="error" role="alert" hidden></div><button class="btn btn-main btn-lg" id="go">Start watching</button></section><aside aria-hidden="true"><?= pitch() ?></aside></form><?php endif ?></main><?php $show ? page_end('live.js') : page_end('rows.js', 'live.js');
