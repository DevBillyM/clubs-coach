<?php
// The squad: who's in it, how they're doing, every match, and the invite link.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/formation.php'; require __DIR__ . '/inc/insights.php'; require __DIR__ . '/inc/view.php';
$me = need_login(); $sid = (int)$me['squad_id']; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = $_POST['do'] ?? ''; $pid = (int)($_POST['player'] ?? 0);
    if ($do === 'me' && !$me['player_id']) q('UPDATE squad_players SET user_id=? WHERE id=? AND squad_id=? AND user_id IS NULL', [$me['id'], $pid, $sid]);
    if ($do === 'not_me') q('UPDATE squad_players SET user_id=NULL WHERE user_id=?', [$me['id']]);
    if ($do === 'delete_match') { $x = q('SELECT id, token, video FROM reviews WHERE id=? AND squad_id=? AND status<>\'running\'', [(int)($_POST['match'] ?? 0), $sid])->fetch(); if ($x) { delete_review($x); refresh_insights($sid); } }
    if ($do === 'invite') q('UPDATE squads SET invite=? WHERE id=?', [bin2hex(random_bytes(16)), $sid]);
    if ($do === 'save') {
        $rows = read_players($_POST['players'] ?? null);
        if (is_string($rows)) $err = $rows; elseif (count($rows) > 30) $err = '30 players at most.';
        else {
            $keep = [];
            foreach ($rows as [$n, $pos, $no, $arrow, $id]) {
                if ($id && q('SELECT 1 FROM squad_players WHERE id=? AND squad_id=?', [$id, $sid])->fetchColumn()) q('UPDATE squad_players SET name=?, position=?, kit_no=?, arrow=? WHERE id=?', [$n, $pos, $no, $arrow, $id]);
                else { $id = roster_id($sid, $n, $pos, $no, $arrow); q('UPDATE squad_players SET position=? WHERE id=?', [$pos, $id]); }
                $keep[] = $id;
            }
            // Taken off the list, but their match history stays
            q('UPDATE squad_players SET hidden=1 WHERE squad_id=?' . ($keep ? ' AND id NOT IN (' . implode(',', array_map('intval', $keep)) . ')' : ''), [$sid]);
        }
    }
    if (!$err) { header('Location: squad.php'); exit; }
}
$people = roster($sid); foreach ($people as &$p) $p['career'] = career((int)$p['id']); unset($p);
$links = insights($sid)['links']; $names = array_column($people, 'name', 'id'); $links = array_values(array_filter($links, fn($l) => isset($names[$l['a']], $names[$l['b']]))); $form = squad_form($sid); $matches = q('SELECT * FROM reviews WHERE squad_id=? ORDER BY id DESC LIMIT 30', [$sid])->fetchAll();
page_top($me['squad']); ?>
<main class="container page"><h1><?= e($me['squad']) ?></h1>
<?php if ($err): ?><div class="note bad" role="alert"><?= e($err) ?></div><?php endif ?>
<?php if (!$people): ?><p class="lead">Add your players below, then review a match. Everything from then on counts towards their history.</p>
<?php else: ?><div class="scroll"><table class="table stats people"><thead><tr><th scope="col">Player</th><th scope="col">Position</th><th scope="col" class="num">Matches</th><th scope="col" class="num">Rating</th><th scope="col" class="num">Ball kept</th><th scope="col" class="num">Bad calls</th><th scope="col">Working on</th><th></th></tr></thead><tbody>
<?php foreach ($people as $p): $c = $p['career']; $rate = array_filter(array_column($c['games'], 'rating'), fn($v) => $v !== null); $last = end($c['games']); ?><tr>
<th scope="row"><i class="dot" style="background:<?= arrow_hex($p['arrow']) ?>"></i><a href="player.php?id=<?= $p['id'] ?>"><?= e($p['name']) ?></a></th><td><?= e($p['position']) ?></td><td class="n"><?= count($c['games']) ?></td><td class="n"><?= $rate ? number_format(array_sum($rate) / count($rate), 1) : 'n/a' ?></td>
<td class="n"><?= $c['skill']['retention'] === null ? 'n/a' : round($c['skill']['retention'] * 100) . '%' ?></td><td class="n"><?= $c['totals']['calls'] ? $c['totals']['bad_calls'] . ' of ' . $c['totals']['calls'] : 'n/a' ?></td><td><?= $last && $last['target'] ? e(METRICS[$last['target']['metric']][0]) : '' ?></td>
<td class="act"><?php if ($p['user_id'] == $me['id']): ?><form method="post"><input type="hidden" name="do" value="not_me"><b>You</b> <button class="linkish">Not me</button></form><?php elseif (!$p['user_id'] && !$me['player_id']): ?><form method="post"><input type="hidden" name="do" value="me"><input type="hidden" name="player" value="<?= $p['id'] ?>"><button class="linkish">That's me</button></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>

