<?php
// Who's on tonight, and the best shape for them.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/formation.php'; require __DIR__ . '/inc/view.php';
$me = need_login(); $all = roster((int)$me['squad_id']); $picked = array_map('intval', is_array($_GET['on'] ?? null) ? $_GET['on'] : []);
$humans = array_slice(array_values(array_filter($all, fn($p) => in_array((int)$p['id'], $picked, true))), 0, 11); $shapes = [];
if ($humans) {
    foreach ($humans as &$h) { $h['career'] = career((int)$h['id']); $as = $_GET['as'][$h['id']] ?? ''; if (in_array($as, POSITIONS, true)) $h['position'] = $as; } unset($h);
    $shapes = advise($humans, squad_form((int)$me['squad_id'])); $n = array_map(fn($h) => count($h['career']['games']), $humans); $least = min($n);
}
page_top('Formation'); ?>
<main class="container page"><h1>Who's on tonight?</h1><p class="lead">Tick the real players. We'll find the shape that suits how they play and let AI fill the rest.</p>
<?php if (!$all): ?><p>Add your players first. <a class="btn btn-main" href="squad.php">Go to squad</a></p><?php else: ?>
<form class="tonight"><div class="picks"><?php foreach ($all as $p): $on = in_array((int)$p['id'], $picked, true); $as = $on ? ($_GET['as'][$p['id']] ?? $p['position']) : $p['position']; ?><div class="pick"><label><input type="checkbox" name="on[]" value="<?= $p['id'] ?>" <?= $on ? 'checked' : '' ?>><i class="dot" style="background:<?= arrow_hex($p['arrow']) ?>"></i><span><?= e($p['name']) ?></span></label>
<select class="form-select" name="as[<?= $p['id'] ?>]" aria-label="<?= e($p['name']) ?> prefers"><?php foreach (POSITIONS as $o): ?><option<?= $o === $as ? ' selected' : '' ?>><?= $o ?></option><?php endforeach ?></select></div><?php endforeach ?></div><button class="btn btn-main">Find our formation</button></form><?php endif ?>
<?php if ($shapes): ?>
<p class="note"><?= $least === 0 ? (max($n) === 0 ? 'Based on positions only for now. Review some matches and this becomes about how you really play.' : 'Some of these players have no reviewed matches yet, so their part is based on position only.') : ($least < 5 ? "An early read, with as few as $least " . ($least === 1 ? 'match' : 'matches') . ' for some players. It gets sharper from about 5 each.' : "A solid read, from at least $least matches each.") ?></p>
<?php foreach ($shapes as $i => $f): $dots = ''; $taken = array_flip($f['who']);
foreach ($f['slots'] as $k => [$pos, $x, $y]) { $h = isset($taken[$k]) ? $humans[$taken[$k]] : null; $dots .= '<g transform="translate(' . $x * 6.8 . ' ' . 1050 - $y * 10.5 . ')">' . ($h ? '<circle r="28" fill="' . arrow_hex($h['arrow'] ?: 'yellow') . '"/><text y="62">' . e(mb_substr($h['name'], 0, 14)) . '</text>' : '<circle class="ai" r="17"/><text class="ai" y="44">' . $pos . '</text>') . '</g>'; } ?>
<section class="shape<?= $i ? '' : ' best' ?>"><div class="board"><?= pitch($dots) ?></div><div><h2><?= $i ? '' : 'Play ' ?><?= e($f['name']) ?></h2><p class="hint"><?= $i ? 'Also worth a go' : 'Best fit' ?>, <?= round($f['score']) ?> out of 100</p>
<?php if ($f['why']): ?><ul><?php foreach ($f['why'] as $w) echo '<li>' . e($w) . '</li>' ?></ul><?php endif ?>
<table class="table stats roles"><?php foreach ($f['players'] as $h): ?><tr><th scope="row"><?= e($h['name']) ?></th><td class="n"><?= $h['slot'] ?></td><td><?= e($h['note']) ?> <a href="build.php?player=<?= $h['id'] ?>&amp;pos=<?= $h['slot'] ?>">Build for this role</a></td></tr><?php endforeach ?></table></div></section><?php endforeach ?>
<p class="hint wide">The score mixes how well each player suits his role, how close your real players are to each other, where you lose the ball, and your results in that shape.</p><?php endif ?></main><?php page_end();
