<?php
// Reads match data copied from EA's own Clubs page and checks our numbers against it.
function read_ea(string $json, string $club): array|string {
    $d = json_decode(trim($json), true);
    if (!is_array($d)) return "That doesn't look like EA's match data. Copy the whole page, from the first bracket to the last.";
    if (isset($d['matchId'])) $d = [$d];
    $out = [];
    foreach (array_slice($d, 0, 50) as $m) {
        if (!is_array($m) || !preg_match('/^\d{1,30}$/', (string)($m['matchId'] ?? '')) || !is_numeric($m['timestamp'] ?? null) || !is_array($m['clubs'][$club] ?? null)) continue;
        $us = $m['clubs'][$club]; $them = array_values(array_filter($m['clubs'], fn($k) => (string)$k !== $club, ARRAY_FILTER_USE_KEY))[0] ?? []; $players = [];
        foreach (array_slice(is_array($m['players'][$club] ?? null) ? $m['players'][$club] : [], 0, 11) as $p) {
            $n = fn($k) => is_numeric($p[$k] ?? null) ? $p[$k] + 0 : 0; $name = mb_substr(trim((string)($p['playername'] ?? '')), 0, 60);
            if ($name !== '') $players[] = ['name' => $name, 'rating' => $n('rating'), 'goals' => $n('goals'), 'assists' => $n('assists'), 'shots' => $n('shots'), 'passes' => $n('passattempts'), 'passes_made' => $n('passesmade'), 'tackles' => $n('tackleattempts'), 'tackles_made' => $n('tacklesmade'), 'saves' => $n('saves'), 'motm' => $n('mom')];
        }
        if ($players) $out[] = ['id' => (string)$m['matchId'], 'at' => (int)$m['timestamp'], 'opponent' => mb_substr((string)($them['details']['name'] ?? 'Unknown club'), 0, 80), 'for' => (int)($us['goals'] ?? 0), 'against' => (int)($us['goalsAgainst'] ?? 0), 'players' => $players];
    }
    return $out ?: "No matches for club $club in there. Check the club ID.";
}
function save_ea(int $squad, array $matches): int {
    $new = 0;
    foreach ($matches as $m) {
        $new += q('INSERT IGNORE INTO ea_matches (squad_id,match_id,played_at,opponent,goals_for,goals_against,players_json) VALUES (?,?,?,?,?,?,?)', [$squad, $m['id'], date('Y-m-d H:i:s', $m['at']), $m['opponent'], $m['for'], $m['against'], json_encode($m['players'])])->rowCount();
        // Same score, played in the day before we reviewed it, and only one review fits: that's the same match
        $fit = q("SELECT r.id FROM reviews r LEFT JOIN ea_matches e ON e.review_id=r.id WHERE r.squad_id=? AND r.goals_for=? AND r.goals_against=? AND r.duration >= 480 AND e.id IS NULL AND r.created_at BETWEEN ? AND ? + INTERVAL 1 DAY LIMIT 2", [$squad, $m['for'], $m['against'], date('Y-m-d H:i:s', $m['at'] - 1800), date('Y-m-d H:i:s', $m['at'])])->fetchAll(PDO::FETCH_COLUMN);
        if (count($fit) === 1) q('UPDATE ea_matches SET review_id=? WHERE squad_id=? AND match_id=? AND review_id IS NULL', [$fit[0], $squad, $m['id']]);
    }
    return $new;
}
// How close our count was, 0 to 100. Missing one of three shots matters less than missing 20 of 30 passes.
function ea_check(array $ea, array $players): array {
    $rows = []; $near = [];
    foreach ($players as $p) foreach ($ea as $e) if (mb_strtolower($e['name']) === mb_strtolower($p['name']) && !empty($p['report']['stats'])) {
        $s = $p['report']['stats']; $r = ['name' => $p['name'], 'rating' => $e['rating'], 'pairs' => [['Passes', $s['passes'], $e['passes']], ['Shots', $s['shots'], $e['shots']], ['Goals', $s['goals'], $e['goals']], ['Tackles', $s['duels'], $e['tackles']]]];
        foreach ($r['pairs'] as [, $ours, $theirs]) if (max($ours, $theirs) > 0) $near[] = [min($ours, $theirs), max($ours, $theirs)];
        $rows[] = $r;
    }
    return ['rows' => $rows, 'close' => $near ? round(array_sum(array_column($near, 0)) / array_sum(array_column($near, 1)) * 100) : null];
}
