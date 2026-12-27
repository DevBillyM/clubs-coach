// Player rows and the line-up pitch, shared by the review, squad and live pages
const $ = s => document.querySelector(s), rows = $('#rows');
const spot = { GK:[50,4], RB:[84,24], CB:[50,19], LB:[16,24], CDM:[50,37], CM:[50,50], CAM:[50,65], RM:[84,52], LM:[16,52], RW:[84,78], LW:[16,78], ST:[50,88] };
const colours = { red:'#e5383b', blue:'#2f6fed', yellow:'#ffd21f', green:'#35c46a', orange:'#ff8a1f', purple:'#8b5cf6', pink:'#f472b6', cyan:'#38bdf8' };
const val = (row, k) => row.querySelector(`[data-k=${k}]`).value.trim();

// Line-up pitch: shows everyone as you type them in
function drawPitch() {
  const g = $('.lineup .dots'); if (!g) return;
  const seen = {}, all = [...rows.children].filter(r => val(r, 'name'));
  g.replaceChildren(...all.map(r => {
    const p = val(r, 'position'), total = all.filter(o => val(o, 'position') === p).length, n = seen[p] = (seen[p] || 0) + 1;
    const x = spot[p][0] + (n - (total + 1) / 2) * 28, y = 100 - spot[p][1];
    const el = document.createElementNS('http://www.w3.org/2000/svg', 'g');
    el.setAttribute('transform', `translate(${x * 6.8} ${y * 10.5})`);
    el.innerHTML = `<circle r="22" fill="${colours[val(r, 'arrow')] || '#fff'}"/><text y="56"></text>`;
    el.lastChild.textContent = val(r, 'name').slice(0, 14);
    return el;
  }));
}
rows.addEventListener('input', drawPitch);
rows.addEventListener('click', e => { if (e.target.matches('.remove') && rows.children.length > 1) { e.target.parentNode.remove(); drawPitch(); } });
$('#add').onclick = () => {
  const max = +(document.querySelector('form[data-max]')?.dataset.max || 11);
  if (rows.children.length >= max) return showError(`${max} players at most.`);
  const r = rows.lastElementChild.cloneNode(true);
  r.querySelectorAll('input,select[data-k=arrow]').forEach(i => i.value = i.dataset.k === 'id' ? '0' : '');
  const n = Date.now(); r.querySelectorAll('[name]').forEach(i => i.name = i.name.replace(/\[\d+\]/, `[${n}]`));
  rows.append(r); r.querySelector('input').focus();
};
drawPitch();

function showError(m) { const e = $('#error'); e.textContent = m; e.hidden = !m; if (m) e.scrollIntoView({ block: 'center' }); }
