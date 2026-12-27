"""Squad analysis. Reads events as JSON on stdin, writes insights as JSON on stdout.
PHP does the MySQL in and out (inc/insights.php), so this needs nothing but Python 3.8 or newer.

Pitch: x runs 0 (our goal) to 100 (theirs), y runs 0 (left) to 100 (right).
"""
import json
import math
import sys
from collections import defaultdict

COLS, ROWS = 12, 8
ON_BALL = ("pass", "dribble", "hold_up", "cross")


def cell(x, y):
    return min(COLS - 1, int(x / 100 * COLS)) * ROWS + min(ROWS - 1, int(y / 100 * ROWS))


def centre(c):
    return (c // ROWS + 0.5) * 100 / COLS, (c % ROWS + 0.5) * 100 / ROWS


def goal_chance(x, y):
    """Chance a shot from here scores: closer and more central is better."""
    dx, dy = (100 - x) * 1.05, (y - 50) * 0.68
    dist = math.hypot(dx, dy)
    angle = abs(math.atan2(7.32 * dx, dx * dx + dy * dy - 13.4)) if dist > 3.7 else math.pi
    return 1 / (1 + math.exp(1.1 + 0.11 * dist - 1.4 * angle))


def threat_map(events):
    """Expected threat: how likely having the ball in each zone is to end in a goal soon.
    Starts from sensible football assumptions, then shifts towards what this squad actually does."""
    n = COLS * ROWS
    shots, moves, landed = [0.0] * n, [0.0] * n, [defaultdict(float) for _ in range(n)]
    for e in events:
        if e["fx"] is None:
            continue
        c = cell(e["fx"], e["fy"])
        if e["type"] == "shot":
            shots[c] += 1
        elif e["type"] in ON_BALL:
            moves[c] += 1
            if e["outcome"] == "kept" and e["tx"] is not None:
                landed[c][cell(e["tx"], e["ty"])] += 1
    prior = 25  # how many made-up actions each zone starts with
    p_shot, p_goal, where = [], [], []
    for c in range(n):
        x, y = centre(c)
        g = goal_chance(x, y)
        p_goal.append(g)
        base = min(0.75, max(0.0, (x - 62) / 38) ** 2 * (1 - abs(y - 50) / 70))
        p_shot.append((base * prior + shots[c]) / (prior + shots[c] + moves[c]))
        w = {}
        for d in range(n):
            a, b = centre(d)
            far = math.hypot((a - x) * 1.05, (b - y) * 0.68)
            if far < 45:
                w[d] = math.exp(-far / 14) * (1.25 if a > x else 1.0)
        total = sum(w.values())
        keep = 0.86 - 0.22 * (x / 100) ** 2  # harder to keep it the closer you get
        row = {d: v / total * keep * prior for d, v in w.items()}
        for d, v in landed[c].items():
            row[d] = row.get(d, 0) + v
        where.append({d: v / (prior + moves[c]) for d, v in row.items()})
    value = [0.0] * n
    for _ in range(12):
        value = [p_shot[c] * p_goal[c] + (1 - p_shot[c]) * sum(p * value[d] for d, p in where[c].items()) for c in range(n)]
    return value


def action_value(e, value):
    """What one action was worth. Losing it costs what we had, plus what it hands to them."""
    if e["type"] not in ON_BALL or e["fx"] is None:
        return None
    here = value[cell(e["fx"], e["fy"])]
    if e["outcome"] == "kept" and e["tx"] is not None:
        return value[cell(e["tx"], e["ty"])] - here
    if e["outcome"] == "lost":
        x, y = (e["tx"], e["ty"]) if e["tx"] is not None else (e["fx"], e["fy"])
        return -here - value[cell(100 - x, 100 - y)]
    return None


def share(hits, total, prior, weight=12):
    """A rate pulled towards the squad's normal when there isn't much to go on, with a likely range."""
    a, b = hits + prior * weight, total - hits + (1 - prior) * weight
    m = a / (a + b)
    s = math.sqrt(a * b / ((a + b) ** 2 * (a + b + 1)))
    return {"value": round(m * 100), "low": round(max(0, m - 1.64 * s) * 100), "high": round(min(1, m + 1.64 * s) * 100), "from": total}


def trend(matches):
    """Is he really improving, or is it luck? Compares his latest matches with the ones before."""
    if len(matches) < 4:
        return {"label": "early", "chance": None}
    cut = max(2, len(matches) // 3)
    old, new = matches[:-cut], matches[-cut:]
    ok, on = sum(m[0] for m in old), sum(m[1] for m in old)
    nk, nn = sum(m[0] for m in new), sum(m[1] for m in new)
    if on < 15 or nn < 10:
        return {"label": "early", "chance": None}
    p, q = (ok + 1) / (on + 2), (nk + 1) / (nn + 2)
    s = math.sqrt(p * (1 - p) / (on + 2) + q * (1 - q) / (nn + 2))
    chance = 0.5 * (1 + math.erf((q - p) / s / math.sqrt(2)))
    label = "better" if chance > 0.85 else "worse" if chance < 0.15 else "steady"
    return {"label": label, "chance": round(chance * 100), "before": round(p * 100), "now": round(q * 100)}


def cause(e):
    """The one reason a loss is filed under, most telling first."""
    if e["called_by"] and e["called_by"] != e["player"]:
        return "forced"
    if e["missed"]:
        return "ignored"
    if e["type"] == "dribble":
        return "dribble"
    if e["close"] >= 2:
        return "pressure"
    if e["type"] == "cross":
        return "cross"
    if e["direction"] == "forward":
        return "forward"
    return "loose"


def analyse(data):
    events = data["events"]
    value = threat_map(events)
    names = {p["id"]: p["name"] for p in data["players"]}
    by_id = defaultdict(list)
    for e in events:
        e["value"] = action_value(e, value)
        if e["pid"]:
            by_id[e["pid"]].append(e)
    decided = [e for e in events if e["type"] in ON_BALL and e["outcome"] in ("kept", "lost")]
    norm = (sum(e["outcome"] == "kept" for e in decided) + 7) / (len(decided) + 10)

    players = {}
    for pid, ev in by_id.items():
        order = sorted({e["review"] for e in ev})
        ball = [e for e in ev if e["type"] in ON_BALL and e["outcome"] in ("kept", "lost")]
        worth = [e["value"] for e in ev if e["value"] is not None]
        mins = max(1.0, sum(data["minutes"].get(str(r), 0) for r in order))
        cost = defaultdict(lambda: [0, 0.0, 0])
        for e in ball:
            if e["outcome"] == "lost":
                c = cost[cause(e)]
                c[0] += 1
                # goals and chances it led to weigh more than where it was lost
                c[1] += -(e["value"] or -0.02) + {"goal": 0.5, "chance": 0.12}.get(e["cost"], 0)
                c[2] += e["cost"] != "none"
        total = sum(c[1] for c in cost.values()) or 1
        thirds = [[0, 0], [0, 0], [0, 0]]
        for e in ball:
            length = data["minutes"].get(str(e["review"]), 0) * 60
            if length >= 480:  # only full matches say anything about tiring
                k = thirds[min(2, int(e["t"] / length * 3))]
                k[0] += e["outcome"] == "kept"
                k[1] += 1
        n = max(1, len(ev))
        passes = [e for e in ev if e["type"] == "pass"]
        kinds = lambda *t: sum(e["type"] in t for e in ev)
        calls = [e for e in ev if e["type"] == "call"]
        clip = lambda v: max(0, min(100, round(v)))
        players[pid] = {
            "name": names.get(pid, ""),
            "matches": len(order),
            "keeps": share(sum(e["outcome"] == "kept" for e in ball), len(ball), norm),
            "threat": round(sum(worth) * 100 / mins * 15, 1) if len(worth) >= 5 else None,
            "threat_actions": len(worth),
            "trend": trend([(sum(e["outcome"] == "kept" for e in ball if e["review"] == r), sum(e["review"] == r for e in ball)) for r in order]),
            "costs": [{"why": k, "times": c[0], "share": round(c[1] / total * 100), "hurt": c[2]} for k, c in sorted(cost.items(), key=lambda i: -i[1][1])][:3],
            "tiring": [round(a / b * 100) if b >= 6 else None for a, b in thirds],
            "style": {
                "Involved": clip(len(ball) / mins * 15 / 25 * 100),
                "Direct": clip(sum(e["direction"] == "forward" for e in passes) / max(1, len(passes)) * 125),
                "Runs with it": clip(kinds("dribble", "hold_up") / max(1, len(ball)) * 200),
                "Defends": clip(kinds("tackle", "interception", "press", "recovery", "clearance") / n * 250),
                "Goes for goal": clip(kinds("shot", "cross") / n * 500),
                "Vocal": clip(len(calls) / n * 250),
            } if len(ev) >= 12 else None,
        }

    pairs = defaultdict(lambda: [0, 0, 0.0])
    known = {v.lower(): k for k, v in names.items()}
    for e in decided:
        a, b = e["pid"], known.get((e["to_player"] or "").lower())
        if e["type"] in ("pass", "cross") and a and b and a != b:
            p = pairs[tuple(sorted((a, b)))]
            p[0] += 1
            p[1] += e["outcome"] == "kept"
            p[2] += e["value"] or 0
    links = [{"a": a, "b": b, "passes": p[0], "kept": round((p[1] + norm * 6) / (p[0] + 6) * 100), "threat": round(p[2] * 100, 1)} for (a, b), p in pairs.items() if p[0] >= 3]
    links.sort(key=lambda l: -l["passes"])
    return {"players": players, "links": links[:15], "map": [round(v * 100, 2) for v in value], "cols": COLS, "rows": ROWS, "events": len(events)}


if __name__ == "__main__":
    json.dump(analyse(json.load(sys.stdin)), sys.stdout)
