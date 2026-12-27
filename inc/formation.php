<?php
// Formation advice. Pure sums on your own match data, so it's instant, free and can explain itself.

// Each slot: position, x (0 left to 100 right), y (0 our goal to 100 theirs). The keeper is added to all of them.
const FORMATIONS = [
    '4-4-2'   => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['LM',12,52],['CM',37,48],['CM',63,48],['RM',88,52],['ST',38,86],['ST',62,86]],
    '4-4-1-1' => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['LM',12,52],['CM',37,46],['CM',63,46],['RM',88,52],['CAM',50,69],['ST',50,88]],
    '4-2-3-1' => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['CDM',36,38],['CDM',64,38],['LM',16,64],['CAM',50,66],['RM',84,64],['ST',50,88]],
    '4-3-3'   => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['CDM',50,38],['CM',30,51],['CM',70,51],['LW',16,78],['ST',50,88],['RW',84,78]],
    '4-3-3 attack' => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['CM',32,46],['CM',68,46],['CAM',50,66],['LW',16,78],['ST',50,88],['RW',84,78]],
    '4-1-2-1-2' => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['CDM',50,36],['CM',30,51],['CM',70,51],['CAM',50,67],['ST',37,87],['ST',63,87]],
    '4-3-2-1' => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['CM',28,47],['CM',50,44],['CM',72,47],['CAM',35,69],['CAM',65,69],['ST',50,88]],
    '4-5-1'   => [['LB',12,24],['CB',37,19],['CB',63,19],['RB',88,24],['LM',12,55],['CM',33,48],['CDM',50,40],['CM',67,48],['RM',88,55],['ST',50,88]],
    '3-5-2'   => [['CB',24,20],['CB',50,18],['CB',76,20],['LM',10,52],['CDM',36,40],['CDM',64,40],['RM',90,52],['CAM',50,66],['ST',37,87],['ST',63,87]],
    '3-4-2-1' => [['CB',24,20],['CB',50,18],['CB',76,20],['LM',10,50],['CM',37,46],['CM',63,46],['RM',90,50],['CAM',33,69],['CAM',67,69],['ST',50,88]],
    '3-4-3'   => [['CB',24,20],['CB',50,18],['CB',76,20],['LM',10,50],['CM',37,46],['CM',63,46],['RM',90,50],['LW',18,79],['ST',50,88],['RW',82,79]],
    '5-3-2'   => [['LB',8,32],['CB',27,20],['CB',50,18],['CB',73,20],['RB',92,32],['CM',28,49],['CDM',50,43],['CM',72,49],['ST',37,87],['ST',63,87]],
    '5-2-1-2' => [['LB',8,32],['CB',27,20],['CB',50,18],['CB',73,20],['RB',92,32],['CM',35,46],['CM',65,46],['CAM',50,67],['ST',37,87],['ST',63,87]],
];
// How well someone who plays one position covers another. Anything not listed is 0.15.
const COVERS = [
    'ST' => ['CAM'=>.6,'LW'=>.55,'RW'=>.55], 'CAM' => ['CM'=>.75,'ST'=>.6,'LW'=>.6,'RW'=>.6,'LM'=>.55,'RM'=>.55], 'CM' => ['CDM'=>.8,'CAM'=>.75,'LM'=>.5,'RM'=>.5],
    'CDM' => ['CM'=>.8,'CB'=>.6], 'CB' => ['CDM'=>.55,'LB'=>.55,'RB'=>.55], 'LB' => ['RB'=>.7,'LM'=>.6,'CB'=>.5], 'RB' => ['LB'=>.7,'RM'=>.6,'CB'=>.5],
    'LM' => ['LW'=>.85,'RM'=>.7,'LB'=>.55,'CAM'=>.55,'CM'=>.5], 'RM' => ['RW'=>.85,'LM'=>.7,'RB'=>.55,'CAM'=>.55,'CM'=>.5],
    'LW' => ['LM'=>.85,'RW'=>.75,'ST'=>.6,'CAM'=>.55], 'RW' => ['RM'=>.85,'LW'=>.75,'ST'=>.6,'CAM'=>.55], 'GK' => [],
];
const JOBS = [ // what each position mainly needs
    'ST' => ['under_pressure','finishing'], 'CAM' => ['under_pressure','vision'], 'LW' => ['forward','under_pressure'], 'RW' => ['forward','under_pressure'], 'LM' => ['forward','discipline'], 'RM' => ['forward','discipline'],
    'CM' => ['retention','vision'], 'CDM' => ['retention','duels'], 'CB' => ['duels','discipline'], 'LB' => ['duels','discipline'], 'RB' => ['duels','discipline'], 'GK' => [],
];
const SKILLS = ['retention' => 'keeping the ball', 'under_pressure' => 'holding it under pressure', 'forward' => 'getting us forward', 'vision' => 'spotting the free man', 'finishing' => 'finishing', 'duels' => 'winning it back', 'discipline' => 'holding position'];

