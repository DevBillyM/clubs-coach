<?php
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/export.php'; require __DIR__ . '/inc/ea.php'; require __DIR__ . '/inc/view.php';
$r = find_review($_GET['id'] ?? '');
if (!$r) { http_response_code(404); page_top('Not found'); echo '<main class="container narrow py-5"><h1>Review not found</h1><p class="lead">Check the link was copied in full.</p></main>'; page_end(); exit; }
page_top($r['title']);
if ($r['status'] !== 'done'): ?>
<main class="container narrow waiting" id="waiting" data-id="<?= $r['token'] ?>"><h1><?= e($r['title']) ?></h1><p class="lead" id="step" aria-live="polite">Getting started</p>
<div class="bar"><span id="bar" style="width:<?= (int)$r['progress'] ?>%"></span></div>
<p id="hint">A clip takes a few minutes and a full match takes longer. You can close this page and come back on the same link<?= $r['email'] !== '' && SMTP_HOST !== '' ? ', and we\'ll email you when it\'s ready' : '' ?>.</p>
<div id="stuck" hidden><div class="note bad" id="why"></div><button class="btn btn-main" id="carry">Carry on</button></div></main>
<?php page_end('report.js'); exit; endif;

$d = load_report($r); $t = $d['team']; $players = array_values(array_filter($d['players'], fn($p) => $p['report']));
$media = 'storage/reviews/' . $r['token'] . '/'; $id = $r['token'];
// Form: ratings from this match back through the ones before it
$form = []; $c = $r;
for ($i = 0; $c && $i < 6; $i++) {
    foreach (q('SELECT name, report_json FROM players WHERE review_id=?', [$c['id']]) as $x) { $v = json_decode($x['report_json'] ?? '', true)['rating'] ?? null; if ($v !== null) $form[mb_strtolower($x['name'])][] = $v; }
    $c = $c['parent_id'] ? q('SELECT * FROM reviews WHERE id=?', [$c['parent_id']])->fetch() : null;
}
$colour = 'arrow_hex'; $me = me(); $mine = $me && (int)$r['squad_id'] === (int)$me['squad_id'];
$ea = q('SELECT * FROM ea_matches WHERE review_id=?', [$r['id']])->fetch(); $check = $ea ? ea_check(json_decode($ea['players_json'], true), $players) : null;
$avg = '';
foreach ($players as $p) { $s = $p['report']['spots'] ?? []; if (count($s) < 3) continue;
    $x = array_sum(array_column($s, 1)) / count($s) * 6.8; $y = 1050 - array_sum(array_column($s, 0)) / count($s) * 10.5;
    $avg .= '<g transform="translate(' . round($x) . ' ' . round($y) . ')"><circle r="20" fill="' . $colour($p['arrow']) . '"/><text y="52">' . e($p['name']) . '</text></g>'; } ?>
