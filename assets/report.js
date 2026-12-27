const $ = s => document.querySelector(s), $$ = s => [...document.querySelectorAll(s)];
const post = (id, data) => fetch('action.php', { method: 'POST', body: new URLSearchParams({ id, ...data }) }).then(r => r.json());

// Waiting page
const wait = $('#waiting');
if (wait) {
  const id = wait.dataset.id;
  const look = async () => {
    try {
      const d = await (await fetch(`action.php?do=status&id=${id}`)).json();
      if (d.status === 'done') return location.reload();
      $('#bar').style.width = d.progress + '%';
      const stuck = d.status === 'failed' || d.stalled;
      $('#step').textContent = stuck ? 'Paused' : d.step || 'Getting started';
      $('#stuck').hidden = !stuck; $('#hint').hidden = stuck;
      $('#why').textContent = d.error || 'The review stopped part way. What it has done so far is saved.';
    } catch { }
    setTimeout(look, 3000);
  };
  $('#carry').onclick = async () => { $('#stuck').hidden = true; $('#step').textContent = 'Carrying on'; await post(id, { do: 'carry_on' }); };
  look();
}

const report = $('.report');
if (report) {
  const id = report.dataset.id;
  // Player tabs
  const tabs = $$('.tabs button');
  const open = (t, focus) => { tabs.forEach(x => { const on = x === t; x.setAttribute('aria-selected', on); x.tabIndex = on ? 0 : -1; document.getElementById(x.getAttribute('aria-controls')).hidden = !on; }); $$('video').forEach(v => v.pause()); if (focus) t.focus(); };
  tabs.forEach((t, i) => { t.onclick = () => open(t); t.onkeydown = e => { const d = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (d) open(tabs[(i + d + tabs.length) % tabs.length], true); }; });

  // Pause and pick
  $$('.quiz').forEach(q => {
    const v = q.querySelector('video'), play = q.querySelector('.play'), opts = q.querySelector('.options'), art = q.closest('.moment'), ans = art.querySelector('.answer'), said = ans.querySelector('.verdict');
    let done = false; const at = +q.dataset.pause;
    const ask = () => { if (done || v.currentTime < at) return; v.pause(); opts.hidden = false; };
    play.onclick = () => { play.hidden = true; if (done) v.currentTime = 0; v.play().catch(() => { opts.hidden = false; }); };
    v.addEventListener('timeupdate', ask); v.addEventListener('error', () => { play.hidden = true; opts.hidden = false; });
    v.addEventListener('ended', () => { play.textContent = 'Play it again'; play.hidden = false; if (!done) opts.hidden = false; });
    const show = text => { done = true; said.textContent = text; ans.hidden = false; q.querySelector('.skip').hidden = true; art.querySelector('h4').lastChild.textContent = ' ' + q.dataset.title; if (!play.hidden) play.textContent = 'Play the clip'; };
    opts.onclick = e => {
      const b = e.target.closest('button'); if (!b || done) return;
      const best = opts.children[+q.dataset.best], right = b === best;
      best.classList.add('yes'); if (!right) b.classList.add('no'); [...opts.children].forEach(x => x.disabled = true);
      show(right ? 'Good read. That was the one.' : `Better option: ${best.textContent}.`); v.play().catch(() => { });
    };
    q.querySelector('.skip').onclick = () => { v.pause(); opts.hidden = true; play.hidden = false; show(''); };
  });
  $$('.clip').forEach(b => b.onclick = () => { const v = Object.assign(document.createElement('video'), { src: b.dataset.src, controls: true, autoplay: true, muted: true, playsInline: true, className: 'popped' }); b.closest('.answer').append(v); b.remove(); });
  $$('.disagree').forEach(b => b.onclick = async () => {
    const m = b.closest('.moment'), d = await post(id, { do: 'disagree', moment: m.dataset.moment });
    m.classList.toggle('disputed', d.disputed); b.setAttribute('aria-pressed', d.disputed); b.textContent = d.disputed ? 'Marked as wrong. Undo' : 'Disagree';
  });
  $('#copy').onclick = async e => { try { await navigator.clipboard.writeText(location.href.split('#')[0]); e.target.textContent = 'Link copied'; } catch { prompt('Copy this link', location.href.split('#')[0]); } };
  const keep = $('#keep'); if (keep) keep.onclick = async () => { const d = await post(id, { do: 'add_to_squad' }); if (d.ok) location.reload(); else keep.textContent = d.error; };
  $('#mail').onsubmit = async e => {
    e.preventDefault(); const say = $('#mailed'), btn = e.target.querySelector('button'); btn.disabled = true; say.textContent = 'Sending';
    try { const d = await post(id, { do: 'email', email: $('#to').value }); say.textContent = d.error || 'Sent.'; } catch { say.textContent = "The email didn't send. Try again in a minute."; }
    btn.disabled = false;
  };
}