// One player's whole history, boiled down
function career(int $squadPlayer): array {
    $rows = q("SELECT p.position, p.report_json, r.id, r.token, r.title, r.created_at, r.duration, r.formation, r.goals_for, r.goals_against FROM players p JOIN reviews r ON r.id=p.review_id
        WHERE p.squad_player_id=? AND r.status='done' ORDER BY r.created_at, r.id", [$squadPlayer])->fetchAll();
    $t = array_fill_keys(['on_ball','kept','passes','fwd','calls','bad_calls','shots','goals','duels','won','missed','oop','dived','losses','mins'], 0);
    $pr = [0, 0]; $pos = []; $spots = []; $games = [];
    foreach ($rows as $g) {
        $x = json_decode($g['report_json'] ?? '', true); if (!$x || !$x['stats']['actions']) continue;
        $s = $x['stats']; $games[] = array_diff_key($g, ['report_json' => 1]) + ['rating' => $x['rating'], 'stats' => $s, 'target' => $x['target'], 'last_target' => $x['last_target']];
        $t['on_ball'] += $s['on_ball']; $t['kept'] += $s['on_ball'] * ($s['retention'] ?? 0) / 100; $t['passes'] += $s['passes']; $t['fwd'] += $s['passes'] * ($s['forward'] ?? 0) / 100;
        if ($s['under_pressure'] !== null) { $pr[0] += $s['under_pressure']; $pr[1]++; }
        foreach (['calls'=>'calls','bad_calls'=>'bad_calls','shots'=>'shots','goals'=>'goals','duels'=>'duels','duels_won'=>'won','ignored_options'=>'missed','out_of_position'=>'oop','dived_in'=>'dived','losses'=>'losses'] as $a => $b) $t[$b] += $s[$a];
        $t['mins'] += $g['duration'] / 60;
        if ($x['rating'] !== null) $pos[$g['position']][] = $x['rating'];
        $spots = array_merge($spots, $x['spots'] ?? []);
    }
    $rate = fn($a, $b) => $b > 0 ? $a / $b : null; $m = max(1, $t['mins']);
    $skill = ['retention' => $rate($t['kept'], $t['on_ball']), 'under_pressure' => $rate($pr[0] / 100, $pr[1]), 'forward' => $rate($t['fwd'], $t['passes']), 'vision' => $t['on_ball'] ? max(0, 1 - $t['missed'] / $t['on_ball'] * 2) : null,
        'finishing' => $t['shots'] ? min(1, $t['goals'] / $t['shots'] * 2) : null, 'duels' => $rate($t['won'], $t['duels']), 'discipline' => $games ? max(0, 1 - ($t['oop'] + $t['dived']) / $m) : null];
    $n = count($spots);
    return ['games' => $games, 'totals' => $t, 'skill' => $skill, 'by_position' => $pos, 'spots' => $spots, 'at' => $n >= 12 ? [array_sum(array_column($spots, 1)) / $n, array_sum(array_column($spots, 0)) / $n] : null];
}
function fit(array $p, array $slot): float { // 0 to 100
    [$pos, $x, $y] = $slot; $c = $p['career']; $best = 0;
    foreach (array_unique([$p['position'], ...array_keys($c['by_position'])]) as $own) {
        $cover = $own === $pos ? 1 : (COVERS[$own][$pos] ?? ($own === 'GK' || $pos === 'GK' ? 0.02 : 0.15));
        $r = $c['by_position'][$own] ?? []; $form = (6 * 3 + array_sum($r)) / (3 + count($r)) / 10; // starts at 6, moves with real ratings
        $best = max($best, $cover * (0.75 + 0.5 * ($form - 0.5)) * ($own === $p['position'] ? 1 : 0.85)); // the position he picked counts most
    }
    if ($c['at'] && $pos !== 'GK' && $p['position'] !== 'GK') $best = 0.75 * $best + 0.25 * max(0, 1 - hypot($c['at'][0] - $x, $c['at'][1] - $y) / 50); // where he really plays
    $got = array_filter(array_map(fn($j) => $c['skill'][$j], JOBS[$pos]), fn($v) => $v !== null); $n = count($c['games']);
    $skill = $got ? 0.5 + (array_sum($got) / count($got) - 0.5) * $n / ($n + 3) : 0.5; // small samples count for less
    return max(0, min(100, 100 * $best * (0.8 + 0.4 * $skill)));
}
function place(array $humans, array $slots): array { // best overall seating: [average fit, slot for each human]
    $dp = [0 => [0.0, []]];
    foreach ($humans as $i => $p) {
        $next = []; $f = array_map(fn($s) => fit($p, $s), $slots);
        foreach ($dp as $mask => [$sum, $who]) foreach ($slots as $k => $_) {
            if ($mask & (1 << $k)) continue;
            $m = $mask | (1 << $k); $v = $sum + $f[$k];
            if (!isset($next[$m]) || $v > $next[$m][0]) $next[$m] = [$v, $who + [$i => $k]];
        }
        $dp = $next;
    }
    usort($dp, fn($a, $b) => $b[0] <=> $a[0]);
    return [$dp[0][0] / count($humans), $dp[0][1]];
}
function squad_form(int $squad): array { // how the team does overall and in each formation
    $lost = ['defensive' => 0, 'middle' => 0, 'attacking' => 0]; $by = []; $for = $against = $n = 0;
    foreach (q("SELECT formation, goals_for, goals_against, team_json FROM reviews WHERE squad_id=? AND status='done' ORDER BY id DESC LIMIT 40", [$squad]) as $r) {
        $t = json_decode($r['team_json'] ?? '', true); $n++;
        foreach ($t['stats']['lost_by_third'] ?? [] as $k => $v) $lost[$k] += $v;
        $pts = null;
        if ($r['goals_for'] !== null) { $for += $r['goals_for']; $against += $r['goals_against']; $pts = $r['goals_for'] > $r['goals_against'] ? 3 : ($r['goals_for'] == $r['goals_against'] ? 1 : 0); }
        if ($r['formation'] !== '') $by[$r['formation']][] = ['pts' => $pts, 'kept' => $t['stats']['retention'] ?? null];
    }
    return ['games' => $n, 'lost' => $lost, 'for' => $for, 'against' => $against, 'by' => $by];
}
function advise(array $humans, array $team): array {
    $lost = array_sum($team['lost']); $midShare = $lost >= 10 ? $team['lost']['middle'] / $lost : 0.33; $leaky = $team['games'] >= 3 && $team['against'] > $team['for'];
    $out = [];
    foreach (FORMATIONS as $name => $shape) {
        $slots = [['GK', 50, 5], ...$shape]; [$fit, $who] = place($humans, $slots); $count = array_count_values(array_column($shape, 0));
        $mid = ($count['CDM'] ?? 0) + ($count['CM'] ?? 0) + ($count['CAM'] ?? 0); $back = ($count['CB'] ?? 0) + ($count['LB'] ?? 0) + ($count['RB'] ?? 0) + ($count['CDM'] ?? 0);
        // Humans near each other link up. Far apart, they only have AI to play with.
        $near = []; $ids = array_values($who);
        for ($a = 0; $a < count($ids); $a++) for ($b = $a + 1; $b < count($ids); $b++) if ($ids[$a] && $ids[$b])
            $near[] = max(0, min(1, (60 - hypot(($slots[$ids[$a]][1] - $slots[$ids[$b]][1]) * .68, ($slots[$ids[$a]][2] - $slots[$ids[$b]][2]) * 1.05)) / 35));
        $link = $near ? array_sum($near) / count($near) : 0.6; $cover = 0.6; $why = [];
        if ($midShare > 0.42) { $cover += $mid >= 3 ? 0.25 : -0.2; if ($mid >= 3) $why[] = round($midShare * 100) . "% of the times you lose it are in midfield, so $mid central bodies help."; }
        if ($leaky) { $cover += $back >= 5 ? 0.15 : -0.1; if ($back >= 5) $why[] = "You're letting in more than you score ({$team['against']} v {$team['for']}), and this keeps $back back."; }
        $bonus = 0; $g = array_filter(array_column($team['by'][$name] ?? [], 'pts'), fn($v) => $v !== null);
        if ($g) { $ppg = array_sum($g) / count($g); $bonus = ($ppg - 1.4) * 5 * count($g) / (count($g) + 3); $why[] = 'You average ' . round($ppg, 1) . (round($ppg, 1) == 1 ? ' point' : ' points') . ' a game in it over ' . count($g) . (count($g) === 1 ? ' match.' : ' matches.'); }
        if ($near && $link > 0.7) array_unshift($why, count($humans) === 2 ? 'It keeps you two close enough to link up.' : 'It keeps your real players close enough to link up.');
        $ai = 11 - count($humans); $own = count(array_filter($who, fn($k, $i) => $slots[$k][0] === $humans[$i]['position'], ARRAY_FILTER_USE_BOTH));
        $why[] = ($own === count($humans) ? (count($humans) === 1 ? 'He plays in his own position' : 'Everyone plays in their own position') : "$own of " . count($humans) . ' in their own position') . ($ai ? ", with AI in the other $ai." : '.');
        $out[] = ['name' => $name, 'slots' => $slots, 'who' => $who, 'score' => max(0, min(100, 0.6 * $fit + 20 * $link + 20 * max(0, min(1, $cover)) + $bonus)), 'why' => $why];
    }
    usort($out, fn($a, $b) => $b['score'] <=> $a['score']);
    foreach ($out as &$f) { $f['players'] = []; foreach ($f['who'] as $i => $k) $f['players'][] = $humans[$i] + ['slot' => $f['slots'][$k][0], 'note' => role_note($humans[$i], $f['slots'][$k])]; }
    return array_slice($out, 0, 3);
}
function role_note(array $p, array $slot): string {
    [$pos, , $y] = $slot; $c = $p['career']; $n = count($c['games']); $bits = [];
    if ($pos !== $p['position'] && $pos !== 'GK') $bits[] = "Moves from {$p['position']} to $pos.";
    if ($c['at'] && $pos !== 'GK') { $d = $c['at'][1] - $y; if ($d < -15) $bits[] = 'Usually plays deeper than this, so push on.'; elseif ($d > 15) $bits[] = 'Usually drifts further up than this, so hold back.'; }
    if ($n >= 2) {
        $s = array_filter(array_intersect_key($c['skill'], array_flip(JOBS[$pos])), fn($v) => $v !== null);
        if ($s) { arsort($s); $top = array_key_first($s); if ($s[$top] >= 0.65) $bits[] = 'Good at ' . SKILLS[$top] . '.'; $low = array_key_last($s); if ($s[$low] < 0.5) $bits[] = 'Work on ' . SKILLS[$low] . '.'; }
        if ($c['totals']['calls'] >= 8 && $c['totals']['bad_calls'] / $c['totals']['calls'] > 0.4) $bits[] = 'Call less: ' . round($c['totals']['bad_calls'] / $c['totals']['calls'] * 100) . '% of his calls were never on.';
    }
    return implode(' ', $bits) ?: 'Suits where he already plays.';
}