<main class="container report" data-id="<?= $id ?>">
<section class="team<?= $avg ? '' : ' solo' ?>"><div><h1><?= e($r['title']) ?></h1><p class="hint"><?= date('j F Y', strtotime($r['created_at'])) ?>, <?= clock($r['duration']) ?> reviewed<?= $r['formation'] !== '' ? ', played ' . e($r['formation']) : '' ?><?= $r['goals_for'] !== null ? ', finished ' . $r['goals_for'] . '-' . $r['goals_against'] : '' ?></p>
<p class="lead"><?= e($t['summary']) ?></p>
<?php if ($t['focus']): ?><div class="target"><h2>Team focus for next match</h2><p><?= e($t['focus']) ?></p></div><?php endif ?>
<div class="two"><?php if ($t['good']): ?><div><h3>What worked</h3><ul><?php foreach ($t['good'] as $x) echo '<li>' . e($x) . '</li>' ?></ul></div><?php endif ?>
<?php if ($t['fix']): ?><div><h3>What to fix</h3><ul><?php foreach ($t['fix'] as $x) echo '<li>' . e($x) . '</li>' ?></ul></div><?php endif ?></div>
<?php $s = $t['stats']; ?><table class="table stats"><tr><th scope="row">Ball kept</th><td class="n"><?= $s['retention'] === null ? 'n/a' : $s['retention'] . '%' ?></td><td>lost it <?= $s['losses'] ?> times</td></tr>
<?php if ($s['losses']): ?><tr><th scope="row">Where we lost it</th><td class="n"><?= $s['lost_by_third']['defensive'] ?> / <?= $s['lost_by_third']['middle'] ?> / <?= $s['lost_by_third']['attacking'] ?></td><td>our third, middle, their third</td></tr><?php endif ?>
<?php if ($s['links']): ?><tr><th scope="row">Best link up</th><td class="n"><?= reset($s['links']) ?></td><td>passes between <?= e(key($s['links'])) ?></td></tr><?php endif ?>
<?php if ($t['most_improved']): ?><tr><th scope="row">Most improved</th><td class="n">+<?= $t['most_improved']['by'] ?></td><td><?= e($t['most_improved']['name']) ?>, since last match</td></tr><?php endif ?></table>
<div class="take"><a class="btn btn-main" href="download.php?id=<?= $id ?>&amp;as=pdf">Download PDF</a><a class="btn btn-quiet" href="download.php?id=<?= $id ?>&amp;as=html">Download HTML</a><button class="btn btn-quiet" id="copy">Copy link</button><a class="btn btn-quiet" href="index.php?next=<?= $id ?>">Review our next match</a><?php if ($me && !$r['squad_id']): ?><button class="btn btn-quiet" id="keep">Add to <?= e($me['squad']) ?></button><?php endif ?></div>
<?php if ($check && $check['close'] !== null): ?><div class="scroll"><table class="table stats"><caption>Checked against EA: our counts were <?= $check['close'] ?>% as full</caption><thead><tr><th scope="col">Player</th><?php foreach (array_column($check['rows'][0]['pairs'], 0) as $h): ?><th scope="col" class="num"><?= $h ?></th><?php endforeach ?></tr></thead><tbody><?php foreach ($check['rows'] as $x): ?><tr><th scope="row"><?= e($x['name']) ?></th><?php foreach ($x['pairs'] as [, $o, $t2]): ?><td class="n"><?= $o ?> of <?= $t2 ?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table></div><p class="hint">Ours first, EA's second. We only count what the camera shows, so lower is normal<?= $check['close'] < 50 ? '. Under half means take the percentages here with care, and use a wider camera' : '' ?>.</p><?php endif ?>
<form class="mail" id="mail"><label for="to">Email this report</label><div><input class="form-control" type="text" inputmode="email" id="to" name="email" placeholder="you@example.com, mate@example.com"><button class="btn btn-quiet">Send</button></div><p class="hint" id="mailed" aria-live="polite"></p></form></div>
<?php if ($avg): ?><aside><?= pitch($avg) ?><p class="hint">Average positions, attacking up. Estimated from what the camera and radar showed.</p></aside><?php endif ?></section>

