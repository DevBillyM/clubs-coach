<?php
// Takes the stream one piece at a time and works out where each match starts and ends.
class MatchFinder {
    public bool $justStarted = false;
    private ?array $game = null; private int $quiet = 0; private ?float $clock = null;

    public function open(): bool { return $this->game !== null; }
    public function score(): ?array { return $this->game['score'] ?? null; }
    public function pieces(): array { return $this->game['pieces'] ?? []; }

    // Returns any matches that finished in this piece
    public function add(array $piece, array $res, array $names): array {
        $this->justStarted = false; $done = []; $events = $spots = []; $score = null; $len = $piece['len'];
        read_scan($res, $names, 0, $len, $events, $spots, $score);
        $playing = ($res['playing'] ?? false) === true; $clock = is_numeric($res['clock'] ?? null) ? (float)$res['clock'] : null; $marks = [];
        foreach ((array)($res['markers'] ?? []) as $m) if (is_array($m) && in_array($m['type'] ?? '', ['kick_off', 'full_time'], true) && ($t = seconds($m['t'] ?? null)) !== null) $marks[] = [min($t, $len), $m['type']];
        sort($marks);
        // The clock jumping back means a new match, even if nobody spotted the kick-off
        if ($this->game && $clock !== null && $this->clock !== null && $clock < $this->clock - 25 && !array_filter($marks, fn($m) => $m[1] === 'kick_off')) array_unshift($marks, [0.0, 'kick_off']);
        $from = 0.0;
        foreach ($marks as [$t, $type]) {
            if ($type === 'full_time' && $this->game) { $this->keep($piece, $events, $spots, $score, $from, $t); $done[] = $this->close(); $from = $t; }
            if ($type === 'kick_off') {
                if ($this->game && $this->clock !== null && $this->clock < 5) continue; // same kick-off seen twice
                if ($this->game) { $this->keep($piece, $events, $spots, null, $from, $t); $done[] = $this->close(); }
                $this->start(); $from = $t;
            }
        }
        $ended = $marks && end($marks)[1] === 'full_time';
        if (!$this->game && $playing && !$ended) $this->start(); // joined part way through
        if ($this->game) {
            $this->keep($piece, $events, $spots, $score, $from, $len);
            $this->quiet = $playing ? 0 : $this->quiet + 1; if ($clock !== null) $this->clock = $clock;
            if ($this->quiet >= 4) $done[] = $this->close(); // back in the menus for a few minutes
        }
        return array_values(array_filter($done));
    }
    public function missed(array $piece): void { // Gemini couldn't look at this one, so the full review will watch the match again
        if ($this->game) { $this->game['pieces'][] = $piece; $this->game['length'] += $piece['len']; $this->game['complete'] = false; }
    }
    public function end(): array { return array_values(array_filter([$this->game ? $this->close() : null])); }

    private function start(): void { $this->game = ['pieces' => [], 'length' => 0.0, 'events' => [], 'spots' => [], 'score' => null, 'complete' => true]; $this->quiet = 0; $this->clock = null; $this->justStarted = true; }
    private function close(): ?array { $g = $this->game; $this->game = null; $this->clock = null; return $g && $g['length'] >= 100 && ($g['events'] || !$g['complete']) ? $g : null; } // anything shorter is a false start
    private function keep(array $piece, array $events, array $spots, ?array $score, float $from, float $to): void {
        $g = &$this->game; $last = end($g['pieces']); $again = $last && $last['file'] === $piece['file']; $base = $g['length'] - ($again ? $piece['len'] : 0);
        foreach ($events as $e) if ($e['t'] >= $from && $e['t'] <= $to) { $e['t'] += $base; $g['events'][] = $e; }
        foreach ($spots as $n => $s) $g['spots'][$n] = array_merge($g['spots'][$n] ?? [], $s);
        if ($score) $g['score'] = $score;
        if (!$again) { $g['pieces'][] = $piece; $g['length'] += $piece['len']; }
    }
}
