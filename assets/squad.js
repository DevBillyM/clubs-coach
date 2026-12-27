document.querySelector('#copyInvite').onclick = async e => {
  const i = document.querySelector('.invite input'); i.select();
  try { await navigator.clipboard.writeText(i.value); e.target.textContent = 'Link copied'; } catch { document.execCommand('copy'); e.target.textContent = 'Link copied'; }
};
document.querySelectorAll('form[data-ask]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.ask)) e.preventDefault(); }));
