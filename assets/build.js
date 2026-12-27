const el = id => document.getElementById(id);
if (el('level')) {
  el('level').onchange = e => { if (e.target.value) el('ap').value = e.target.value; };
  el('ap').oninput = e => { const o = [...el('level').options].find(o => o.value === e.target.value); el('level').value = o ? o.value : ''; };
}
if (el('meBox')) el('meBox').onchange = e => { el('meVal').value = e.target.checked ? '1' : '0'; };

const built = el('built');
if (built) {
  const rules = JSON.parse(el('rules').textContent), rows = [...built.querySelectorAll('tr[data-k]')], total = +built.dataset.ap, extra = +built.dataset.extra;
  const point = (to, tier) => rules.prices.find(([max]) => to <= max)[1][tier];
  const cost = (from, to, tier) => { let c = 0; for (let v = from + 1; v <= to; v++) c += point(v, tier); return c; };
  const field = r => r.querySelector('input'), values = () => Object.fromEntries(rows.map(r => [r.dataset.k, +field(r).value]));
  const ft = (a, b) => Object.keys(b).every(k => a[k] >= b[k]);

  // Same body rules as body_shift() and accelerate() in inc/builds.php
  const shift = () => {
    const [, , , , h0, w0] = rules.body, cm = +el('cm').value, kg = +el('kg').value;
    const h = Math.sign(cm - h0) * Math.ceil(Math.abs(cm - h0) / 4), w = Math.sign(kg - w0) * Math.ceil(Math.abs(kg - w0) / 8);
    return rules.keeper ? { 'GK Diving': h - w, 'GK Reflexes': h - w, 'Sprint Speed': h - w, Strength: h + w, 'GK Handling': w - h, Acceleration: -h - w }
      : { Jumping: h + w, 'Sprint Speed': h - w, Strength: h + w, Acceleration: -h - w, Agility: -h - w, Balance: w - h };
  };
  const runType = (v, s) => {
    const cm = +el('cm').value, g = k => v[k] + (s[k] || 0), gap = g('Agility') - g('Strength');
    if (cm <= 182 && g('Agility') >= 65 && gap >= 10 && g('Acceleration') >= 80) return 'Explosive';
    return cm >= 185 && g('Strength') >= 65 && -gap >= 4 && g('Acceleration') >= 40 ? 'Lengthy' : 'Controlled';
  };

  function draw() {
    const v = values(), s = shift(); let spent = extra;
    rows.forEach(r => {
      const k = r.dataset.k, [tier, start, cap] = rules.attributes[k], now = v[k], was = +field(r).dataset.was, c = cost(start, now, tier), [less, more] = r.querySelectorAll('button');
      spent += c; less.disabled = now <= start; more.disabled = now >= cap;
      r.className = now > was ? 'up' : 'same';
      r.querySelector('.info').textContent = now > was ? `from ${was}, ${cost(was, now, tier)} AP` : now >= cap ? 'at its cap' : `next costs ${point(now + 1, tier)}`;
    });
    const left = total - spent;
    el('left').textContent = Math.abs(left); el('leftText').textContent = `${Math.abs(left) === 1 ? 'point' : 'points'} ${left < 0 ? 'over budget' : 'left'}`; el('purse').classList.toggle('over', left < 0);
    el('run').textContent = runType(v, s);
    const got = Object.keys(rules.styles).filter(n => ft(v, rules.styles[n])).sort((a, b) => (rules.best.indexOf(a) + 99) % 99 - (rules.best.indexOf(b) + 99) % 99);
    el('slots').textContent = got.length;
    el('styles').replaceChildren(...got.map(n => { const li = document.createElement('li'); li.textContent = n; if (rules.best.includes(n)) li.className = 'top'; return li; }));
    if (!got.length) { const li = document.createElement('li'); li.className = 'none'; li.textContent = 'None unlocked yet.'; el('styles').append(li); }
    const near = Object.keys(rules.styles).filter(n => !got.includes(n)).map(n => ({ n, need: Object.entries(rules.styles[n]).filter(([k, x]) => v[k] < x), possible: Object.entries(rules.styles[n]).every(([k, x]) => rules.attributes[k][2] >= x) }))
      .filter(x => x.possible).map(x => ({ ...x, c: x.need.reduce((t, [k, to]) => t + cost(v[k], to, rules.attributes[k][0]), 0) })).sort((a, b) => a.c - b.c)[0];
    el('nearly').textContent = near ? `Closest one left: ${near.n}, ${near.c} AP away (${near.need.map(([k, x]) => `${k} ${x}`).join(', ')}).` : '';
    const moved = Object.entries(s).filter(([, d]) => d);
    el('bodyText').textContent = moved.length ? 'In a match this body gives ' + moved.map(([k, d]) => `${d > 0 ? '+' : ''}${d} ${k}`).join(', ') + '.' : 'This is the starting body, so nothing shifts.';
    if (!rules.keeper && el('run').textContent === 'Controlled' && +el('cm').value <= 182) {
      const g = k => v[k] + (s[k] || 0), miss = [];
      if (g('Acceleration') < 80) miss.push(`${80 - g('Acceleration')} more Acceleration`); if (g('Agility') < 65) miss.push(`${65 - g('Agility')} more Agility`);
      const gap = g('Agility') - g('Strength'); if (gap < 10) miss.push(`Agility ${10 - gap} further above Strength`);
      el('bodyText').textContent += ` To run Explosive you need ${miss.join(' and ')}.`;
    }
    built.querySelectorAll('[data-spec]').forEach(r => { const on = ft(v, JSON.parse(r.dataset.spec)); r.querySelector('.yes').hidden = !on; const a = r.querySelector('a'); if (a) a.hidden = on; });
  }
  const set = (r, n) => { if (el('savedText')) el('savedText').textContent = ''; const [, start, cap] = rules.attributes[r.dataset.k]; field(r).value = Math.max(start, Math.min(cap, n || start)); draw(); };
  rows.forEach(r => {
    const [less, more] = r.querySelectorAll('button');
    less.onclick = () => set(r, +field(r).value - 1); more.onclick = () => set(r, +field(r).value + 1);
    field(r).onchange = e => set(r, parseInt(e.target.value, 10));
    field(r).onkeydown = e => { const d = { ArrowUp: 1, ArrowDown: -1 }[e.key]; if (d) { e.preventDefault(); set(r, +field(r).value + d); } };
  });
  el('cm').onchange = el('kg').onchange = draw;
  if (el('save')) el('save').onsubmit = async e => {
    e.preventDefault(); const say = el('savedText');
    if (el('purse').classList.contains('over')) { say.textContent = 'This build is over budget. Bring something down first.'; return; }
    const d = built.dataset, build = { type: d.type, pos: d.pos, player: +d.player, ap: total, extra, cm: +el('cm').value, kg: +el('kg').value, values: values() };
    try { const res = await (await fetch('build.php', { method: 'POST', body: new URLSearchParams({ name: el('name').value, build: JSON.stringify(build) }) })).json(); if (res.url) location.href = res.url; else say.textContent = res.error; }
    catch { say.textContent = 'That didn\'t save. Check your connection and press Save build again.'; }
  };
  draw();
}
