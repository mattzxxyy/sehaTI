// PHP menandai pengumuman tujuan dengan kelas pg-tujuan setelah memvalidasi tautan notifikasi.
// Setelah halaman selesai dimuat, fokus dan posisi gulir diarahkan ke pengumuman tersebut.
window.addEventListener('load', () => {
  const tujuan = document.querySelector('.pg-card.pg-tujuan');
  if (!tujuan) return;
  tujuan.focus({ preventScroll: true });
  tujuan.scrollIntoView({ block: 'center', behavior: 'auto' });
});
