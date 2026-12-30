// Menu tindakan postingan dan dialog konfirmasi; data postingan diteruskan dari atribut tautan ke formulir.
(() => {
  // Saat menu ditutup, kembalikan tampilan awal ke satu pilihan Laporkan.
  document.addEventListener('toggle', (event) => {
    const menu = event.target;
    if (!menu.matches?.('.pilihan-publik') || menu.open) return;
    const laporan = menu.querySelector('.lapor-dalam');
    if (laporan) laporan.open = false;
  }, true);
  let pemicu;
  function tutupMenu(tautan) {
    const menu = tautan.closest('.pilihan-postingan');
    menu.open = false;
    return menu.querySelector('summary');
  }
  // Klik pada opsi mengisi ID postingan ke formulir dialog dan mengelola pembukaan serta penutupan dialog.
  document.addEventListener('click', (event) => {
    if (event.ctrlKey || event.shiftKey || event.altKey || event.metaKey) return;
    const tautan = event.target.closest('a');
    if (!tautan) return;
    if (tautan.dataset.opsi) {
      const dialog = document.getElementById('opsi-' + tautan.dataset.opsi);
      if (!dialog || typeof dialog.showModal !== 'function') return;
      event.preventDefault();
      const form = dialog.querySelector('form');
      form.reset();
      form.elements.namedItem('id').value = tautan.dataset.id;
      for (const teks of dialog.querySelectorAll('[data-dampak]')) {
        teks.hidden = teks.dataset.dampak !== (tautan.dataset.akar === '1' ? 'akar' : 'lanjutan');
      }
      pemicu = tutupMenu(tautan);
      dialog.showModal();
      dialog.querySelector('.opsi-batal').focus();
    } else if (tautan.hasAttribute('data-batal-opsi')) {
      const dialog = tautan.closest('dialog');
      if (typeof dialog.close !== 'function') return;
      event.preventDefault();
      dialog.close();
    }
  });
  for (const dialog of document.querySelectorAll('.opsi-dialog')) {
    dialog.addEventListener('close', () => {
      pemicu?.focus({ preventScroll: true });
    });
    if (dialog.open && typeof dialog.showModal === 'function') {
      const id = dialog.querySelector('form').elements.namedItem('id').value;
      pemicu = document.getElementById('postingan-' + id)?.querySelector('.pilihan-postingan > summary');
      dialog.removeAttribute('open');
      dialog.showModal();
      dialog.querySelector('.opsi-batal').focus();
      history.replaceState(history.state, '', dialog.querySelector('[data-batal-opsi]').href);
    }
  }
})();

// Formulir penghapusan komentar dan balasan menyimpan pesan konfirmasi pada atribut data.
// Konfirmasi berlangsung sebelum penanda pengiriman dipasang, sehingga pembatalan tidak mengunci formulir.
document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-konfirmasi') || event.defaultPrevented) return;
  if (!window.confirm(form.dataset.konfirmasi)) event.preventDefault();
}, true);