<p class="tools"><a class="btn btn-quiet" href="compare.php">Compare players</a> <a class="btn btn-quiet" href="ea.php">Check against EA's numbers</a> <a class="btn btn-quiet" href="train.php">Train on your moments</a></p>
<div class="cols"><section><h2>Matches</h2><?php if (!$matches): ?><p>No matches yet. <a href="index.php">Review your first one</a>.</p><?php else: ?><ul class="matches"><?php foreach ($matches as $m): ?><li><a href="report.php?id=<?= $m['token'] ?>"><?= e($m['title']) ?></a><span><?= $m['status'] !== 'done' ? ($m['status'] === 'failed' ? 'Paused, open to carry on' : 'Being reviewed') : ($m['goals_for'] !== null ? $m['goals_for'] . '-' . $m['goals_against'] : date('j M', strtotime($m['created_at']))) ?><?= $m['formation'] !== '' ? ', ' . e($m['formation']) : '' ?><?php if ($m['status'] !== 'running'): ?> <form method="post" class="inline" data-ask="Delete <?= e($m['title']) ?>? Its report, clips and stats go for good."><input type="hidden" name="do" value="delete_match"><input type="hidden" name="match" value="<?= $m['id'] ?>"><button class="linkish" aria-label="Delete <?= e($m['title']) ?>">Delete</button></form><?php endif ?></span></li><?php endforeach ?></ul><?php endif ?></section>
<section><h2>Formations so far</h2><?php if (!$form['by']): ?><p>Pick the formation when you review a match and your record builds up here. <a href="formation.php">Get a suggestion</a>.</p><?php else: ?><table class="table stats"><thead><tr><th scope="col">Formation</th><th scope="col" class="num">Matches</th><th scope="col" class="num">Points a game</th><th scope="col" class="num">Ball kept</th></tr></thead><tbody><?php foreach ($form['by'] as $n => $g): $pts = array_filter(array_column($g, 'pts'), fn($v) => $v !== null); $k = array_filter(array_column($g, 'kept'), fn($v) => $v !== null); ?><tr><th scope="row"><?= e($n) ?></th><td class="n"><?= count($g) ?></td><td class="n"><?= $pts ? number_format(array_sum($pts) / count($pts), 1) : 'n/a' ?></td><td class="n"><?= $k ? round(array_sum($k) / count($k)) . '%' : 'n/a' ?></td></tr><?php endforeach ?></tbody></table><?php endif ?></section></div>
<?php if ($links): ?><section class="edit"><h2>Partnerships</h2><table class="table stats"><thead><tr><th scope="col">Pair</th><th scope="col" class="num">Passes</th><th scope="col" class="num">Completed</th></tr></thead><tbody><?php foreach (array_slice($links, 0, 6) as $l): ?><tr><th scope="row"><?= e($names[$l['a']]) ?> and <?= e($names[$l['b']]) ?></th><td class="n"><?= $l['passes'] ?></td><td class="n"><?= $l['kept'] ?>%</td></tr><?php endforeach ?></tbody></table></section><?php endif ?>

<section class="edit"><h2>Players</h2><p class="hint wide">Names exactly as they show in the game. Taking someone off keeps their match history.</p>
<form method="post" data-max="30"><input type="hidden" name="do" value="save"><?php player_rows($people ?: blank_rows()) ?><div class="note bad" id="error" role="alert" hidden></div><p><button class="btn btn-main">Save players</button></p></form></section>
<section class="edit"><h2>Invite your squad</h2><p class="hint wide">Anyone with this link can join and see the squad's matches. Make a new one if it ends up somewhere it shouldn't.</p>
<div class="invite"><input class="form-control" readonly aria-label="Invite link" value="<?= e(base_url() . '/account.php?do=join&invite=' . $me['invite']) ?>"><button class="btn btn-quiet" id="copyInvite">Copy link</button><form method="post"><input type="hidden" name="do" value="invite"><button class="btn btn-quiet">Make a new link</button></form></div></section>
<section class="edit"><h2>Your account</h2><p class="hint wide">Deletes your login, training history and saved builds. If you're the last one in the squad, everything in it goes too: matches, clips and stats.</p><form method="post" action="account.php" class="joined" data-ask="Delete your account for good? This can't be undone."><input type="hidden" name="do" value="delete"><input class="form-control" type="password" name="password" autocomplete="current-password" required aria-label="Your password" placeholder="Your password"><button class="btn btn-quiet">Delete my account</button></form></section></main><?php page_end('rows.js', 'squad.js');
