// Editor catatan singkat dan pembaruan indikator kehadiran teman secara berkala.
(() => {
  const editor = document.querySelector('#editor-catatan');
  if (!editor) return;

  const form = editor.querySelector('form');
  const isi = form.elements.catatan;
  const jumlah = editor.querySelector('output');
  // Penghitung catatan memperbarui jumlah karakter dan kondisi tombol sesuai batas input.
  function hitung() {
    const panjang = Array.from(isi.value).length;
    jumlah.value = panjang + '/20';
    jumlah.classList.toggle('berlebih', panjang > 20);
    isi.setCustomValidity(panjang > 20 ? window.sehatiT('Catatan maksimal 20 karakter.') : '');
  }
  isi.addEventListener('input', hitung);
  let pemicuCatatan;
  // Editor dibuka dengan nilai catatan saat ini; pemicu disimpan untuk mengembalikan fokus.
  function bukaEditor(pemicu, reset = true) {
    if (editor.open || document.querySelector('dialog:modal')) return;
    pemicuCatatan = pemicu || document.querySelector('[data-buka-catatan]');
    if (reset) form.reset();
    hitung();
    editor.showModal();
    isi.focus();
  }
  if (typeof editor.showModal === 'function') {
    for (const pemicu of document.querySelectorAll('[data-buka-catatan]')) {
      pemicu.addEventListener('click', (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        bukaEditor(pemicu);
      });
    }
    editor.querySelector('.ps-batal').addEventListener('click', (event) => {
      event.preventDefault();
      editor.close();
    });
    editor.addEventListener('click', (event) => {
      if (event.target !== editor) return;
      const area = editor.getBoundingClientRect();
      if (event.clientX < area.left || event.clientX > area.right || event.clientY < area.top || event.clientY > area.bottom) editor.close();
    });
    editor.addEventListener('close', () => {
      if (!editor.open && pemicuCatatan?.isConnected) pemicuCatatan.focus({ preventScroll: true });
    });
    if (editor.open) {
      editor.removeAttribute('open');
      bukaEditor(null, false);
      history.replaceState(null, '', editor.querySelector('.ps-batal').href);
    }
  }

  // Perbarui titik semua teman dari aktivitas asli, termasuk ketika hanya membuka kotak masuk.
  const titik = document.querySelectorAll('[data-teman-status]');
  const label = document.querySelector('[data-teks-status]');
  let sedangMemuat = false;
  let sesiBerakhir = false;
  // Polling kehadiran mengirim token dan aksi ke server, lalu memperbarui indikator teman dari respons JSON.
  async function perbaruiStatus() {
    if (sesiBerakhir || document.hidden || sedangMemuat) return;
    sedangMemuat = true;
    try {
      const hasil = await fetch('pesan.php', {
        method: 'POST',
        body: new URLSearchParams({ aksi: 'kehadiran', csrf_token: form.elements.csrf_token.value })
      });
      if (hasil.status === 401 || hasil.status === 403) { sesiBerakhir = true; return; }
      if (!hasil.ok || !hasil.headers.get("content-type")?.includes("application/json")) return;
      const daftar = await hasil.json();
      for (const ikon of titik) {
        const status = daftar[ikon.dataset.temanStatus] || 'Tidak aktif';
        if (ikon.dataset.status === status) continue;
        ikon.dataset.status = status;
        ikon.title = window.sehatiT(status);
        ikon.setAttribute('aria-label', window.sehatiT(status));
      }
      if (label) label.textContent = window.sehatiT(daftar[label.dataset.teksStatus] || 'Tidak aktif');
    } catch {
      // Kegagalan jaringan sementara ditangani pada siklus sinkronisasi berikutnya.
    } finally {
      sedangMemuat = false;
    }
  }
  perbaruiStatus();
  window.setInterval(perbaruiStatus, 15000);
  document.addEventListener('visibilitychange', perbaruiStatus);
})();
