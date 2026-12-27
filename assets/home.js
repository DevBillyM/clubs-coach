// Video upload, in 5MB pieces
let uploading = null, job = 0;
const size = b => b > 1e9 ? (b / 1e9).toFixed(1) + 'GB' : Math.max(1, Math.round(b / 1e6)) + 'MB';
async function upload(file) {
  const mine = ++job, id = [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join('');
  $('#upload').value = ''; $('#source').value = ''; $('#dropTitle').textContent = file.name; showError('');
  let at = 0, fails = 0;
  while (at < file.size) {
    if (mine !== job) return;
    try {
      const res = await fetch(`upload.php?id=${id}&offset=${at}`, { method: 'POST', headers: { 'Content-Type': 'application/octet-stream' }, body: file.slice(at, at + 5e6) });
      const d = await res.json();
      if (d.error) throw Object.assign(new Error(d.error), { stop: true });
      if (d.size <= at) throw new Error(); at = d.size; fails = 0;
    } catch (e) {
      if (e.stop || ++fails > 4) { $('#dropSub').textContent = 'Upload stopped. Click to pick the file again.'; throw new Error(e.message && e.stop ? e.message : 'The upload lost connection. Add the video again.'); }
      await new Promise(r => setTimeout(r, 1500 * fails));
    }
    if (mine !== job) return;
    $('#fill').style.width = at / file.size * 100 + '%';
    $('#dropSub').textContent = at < file.size ? `${size(at)} of ${size(file.size)} added` : `${size(file.size)} added. Click to change it.`;
  }
  $('#upload').value = id;
}
function take(file) { if (file) { uploading = upload(file); uploading.catch(e => showError(e.message)); } }
$('#file').onchange = e => take(e.target.files[0]);
const drop = $('#drop');
addEventListener('dragover', e => e.preventDefault()); addEventListener('drop', e => e.preventDefault());
drop.addEventListener('dragover', () => drop.classList.add('over')); drop.addEventListener('dragleave', () => drop.classList.remove('over'));
drop.addEventListener('drop', e => { drop.classList.remove('over'); take(e.dataTransfer.files[0]); });
$('#source').addEventListener('input', e => { if (e.target.value && (uploading || $('#upload').value)) { job++; uploading = null; $('#upload').value = ''; $('#fill').style.width = 0; $('#dropTitle').textContent = 'Drop your video here'; $('#dropSub').textContent = 'or click to pick a file'; $('#file').value = ''; } });

$('#form').onsubmit = async e => {
  e.preventDefault(); showError(''); const go = $('#go'); go.disabled = true;
  try {
    if (uploading) { go.textContent = 'Finishing the upload'; await uploading; }
    go.textContent = 'Starting'; const f = new FormData($('#form'));
    const d = await (await fetch('start.php', { method: 'POST', body: f })).json();
    if (d.url) return location.href = d.url;
    throw new Error(d.error);
  } catch (err) { showError(err.message || 'Something went wrong. Check XAMPP is running and go again.'); }
  go.disabled = false; go.textContent = 'Review match';
};
