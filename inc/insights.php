<?php
// Hands the squad's events to Python and stores what comes back.
const COSTS = [ // why => [label, what to do about it]
    'pressure'  => ['Losing it with defenders on you', 'Look before it arrives. If two are on you, hold it up with L2 or go back first time.'],
    'ignored'   => ['Missing a free teammate', 'Check your options before you turn. The easy pass keeps the move alive.'],
    'dribble'   => ['Running into trouble', 'Turn back with the left stick when the lane shuts. Go again from the next pass.'],
    'forced'    => ['Passes someone called for', 'A call is a request, not an order. If it isn\'t on, keep it.'],
    'forward'   => ['Forward passes that get cut out', 'Wait for the run or the gap. Sideways and then forward beats forced forward.'],
    'cross'     => ['Crosses to nobody', 'Look up for a body in the box first. If there isn\'t one, cut back or recycle it.'],
    'loose'     => ['Loose simple passes', 'Face your target before you press. Most of these are body shape.'],
];
function save_events(int $review, array $players, array $events): void {
    $ids = []; foreach ($players as $p) $ids[$p['name']] = $p['squad_player_id'];
    q('DELETE FROM events WHERE review_id=?', [$review]);
    $s = db()->prepare('INSERT INTO events (review_id,squad_player_id,player,t,type,outcome,rating,direction,close,fx,fy,tx,ty,to_player,called_by,missed,dived,cost,confidence) VALUES (' . rtrim(str_repeat('?,', 19), ',') . ')');
    db()->beginTransaction();
    foreach ($events as $e) $s->execute([$review, $ids[$e['player']] ?? null, $e['player'], $e['t'], $e['type'], $e['outcome'], $e['rating'], $e['direction'], min(20, max(0, $e['opponents_close'])), $e['fx'] ?? null, $e['fy'] ?? null, $e['tx'] ?? null, $e['ty'] ?? null,
        $e['to_player'], $e['called_by'], (int)$e['free_teammate_missed'], (int)$e['dived_in'], $e['cost'], $e['confidence']]);
    db()->commit();
}
function refresh_insights(int $squad): bool {
    if (!tool('python3')) return false;
    $rows = q("SELECT e.review_id AS review, e.squad_player_id AS pid, e.player, e.t, e.type, e.outcome, e.direction, e.close, e.fx, e.fy, e.tx, e.ty, e.to_player, e.called_by, e.missed, e.cost
        FROM events e JOIN reviews r ON r.id=e.review_id WHERE r.squad_id=? AND r.status='done' AND r.id > (SELECT COALESCE(MAX(id),0) - 400 FROM reviews) ORDER BY e.review_id, e.t", [$squad])->fetchAll();
    if (!$rows) { q('DELETE FROM insights WHERE squad_id=?', [$squad]); return true; }
    foreach ($rows as &$r) { foreach (['t', 'fx', 'fy', 'tx', 'ty'] as $k) $r[$k] = $r[$k] === null ? null : (float)$r[$k]; foreach (['review', 'close', 'missed'] as $k) $r[$k] = (int)$r[$k]; $r['pid'] = $r['pid'] === null ? null : (int)$r['pid']; } unset($r);
    $in = ['events' => $rows, 'players' => array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name']], q('SELECT id, name FROM squad_players WHERE squad_id=?', [$squad])->fetchAll()),
        'minutes' => (object)array_map(fn($m) => (float)$m, q("SELECT id, duration/60 FROM reviews WHERE squad_id=? AND status='done'", [$squad])->fetchAll(PDO::FETCH_KEY_PAIR))];
    $env = getenv(); unset($env['DYLD_LIBRARY_PATH'], $env['LD_LIBRARY_PATH'], $env['PYTHONHOME'], $env['PYTHONPATH']);
    $file = tempnam(sys_get_temp_dir(), 'cc'); file_put_contents($file, json_encode($in, JSON_INVALID_UTF8_SUBSTITUTE));
    $p = proc_open([tool('python3'), '-B', ROOT . '/analysis/insights.py'], [['file', $file, 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); $code = proc_close($p); @unlink($file);
    if ($code !== 0 || !is_array(json_decode($out, true))) { error_log("insights for squad $squad failed: " . substr($err, -400)); return false; }
    q('REPLACE INTO insights (squad_id, data, updated_at) VALUES (?,?,NOW())', [$squad, $out]);
    return true;
}
function insights(int $squad): array { static $c = []; return $c[$squad] ??= json_decode(q('SELECT data FROM insights WHERE squad_id=?', [$squad])->fetchColumn() ?: '', true) ?: ['players' => [], 'links' => [], 'events' => 0]; }