<nav class="tabs" role="tablist" aria-label="Players"><?php foreach ($players as $i => $p): ?><button role="tab" id="tab<?= $i ?>" aria-controls="player<?= $i ?>" aria-selected="<?= $i ? 'false' : 'true' ?>" <?= $i ? 'tabindex="-1"' : '' ?>><i style="background:<?= $colour($p['arrow']) ?>"></i><?= e($p['name']) ?></button><?php endforeach ?></nav>
<?php foreach ($players as $i => $p): $x = $p['report']; $f = array_reverse($form[mb_strtolower($p['name'])] ?? []); if ($p['squad_player_id']) $f = array_reverse(array_slice(array_values(array_filter(array_map(fn($j) => json_decode($j ?? '', true)['rating'] ?? null, q("SELECT p.report_json FROM players p JOIN reviews r ON r.id=p.review_id WHERE p.squad_player_id=? AND r.status='done' AND r.id<=? ORDER BY r.id DESC LIMIT 6", [$p['squad_player_id'], $r['id']])->fetchAll(PDO::FETCH_COLUMN)), fn($v) => $v !== null)), 0, 6)); $spots = '';
foreach ($x['spots'] as [$sx, $sy]) $spots .= '<circle class="spot" cx="' . $sy * 6.8 . '" cy="' . 1050 - $sx * 10.5 . '" r="46"/>'; ?>
<section class="player" id="player<?= $i ?>" role="tabpanel" aria-labelledby="tab<?= $i ?>" <?= $i ? 'hidden' : '' ?>>
<div class="phead"><div><h2><?= e($p['name']) ?></h2><p class="hint"><?= e($p['position']) ?><?= $p['kit_no'] !== '' ? ', number ' . e($p['kit_no']) : '' ?><?php if ($mine && $p['squad_player_id']): ?>, <a href="player.php?id=<?= $p['squad_player_id'] ?>">see all his matches</a><?php endif ?><?php if ($x['stats']['actions']): ?>, <a href="card.php?id=<?= $id ?>&amp;p=<?= $p['id'] ?>&amp;save=1">get his card</a><?php endif ?></p></div>
<?php if ($x['rating'] !== null): ?><div class="rating"><b><?= $x['rating'] ?></b><span>out of 10</span></div><?php endif ?>
<?php if (count($f) > 1): $w = 30; $pts = []; foreach ($f as $n => $v) $pts[] = 8 + $n * $w . ',' . round(52 - $v * 4.6, 1); ?><div class="form"><svg viewBox="0 0 <?= 16 + (count($f) - 1) * $w ?> 56" role="img" aria-label="Ratings, oldest first: <?= implode(', ', $f) ?>"><polyline points="<?= implode(' ', $pts) ?>"/><?php foreach ($pts as $pt): [$a, $b] = explode(',', $pt) ?><circle cx="<?= $a ?>" cy="<?= $b ?>" r="4"/><?php endforeach ?></svg><span>last <?= count($f) ?> matches</span></div><?php endif ?></div>
<p class="lead"><?= e($x['summary']) ?></p>
<?php if ($x['last_target']): ?><p class="last <?= $x['last_target']['hit'] ? 'hit' : '' ?>"><b>Last match's target.</b> <?= e(last_target_text($x['last_target'])) ?></p><?php endif ?>
<?php if ($x['target']): ?><div class="target"><h3>Your one target next match</h3><p><?= e($x['target']['text']) ?></p><p class="goal"><?= METRICS[$x['target']['metric']][0] ?>: <?= $x['stats'][$x['target']['metric']] ?? 'n/a' ?><?= $x['stats'][$x['target']['metric']] === null ? '' : METRICS[$x['target']['metric']][2] ?> now, aim for <?= $x['target']['goal'] . METRICS[$x['target']['metric']][2] ?></p></div><?php endif ?>

