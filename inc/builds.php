<?php
// Pro builder. Prices, starting values and caps come from data/fc27-builds.json. The weights below are our own football judgement.

const BUILD_STYLES = [
    'balanced' => ['Balanced', []],
    'pace' => ['Pace first', ['Acceleration' => 9, 'Sprint Speed' => 9, 'Agility' => 4]],
    'on_ball' => ['Better on the ball', ['Dribbling' => 7, 'Ball Control' => 7, 'Agility' => 5, 'Balance' => 4, 'Composure' => 3]],
    'passing' => ['Playmaker', ['Short Pass' => 8, 'Vision' => 8, 'Long Pass' => 6, 'Curve' => 3]],
    'scoring' => ['Goals', ['Finishing' => 8, 'Att. Position' => 5, 'Shot Power' => 5, 'Composure' => 4, 'Long Shots' => 3]],
    'physical' => ['Strong and tireless', ['Strength' => 8, 'Stamina' => 6, 'Aggression' => 4, 'Jumping' => 4, 'Balance' => 3]],
    'defending' => ['Ball winner', ['Stand Tackle' => 8, 'Interceptions' => 8, 'Def. Aware' => 7, 'Slide Tackle' => 3]],
];
// How much each attribute matters in each position, 1 to 10
const BUILD_NEEDS = [
    'ST'  => ['Finishing'=>10,'Acceleration'=>9,'Sprint Speed'=>9,'Composure'=>8,'Ball Control'=>8,'Att. Position'=>7,'Shot Power'=>7,'Reactions'=>7,'Agility'=>6,'Balance'=>6,'Dribbling'=>7,'Strength'=>5,'Short Pass'=>5,'Stamina'=>4,'Vision'=>3,'Long Shots'=>4,'Volleys'=>2,'Heading Acc.'=>3,'Curve'=>3,'Jumping'=>2,'Aggression'=>2],
    'W'   => ['Acceleration'=>10,'Sprint Speed'=>9,'Dribbling'=>9,'Agility'=>8,'Ball Control'=>8,'Crossing'=>6,'Balance'=>7,'Finishing'=>6,'Short Pass'=>6,'Vision'=>5,'Reactions'=>6,'Composure'=>6,'Curve'=>4,'Stamina'=>5,'Att. Position'=>4,'Shot Power'=>4,'Long Shots'=>2,'Long Pass'=>2],
    'M'   => ['Stamina'=>8,'Acceleration'=>9,'Sprint Speed'=>9,'Crossing'=>7,'Dribbling'=>8,'Ball Control'=>7,'Short Pass'=>7,'Agility'=>7,'Balance'=>6,'Reactions'=>6,'Vision'=>5,'Composure'=>5,'Stand Tackle'=>3,'Interceptions'=>3,'Def. Aware'=>3,'Curve'=>3,'Finishing'=>3],
    'CAM' => ['Short Pass'=>9,'Vision'=>9,'Ball Control'=>9,'Dribbling'=>8,'Agility'=>7,'Acceleration'=>8,'Composure'=>8,'Balance'=>7,'Reactions'=>7,'Sprint Speed'=>6,'Long Shots'=>5,'Finishing'=>6,'Shot Power'=>5,'Long Pass'=>5,'Curve'=>4,'Stamina'=>5,'Att. Position'=>4],
    'CM'  => ['Short Pass'=>10,'Vision'=>8,'Long Pass'=>7,'Ball Control'=>8,'Stamina'=>8,'Reactions'=>7,'Composure'=>8,'Dribbling'=>6,'Acceleration'=>7,'Sprint Speed'=>6,'Interceptions'=>6,'Stand Tackle'=>5,'Def. Aware'=>5,'Agility'=>5,'Balance'=>5,'Strength'=>5,'Aggression'=>3,'Long Shots'=>3],
    'CDM' => ['Interceptions'=>10,'Stand Tackle'=>9,'Def. Aware'=>9,'Short Pass'=>9,'Stamina'=>7,'Strength'=>7,'Reactions'=>7,'Composure'=>7,'Aggression'=>5,'Ball Control'=>6,'Acceleration'=>7,'Sprint Speed'=>6,'Long Pass'=>5,'Vision'=>5,'Balance'=>4,'Slide Tackle'=>3,'Jumping'=>3,'Agility'=>4],
    'CB'  => ['Def. Aware'=>10,'Stand Tackle'=>10,'Interceptions'=>9,'Strength'=>8,'Acceleration'=>8,'Sprint Speed'=>9,'Reactions'=>7,'Jumping'=>6,'Heading Acc.'=>6,'Aggression'=>6,'Short Pass'=>6,'Composure'=>6,'Slide Tackle'=>5,'Ball Control'=>4,'Stamina'=>4,'Balance'=>3,'Agility'=>4,'Long Pass'=>3],
    'FB'  => ['Acceleration'=>9,'Sprint Speed'=>10,'Stand Tackle'=>9,'Def. Aware'=>8,'Interceptions'=>8,'Stamina'=>8,'Crossing'=>5,'Short Pass'=>7,'Reactions'=>6,'Agility'=>6,'Balance'=>5,'Strength'=>5,'Slide Tackle'=>4,'Ball Control'=>6,'Dribbling'=>5,'Composure'=>5,'Aggression'=>4,'Jumping'=>2],
    'GK'  => ['GK Diving'=>10,'GK Reflexes'=>10,'GK Positioning'=>10,'GK Handling'=>7,'GK Kicking'=>4,'Reactions'=>9,'Jumping'=>4,'Strength'=>2,'Short Pass'=>3,'Composure'=>2,'Acceleration'=>2],
];
// PlayStyles worth paying for, best first. Our judgement.
const BUILD_PLAYSTYLES = [
    'ST' => ['Low Driven Shot','Rapid','First Touch','Finesse Shot','Technical','Quick Step'], 'W' => ['Rapid','Technical','Quick Step','Trickster','Whipped Pass','Finesse Shot'], 'M' => ['Quick Step','Whipped Pass','Rapid','Technical','Relentless'],
    'CAM' => ['Incisive Pass','Technical','Tiki Taka','First Touch','Finesse Shot'], 'CM' => ['Tiki Taka','Incisive Pass','Press Proven','Relentless','Intercept'], 'CDM' => ['Intercept','Tiki Taka','Anticipate','Bruiser','Relentless'],
    'CB' => ['Intercept','Anticipate','Aerial Fortress','Bruiser','Jockey','Block'], 'FB' => ['Jockey','Quick Step','Intercept','Anticipate','Relentless'], 'GK' => ['Far Reach','Footwork','Deflector','Cross Claimer','1v1 Close Down'],
];
const GROUPS = ['Pace' => ['Acceleration','Sprint Speed'], 'On the ball' => ['Agility','Balance','Reactions','Ball Control','Dribbling','Composure'], 'Scoring' => ['Att. Position','Finishing','Shot Power','Long Shots','Volleys','Penalties'],
    'Passing' => ['Vision','Crossing','FK Acc.','Short Pass','Long Pass','Curve'], 'Defending' => ['Interceptions','Heading Acc.','Def. Aware','Stand Tackle','Slide Tackle'], 'Physical' => ['Jumping','Strength','Stamina','Aggression'],
    'Goalkeeping' => ['GK Diving','GK Handling','GK Kicking','GK Reflexes','GK Positioning']];

