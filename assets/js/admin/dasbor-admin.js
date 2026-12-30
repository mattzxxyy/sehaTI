// Interaksi panel admin: penampil kata sandi dan penghitung panjang isian pada formulir.
(() => {
  document.querySelectorAll('[data-tampil-sandi]').forEach(tombol=>{
    const input=document.getElementById(tombol.dataset.tampilSandi); if(!input)return;
    tombol.addEventListener('click',()=>{ const tampil=input.type==='password'; input.type=tampil?'text':'password'; tombol.textContent=tampil?window.sehatiT('Sembunyikan'):window.sehatiT('Tampilkan'); tombol.setAttribute('aria-pressed',String(tampil)); });
  });
  document.querySelectorAll('[data-batal-ubah]').forEach(tombol=>tombol.addEventListener('click',()=>{ const detail=tombol.closest('details'); if(detail){tombol.closest('form')?.reset();detail.open=false;detail.querySelector('summary')?.focus();} }));
})();

// Penghitung karakter mengikuti batas input browser dan bekerja pada draf awal.
(() => {
  document.querySelectorAll('[data-hitung][data-maks]').forEach(counter => {
    const field = document.getElementById(counter.dataset.hitung);
    if (!field) return;
    const update = () => { counter.textContent = `${field.value.length} / ${counter.dataset.maks}`; };
    field.addEventListener('input', update);
    update();
  });
})();

// Konfirmasi penolakan hanya berlaku pada tombol yang membawa pesan konfirmasi.
// Tombol Setujui tetap mengikuti validasi identitas, sedangkan penolakan mempertahankan formnovalidate.
document.addEventListener('submit', (event) => {
  const tombol = event.submitter;
  if (!tombol?.hasAttribute('data-konfirmasi') || event.defaultPrevented) return;
  if (!window.confirm(tombol.dataset.konfirmasi)) event.preventDefault();
}, true);
