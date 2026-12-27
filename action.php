<?php
// Small jobs from the report page: status, carry on, disagree, email.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/export.php';
$r = find_review($_REQUEST['id'] ?? ''); if (!$r) json_out(['error' => 'Review not found.'], 404);
$do = $_REQUEST['do'] ?? '';
if ($do === 'status') json_out(['status' => $r['status'], 'step' => $r['step'], 'progress' => (int)$r['progress'], 'error' => $r['error'],
    'stalled' => in_array($r['status'], ['running', 'queued'], true) && strtotime($r['updated_at']) < strtotime(q('SELECT NOW()')->fetchColumn()) - 420]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Bad request.'], 400);
if ($do === 'carry_on') {
    if (q("UPDATE reviews SET status='queued', error='', updated_at=NOW() WHERE id=? AND (status='failed' OR (status<>'done' AND updated_at < NOW() - INTERVAL 7 MINUTE))", [$r['id']])->rowCount()) start_worker((int)$r['id']);
    json_out(['ok' => true]);
}
if ($do === 'add_to_squad') {
    $me = me() ?: json_out(['error' => 'Log in first.'], 403);
    if (!q('UPDATE reviews SET squad_id=? WHERE id=? AND squad_id IS NULL', [$me['squad_id'], $r['id']])->rowCount()) json_out(['error' => 'This match already belongs to a squad.'], 409);
    foreach (q('SELECT * FROM players WHERE review_id=?', [$r['id']])->fetchAll() as $p)
        q('UPDATE players SET squad_player_id=? WHERE id=?', [roster_id((int)$me['squad_id'], $p['name'], $p['position'], $p['kit_no'], $p['arrow']), $p['id']]);
    json_out(['ok' => true]);
}
if ($do === 'disagree') {
    q('UPDATE moments SET disputed = 1 - disputed WHERE id=? AND review_id=?', [(int)($_POST['moment'] ?? 0), $r['id']]);
    json_out(['disputed' => (bool)q('SELECT disputed FROM moments WHERE id=? AND review_id=?', [(int)($_POST['moment'] ?? 0), $r['id']])->fetchColumn()]);
}
if ($do === 'email') {
    $to = emails((string)($_POST['email'] ?? ''));
    if (!$to) json_out(['error' => 'Check the email addresses. Up to 11, split by commas.'], 422);
    if ($r['status'] !== 'done') json_out(['error' => "The review isn't finished yet."], 422);
    if ($r['emails_sent'] >= 15) json_out(['error' => 'This report has been emailed 15 times. Share the PDF instead.'], 429);
    try { send_report($r, $to); } catch (Throwable $e) { json_out(['error' => $e instanceof RuntimeException ? $e->getMessage() : "The email didn't send. Check the mail settings in config.php."], 500); }
    q('UPDATE reviews SET emails_sent = emails_sent + 1 WHERE id=?', [$r['id']]);
    json_out(['ok' => true]);
}
json_out(['error' => 'Bad request.'], 400);
