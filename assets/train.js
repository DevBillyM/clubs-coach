const box = document.getElementById('trainer');
if (box) {
  const drills = [...box.querySelectorAll('.drill')]; let at = 0, right = 0;
  const count = () => { document.getElementById('count').textContent = `${at + 1} of ${drills.length}`; };
  drills.forEach((d, i) => {
    const v = d.querySelector('video'), play = d.querySelector('.play'), opts = d.querySelector('.options'), after = d.querySelector('.after'); let asked = 0, done = false;
    const ask = () => { if (!asked) { asked = performance.now(); v.pause(); opts.hidden = false; } };
    play.onclick = () => { play.hidden = true; if (done) v.currentTime = 0; v.play().catch(ask); };
    v.addEventListener('timeupdate', () => { if (!done && v.currentTime >= +d.dataset.pause) ask(); });
    v.addEventListener('ended', () => { ask(); play.textContent = 'Play it again'; play.hidden = !done; });
    v.addEventListener('error', () => { play.hidden = true; ask(); });
    opts.onclick = async e => {
      const b = e.target.closest('button'); if (!b || done) return; done = true;
      [...opts.children].forEach(x => x.disabled = true);
      try {
        const r = await (await fetch('train.php', { method: 'POST', body: new URLSearchParams({ moment: d.dataset.id, pick: b.dataset.n, ms: Math.round(performance.now() - asked) }) })).json();
        if (r.error) throw new Error(r.error);
        opts.children[r.best].classList.add('yes'); if (!r.right) b.classList.add('no'); right += r.right;
        d.querySelector('.verdict').textContent = r.right ? `Good read. Back in ${r.days} ${r.days === 1 ? 'day' : 'days'}.` : `Better option: ${opts.children[r.best].textContent}. You'll see this one again soon.`;
        d.querySelector('.why').textContent = r.why; d.querySelector('.next').textContent = r.next; d.querySelector('.pressit').innerHTML = r.button; // built by our own server from a fixed list
        after.hidden = false; v.play().catch(() => { });
      } catch { done = false; [...opts.children].forEach(x => x.disabled = false); d.querySelector('.verdict').textContent = 'That answer didn\'t save. Pick again.'; after.hidden = false; after.querySelector('.on').hidden = true; return; }
      after.querySelector('.on').hidden = false;
    };
    d.querySelector('.on').onclick = () => {
      v.pause(); d.hidden = true; at++;
      if (at < drills.length) { drills[at].hidden = false; const n = drills[at + 1]?.querySelector('video'); if (n) n.preload = 'auto'; count(); drills[at].querySelector('.play').focus(); return; }
      document.getElementById('count').hidden = true; document.getElementById('finished').hidden = false; document.getElementById('score').textContent = `${right} of ${drills.length} right`;
      document.getElementById('scoreText').textContent = right === drills.length ? 'Full marks. Now do it when someone\'s closing you down.' : 'The ones you missed come back tomorrow or sooner.';
    };
  });
  count();
}
