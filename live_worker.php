<?php
// Runs in the background: php live_worker.php LIVE_ID. Records the stream in short pieces, sends each to Gemini,
// spots where matches start and end, and hands each finished match to worker.php for its full review.
if (PHP_SAPI !== 'cli') exit;
set_time_limit(0); ini_set('memory_limit', '1024M');
foreach (['app', 'ai', 'stats', 'match_finder'] as $f) require __DIR__ . "/inc/$f.php";
$id = (int)($argv[1] ?? 0);
if (!q("UPDATE lives SET status='running', updated_at=NOW() WHERE id=? AND status='queued'", [$id])->rowCount()) exit;
$live = q('SELECT * FROM lives WHERE id=?', [$id])->fetch(); $rows = json_decode($live['players_json'], true);
$players = array_map(fn($p) => ['name' => $p[0], 'position' => $p[1], 'kit_no' => $p[2], 'arrow' => $p[3]], $rows); $names = array_column($players, 'name');
$dir = ROOT . "/storage/live_$id"; @mkdir($dir, 0777, true); $rec = null; $run = 0; $fails = 0; $queue = []; $seen = []; $games = 0; $began = time(); $retry = 0; $problem = '';
$finder = new MatchFinder();

function beat(?string $step = null): void { global $id; $step === null ? q('UPDATE lives SET updated_at=NOW() WHERE id=?', [$id]) : q('UPDATE lives SET step=?, updated_at=NOW() WHERE id=?', [$step, $id]); }
function say(string $kind, string $body, string $player = ''): void { global $id; q('INSERT INTO live_feed (live_id,kind,player,body,created_at) VALUES (?,?,?,?,NOW())', [$id, $kind, $player, mb_substr($body, 0, 400)]); }
function wanted(): bool { global $id, $began; return q('SELECT status FROM lives WHERE id=?', [$id])->fetchColumn() === 'running' && time() - $began < LIVE_HOURS * 3600; }
function pause(int $s): void { for ($i = 0; $i < $s; $i += 10) { beat(); sleep(min(10, $s - $i)); } }
function record(): bool { // starts ffmpeg on the stream, sound removed
    global $live, $dir, $run, $rec;
    try { $url = trim(run(escapeshellarg(tool('yt-dlp')) . ' --ignore-config --no-playlist --no-warnings --socket-timeout 30 -g -f ' . escapeshellarg('b[height<=1080]/bv*[height<=1080]') . ' -- ' . escapeshellarg($live['source']))); }
    catch (RuntimeException) { return false; }
    $url = strtok($url, "\n"); if (!preg_match('~^https?://~', (string)$url)) return false;
    $run++; $env = getenv(); unset($env['DYLD_LIBRARY_PATH'], $env['LD_LIBRARY_PATH']);
    $rec = proc_open([tool('ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y', '-i', $url, '-map', '0:v:0', '-an', '-c', 'copy', '-f', 'segment', '-segment_time', (string)LIVE_SECONDS, '-reset_timestamps', '1', '-segment_format', 'mpegts',
        '-segment_list', "$dir/r$run.csv", '-segment_list_type', 'csv', "$dir/r{$run}_%05d.ts"], [['file', '/dev/null', 'r'], ['file', "$dir/ffmpeg.log", 'a'], ['file', "$dir/ffmpeg.log", 'a']], $pipes, null, $env);
    return is_resource($rec);
}
function recording(): bool { global $rec; return is_resource($rec) && proc_get_status($rec)['running']; }
function finish(array $game): void { // one whole match: join the pieces and hand it over
    global $live, $dir, $games, $rows;
    $games++; $token = bin2hex(random_bytes(16)); $list = "$dir/join.txt"; $out = UPLOADS . "/$token.video";
    file_put_contents($list, implode('', array_map(fn($p) => "file '" . $p['file'] . "'\n", $game['pieces'])));
    ffmpeg('-f concat -safe 0 -i ' . escapeshellarg($list) . ' -c copy -f mp4 -movflags +faststart ' . escapeshellarg($out));
    @mkdir(STORE . "/$token/work", 0777, true);
    if ($game['complete']) file_put_contents(STORE . "/$token/work/live.json", json_encode(['events' => $game['events'], 'spots' => $game['spots'], 'score' => $game['score']]));
    $r = make_review(['token' => $token, 'squad_id' => $live['squad_id'], 'live_id' => $live['id'], 'title' => "Game $games, " . date('j F'), 'kit' => $live['kit'], 'email' => $live['emails'], 'video' => "$token.video",
        'link' => $live['link'], 'duration' => video_seconds($out), 'formation' => $live['formation']], $rows);
    start_worker($r['id']);
    $s = $game['score']; say('match', "Full time in game $games" . ($s ? ", {$s['us']}-{$s['them']}" : '') . '. The full review is on its way.');
}
function tidy_up(): void { global $dir, $finder, $queue; $keep = array_merge(array_column($finder->pieces(), 'file'), $queue); foreach (glob("$dir/r*.ts") ?: [] as $f) if (!in_array($f, $keep, true) && filemtime($f) < time() - 300) @unlink($f); }

try {
    while (true) {
        $go = wanted();
        if (!$go && recording()) { proc_terminate($rec, 2); for ($i = 0; $i < 20 && recording(); $i++) usleep(250000); }
        if ($fails >= 4) $go = false;
        elseif ($go && !recording() && time() >= $retry) {
            if ($run && $fails === 0) beat('The stream dropped, reconnecting');
            if (record()) { $started = time(); beat('Connected. Waiting for kick-off'); sleep(3); }
            if (!recording() || time() - ($started ?? 0) < 3) $fails++;
            if ($fails >= 4) { if (!$run) $problem = "Couldn't open that stream. Check it's live, and Unlisted or Public."; $go = false; }
            elseif (!recording()) $retry = time() + $fails * 10; // keep working through what's already recorded meanwhile
        }
        foreach (glob("$dir/r*.csv") ?: [] as $csv) foreach (file($csv, FILE_IGNORE_NEW_LINES) ?: [] as $l) { // pieces ffmpeg has finished writing
            $f = $dir . '/' . basename(str_getcsv($l, ',', '"', '')[0]);
            if (!isset($seen[$f]) && is_file($f)) { $seen[$f] = true; $queue[] = $f; $fails = 0; }
        }
        if (!$queue) { if (!$go && !recording()) break; beat(); sleep(2); continue; }
        $f = array_shift($queue); $len = video_seconds($f); if ($len < 3) continue;
        $small = "$dir/send.mp4"; $res = [];
        ffmpeg('-i ' . escapeshellarg($f) . ' -an -vf "fps=' . SCAN_FPS . ',scale=1280:-2" -c:v libx264 -preset veryfast -crf 27 -maxrate 1300k -bufsize 2600k -pix_fmt yuv420p ' . escapeshellarg($small));
        try {
            $res = ask_ai([['inlineData' => ['mimeType' => 'video/mp4', 'data' => base64_encode(file_get_contents($small))], 'videoMetadata' => ['fps' => SCAN_FPS]], ['text' => scan_prompt($live, $players, $len, true)]], 'pause');
        } catch (LimitReached $e) {
            $problem = "Today's free Gemini limit is used up, so live tips have stopped. Open any paused match after 8am UK time, when it resets, and press Carry on."; q("UPDATE lives SET status='stopping' WHERE id=?", [$id]);
            $finder->missed(['file' => $f, 'len' => $len]); foreach ($queue as $x) $finder->missed(['file' => $x, 'len' => video_seconds($x)]); $queue = []; continue;
        } catch (RuntimeException $e) { echo date('c') . " live $id: {$e->getMessage()}\n"; $finder->missed(['file' => $f, 'len' => $len]); continue; }
        foreach ($finder->add(['file' => $f, 'len' => $len], $res, $names) as $game) finish($game);
        if ($finder->justStarted) say('match', 'Kick-off. Watching this one.');
        if ($finder->open()) foreach (array_slice(array_filter((array)($res['tips'] ?? []), 'is_array'), 0, 2) as $t) {
            $who = array_values(array_filter($names, fn($n) => mb_strtolower($n) === mb_strtolower(trim((string)($t['player'] ?? '')))));
            if ($who && is_string($t['text'] ?? null) && $t['text'] !== '') say('tip', $t['text'], $who[0]);
        }
        beat($finder->open() ? 'Match on' . ($finder->score() ? ", {$finder->score()['us']}-{$finder->score()['them']}" : '') : 'Waiting for kick-off');
        tidy_up();
    }
    foreach ($finder->end() as $game) finish($game);
    q("UPDATE lives SET status='done', step=?, error=?, updated_at=NOW() WHERE id=?", [$games === 1 ? 'Watched 1 match' : "Watched $games matches", $problem, $id]);
} catch (Throwable $e) {
    echo date('c') . " live $id: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
    if (recording()) proc_terminate($rec);
    q("UPDATE lives SET status='failed', error=?, updated_at=NOW() WHERE id=?", ['Something broke while watching. Details are in storage/worker.log. Matches already finished are safe.', $id]);
}
if (is_resource($rec)) proc_close($rec);
delete_dir($dir);
