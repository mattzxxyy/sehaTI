// Konfirmasi tindakan pertemanan yang menghapus atau menolak hubungan.
// Dialog konfirmasi digunakan untuk penolakan permintaan dan penghapusan hubungan agar tindakan tidak terjadi tanpa sengaja.
document.addEventListener('submit', function (event) {
  const pesan = event.target.dataset.konfirmasi;
  if (pesan && !window.confirm(pesan)) event.preventDefault();
});