function build_data(): array { static $d; return $d ??= json_decode(file_get_contents(ROOT . '/data/fc27-builds.json'), true); }
function point_cost(int $to, int $tier): int { foreach (build_data()['prices'] as [$max, $cost]) if ($to <= $max) return $cost[$tier]; return 9999; }
function raise_cost(int $from, int $to, int $tier): int { $c = 0; for ($v = $from + 1; $v <= $to; $v++) $c += point_cost($v, $tier); return $c; }
function build_position(string $p): string { return ['LW'=>'W','RW'=>'W','LM'=>'M','RM'=>'M','LB'=>'FB','RB'=>'FB'][$p] ?? $p; }

// What the player's own matches say he should fix
function build_from_matches(array $career, string $pos): array {
    $p = build_position($pos);
    $s = $career['skill']; $add = []; $why = [];
    $give = function (array $a, string $reason) use (&$add, &$why) { foreach ($a as $k => $v) $add[$k] = ($add[$k] ?? 0) + $v; $why[] = $reason; };
    if (count($career['games']) < 2) return [[], []];
    if ($s['under_pressure'] !== null && $s['under_pressure'] < .55) $give(['Strength'=>5,'Balance'=>5,'Ball Control'=>5,'Composure'=>4], 'Loses it under pressure, so more went into strength, balance and ball control.');
    if ($s['retention'] !== null && $s['retention'] < .65) $give(['Short Pass'=>5,'Ball Control'=>3], 'Passing gives it away too often, so more went into short passing.');
    if (in_array($p, ['ST', 'W', 'CAM'], true) && $s['finishing'] !== null && $career['totals']['shots'] >= 6 && $s['finishing'] < .4) $give(['Finishing'=>5,'Composure'=>4], 'Needs a lot of shots for a goal, so more went into finishing and composure.');
    if (in_array($p, ['CB', 'FB', 'CDM', 'CM'], true) && $s['duels'] !== null && $career['totals']['duels'] >= 6 && $s['duels'] < .5) $give(['Stand Tackle'=>5,'Interceptions'=>4], 'Loses more tackles than he wins, so more went into tackling and interceptions.');
    return [$add, $why];
}
/* Spends the points one at a time on whatever gives the most for its price. Prices only ever go up,
   so always taking the best next point also gives the best total. */