<?php if ($p['moments']): ?><h3 class="sec">Key moments</h3><div class="line" style="--n:<?= max(1, $r['duration']) ?>"><?php foreach ($p['moments'] as $m): ?><a class="<?= $m['kind'] ?>" href="#m<?= $m['id'] ?>" style="left:<?= round($m['at_seconds'] / max(1, $r['duration']) * 100, 2) ?>%" aria-label="<?= clock($m['at_seconds']) ?>, <?= e($m['data']['title']) ?>"></a><?php endforeach ?><span>0:00</span><span><?= clock($r['duration']) ?></span></div>
<p class="hint key-line"><i class="good"></i>Good <i class="fix"></i>To fix. Press one to jump to it.</p>
<?php foreach ($p['moments'] as $m): $a = $m['data']; $quiz = $m['kind'] === 'fix' && $a['options']; ?>
<article class="moment <?= $m['kind'] ?><?= $m['disputed'] ? ' disputed' : '' ?>" id="m<?= $m['id'] ?>" data-moment="<?= $m['id'] ?>">
<h4><span><?= clock($m['at_seconds']) ?></span> <?= $quiz ? 'What would you do here?' : e($a['title']) ?></h4>
<?php if ($quiz): ?><div class="quiz" data-pause="<?= $a['pause'] ?>" data-best="<?= $a['best'] ?>" data-title="<?= e($a['title']) ?>"><div class="screen"><video src="<?= $media . $a['base'] ?>.mp4" playsinline muted preload="metadata" tabindex="-1"></video><button type="button" class="play">Play the clip</button></div>
<div class="options" hidden><?php foreach ($a['options'] as $n => $o): ?><button type="button" data-n="<?= $n ?>"><?= e($o) ?></button><?php endforeach ?></div><button type="button" class="skip">Skip to the answer</button></div><?php endif ?>
<div class="answer" <?= $quiz ? 'hidden' : '' ?>><?php if ($quiz): ?><p class="verdict" aria-live="polite"></p><?php endif ?>
<div class="shots <?= $m['kind'] ?>"><?php if ($m['kind'] === 'fix'): ?><img src="<?= $media . $a['base'] ?>_wrong.jpg" alt="What happened: <?= e($a['what']) ?>" loading="lazy"><?php endif ?><img src="<?= $media . $a['base'] ?>_right.jpg" alt="<?= $m['kind'] === 'fix' ? 'Next time: ' . e($a['next_time']) : e($a['what']) ?>" loading="lazy">
<?php if ($m['kind'] === 'good'): ?><div class="words"><?php else: ?></div><div class="words"><?php endif ?><p><?= e($a['what']) ?> <?= e($a['why']) ?><?= $a['cost'] !== 'none' && $m['kind'] === 'fix' ? ' <b>It led to a ' . $a['cost'] . ' against us.</b>' : '' ?></p><p class="next"><?= $m['kind'] === 'fix' ? '<b>Next time:</b> ' : '' ?><?= e($a['next_time']) ?></p><?= buttons($a['button']) ?></div><?= $m['kind'] === 'good' ? '</div>' : '' ?>
<p class="sure"><?= round($a['confidence'] * 100) ?>% sure of this one. <?php if (!$quiz): ?><button type="button" class="linkish clip" data-src="<?= $media . $a['base'] ?>.mp4">Watch the clip</button><?php endif ?> <button type="button" class="linkish disagree" aria-pressed="<?= $m['disputed'] ? 'true' : 'false' ?>"><?= $m['disputed'] ? 'Marked as wrong. Undo' : 'Disagree' ?></button></p></div></article>
<?php endforeach; endif ?>
<?php if ($x['stats']['actions']): ?><div class="numbers<?= $spots ? '' : ' solo' ?>"><div><h3 class="sec">The numbers</h3><table class="table stats"><?php foreach (stat_rows($x['stats']) as $s): ?><tr><th scope="row"><?= e($s[0]) ?></th><td class="n"><?= e($s[1]) ?></td><td><?= e($s[2]) ?></td></tr><?php endforeach ?></table>
<?php if ($x['strengths']): ?><h3 class="sec">Keep doing this</h3><ul><?php foreach ($x['strengths'] as $s) echo '<li>' . e($s) . '</li>' ?></ul><?php endif ?>
<?php if ($x['drill']): ?><h3 class="sec">Practice: <?= e($x['drill']['name']) ?></h3><p><?= e($x['drill']['how']) ?></p><?php endif ?></div>
<?php if ($spots): ?><aside><?= pitch($spots) ?><p class="hint">Where you were, from <?= count($x['spots']) ?> sightings.</p></aside><?php endif ?></div><?php endif ?>
</section><?php endforeach ?></main><?php page_end('report.js');
