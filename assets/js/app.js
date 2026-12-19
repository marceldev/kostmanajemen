// Sidebar mobile
const sb = document.getElementById('sidebar'), bd = document.getElementById('backdrop');
document.getElementById('menuBtn')?.addEventListener('click', () => { sb.classList.toggle('open'); bd.classList.toggle('show'); });
bd?.addEventListener('click', () => { sb.classList.remove('open'); bd.classList.remove('show'); });

// Konfirmasi sebelum aksi berbahaya: <form data-confirm="Pesan">
document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', ev => {
  if (!confirm(f.dataset.confirm)) ev.preventDefault();
}));

// Mengisi modal edit dari atribut data-row (JSON): <button data-bs-target="#modal" data-row='{"id":1}'>
document.querySelectorAll('[data-row]').forEach(btn => btn.addEventListener('click', () => {
  const modal = document.querySelector(btn.dataset.bsTarget), row = JSON.parse(btn.dataset.row);
  modal.querySelectorAll('[name]').forEach(el => {
    if (el.type === 'file' || el.name === 'csrf') return;
    el.value = row[el.name] ?? '';
  });
  const t = modal.querySelector('.modal-title'); if (t && btn.dataset.title) t.textContent = btn.dataset.title;
}));
// Reset modal saat tombol "tambah" ditekan
document.querySelectorAll('[data-reset]').forEach(btn => btn.addEventListener('click', () => {
  const modal = document.querySelector(btn.dataset.bsTarget);
  modal.querySelectorAll('[name]').forEach(el => { if (el.type !== 'file' && el.name !== 'csrf' && el.type !== 'hidden') el.value = el.dataset.default ?? ''; else if (el.name === 'id') el.value = ''; });
  const t = modal.querySelector('.modal-title'); if (t && btn.dataset.title) t.textContent = btn.dataset.title;
}));
