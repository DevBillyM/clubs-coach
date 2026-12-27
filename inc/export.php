<?php
// The take-away version of the report: one HTML file with pictures inside, the PDF, and the email.
require_once __DIR__ . '/app.php';
use Dompdf\Dompdf; use Dompdf\Options;

function button_text(?string $b): string {
    if (!$b || !isset(BUTTONS[$b])) return '';
    $n = ['cross' => 'Cross', 'circle' => 'Circle', 'square' => 'Square', 'triangle' => 'Triangle', 'LS' => 'left stick'];
    return BUTTONS[$b][0] . (BUTTONS[$b][1] ? ': ' . implode(' + ', array_map(fn($k) => $n[$k] ?? $k, BUTTONS[$b][1])) : '. Hands off the button.');
}
function stat_rows(array $s): array {
    $v = fn($x, $u = '') => $x === null ? 'n/a' : $x . $u;
    $rows = [['Ball kept', $v($s['retention'], '%'), 'of ' . $s['on_ball'] . ' times on the ball'],
        ['Kept under pressure', $v($s['under_pressure'], '%'), 'with 2 or more opponents close'],
        ['Times lost it', $s['losses'], $s['losses_costly'] . ' led to a chance or goal against us'],
        ['Passes forward', $v($s['forward'], '%'), 'of ' . $s['passes'] . ' passes'],
        ['Free teammates missed', $s['ignored_options'], 'better pass was on'],
        ['Calls', $s['calls'], $s['bad_calls'] . ' were never on']];
    if ($s['calls'] > 0) $rows[] = ['Ball kept after his call', $v($s['calls_kept'], '%'), 'team keeps ' . $v($s['kept_without_call'], '%') . ' of passes when he hasn\'t called'];
    if ($s['shots'] > 0) $rows[] = ['Shots', $s['shots'], $s['goals'] . ' scored'];
    if ($s['duels'] > 0) $rows[] = ['Tackles and interceptions', $s['duels_won'] . ' of ' . $s['duels'], 'won, dived in ' . $s['dived_in'] . ' times'];
    $rows[] = ['Out of position', $s['out_of_position'], 'times seen on camera'];
    return $rows;
}
function last_target_text(array $l): string {
    $u = METRICS[$l['metric']][2]; $now = $l['now'] === null ? 'not enough seen' : $l['now'] . $u;
    return $l['label'] . ': aimed for ' . $l['goal'] . $u . ', got ' . $now . ($l['before'] !== null ? ' (was ' . $l['before'] . $u . ')' : '') . '. ' . ($l['hit'] === null ? '' : ($l['hit'] ? 'Target hit.' : 'Not there yet.'));
}
function static_report(array $r, bool $pdf): string {
    $d = load_report($r); $t = $d['team']; $dir = review_dir($r);
    $img = fn($f) => is_file("$dir/$f") ? '<img src="data:image/jpeg;base64,' . base64_encode(file_get_contents("$dir/$f")) . '" alt="">' : '';
    $li = fn($a) => '<ul>' . implode('', array_map(fn($x) => '<li>' . e($x) . '</li>', $a)) . '</ul>';
    ob_start(); ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($r['title']) ?></title><style>
<?php if ($pdf): foreach ([400 => 'normal', 700 => 'bold'] as $w => $n): ?>
@font-face{font-family:Inter;font-weight:<?= $n ?>;src:url("<?= ROOT ?>/assets/fonts/inter-<?= $w ?>.ttf")}
<?php endforeach; endif ?>
@page{margin:14mm}body{font-family:Inter,Arial,sans-serif;font-size:<?= $pdf ? '11pt' : '16px' ?>;line-height:1.45;color:#10231b;margin:0 auto;<?= $pdf ? '' : 'max-width:900px;padding:24px;' ?>}
h1{font-size:2em;line-height:1.1;margin:0 0 .3em}h2{font-size:1.6em;margin:0 0 .1em}h3{font-size:1.1em;margin:0 0 .2em}p{margin:0 0 .6em}ul{margin:0 0 .8em;padding-left:1.2em}
table{width:100%;border-collapse:collapse;margin:.6em 0}td{padding:.35em .4em;border-bottom:1px solid #d5ded9;vertical-align:top}.n{font-weight:bold;text-align:right;white-space:nowrap}.s{color:#4c6156}
img{width:100%;display:block}.pair td{width:50%;border:0;padding:0 1.2% .4em 0}.pair td.w{padding-left:3%}.player{<?= $pdf ? 'page-break-before:always' : 'border-top:4px solid #14633f;margin-top:48px;padding-top:24px' ?>}
.m{page-break-inside:avoid;margin:1.2em 0}.t{background:#ffe45c;padding:.7em .9em;margin:.8em 0}.next{font-weight:bold}</style></head><body>
<h1><?= e($r['title']) ?></h1><p class="s"><?= date('j F Y', strtotime($r['created_at'])) ?>, <?= clock($r['duration']) ?> reviewed</p>
<p><?= e($t['summary'] ?? '') ?></p>
<?php if (!empty($t['good'])): ?><h3>What worked</h3><?= $li($t['good']) ?><?php endif ?>
<?php if (!empty($t['fix'])): ?><h3>What to fix</h3><?= $li($t['fix']) ?><?php endif ?>
<?php if (!empty($t['focus'])): ?><div class="t"><b>Team focus for next match.</b> <?= e($t['focus']) ?></div><?php endif ?>
<?php foreach ($d['players'] as $p): $x = $p['report']; if (!$x) continue; ?>
<div class="player"><h2><?= e($p['name']) ?></h2><p class="s"><?= e($p['position']) ?><?= $x['rating'] !== null ? ', rated ' . $x['rating'] . ' out of 10' : '' ?></p>
<p><?= e($x['summary']) ?></p><?= $x['strengths'] ? $li($x['strengths']) : '' ?>
<?php if ($x['last_target']): ?><p><b>Last match's target.</b> <?= e(last_target_text($x['last_target'])) ?></p><?php endif ?>
<?php if ($x['target']): ?><div class="t"><b>Your one target next match.</b> <?= e($x['target']['text']) ?></div><?php endif ?>
<?php if ($x['stats']['actions']): ?><table><?php foreach (stat_rows($x['stats']) as $s): ?><tr><td><?= e($s[0]) ?></td><td class="n"><?= e($s[1]) ?></td><td class="s"><?= e($s[2]) ?></td></tr><?php endforeach ?></table><?php endif ?>
<?php foreach ($p['moments'] as $m): if ($m['disputed']) continue; $a = $m['data']; ?>
<div class="m"><h3><?= clock($m['at_seconds']) ?> <?= e($a['title']) ?></h3>
<table class="pair"><tr><?php if ($m['kind'] === 'fix'): ?><td><?= $img($a['base'] . '_wrong.jpg') ?></td><?php endif ?><td><?= $img($a['base'] . '_right.jpg') ?></td><?php if ($m['kind'] === 'good'): ?><td class="w"><?php else: ?></tr><tr><td colspan="2"><?php endif ?>
<p><?= e($a['what']) ?> <?= e($a['why']) ?></p><p class="next"><?= $m['kind'] === 'fix' ? 'Next time: ' : '' ?><?= e($a['next_time']) ?></p><?php if ($a['button']): ?><p>Button: <?= e(button_text($a['button'])) ?></p><?php endif ?></td></tr></table></div>
<?php endforeach ?>
<?php if ($x['drill']): ?><p><b>Practice: <?= e($x['drill']['name']) ?>.</b> <?= e($x['drill']['how']) ?></p><?php endif ?></div>
<?php endforeach ?></body></html><?php
    return ob_get_clean();
}
function pdf_report(array $r): string {
    ini_set('memory_limit', '1024M'); set_time_limit(180); is_dir(ROOT . '/storage/fonts') || mkdir(ROOT . '/storage/fonts', 0777, true);
    require_once ROOT . '/lib/dompdf/autoload.inc.php';
    $o = new Options(); $o->setChroot(ROOT); $o->setIsRemoteEnabled(false); $o->setTempDir(sys_get_temp_dir()); $o->setFontDir(ROOT . '/storage/fonts'); $o->setFontCache(ROOT . '/storage/fonts');
    $p = new Dompdf($o); $p->setPaper('A4'); $p->loadHtml(static_report($r, true)); $p->render();
    return $p->output();
}
function file_name(array $r): string { return trim(preg_replace('/[^\w -]+/u', '', $r['title'])) ?: 'Match review'; }
function send_mail(array $to, string $subject, string $body, array $files = []): void {
    if (SMTP_HOST === '') throw new RuntimeException("Email isn't set up yet. Add your mail settings in config.php.");
    foreach (['Exception', 'PHPMailer', 'SMTP'] as $c) require_once ROOT . "/lib/phpmailer/$c.php";
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP(); $m->Host = SMTP_HOST; $m->Port = SMTP_PORT; $m->SMTPAuth = SMTP_USER !== ''; $m->Username = SMTP_USER; $m->Password = SMTP_PASS;
    if (SMTP_PORT == 465) $m->SMTPSecure = 'ssl';
    $m->CharSet = 'UTF-8'; $m->Timeout = 30; $m->setFrom(MAIL_FROM ?: SMTP_USER, MAIL_NAME); $m->Subject = $subject; $m->Body = $body;
    foreach ($files as $name => $data) $m->addStringAttachment($data, $name, 'base64', 'application/pdf');
    // One email each, so nobody sees anyone else's address
    foreach ($to as $a) { $m->clearAddresses(); $m->addAddress($a); $m->send(); }
}
function send_report(array $r, array $to): void {
    $link = $r['link'] . '/report.php?id=' . $r['token']; $public = !preg_match('~//(localhost|127\.|\[::1\])~', $link);
    send_mail($to, 'Your match review: ' . $r['title'], "Your review of {$r['title']} is ready.\n\n" . ($public ? "See it online, with the clips:\n$link\n\nThe PDF is attached too." : 'The PDF is attached.')
        . "\n\nPick one thing to work on next match. That's plenty.", [file_name($r) . '.pdf' => pdf_report($r)]);
}
