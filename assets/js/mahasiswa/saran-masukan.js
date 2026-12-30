// Penghitung panjang judul dan isi masukan menggunakan karakter Unicode.
// Penghitung mengikuti batas karakter Unicode di validasi PHP.
(() => {
  const isi = document.getElementById('isi-masukan');
  const hitung = document.getElementById('sm-count');
  const form = document.getElementById('form-masukan');
  const tombol = form.querySelector('button[type="submit"]');
  const perbarui = () => {
    const panjang = Array.from(isi.value.replace(/\r\n/g, '\n')).length;
    hitung.textContent = `${panjang} / 1000`;
    hitung.classList.toggle('sm-limit', panjang >= 1000);
  };
  isi.addEventListener('input', perbarui);
  form.addEventListener('submit', () => { tombol.disabled = true; });
  window.addEventListener('pageshow', () => { tombol.disabled = false; perbarui(); });
  perbarui();
})();
