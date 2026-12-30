// Penghitung panjang isian dan penampil kata sandi pada pengaturan mahasiswa.
// Penghitung karakter dan tombol lihat sandi; validasi utama tetap di server.
document.querySelectorAll('.pt-count[data-hitung]').forEach(counter => {
  const field = document.getElementById(counter.dataset.hitung);
  if (!field) return;
  const update = () => { counter.textContent = `${Array.from(field.value).length} / ${field.maxLength}`; };
  field.addEventListener('input', update); update();
});
document.querySelectorAll('.pt-eye[data-sandi]').forEach(button => {
  const field = document.getElementById(button.dataset.sandi);
  if (!field) return;
  const label = button.getAttribute('aria-label').replace(/^Tampilkan /, '');
  button.hidden = false;
  button.addEventListener('click', () => {
    const tampil = field.type === 'password';
    field.type = tampil ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(tampil));
    button.setAttribute('aria-label', `${tampil ? window.sehatiT('Sembunyikan') : window.sehatiT('Tampilkan')} ${label}`);
    button.querySelector('.pt-eye-slash').toggleAttribute('hidden', !tampil);
  });
});
