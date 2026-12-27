<?php
// Runs in the background: php worker.php REVIEW_ID. Each AI answer is cached, so a stopped review picks up where it left off.
if (PHP_SAPI !== 'cli') exit;
set_time_limit(0); ini_set('memory_limit', '1024M');
require __DIR__ . '/inc/app.php'; require __DIR__ . '/inc/ai.php'; require __DIR__ . '/inc/stats.php';
require __DIR__ . '/inc/draw.php'; require __DIR__ . '/inc/export.php'; require __DIR__ . '/inc/fetch.php'; require __DIR__ . '/inc/insights.php';

$id = (int)($argv[1] ?? 0);
// If the Mac slept, the first worker can wake up after Carry on was pressed. Only one may work on a review.
$tok = q('SELECT token FROM reviews WHERE id=?', [$id])->fetchColumn(); if (!$tok) exit;
@mkdir(STORE . "/$tok", 0777, true); $lock = fopen(STORE . "/$tok/lock.log", 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) { q("UPDATE reviews SET status='running' WHERE id=? AND status='queued'", [$id]); exit; }
if (!q("UPDATE reviews SET status='running', error='', updated_at=NOW() WHERE id=? AND status='queued'", [$id])->rowCount()) exit;
$r = q('SELECT * FROM reviews WHERE id=?', [$id])->fetch();

function progress(string $step, int $pc): void { global $id; q('UPDATE reviews SET step=?, progress=?, updated_at=NOW() WHERE id=?', [$step, $pc, $id]); }
function wait_for(int $s): void { global $id; for ($i = 0; $i < $s; $i += 10) { q('UPDATE reviews SET updated_at=NOW() WHERE id=?', [$id]); sleep(min(10, $s - $i)); } }
function cached(string $key, callable $make): array {
    global $dir; $f = "$dir/work/$key.json";
    if (is_file($f)) return json_decode(file_get_contents($f), true);
    $d = $make(); file_put_contents($f, json_encode($d)); return $d;
}
function image_part(string $f): array { return ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode(file_get_contents($f))]]; }

