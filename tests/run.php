<?php
// php tests/run.php   Checks the logic. Touches no database and no network.
if (PHP_SAPI !== 'cli') exit;
foreach (['app', 'ai', 'stats', 'formation', 'builds', 'match_finder', 'ea', 'insights'] as $f) require_once __DIR__ . "/../inc/$f.php";
$n = $bad = 0;
function ok(string $what, bool $yes): void { global $n, $bad; $n++; if (!$yes) { $bad++; echo "FAIL  $what\n"; } }

// Links
foreach (['https://youtu.be/dQw4w9WgXcQ?si=x', 'https://www.youtube.com/watch?t=3&v=dQw4w9WgXcQ', 'https://youtube.com/live/dQw4w9WgXcQ'] as $u) ok("youtube $u", clean_link($u) === 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');
foreach (['http://127.0.0.1/a', 'https://evil.com/?playstation.com', 'https://playstation.com.evil.com/x', 'https://evil.com#.playstation.com', '--exec=ls', 'file:///etc/passwd', 'https://user@localhost\\@playstation.com/'] as $u) ok("blocked $u", clean_link($u) === null);
ok('several emails', emails("a@b.com, c@d.co\ne@f.com") === ['a@b.com', 'c@d.co', 'e@f.com']); ok('bad email', emails('a@b.com, nope') === null);

// Reading what the AI sends
ok('times', seconds('1:30') === 90.0 && seconds(4.5) === 4.5 && seconds('x') === null); ok('pitch points', pitch_point([120, -4]) === [100, 0] && pitch_point('x') === [null, null]);
$e = fn($x = []) => $x + ['t' => 5, 'player' => 'bill', 'type' => 'pass', 'outcome' => 'kept', 'rating' => 'bad', 'from' => [40, 50], 'to' => [60, 50], 'confidence' => 0.9];
$c = clean_event($e(), ['Bill'], 60, 60); ok('event cleaned', $c && $c['player'] === 'Bill' && $c['t'] === 65.0 && $c['fx'] == 40 && $c['tx'] == 60);
foreach ([['player' => 'Stranger'], ['type' => 'magic'], ['t' => 500], ['player' => null]] as $x) ok('event dropped ' . json_encode($x), clean_event($e($x), ['Bill'], 0, 60) === null);
ok('house style', tidy(['a' => "one \u{2014} two"])['a'] === 'one, two');

ok('reads fenced and thinking answers', read_json("<think>{hm}</think>```json\n{\"a\":1}\n```") === ['a' => 1] && read_json('sorry') === null);
$im = imagecreatetruecolor(1280, 720); ob_start(); imagejpeg($im); $l = local_parts([['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode(ob_get_clean())]], ['text' => 'hi']]);
ok('own model gets smaller pictures', count($l) === 2 && imagesx(imagecreatefromstring(base64_decode(substr($l[0]['image_url']['url'], 23)))) === 768 && $l[1]['text'] === 'hi');

ok('only starts a model on this computer', str_contains(LOCAL_URL, '127.0.0.1') && (!tool('llama-server') || count(glob(ROOT . '/' . MODEL_DIR . '/*.gguf')) === 2 || model_missing() !== ''));

// Stats
$all = []; foreach (['kept', 'kept', 'lost', 'unknown'] as $i => $o) $all[] = clean_event($e(['outcome' => $o, 't' => $i * 10, 'opponents_close' => 2, 'direction' => 'forward']), ['Bill', 'Ann'], 0, 60);
$all[] = clean_event($e(['type' => 'call', 'outcome' => 'lost']), ['Bill', 'Ann'], 0, 60); $s = player_stats($all, 'Bill');
ok('retention ignores unknowns', $s['retention'] === 67); ok('losses', $s['losses'] === 1); ok('bad calls', $s['bad_calls'] === 1 && $s['calls_kept'] === 0); ok('forward', $s['forward'] === 100); ok('nobody', player_stats($all, 'Ann')['retention'] === null);
ok('shortlist spreads out', count(shortlist($all, 'Bill', 'bad', 5)) === 4);

// Finding matches in a live stream
$ev = ['events' => [['t' => 5, 'player' => 'A', 'type' => 'pass', 'outcome' => 'kept']]]; $on = fn($c) => ['playing' => true, 'clock' => $c]; $menu = ['playing' => false];
$ko = $on(2) + ['markers' => [['t' => 3, 'type' => 'kick_off']]]; $ft = $on(90) + ['markers' => [['t' => 50, 'type' => 'full_time']]];
$play = function ($steps, $ev) { $f = new MatchFinder(); $out = []; foreach ($steps as $i => $s) { $p = ['file' => "f$i", 'len' => 60]; if ($s === 'miss') $f->missed($p); else array_push($out, ...$f->add($p, $s + $ev, ['A'])); } return array_merge($out, $f->end()); };
foreach (['normal' => [[$menu, $ko, $on(40), $ft, $menu], 1], 'kick-off seen twice' => [[$ko, $ko, $on(20), $ft], 1], 'disconnect' => [[$ko, $on(20), $on(40), $menu, $menu, $menu, $menu, $menu], 1], 'half time' => [[$ko, $on(40), $menu, $menu, $on(50), $ft], 1],
    'back to back in one piece' => [[$ko, $on(40), $on(1) + ['markers' => [['t' => 10, 'type' => 'full_time'], ['t' => 40, 'type' => 'kick_off']]], $on(30), $ft], 2], 'clock jumps back' => [[$ko, $on(40), $on(88), $on(5), $on(30)], 2], 'joined late' => [[$on(30), $on(60), $ft], 1]] as $k => [$steps, $want]) ok("live: $k", count($play($steps, $ev)) === $want);
ok('live: missed piece means watch again', $play([$ko, 'miss', $on(40), $ft], $ev)[0]['complete'] === false); ok('live: false start', $play([$ko, $menu, $menu, $menu, $menu], []) === []);

// Builder
$d = build_data(); ok('13 archetypes, 36 PlayStyles, 70 levels', count($d['archetypes']) === 13 && count($d['playstyles']) === 36 && count($d['levels']) === 70);
foreach (['Boss' => ['Boss+', 316], 'Finisher' => ['Finisher+', 308], 'Disruptor' => ['Anchor', 618], 'Spark' => ['Spark+', 465], 'Shot Stopper' => ['Spider', 559]] as $t => [$name, $price]) foreach ($d['archetypes'][$t]['specs'] as $sp) if ($sp[0] === $name) { $c = 0; foreach ($sp[2] as $k => $to) $c += raise_cost($d['archetypes'][$t]['attributes'][$k][1], $to, $d['archetypes'][$t]['attributes'][$k][0]); ok("published price of $name", $c === $price); }
foreach (POSITIONS as $p) foreach ([100, 962, 1869] as $ap) foreach (archetypes_for($p) as $t) foreach (array_keys(BUILD_STYLES) as $st) {
    $b = make_build($t, $p, $ap, $st, '', [], true); $good = $b['left'] >= 0 && $b['spent'] <= $ap; foreach ($b['rows'] as $r) $good = $good && $r['value'] >= $r['start'] && $r['value'] <= $r['cap']; ok("build $t $p $ap $st", $good);
}
$b = make_build('Finisher', 'ST', 674); $have = array_map(fn($r) => $r['value'], $b['rows']); $up = make_build('Finisher', 'ST', 962, 'balanced', '', [], false, false, $have);
ok('levelling up never lowers anything', !array_filter($up['rows'], fn($r, $k) => $r['value'] < $have[$k], ARRAY_FILTER_USE_BOTH) && $up['spent'] <= 962); ok('too dear is refused', isset(make_build('Finisher', 'ST', 100, 'balanced', '', [], false, false, $have)['error']));
ok('run types', accelerate(180, 80, 80, 70) === 'Explosive' && accelerate(183, 80, 80, 70) === 'Controlled' && accelerate(186, 70, 70, 75) === 'Lengthy');

// Formations
$who = fn($id, $pos) => ['id' => $id, 'name' => "P$id", 'position' => $pos, 'career' => ['games' => [], 'by_position' => [], 'at' => null, 'skill' => array_fill_keys(array_keys(SKILLS), null), 'totals' => ['calls' => 0, 'bad_calls' => 0]]];
$team = ['games' => 0, 'lost' => ['defensive' => 0, 'middle' => 0, 'attacking' => 0], 'for' => 0, 'against' => 0, 'by' => []];
foreach (FORMATIONS as $k => $f) ok("$k has 10 outfield slots", count($f) === 10); $best = advise([$who(1, 'ST'), $who(2, 'CAM')], $team);
ok('ST and CAM both get their spot', array_column($best[0]['players'], 'slot') === ['ST', 'CAM']); $full = advise(array_map(fn($i) => $who($i, POSITIONS[$i]), range(0, 10)), $team); ok('eleven humans, eleven different slots', count(array_unique($full[0]['who'])) === 11);

// EA numbers
$ea = json_encode([['matchId' => '9', 'timestamp' => 1767297600, 'clubs' => ['10' => ['goals' => '2', 'goalsAgainst' => '1'], '20' => ['details' => ['name' => 'Them']]], 'players' => ['10' => ['5' => ['playername' => 'Bill', 'rating' => '7.4', 'passattempts' => '20', 'passesmade' => '15', 'shots' => '3']]]]]);
$got = read_ea($ea, '10'); ok('EA match read', is_array($got) && $got[0]['for'] === 2 && $got[0]['opponent'] === 'Them' && $got[0]['players'][0]['passes'] === 20); foreach (['', 'nope', '[]', '{"a":1}', '[1,2]', '[{"matchId":"1","timestamp":1,"clubs":"x"}]'] as $x) ok("EA junk refused: $x", is_string(read_ea($x, '10')));

// Python
if (tool('python3')) {
    $row = fn($pid, $out, $rev, $x = 30) => ['review' => $rev, 'pid' => $pid, 'player' => "P$pid", 't' => 10, 'type' => 'pass', 'outcome' => $out, 'direction' => 'forward', 'close' => 2, 'fx' => $x, 'fy' => 50, 'tx' => $x + 20, 'ty' => 50, 'to_player' => 'P2', 'called_by' => null, 'missed' => 0, 'cost' => 'none'];
    $evs = []; foreach (range(1, 6) as $rev) foreach (range(1, 20) as $i) $evs[] = $row(1, $i <= ($rev > 4 ? 18 : 9) ? 'kept' : 'lost', $rev);
    $run = function ($in) { $f = tempnam(sys_get_temp_dir(), 'cc'); file_put_contents($f, json_encode($in)); $o = json_decode((string)shell_exec(escapeshellarg(tool('python3')) . ' -B ' . escapeshellarg(ROOT . '/analysis/insights.py') . ' < ' . escapeshellarg($f)), true); unlink($f); return $o; };
    $o = $run(['events' => $evs, 'players' => [['id' => 1, 'name' => 'P1'], ['id' => 2, 'name' => 'P2']], 'minutes' => array_fill_keys(range(1, 6), 15)]);
    ok('python: real improvement spotted', ($o['players']['1']['trend']['label'] ?? '') === 'better'); ok('python: main cost is pressure', ($o['players']['1']['costs'][0]['why'] ?? '') === 'pressure'); ok('python: partnership found', ($o['links'][0]['passes'] ?? 0) === 120);
    $m = $o['map'] ?? []; ok('python: danger rises towards goal', $m && $m[4] < $m[52] && $m[52] < $m[92]); ok('python: nothing in, nothing out', ($run(['events' => [], 'players' => [], 'minutes' => (object)[]])['players'] ?? null) === []);
}
echo $bad ? "$bad of $n checks failed\n" : "All $n checks passed\n"; exit($bad ? 1 : 0);