function make_build(string $archetype, string $pos, int $ap, string $style = 'balanced', string $spec = '', array $extra = [], bool $skills = false, bool $weak = false, array $have = []): array {
    $a = build_data()['archetypes'][$archetype]; $need = BUILD_NEEDS[build_position($pos)];
    foreach ([BUILD_STYLES[$style][1], $extra] as $more) foreach ($more as $k => $v) $need[$k] = ($need[$k] ?? 0) + $v;
    $val = array_map(fn($x) => $x[1], $a['attributes']); $left = $ap;
    foreach ($have as $k => $v) if (isset($val[$k])) { $v = max($val[$k], min($a['attributes'][$k][2], (int)$v)); $left -= raise_cost($val[$k], $v, $a['attributes'][$k][0]); $val[$k] = $v; } // build on what's already bought
    if ($left < 0) return ['error' => 'That build already costs more than ' . $ap . ' AP.']; $order = []; $notes = [];
    $raise = function (string $k, int $to) use (&$val, &$left, &$order, $a) { $c = raise_cost($val[$k], $to, $a['attributes'][$k][0]); $order[] = [$k, $val[$k], $to, $c]; $val[$k] = $to; $left -= $c; };
    $goal = null; foreach ($a['specs'] as $s) if ($s[0] === $spec) $goal = $s;
    if ($goal) {
        $price = 0; foreach ($goal[2] as $k => $to) $price += raise_cost($val[$k], $to, $a['attributes'][$k][0]);
        if ($price <= $left) foreach ($goal[2] as $k => $to) $raise($k, $to); else { $notes[] = "{$goal[0]} costs $price AP and you have $ap, so it isn't in this build yet."; $goal = null; }
    }
    foreach ([['skill_moves', $skills, 'skill moves'], ['weak_foot', $weak, 'weak foot']] as [$k, $want, $label]) if ($want) {
        [$star, $c] = $a[$k]; if ($c <= $left) { $left -= $c; $order[] = ["$star star $label", null, null, $c]; } else $notes[] = "Not enough left for $star star $label ($c AP).";
    }
    // Then the PlayStyles that suit the position, while they're good value
    $slots = playstyle_slots($ap); $most = $left * 0.45; $got = 0;
    foreach (BUILD_PLAYSTYLES[build_position($pos)] as $ps) {
        if ($got >= $slots) break;
        $price = 0; $ok = true; $req = build_data()['playstyles'][$ps];
        foreach ($req as $k => $to) { $ok = $ok && $a['attributes'][$k][2] >= $to; $price += raise_cost($val[$k], $to, $a['attributes'][$k][0]); }
        if (!$ok || $price > $most) continue;
        foreach ($req as $k => $to) if ($val[$k] < $to) $raise($k, $to);
        $most -= $price; $got++;
    }
    while (true) {
        $best = 0; $pick = null;
        foreach ($need as $k => $w) {
            if (!isset($val[$k]) || $val[$k] >= $a['attributes'][$k][2]) continue;
            $c = point_cost($val[$k] + 1, $a['attributes'][$k][0]);
            // Squaring the weight makes it commit to the key attributes instead of spreading thin
            if ($c <= $left && ($s = $w ** 2 * sqrt(100 - $val[$k]) / $c) > $best) { $best = $s; $pick = [$k, $c]; }
        }
        if (!$pick) break;
        $val[$pick[0]]++; $left -= $pick[1];
    }
    $score = 0; foreach ($need as $k => $w) if (isset($val[$k])) $score += $w * $val[$k];
    $rows = []; foreach ($val as $k => $v) { [$tier, $start, $cap] = $a['attributes'][$k]; $rows[$k] = ['value' => $v, 'start' => $start, 'cap' => $cap, 'spent' => raise_cost($start, $v, $tier), 'need' => $need[$k] ?? 0]; }
    $unlocked = array_values(array_filter($a['specs'], fn($s) => !array_filter($s[2], fn($to, $k) => $val[$k] < $to, ARRAY_FILTER_USE_BOTH)));
    return ['archetype' => $archetype, 'info' => $a, 'rows' => $rows, 'left' => $left, 'spent' => $ap - $left, 'unlocked' => $unlocked, 'notes' => $notes, 'score' => $score / array_sum(array_intersect_key($need, $val))];
}
function level_for(int $ap): int { $l = 1; foreach (build_data()['levels'] as $n => $total) if ($ap >= $total) $l = (int)$n; return $l; }
function playstyle_slots(int $ap): int { $l = level_for($ap); return count(array_filter(build_data()['playstyle_slots'], fn($n) => $l >= $n)); }
// Taller or heavier shifts some attributes in the match. One point per 4cm or 8kg from the archetype's starting body.
function body_shift(array $a, int $cm, int $kg): array {
    [, , , , $h0, $w0] = $a['body']; $h = ($cm <=> $h0) * (int)ceil(abs($cm - $h0) / 4); $w = ($kg <=> $w0) * (int)ceil(abs($kg - $w0) / 8);
    if (isset($a['attributes']['GK Diving'])) return ['GK Diving' => $h - $w, 'GK Reflexes' => $h - $w, 'Sprint Speed' => $h - $w, 'Strength' => $h + $w, 'GK Handling' => $w - $h, 'Acceleration' => -$h - $w];
    return ['Jumping' => $h + $w, 'Sprint Speed' => $h - $w, 'Strength' => $h + $w, 'Acceleration' => -$h - $w, 'Agility' => -$h - $w, 'Balance' => $w - $h];
}
function accelerate(int $cm, int $acc, int $agi, int $str): string {
    if ($cm <= 182 && $agi >= 65 && $agi - $str >= 10 && $acc >= 80) return 'Explosive';
    return $cm >= 185 && $str >= 65 && $str - $agi >= 4 && $acc >= 40 ? 'Lengthy' : 'Controlled';
}
// The body closest to the starting one that gives the run type we want for the position
function suggest_body(array $a, string $pos, array $val): array {
    [$h1, $h2, $w1, $w2, $h0, $w0] = $a['body']; $want = in_array(build_position($pos), ['CB'], true) ? 'Lengthy' : ($pos === 'GK' ? '' : 'Explosive'); $best = null;
    if ($pos === 'GK') return [$h2, $w0, 'Controlled'];
    for ($h = $h1; $h <= $h2; $h++) for ($w = $w1; $w <= $w2; $w++) {
        $s = body_shift($a, $h, $w); $far = abs($h - $h0) / 4 + abs($w - $w0) / 8;
        if (accelerate($h, $val['Acceleration'] + $s['Acceleration'], $val['Agility'] + $s['Agility'], $val['Strength'] + $s['Strength']) === $want && $far <= 2.5 && (!$best || $far < $best[3])) // never an extreme body just for the label
            $best = [$h, $w, $want, $far];
    }
    return $best ? array_slice($best, 0, 3) : [$h0, $w0, accelerate($h0, $val['Acceleration'], $val['Agility'], $val['Strength'])];
}
function archetypes_for(string $pos): array { return array_keys(array_filter(build_data()['archetypes'], fn($a) => in_array($pos, $a['positions'], true))); }
