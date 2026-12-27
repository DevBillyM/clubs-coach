<?php
// Draws the arrow, player ring and caption bar on a real frame. Works at 2x then shrinks, for smooth edges.
function draw_frame(string $src, string $dest, string $caption, bool $right, ?array $from, ?array $to): void {
    $im = imagecreatefromjpeg($src);
    $w = imagesx($im); $h = imagesy($im); $bar = (int)round($w * 0.05);
    $c = imagecreatetruecolor($w * 2, ($h + $bar) * 2);
    $main = $right ? imagecolorallocate($c, 24, 160, 88) : imagecolorallocate($c, 217, 45, 63);
    $line = $right ? imagecolorallocate($c, 61, 235, 139) : imagecolorallocate($c, 255, 72, 88);
    $dark = imagecolorallocate($c, 10, 24, 18); $white = imagecolorallocate($c, 255, 255, 255);
    imagefilledrectangle($c, 0, 0, $w * 2, $bar * 2, $main);
    imagecopyresampled($c, $im, 0, $bar * 2, 0, 0, $w * 2, $h * 2, $w, $h);
    $font = ROOT . '/assets/fonts/inter-700.ttf'; $size = $bar * 0.68;
    while ($size > 12 && ($box = imagettfbbox($size, 0, $font, $caption)) && $box[2] > $w * 2 - $bar) $size *= 0.94;
    imagettftext($c, $size, 0, (int)($bar / 2), (int)($bar + $size / 2), $white, $font, $caption);
    $at = fn($p) => [$p[0] / 1000 * $w * 2, ($p[1] / 1000 * $h + $bar) * 2];
    $u = $w / 1280 * 2; // line unit
    if ($from) {
        [$x, $y] = $at($from);
        foreach ([[$dark, 7], [$line, 4]] as [$col, $t]) for ($r = -$t; $r <= $t; $r++) imageellipse($c, (int)$x, (int)$y, (int)((70 + $r) * $u), (int)((30 + $r) * $u), $col);
    }
    if ($from && $to) {
        [$x1, $y1] = $at($from); [$x2, $y2] = $at($to);
        $len = hypot($x2 - $x1, $y2 - $y1);
        if ($len > 60 * $u) {
            $cx = ($x1 + $x2) / 2 + ($y2 - $y1) * 0.12; $cy = ($y1 + $y2) / 2 - abs($x2 - $x1) * 0.12;
            $head = 30 * $u; $stop = 1 - $head * 0.8 / $len; $a = atan2($y2 - $cy, $x2 - $cx);
            foreach ([[$dark, 15], [$line, 9]] as [$col, $t]) {
                for ($s = 0.0, $n = (int)$len; $s <= $n * $stop; $s++) {
                    $k = $s / $n;
                    if ($k * $len < 38 * $u) continue;
                    if (!$right && fmod($k * $len, 44 * $u) > 28 * $u) continue; // dashed means what went wrong
                    imagefilledellipse($c, (int)((1-$k)**2*$x1 + 2*(1-$k)*$k*$cx + $k*$k*$x2), (int)((1-$k)**2*$y1 + 2*(1-$k)*$k*$cy + $k*$k*$y2), (int)($t * $u), (int)($t * $u), $col);
                }
                $g = $col === $dark ? 5 * $u : 0; $pts = [];
                foreach ([[$head * 0.15 + $g, 0], [-$head - $g * .6, $head * 0.62 + $g], [-$head - $g * .6, -$head * 0.62 - $g]] as [$px, $py]) {
                    $pts[] = (int)($x2 + $px * cos($a) - $py * sin($a)); $pts[] = (int)($y2 + $px * sin($a) + $py * cos($a));
                }
                imagefilledpolygon($c, $pts, $col);
            }
        }
    }
    $out = imagecreatetruecolor($w, $h + $bar);
    imagecopyresampled($out, $c, 0, 0, 0, 0, $w, $h + $bar, $w * 2, ($h + $bar) * 2);
    imagejpeg($out, $dest, 86);
}
function point($p): ?array {
    if (!is_array($p) || count($p) !== 2 || !is_numeric($p[0] ?? null) || !is_numeric($p[1] ?? null)) return null;
    return [max(0, min(1000, (float)$p[0])), max(0, min(1000, (float)$p[1]))];
}
