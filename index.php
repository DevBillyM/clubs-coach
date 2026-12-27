<?php
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/formation.php'; require __DIR__ . '/inc/view.php';
$err = ''; $prev = null; $rows = []; $me = null;
try {
    db(); $me = me(); $prev = find_review($_GET['next'] ?? '');
    if ($prev) $rows = q('SELECT name,position,kit_no,arrow FROM players WHERE review_id=? ORDER BY id', [$prev['id']])->fetchAll();
    elseif ($me) $rows = roster((int)$me['squad_id']);
} catch (PDOException) { $err = "Can't reach the database. Start MySQL in XAMPP, then reload."; }
$ready = ai_ready() && tool('ffmpeg') && tool('ffprobe');
$rows = array_slice($rows, 0, 11) ?: blank_rows();
page_top('Review a match'); ?>
<main class="container">
<div class="intro"><h1>See what you did. See what was on.</h1>
<p class="lead">Add a clip or a full match. Everyone gets an honest review, with the moment frozen, the better option drawn on and the button to press.</p></div>
<?php if ($err): ?><div class="note bad"><?= e($err) ?></div><?php elseif (!$ready && is_local()): ?><div class="note">Not quite ready to run yet. <a href="setup.php">See what's missing</a></div><?php endif ?>
<?php if (!$err && !$me): ?><p class="nudge"><a href="account.php?do=join">Make a squad</a> to keep everyone's history and get formation advice. No login needed for a one-off review.</p><?php endif ?>
<?php if ($prev): ?><div class="note">Following on from <b><?= e($prev['title']) ?></b>. We'll check everyone's target from last time.</div><?php endif ?>
<form id="form" novalidate>
<input type="hidden" name="next" value="<?= $prev ? e($prev['token']) : '' ?>"><input type="hidden" name="upload" id="upload">
<label class="drop" id="drop"><svg viewBox="0 0 1200 340" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><path d="M600 0V340M0 0"/><circle cx="600" cy="170" r="150"/></svg>
<input type="file" id="file" accept="video/*,.mkv,.webm" class="visually-hidden"><span class="drop-text"><b id="dropTitle">Drop your video here</b><span id="dropSub">or click to pick a file</span></span><span class="fill" id="fill"></span></label>
<div class="or"><label for="source">Or paste a link</label><input class="form-control" type="url" id="source" name="source" maxlength="1000" placeholder="YouTube or PlayStation link">
<p class="hint">YouTube videos need to be Unlisted or Public. If a PlayStation link needs a sign in, save the clip from the PS App and upload it.</p>
<details><summary>How do I get my clip off the console?</summary><ul><li><b>PS5:</b> press Create, choose Save recent gameplay, then open it in the PlayStation App on your phone and save it.</li><li><b>Xbox:</b> press the Xbox button, Capture, Record what happened, then save it from the Xbox app on your phone.</li><li><b>Full match on PS5:</b> phone clips are short, so upload the recording to YouTube as Unlisted and paste the link, or copy it to a USB drive.</li></ul></details></div>

<div class="lineup"><section><h2>Who's playing?</h2><p class="hint wide">Human players only. Type names exactly as they show in the game, and pick the arrow colour over each player's head. AI players have a white arrow and get ignored.<?= $me ? ' This is your squad, so remove anyone who didn\'t play.' : '' ?></p>
<?php player_rows($rows) ?>
<div class="extra"><div><label for="title">Match name</label><input class="form-control" id="title" name="title" maxlength="100" placeholder="e.g. Cup final v Dynamo"></div>
<div><label for="kit">Our kit</label><input class="form-control" id="kit" name="kit" maxlength="60" placeholder="e.g. blue shirts, white shorts" value="<?= e($prev['kit'] ?? $me['kit'] ?? '') ?>"></div>
<div><label for="formation">Formation we played</label><?php formation_select($prev['formation'] ?? '') ?></div>
<fieldset><legend>Score (optional)</legend><div class="score"><input class="form-control" name="goals_for" inputmode="numeric" maxlength="2" aria-label="Our goals" placeholder="Us"><input class="form-control" name="goals_against" inputmode="numeric" maxlength="2" aria-label="Their goals" placeholder="Them"></div></fieldset>
<div class="full"><label for="email">Email the report to (optional)</label><input class="form-control" type="text" inputmode="email" id="email" name="email" maxlength="1000" placeholder="you@example.com, mate@example.com" value="<?= e($me['emails'] ?? '') ?>"></div></div>
<div class="note bad" id="error" role="alert" hidden></div>
<button class="btn btn-main btn-lg" id="go">Review match</button></section>
<aside aria-hidden="true"><?= pitch() ?></aside></div></form></main><?php page_end('rows.js', 'home.js');
