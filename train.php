<?php
// Decision trainer: real moments from your own matches, brought back just before you'd forget them.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/view.php';
const GAPS = [1, 3, 7, 16, 35]; // days until a moment comes back, by how many times in a row you've got it right
$me = need_login(); $sid = (int)$me['squad_id']; $uid = (int)$me['id'];
$find = "FROM moments m JOIN reviews r ON r.id=m.review_id JOIN players p ON p.id=m.player_id LEFT JOIN answers a ON a.moment_id=m.id AND a.user_id=? WHERE r.squad_id=? AND r.status='done' AND m.kind='fix' AND m.disputed=0 AND m.data_json LIKE '%\"options\":[\"%'";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $m = q("SELECT m.id, m.data_json, a.box, a.first_right, a.due $find AND m.id=?", [$uid, $sid, (int)($_POST['moment'] ?? 0)])->fetch() ?: json_out(['error' => 'Moment not found.'], 404);
    $d = json_decode($m['data_json'], true); $right = (int)($_POST['pick'] ?? -1) === (int)$d['best']; $ms = max(0, min(60000, (int)($_POST['ms'] ?? 0)));
    $box = $right ? min(count(GAPS) - 1, $m['box'] === null ? 0 : $m['box'] + 1) : 0; $days = $right ? GAPS[$box] : 0;
    q('INSERT INTO answers (user_id,moment_id,box,due,first_right,ms,answered_at,first_at) VALUES (?,?,?,CURDATE() + INTERVAL ? DAY,?,?,NOW(),NOW())
        ON DUPLICATE KEY UPDATE box=VALUES(box), due=VALUES(due), ms=VALUES(ms), tries=tries+1, answered_at=NOW()', [$uid, $m['id'], $box, $days, (int)$right, $ms]);
    json_out(['right' => $right, 'best' => (int)$d['best'], 'why' => $d['why'], 'next' => $d['next_time'], 'button' => buttons($d['button']), 'days' => $days]);
}
// Due first, then new ones, with your own moments ahead of everyone else's
$set = q("SELECT m.id, m.data_json, m.at_seconds, r.token, r.title, p.name, p.position, (p.squad_player_id <=> ?) AS mine, a.due $find AND (a.due IS NULL OR a.due <= CURDATE()) ORDER BY a.due IS NULL, mine DESC, a.due, m.id DESC LIMIT 8", [$me['player_id'] ?? 0, $uid, $sid])->fetchAll();
$all = (int)q("SELECT COUNT(*) $find", [$uid, $sid])->fetchColumn(); $next = q('SELECT MIN(due) FROM answers WHERE user_id=? AND due > CURDATE()', [$uid])->fetchColumn();
$firsts = q('SELECT first_right FROM answers WHERE user_id=? ORDER BY first_at DESC, moment_id DESC LIMIT 40', [$uid])->fetchAll(PDO::FETCH_COLUMN); $n = count($firsts);
page_top('Train'); ?>
<main class="container page"><h1>What would you do?</h1><p class="lead">Real moments from your squad's matches. The clip stops at the decision and you pick. Ones you miss come back sooner.</p>
<?php if ($n >= 5): ?><p class="note"><b><?= round(array_sum($firsts) / $n * 100) ?>% right first time</b> over your last <?= $n ?> new moments.<?php if ($n >= 20): $half = intdiv($n, 2); $now = array_sum(array_slice($firsts, 0, $half)) / $half; $was = array_sum(array_slice($firsts, $half)) / ($n - $half); ?> Latest half <?= round($now * 100) ?>%, before that <?= round($was * 100) ?>%.<?php endif ?></p><?php endif ?>
<?php if (!$set): ?><p><?= $all ? 'You\'re up to date. ' . ($next ? 'More on ' . date('j F', strtotime($next)) . ', or as soon as a new match is reviewed.' : 'New moments arrive with your next match.') : 'Nothing to train on yet. Moments come from your reviewed matches.' ?></p><a class="btn btn-main" href="index.php">Review a match</a>
<?php else: ?><div id="trainer" data-total="<?= count($set) ?>"><p class="count" id="count" aria-live="polite"></p><?php foreach ($set as $i => $m): $d = json_decode($m['data_json'], true); ?>
<section class="drill" data-id="<?= $m['id'] ?>" data-pause="<?= $d['pause'] ?>" <?= $i ? 'hidden' : '' ?>><h2><?= $m['mine'] ? 'You' : e($m['name']) ?>, at <?= e($m['position']) ?></h2>
<div class="quiz"><div class="screen"><video src="storage/reviews/<?= $m['token'] ?>/<?= e($d['base']) ?>.mp4" playsinline muted preload="<?= $i < 2 ? 'auto' : 'none' ?>" tabindex="-1"></video><button type="button" class="play">Play the clip</button></div><div class="options" hidden><?php foreach ($d['options'] as $k => $o): ?><button type="button" data-n="<?= $k ?>"><?= e($o) ?></button><?php endforeach ?></div></div>
<div class="after" hidden><p class="verdict" role="status"></p><p class="why"></p><p class="next"></p><div class="pressit"></div><p class="hint"><a href="report.php?id=<?= $m['token'] ?>#m<?= $m['id'] ?>">See it in <?= e($m['title']) ?></a></p><button type="button" class="btn btn-main on"><?= $i === count($set) - 1 ? 'Finish' : 'Next one' ?></button></div></section><?php endforeach ?>
<section id="finished" hidden><h2 id="score"></h2><p id="scoreText"></p><a class="btn btn-main" href="train.php">Keep going</a> <a class="btn btn-quiet" href="squad.php">Back to squad</a></section></div><?php endif ?></main><?php page_end('train.js');