try {
    if (!ai_ready()) throw new RuntimeException('There is no Gemini key yet. Add it in config.php, then press Carry on.');
    $dir = review_dir($r); @mkdir("$dir/work", 0777, true);
    if ($r['video'] === '' && $r['source'] !== '') {
        progress('Getting the video from the link', 2);
        $r['video'] = $r['token'] . '.video';
        $r['duration'] = fetch_video($r['source'], UPLOADS . '/' . $r['video']);
        q('UPDATE reviews SET video=?, duration=? WHERE id=?', [$r['video'], $r['duration'], $id]);
    }
    $video = UPLOADS . '/' . $r['video']; $v = escapeshellarg($video);
    if (!is_file($video)) throw new RuntimeException('The video is no longer here. Upload it again.');
    $players = q('SELECT * FROM players WHERE review_id=? ORDER BY id', [$id])->fetchAll();
    $names = array_column($players, 'name');
    $dur = (float)$r['duration'];

    // 1. Watch the whole thing in chunks
    $events = []; $spots = [];
    $score = null; $chunks = max(1, (int)ceil(($dur - 3) / SCAN_SECONDS));
    if (is_file("$dir/work/live.json")) { // already watched live, so no need to watch it twice
        ['events' => $events, 'spots' => $spots, 'score' => $score] = json_decode(file_get_contents("$dir/work/live.json"), true);
        $chunks = 0;
    }
    for ($i = 0; $i < $chunks; $i++) {
        $from = $i * SCAN_SECONDS; $len = $i === $chunks - 1 ? $dur - $from : SCAN_SECONDS;
        progress('Watching ' . clock($from) . ' to ' . clock($from + $len), 5 + (int)(55 * $i / $chunks));
        $res = cached("scan_$i", function () use ($v, $from, $len, $dir, $r, $players) {
            $f = "$dir/work/chunk.mp4";
            ffmpeg("-ss $from -t $len -i $v -an -vf \"fps=" . SCAN_FPS . ",scale=1280:-2\" -c:v libx264 -preset veryfast -crf 27 -maxrate 1300k -bufsize 2600k -pix_fmt yuv420p " . escapeshellarg($f));
            return ask_ai([['inlineData' => ['mimeType' => 'video/mp4', 'data' => base64_encode(file_get_contents($f))], 'videoMetadata' => ['fps' => SCAN_FPS]],
                ['text' => scan_prompt($r, $players, $len)]], 'wait_for');
        });
        read_scan($res, $names, $from, $len, $events, $spots, $score);
    }

    // 2. Second look at the key moments, frame by frame
    q('DELETE FROM moments WHERE review_id=?', [$id]);
    $votes = $r['squad_id'] ? q('SELECT COUNT(*) AS n, SUM(m.disputed) AS no FROM moments m JOIN reviews r ON r.id=m.review_id WHERE r.squad_id=? AND r.id<>?', [$r['squad_id'], $id])->fetch() : ['n' => 0, 'no' => 0];
    $sure = 0.55 + ($votes['n'] >= 20 ? min(0.25, $votes['no'] / $votes['n']) : 0); // the more you disagree, the surer it has to be
    $checked = []; $offsets = [-1.5, -0.7, 0, 0.7, 1.6];
    foreach ($players as $pi => $p) {
        progress("Checking {$p['name']}'s key moments", 60 + (int)(25 * $pi / count($players)));
        $list = array_merge(shortlist($events, $p['name'], 'bad', 5), shortlist($events, $p['name'], 'good', 3));
        $checked[$p['name']] = [];
        if (!$list) continue;
        $frame = fn($n, $k) => "$dir/work/p{$p['id']}_{$n}_$k.jpg";
        $at = fn($m, $k) => max(0, min($dur - 0.15, $m['t'] + $offsets[$k]));
        foreach ($list as $n => $m) foreach ($offsets as $k => $_) if (!is_file($frame($n, $k)))
            ffmpeg('-ss ' . sprintf('%.2F', $at($m, $k)) . " -i $v -frames:v 1 -vf scale=1280:-2 -q:v 3 " . escapeshellarg($frame($n, $k)));
        $res = cached("check_{$p['id']}", function () use ($list, $offsets, $frame, $r, $players, $p) {
            $parts = [];
            foreach ($list as $n => $m) foreach ($offsets as $k => $o) {
                $parts[] = ['text' => 'Moment ' . ($n + 1) . ', frame ' . chr(65 + $k)];
                $parts[] = image_part($frame($n, $k));
            }
            $parts[] = ['text' => check_prompt($r, $players, $p, $list)];
            return ask_ai($parts, 'wait_for', 0.1);
        });
        $kinds = ['fix' => 0, 'good' => 0]; $seen = [];
        foreach ($res['moments'] ?? [] as $c) {
            $n = (int)($c['moment'] ?? 0) - 1;
            if (!isset($list[$n]) || isset($seen[$n]) || ($c['confirmed'] ?? false) !== true || (float)($c['confidence'] ?? 0) < $sure) continue;
            $m = $list[$n]; $seen[$n] = true;
            if ($kinds[$m['kind']] >= 3) continue;
            $kinds[$m['kind']]++;
            $k = ord(strtoupper((string)($c['frame'] ?? 'C'))[0] ?? 'C') - 65; if (!isset($offsets[$k])) $k = 2;
            $t = $at($m, $k); $base = "p{$p['id']}_m$n"; $src = $frame($n, $k);
            $txt = fn($key, $max = 260) => mb_substr(is_string($c[$key] ?? null) ? $c[$key] : '', 0, $max);
            $button = isset(BUTTONS[$c['button'] ?? '']) ? $c['button'] : null;
            $me = point($c['player_at'] ?? null); $did = point($c['did_to'] ?? null); $better = point($c['better_to'] ?? null);
            if ($m['kind'] === 'fix') {
                draw_frame($src, "$dir/{$base}_wrong.jpg", 'What happened', false, $me, $did);
                draw_frame($src, "$dir/{$base}_right.jpg", 'Next time' . ($button ? ': ' . BUTTONS[$button][0] : ''), true, $me, $better);
            } else draw_frame($src, "$dir/{$base}_right.jpg", 'Do this again', true, $me, $did ?? $better);
            $start = max(0, $t - 4);
            ffmpeg('-ss ' . sprintf('%.2F', $start) . " -t 8 -i $v -an -vf scale=1280:-2 -r 30 -c:v libx264 -preset veryfast -crf 27 -pix_fmt yuv420p -movflags +faststart " . escapeshellarg("$dir/$base.mp4"));
            $opts = array_values(array_filter((array)($c['options'] ?? []), 'is_string')); $best = $c['best_option'] ?? null;
            $data = ['title' => $txt('title', 80), 'what' => $txt('what'), 'why' => $txt('why'), 'next_time' => $txt('next_time'), 'button' => $button,
                'confidence' => (float)$c['confidence'], 'cost' => in_array($c['cost'] ?? '', ['chance', 'goal'], true) ? $c['cost'] : 'none', 'base' => $base,
                'pause' => round($t - $start, 2), 'options' => count($opts) === 3 && is_int($best) && isset($opts[$best]) ? $opts : [], 'best' => $best];
            q('INSERT INTO moments (review_id, player_id, kind, at_seconds, data_json) VALUES (?,?,?,?,?)', [$id, $p['id'], $m['kind'], $t, json_encode($data)]);
            $checked[$p['name']][] = ['kind' => $m['kind'], 'time' => clock($t)] + array_intersect_key($data, array_flip(['title', 'what', 'why', 'next_time', 'cost']));
        }
    }

    // 3. Count the stats, compare with last time, write it up
    progress('Writing the reports', 88);
    $facts = ['length' => clock($dur), 'team' => team_stats($events), 'players' => []];
    $before = [];
    if ($r['parent_id'] && ($old = q('SELECT * FROM reviews WHERE id=?', [$r['parent_id']])->fetch()))
        foreach (load_report($old)['players'] as $op) $before[mb_strtolower($op['name'])] = $op;
    $extra = [];
    foreach ($players as $p) {
        $s = player_stats($events, $p['name']); $old = $before[mb_strtolower($p['name'])] ?? null; $last = null;
        if ($p['squad_player_id']) { // squad players are compared with their own last match, whoever uploaded it
            $row = q("SELECT p.*, r.id AS rid FROM players p JOIN reviews r ON r.id=p.review_id WHERE p.squad_player_id=? AND r.status='done' AND r.id<? ORDER BY r.id DESC LIMIT 1", [$p['squad_player_id'], $id])->fetch();
            if ($row) foreach (load_report(['id' => $row['rid'], 'team_json' => null])['players'] as $op) if ($op['id'] == $row['id']) $old = $op;
        }
        if ($old && !empty($old['report']['target'])) {
            $tg = $old['report']['target']; $k = $tg['metric']; $now = $s[$k]; $up = METRICS[$k][1];
            $last = ['metric' => $k, 'label' => METRICS[$k][0], 'goal' => $tg['goal'], 'before' => $old['report']['stats'][$k] ?? null, 'now' => $now,
                'hit' => $now === null ? null : ($up ? $now >= $tg['goal'] : $now <= $tg['goal'])];
        }
        $extra[$p['name']] = ['stats' => $s, 'spots' => $spots[$p['name']] ?? [], 'last_target' => $last, 'last_rating' => $old['report']['rating'] ?? null];
        $facts['players'][] = ['name' => $p['name'], 'position' => $p['position'], 'stats' => $s, 'moments' => $checked[$p['name']], 'last_target' => $last,
            'disputed_before' => $old ? array_values(array_map(fn($m) => $m['data']['what'], array_filter($old['moments'], fn($m) => $m['disputed']))) : []];
    }
    $w = cached('write', fn() => ask_ai([['text' => write_prompt($r, $facts)]], 'wait_for', 0.4));
    $str = fn($x, $max = 500) => is_string($x) ? mb_substr($x, 0, $max) : '';
    $list = fn($x) => array_slice(array_values(array_filter((array)$x, 'is_string')), 0, 3);
    $rise = null;
    foreach ($players as $p) {
        $a = []; foreach ($w['players'] ?? [] as $x) if (mb_strtolower($x['name'] ?? '') === mb_strtolower($p['name'])) $a = $x;
        $x = $extra[$p['name']]; $seen = $x['stats']['actions'] > 0;
        $rating = $seen && is_numeric($a['rating'] ?? null) ? max(1, min(10, round((float)$a['rating'], 1))) : null;
        $tg = $a['target'] ?? []; $ok = $seen && isset(METRICS[$tg['metric'] ?? '']) && is_numeric($tg['goal'] ?? null);
        if ($ok) { // a target always has to beat today's number
            [, $up, $unit] = METRICS[$tg['metric']]; $now = $x['stats'][$tg['metric']];
            if ($now !== null && $up && $tg['goal'] <= $now) $tg['goal'] = $now + 5;
            if ($now !== null && !$up && $tg['goal'] >= $now) $tg['goal'] = $now - 1;
            $tg['goal'] = max(0, $unit === '%' ? min(100, $tg['goal']) : $tg['goal']);
        }
        $rep = $x + ['rating' => $rating, 'summary' => $seen ? $str($a['summary'] ?? '') : "Not seen enough to review. Check the name and arrow colour match the video, or use a wider camera.",
            'strengths' => $seen ? $list($a['strengths'] ?? []) : [], 'target' => $ok ? ['metric' => $tg['metric'], 'goal' => round((float)$tg['goal']), 'text' => $str($tg['text'] ?? '')] : null,
            'drill' => $seen && !empty($a['drill']['how']) ? ['name' => $str($a['drill']['name'] ?? 'Practice'), 'how' => $str($a['drill']['how'])] : null];
        q('UPDATE players SET report_json=? WHERE id=?', [json_encode($rep), $p['id']]);
        if ($rating !== null && $x['last_rating'] !== null && $rating > $x['last_rating'] && (!$rise || $rating - $x['last_rating'] > $rise['by'])) $rise = ['name' => $p['name'], 'by' => round($rating - $x['last_rating'], 1)];
    }
    $t = $w['team'] ?? [];
    $team = ['stats' => $facts['team'], 'summary' => $str($t['summary'] ?? ''), 'good' => $list($t['good'] ?? []), 'fix' => $list($t['fix'] ?? []), 'focus' => $str($t['focus'] ?? ''), 'most_improved' => $rise];
    if ($score && $r['goals_for'] === null) q('UPDATE reviews SET goals_for=?, goals_against=? WHERE id=?', [$score['us'], $score['them'], $id]);
    q("UPDATE reviews SET team_json=?, status='done', progress=100, step='', video='', updated_at=NOW() WHERE id=?", [json_encode($team), $id]);

    save_events($id, $players, $events);
    if ($r['squad_id']) refresh_insights((int)$r['squad_id']);

    // 4. Tidy up: only the report, screenshots and short clips stay
    delete_dir("$dir/work"); @unlink($video);
    if ($r['email'] !== '' && SMTP_HOST !== '') {
        try { send_report(find_review($r['token']), emails($r['email'])); q('UPDATE reviews SET emails_sent=emails_sent+1 WHERE id=?', [$id]); } catch (Throwable $e) { echo date('c') . " email $id: {$e->getMessage()}\n"; }
    }
} catch (Throwable $e) {
    echo date('c') . " review $id: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
    $msg = $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Something broke during the review. Details are in storage/worker.log.';
    q("UPDATE reviews SET status='failed', error=?, updated_at=NOW() WHERE id=?", [mb_substr($msg, 0, 500), $id]);
}
