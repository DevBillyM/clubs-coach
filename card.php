<?php
// A picture for the group chat: one player, one match.
require __DIR__ . '/inc/auth.php';
$r = find_review($_GET['id'] ?? ''); $p = $r && $r['status'] === 'done' ? q('SELECT * FROM players WHERE id=? AND review_id=?', [(int)($_GET['p'] ?? 0), $r['id']])->fetch() : null; $x = $p ? json_decode($p['report_json'] ?? '', true) : null;
if (!$x || !$x['stats']['actions']) { http_response_code(404); exit('Card not found.'); }
$W = 1080; $H = 1350; $im = imagecreatetruecolor($W, $H); $c = fn($h) => imagecolorallocate($im, ...sscanf($h, '%2x%2x%2x'));
$grass = $c('14633f'); $mow = $c('186e47'); $white = $c('ffffff'); $soft = $c('cfe5d8'); $chalk = $c('ffe45c'); $ink = $c('10231b'); $bold = ROOT . '/assets/fonts/inter-700.ttf'; $reg = ROOT . '/assets/fonts/inter-400.ttf';
for ($i = 0; $i < 10; $i++) imagefilledrectangle($im, 0, $i * 135, $W, ($i + 1) * 135, $i % 2 ? $grass : $mow);
imagesetthickness($im, 4); $line = $c('2b7d57'); imageline($im, 0, 608, $W, 608, $line); for ($t = 0; $t < 5; $t++) imageellipse($im, 540, 608, 420 + $t, 420 + $t, $line);
$put = function ($s, $size, $x, $y, $col, $font, $max = 940) use ($im) { while ($size > 18 && imagettfbbox($size, 0, $font, $s)[2] > $max) $size *= 0.95; imagettftext($im, $size, 0, $x, $y, $col, $font, $s); };
$put($p['name'], 76, 70, 170, $white, $bold); $put($p['position'] . ', ' . $r['title'] . ($r['goals_for'] !== null ? ", {$r['goals_for']}-{$r['goals_against']}" : ''), 32, 72, 232, $soft, $reg);
if ($x['rating'] !== null) { $put((string)$x['rating'], 190, 58, 500, $chalk, $bold); $put('out of 10', 32, 72, 565, $soft, $reg); }
$s = $x['stats']; $rows = [['Ball kept', $s['retention'] === null ? 'n/a' : $s['retention'] . '%'], ['Under pressure', $s['under_pressure'] === null ? 'n/a' : $s['under_pressure'] . '%'], ['Goals', $s['goals']], ['Tackles won', $s['duels_won'] . ' of ' . $s['duels']], ['Calls never on', $s['bad_calls'] . ' of ' . $s['calls']]];
foreach ($rows as $i => [$l, $v]) { $y = 680 + $i * 72; $put($l, 34, 72, $y, $white, $reg); $v = (string)$v; $w = imagettfbbox(38, 0, $bold, $v)[2]; imagettftext($im, 38, 0, $W - 72 - $w, $y, $white, $bold, $v); }
if ($x['target']) {
    imagefilledrectangle($im, 0, 1070, $W, $H, $chalk); $put('Next match', 30, 72, 1130, $ink, $reg); $lines = ['']; $size = 38;
    foreach (explode(' ', $x['target']['text']) as $w) { $try = trim(end($lines) . ' ' . $w); if (imagettfbbox($size, 0, $bold, $try)[2] > 930) $lines[] = $w; else $lines[count($lines) - 1] = $try; }
    if (count($lines) > 3) { $lines = array_slice($lines, 0, 3); $lines[2] = rtrim($lines[2], ' .,') . '...'; } foreach ($lines as $i => $l) imagettftext($im, $size, 0, 72, 1192 + $i * 54, $ink, $bold, $l);
}
header('Content-Type: image/png'); header('Content-Disposition: ' . (isset($_GET['save']) ? 'attachment' : 'inline') . '; filename="' . (trim(preg_replace('/[^\w -]+/u', '', $p['name'])) ?: 'player') . ' card.png"'); imagepng($im);
