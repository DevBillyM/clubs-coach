<?php
// Page shell and the small pieces shared between pages.
function asset(string $f): string { return "assets/$f?v=" . @filemtime(ROOT . "/assets/$f"); }
function page_top(string $title): void { $me = function_exists('me') ? me() : null; $here = basename($_SERVER['SCRIPT_NAME']); ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#f2f6f4">
<title><?= e($title) ?> | Clubs Coach</title><link rel="apple-touch-icon" href="assets/icon-192.png"><link rel="manifest" href="assets/app.webmanifest"><meta name="robots" content="noindex"><meta name="referrer" content="same-origin">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%2314633f'/%3E%3Cpath d='M8 23 21 10M12 9h10v10' fill='none' stroke='%23ffe45c' stroke-width='4'/%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= asset('bootstrap.min.css') ?>"><link rel="stylesheet" href="<?= asset('app.css') ?>"></head><body>
<header class="top"><div class="container"><a class="brand" href="index.php">Clubs Coach</a><nav aria-label="Main"><?php
foreach (['index.php' => 'Review', 'live.php' => 'Live', 'train.php' => 'Train', 'formation.php' => 'Formation', 'build.php' => 'Build', 'squad.php' => 'Squad'] as $u => $t) echo '<a href="' . $u . '"' . ($here === $u ? ' aria-current="page"' : '') . ">$t</a>"; ?>
<?php if ($me): ?><form method="post" action="account.php"><input type="hidden" name="do" value="logout"><button>Log out</button></form><?php else: ?><a href="account.php"<?= $here === 'account.php' ? ' aria-current="page"' : '' ?>>Log in</a><?php endif ?></nav></div></header>
<?php }
function page_end(string ...$js): void { ?>
<footer class="container foot">Not connected to EA. <?= AI === 'local' ? 'Videos are reviewed by our own AI model, then deleted.' : 'Videos go to Google Gemini to be reviewed, then get deleted from here.' ?></footer>
<?php foreach ($js as $f) echo '<script src="' . asset($f) . '"></script>' ?></body></html><?php }

function pitch(string $inside = ''): string { // our goal at the bottom, attacking up
    $s = '';
    for ($i = 0; $i < 10; $i += 2) $s .= '<rect class="mow" x="0" y="' . $i * 105 . '" width="680" height="105"/>';
    return '<svg class="pitch" viewBox="-12 -12 704 1074" role="img" aria-label="Pitch, attacking upwards"><rect class="grass" x="-12" y="-12" width="704" height="1074"/>' . $s
        . '<g class="lines"><rect width="680" height="1050"/><path d="M0 525H680"/><circle cx="340" cy="525" r="91"/><rect x="138" width="404" height="165"/><rect x="248" width="184" height="55"/><rect x="138" y="885" width="404" height="165"/><rect x="248" y="995" width="184" height="55"/></g><g class="dots">' . $inside . '</g></svg>';
}
function buttons(?string $b): string {
    if (!$b || !isset(BUTTONS[$b])) return '';
    $shape = ['cross' => '<path d="M7 7l10 10M17 7 7 17"/>', 'circle' => '<circle cx="12" cy="12" r="5.6"/>', 'square' => '<rect x="7" y="7" width="10" height="10"/>', 'triangle' => '<path d="M12 6.2 18 16.6H6z"/>'];
    $h = '';
    foreach (BUTTONS[$b][1] as $i => $k) $h .= ($i ? '<span class="plus">+</span>' : '') . (isset($shape[$k])
        ? '<svg class="pad ' . $k . '" viewBox="0 0 24 24" role="img" aria-label="' . ucfirst($k) . '"><circle class="face" cx="12" cy="12" r="12"/><g>' . $shape[$k] . '</g></svg>'
        : '<span class="key">' . ($k === 'LS' ? 'Left stick' : $k) . '</span>');
    return '<span class="press">' . ($h ?: '<span class="key off">Hands off</span>') . '<span>' . e(BUTTONS[$b][0]) . '</span></span>';
}

function player_rows(array $rows): void { ?>
<div class="heads" aria-hidden="true"><span>Name</span><span>Position</span><span>Shirt</span><span>Arrow</span></div><div id="rows">
<?php foreach ($rows as $i => $p): ?><div class="prow"><input type="hidden" name="players[<?= $i ?>][id]" data-k="id" value="<?= (int)($p['id'] ?? 0) ?>">
<input class="form-control" name="players[<?= $i ?>][name]" data-k="name" maxlength="40" placeholder="Name in game" aria-label="Name" value="<?= e($p['name']) ?>">
<select class="form-select" name="players[<?= $i ?>][position]" data-k="position" aria-label="Position"><?php foreach (POSITIONS as $o): ?><option<?= $o === $p['position'] ? ' selected' : '' ?>><?= $o ?></option><?php endforeach ?></select>
<input class="form-control" name="players[<?= $i ?>][kit_no]" data-k="kit_no" inputmode="numeric" maxlength="2" placeholder="No." aria-label="Shirt number" value="<?= e($p['kit_no']) ?>">
<select class="form-select" name="players[<?= $i ?>][arrow]" data-k="arrow" aria-label="Arrow colour"><?php foreach (ARROWS as $k => $o): ?><option value="<?= $k ?>"<?= $k === $p['arrow'] ? ' selected' : '' ?>><?= $o ?></option><?php endforeach ?></select>
<button type="button" class="remove" aria-label="Remove player">Remove</button></div><?php endforeach ?></div>
<button type="button" class="btn btn-quiet" id="add">Add player</button><?php }
function blank_rows(): array { return array_map(fn($p) => ['name' => '', 'position' => $p, 'kit_no' => '', 'arrow' => ''], ['ST', 'CM', 'CB']); }
function formation_select(string $now = ''): void { ?><select class="form-select" id="formation" name="formation"><option value="">Not sure</option><?php foreach (array_keys(FORMATIONS) as $f): ?><option<?= $f === $now ? ' selected' : '' ?>><?= $f ?></option><?php endforeach ?></select><?php }
function arrow_hex(string $a): string { return ['red'=>'#e5383b','blue'=>'#2f6fed','yellow'=>'#ffd21f','green'=>'#35c46a','orange'=>'#ff8a1f','purple'=>'#8b5cf6','pink'=>'#f472b6','cyan'=>'#38bdf8'][$a] ?? '#ffffff'; }
function line_chart(array $v, float $max, string $label): string { // oldest first
    if (count($v) < 2) return '';
    $n = count($v); $pts = []; foreach (array_values($v) as $i => $y) $pts[] = [round(10 + $i * 580 / ($n - 1), 1), round(110 - $y / $max * 100, 1)];
    $d = ''; foreach ($pts as $i => [$x, $y]) $d .= '<circle cx="' . $x . '" cy="' . $y . '" r="5"/>' . ($i === 0 || $i === $n - 1 ? '<text x="' . $x . '" y="' . (($pts[$i ? $i - 1 : 1][1] < $y || $y <= 28) && $y < 96 ? $y + 22 : $y - 12) . '" text-anchor="' . ($i ? 'end' : 'start') . '">' . round(array_values($v)[$i], 1) . '</text>' : '');
    return '<svg class="chart" viewBox="0 0 600 120" role="img" aria-label="' . e($label . ', oldest first: ' . implode(', ', array_map(fn($y) => round($y, 1), $v))) . '"><path class="base" d="M0 110H600"/><polyline points="' . implode(' ', array_map(fn($p) => "$p[0],$p[1]", $pts)) . '"/>' . $d . '</svg>';
}
