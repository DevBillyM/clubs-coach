const byId = id => document.getElementById(id), form = byId('liveForm'), live = byId('live');
if (form) form.onsubmit = async e => {
  e.preventDefault(); const go = byId('go'), err = byId('error'); go.disabled = true; err.hidden = true;
  try { const d = await (await fetch('live.php', { method: 'POST', body: new FormData(form) })).json(); if (d.url) return location.href = d.url; throw new Error(d.error); }
  catch (x) { err.textContent = x.message || 'Something went wrong. Check XAMPP is running and go again.'; err.hidden = false; }
  go.disabled = false;
};
if (live) {
  const id = live.dataset.id, feed = byId('feed'), talk = byId('talk'), stop = byId('stop'); let last = 0, loud = false, first = true;
  const add = f => {
    feed.querySelector('.none')?.remove();
    const li = document.createElement('li'); li.className = f.kind;
    const t = document.createElement('time'), p = document.createElement('p'); t.textContent = f.at;
    if (f.player) { const b = document.createElement('b'); b.textContent = f.player + ' '; p.append(b); }
    p.append(f.body); li.append(t, p); feed.prepend(li);
    if (loud && !first && (f.kind === 'tip' || f.kind === 'match')) speechSynthesis.speak(new SpeechSynthesisUtterance(`${f.player ? f.player + '. ' : ''}${f.body}`));
  };
  const look = async () => {
    let on = true;
    try {
      const d = await (await fetch(`live.php?do=status&id=${id}&after=${last}`)).json();
      on = ['queued', 'running', 'stopping'].includes(d.status);
      if (d.step) byId('step').textContent = d.step;
      byId('error').textContent = d.error; byId('error').hidden = !d.error;
      d.feed.forEach(f => { last = +f.id; add(f); }); first = false;
      if (d.games.length) byId('games').replaceChildren(...d.games.map(g => { const li = document.createElement('li'), a = document.createElement('a'), s = document.createElement('span'); a.href = g.url; a.textContent = g.title; s.textContent = g.state; li.append(a, s); return li; }));
      if (!on && stop) { live.querySelector('h1').textContent = 'Session finished'; stop.hidden = true; talk.hidden = true; }
      if (!on && d.games.every(g => g.state !== 'Being reviewed')) return;
    } catch { }
    setTimeout(look, 5000);
  };
  look();
  if (talk) talk.onclick = () => { loud = !loud; talk.setAttribute('aria-pressed', loud); talk.textContent = loud ? 'Stop reading tips' : 'Read tips out loud'; if (!loud) speechSynthesis.cancel(); };
  if (stop) stop.onclick = async () => { stop.disabled = true; stop.textContent = 'Stopping'; await fetch('live.php', { method: 'POST', body: new URLSearchParams({ do: 'stop', id }) }); };
}
