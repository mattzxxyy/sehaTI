// Interaksi login admin: tombol mata, validasi nama pengguna dan sandi, serta fokus pada isian yang salah.
// Interaksi yang sama dengan halaman login mahasiswa: lihat/sembunyikan kata sandi.
for (const tombol of document.querySelectorAll('[data-toggle-password]')) {
  tombol.addEventListener('click', () => {
    const input = document.getElementById(tombol.dataset.togglePassword);
    if (!input) return;
    const tampil = input.type === 'password';
    input.type = tampil ? 'text' : 'password';
    tombol.setAttribute('aria-pressed', String(tampil));
    tombol.setAttribute('aria-label', (tampil ? window.sehatiT('Sembunyikan ') : window.sehatiT('Tampilkan ')) + tombol.dataset.label);
    tombol.querySelector('.garis-mata')?.classList.toggle('d-none', !tampil);
  });
}

// Pesan validasi inline seperti login mahasiswa; pemeriksaan server tetap aslinya.
const formulir = document.querySelector('[data-auth-form="admin-login"]');
if (formulir) {
  const kolom = Array.from(formulir.querySelectorAll('[data-validasi]'));
  let sudahDicoba = false;
  formulir.noValidate = true;

  // Aturan isian menghasilkan pesan per kolom; pencocokan kredensial tetap dilakukan di PHP.
  function pesanError(input) {
    if (input.id === 'username' && !input.value.trim()) return window.sehatiT('Nama pengguna wajib diisi.');
    if (input.id === 'password' && !input.value) return window.sehatiT('Kata sandi wajib diisi.');
    return '';
  }

  // Hasil validasi menyelaraskan kelas visual, pesan, dan fokus isian pertama yang tidak valid.
  function periksa() {
    let pertama = null;
    kolom.forEach(input => {
      const pesan = pesanError(input);
      input.classList.toggle('is-invalid', Boolean(pesan));
      input.setAttribute('aria-invalid', String(Boolean(pesan)));
      const tampil = document.getElementById('pesan-' + input.id);
      if (tampil) {
        tampil.textContent = pesan;
        tampil.classList.toggle('d-block', Boolean(pesan));
      }
      if (pesan && !pertama) pertama = input;
    });
    return pertama;
  }

  formulir.addEventListener('submit', e => {
    sudahDicoba = true;
    const salah = periksa();
    if (salah) { e.preventDefault(); salah.focus(); }
  });
  kolom.forEach(input => input.addEventListener('input', () => {
    if (sudahDicoba) periksa();
  }));
}
