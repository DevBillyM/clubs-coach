<?php
// All numbers are counted here from the logged events. The AI never writes the stats itself.
const ON_BALL = ['pass', 'dribble', 'hold_up', 'cross'];

function pct(int $a, int $b): ?int { return $b > 0 ? (int)round($a / $b * 100) : null; }
function kept_pct(array $ev): ?int {
    $k = count(array_filter($ev, fn($e) => $e['outcome'] === 'kept'));
    $l = count(array_filter($ev, fn($e) => $e['outcome'] === 'lost'));
    return pct($k, $k + $l);
}
function pick(array $ev, callable $f): array { return array_values(array_filter($ev, $f)); }

function player_stats(array $all, string $name): array {
    $ev = pick($all, fn($e) => $e['player'] === $name);
    $ball = pick($ev, fn($e) => in_array($e['type'], ON_BALL, true));
    $passes = pick($ev, fn($e) => $e['type'] === 'pass');
    $calls = pick($ev, fn($e) => $e['type'] === 'call');
    $shots = pick($ev, fn($e) => $e['type'] === 'shot');
    $duels = pick($ev, fn($e) => in_array($e['type'], ['tackle', 'interception'], true));
    $n = fn($list, $f) => count(array_filter($list, $f));
    return [
        'actions' => count($ev), 'on_ball' => count($ball), 'retention' => kept_pct($ball),
        'losses' => $n($ball, fn($e) => $e['outcome'] === 'lost'),
        'losses_costly' => $n($ball, fn($e) => $e['outcome'] === 'lost' && $e['cost'] !== 'none'),
        'under_pressure' => kept_pct(pick($ball, fn($e) => $e['opponents_close'] >= 2)),
        'passes' => count($passes), 'forward' => pct($n($passes, fn($e) => $e['direction'] === 'forward'), count($passes)),
        'calls' => count($calls), 'bad_calls' => $n($calls, fn($e) => $e['rating'] === 'bad'),
        'calls_kept' => kept_pct($calls),
        'kept_without_call' => kept_pct(pick($all, fn($e) => $e['type'] === 'pass' && $e['called_by'] !== $name)),
        'ignored_options' => $n($ball, fn($e) => $e['free_teammate_missed']),
        'shots' => count($shots), 'goals' => $n($shots, fn($e) => $e['outcome'] === 'goal'),
        'duels' => count($duels), 'duels_won' => $n($duels, fn($e) => in_array($e['outcome'], ['won', 'kept'], true)),
        'dived_in' => $n($ev, fn($e) => $e['dived_in']),
        'out_of_position' => $n($ev, fn($e) => $e['type'] === 'out_of_position'),
    ];
}
function team_stats(array $all): array {
    $ball = pick($all, fn($e) => in_array($e['type'], ON_BALL, true));
    $lost = ['defensive' => 0, 'middle' => 0, 'attacking' => 0];
    $links = [];
    foreach ($ball as $e) {
        if ($e['outcome'] === 'lost' && isset($lost[$e['third']])) $lost[$e['third']]++;
        if ($e['type'] === 'pass' && $e['outcome'] === 'kept' && $e['to_player'] && $e['to_player'] !== 'AI' && $e['player'] !== 'AI' && $e['to_player'] !== $e['player']) {
            $pair = [$e['player'], $e['to_player']]; sort($pair);
            $links[implode(' and ', $pair)] = ($links[implode(' and ', $pair)] ?? 0) + 1;
        }
    }
    arsort($links);
    return ['retention' => kept_pct($ball), 'losses' => array_sum($lost), 'lost_by_third' => $lost, 'links' => array_slice($links, 0, 3, true)];
}
function clean_event(array $e, array $names, float $from, float $len): ?array {
    $match = null;
    foreach ([...$names, 'AI'] as $n) if (mb_strtolower(trim((string)($e['player'] ?? ''))) === mb_strtolower($n)) $match = $n;
    if ($match === null) return null;
    $t = seconds($e['t'] ?? null);
    if ($t === null || $t > $len + 2) return null;
    $one = fn($k, $ok, $def) => in_array($e[$k] ?? null, $ok, true) ? $e[$k] : $def;
    $who = function ($v) use ($names) { foreach ([...$names, 'AI'] as $n) if (is_string($v) && mb_strtolower(trim($v)) === mb_strtolower($n)) return $n; return null; };
    $type = $one('type', ['pass','dribble','hold_up','shot','cross','call','run','tackle','interception','press','clearance','recovery','out_of_position'], null);
    if (!$type) return null;
    return ['t' => $from + min($t, $len), 'player' => $match, 'type' => $type,
        'outcome' => $one('outcome', ['kept','lost','goal','on_target','off_target','won','missed','ignored'], 'unknown'),
        'rating' => $one('rating', ['good','ok','bad'], 'ok'), 'direction' => $one('direction', ['forward','sideways','back'], 'none'),
        'third' => $one('third', ['defensive','middle','attacking'], ''), 'opponents_close' => (int)($e['opponents_close'] ?? 0),
        ...array_combine(['fx', 'fy'], pitch_point($e['from'] ?? null)), ...array_combine(['tx', 'ty'], pitch_point($e['to'] ?? null)),
        'to_player' => $who($e['to_player'] ?? null), 'called_by' => $who($e['called_by'] ?? null),
        'free_teammate_missed' => ($e['free_teammate_missed'] ?? false) === true, 'dived_in' => ($e['dived_in'] ?? false) === true,
        'cost' => $one('cost', ['chance','goal'], 'none'), 'better_option' => is_string($e['better_option'] ?? null) ? $e['better_option'] : null,
        'note' => is_string($e['note'] ?? null) ? mb_substr($e['note'], 0, 300) : '', 'confidence' => max(0, min(1, (float)($e['confidence'] ?? 0.5)))];
}
// Adds one scanned piece of video to the running totals
function read_scan(array $res, array $names, float $from, float $len, array &$events, array &$spots, ?array &$score): void {
    foreach ((array)($res['events'] ?? []) as $ev) if (is_array($ev) && ($c = clean_event($ev, $names, $from, $len))) $events[] = $c;
    foreach ((array)($res['positions'] ?? []) as $p) {
        if (!is_array($p) || !is_numeric($p['x'] ?? null) || !is_numeric($p['y'] ?? null)) continue;
        foreach ($names as $n) if (mb_strtolower($n) === mb_strtolower(trim((string)($p['player'] ?? '')))) $spots[$n][] = [max(0, min(100, round($p['x']))), max(0, min(100, round($p['y'])))];
    }
    $s = $res['score'] ?? null;
    if (is_int($s['us'] ?? null) && is_int($s['them'] ?? null) && min($s) >= 0 && max($s) < 40) $score = ['us' => $s['us'], 'them' => $s['them']];
}
function pitch_point($p): array {
    return is_array($p) && count($p) === 2 && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null) ? [max(0, min(100, round($p[0], 1))), max(0, min(100, round($p[1], 1)))] : [null, null];
}
function seconds($t): ?float {
    if (is_numeric($t)) return max(0, (float)$t);
    if (is_string($t) && preg_match('/^(\d+):(\d+(?:\.\d+)?)$/', trim($t), $m)) return $m[1] * 60 + (float)$m[2];
    return null;
}
// Pick the moments worth a proper second look, spread out so one passage of play isn't used twice.
function shortlist(array $all, string $name, string $rating, int $max): array {
    $ev = pick($all, fn($e) => $e['player'] === $name && $e['rating'] === $rating && $e['confidence'] >= 0.4);
    $score = fn($e) => $e['confidence'] + ['none' => 0, 'chance' => 0.6, 'goal' => 1][$e['cost']] + ($e['better_option'] ? 0.2 : 0) + ($e['outcome'] === 'goal' ? 0.6 : 0);
    usort($ev, fn($a, $b) => $score($b) <=> $score($a));
    $out = [];
    foreach ($ev as $e) {
        foreach ($out as $o) if (abs($o['t'] - $e['t']) < 6) continue 2;
        $out[] = $e + ['kind' => $rating === 'bad' ? 'fix' : 'good'];
        if (count($out) === $max) break;
    }
    return $out;
}
