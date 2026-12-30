// Interaksi bersama formulir akun: validasi sesuai jenis formulir, penampil sandi, dan umpan balik per kolom.
// Tombol tampilkan sandi menyelaraskan jenis kolom, ikon mata, dan label aksesibilitas.
for (const tombol of document.querySelectorAll("[data-toggle-password]")) {
  tombol.addEventListener("click", () => {
    const kolom = document.getElementById(tombol.dataset.togglePassword);
    if (!kolom) return;

    const tampil = kolom.type === "password";
    kolom.type = tampil ? "text" : "password";
    tombol.setAttribute("aria-pressed", String(tampil));
    tombol.setAttribute(
      "aria-label",
      (tampil ? window.sehatiT("Sembunyikan ") : window.sehatiT("Tampilkan ")) + tombol.dataset.label,
    );
    tombol.querySelector(".garis-mata")?.classList.toggle("d-none", !tampil);
  });
}

// Aturan isian bergantung pada jenis formulir dan identitas kolom.
function pesanKesalahanAkun(kolom, jenisFormulir) {
  const nilai = kolom.value.trim();

  if (jenisFormulir === "admin-login") {
    if (kolom.id === "username" && !nilai) return window.sehatiT("Username wajib diisi.");
    if (kolom.id === "password" && !kolom.value)
      return window.sehatiT("Kata sandi wajib diisi.");
    return "";
  }

  switch (kolom.id) {
    case "nama":
      return nilai ? "" : "Nama lengkap wajib diisi.";
    case "nim":
      if (!nilai) return window.sehatiT("NIM wajib diisi.");
      if (!/^\d{9}$/.test(nilai))
        return window.sehatiT("Masukkan NIM yang terdiri dari 9 angka.");
      if (
        jenisFormulir !== "login" &&
        (Number(nilai) < 990000001 || Number(nilai) > 990000149)
      ) {
        return window.sehatiT("Gunakan NIM demo 990000001 sampai 990000149.");
      }
      return "";
    case "kom":
      return nilai ? "" : "Pilih KOM terlebih dahulu.";
    case "nomor_wa": {
      const nomor = nilai.replace(/[\s-]/g, "");
      return /^(?:08\d{8,11}|(?:\+?62)8\d{8,11})$/.test(nomor)
        ? ""
        : window.sehatiT("Masukkan nomor WhatsApp aktif yang diawali 08 atau +62.");
    }
    case "password":
      if (!nilai) return window.sehatiT("Kata sandi wajib diisi.");
      if (jenisFormulir === "daftar" && Array.from(kolom.value).length < 12)
        return window.sehatiT("Gunakan minimal 12 karakter.");
      if (
        jenisFormulir === "daftar" &&
        new TextEncoder().encode(kolom.value).length > 72
      )
        return window.sehatiT("Kata sandi terlalu panjang. Coba gunakan kata sandi yang lebih pendek.");
      return "";
    case "password_lama":
      return nilai ? "" : window.sehatiT("Kata sandi lama wajib diisi.");
    case "password_baru":
      if (Array.from(kolom.value).length < 12)
        return window.sehatiT("Gunakan minimal 12 karakter.");
      if (new TextEncoder().encode(kolom.value).length > 72)
        return window.sehatiT("Kata sandi terlalu panjang. Coba gunakan kata sandi yang lebih pendek.");
      if (kolom.value === document.getElementById("password_lama").value) {
        return window.sehatiT("Kata sandi baru harus berbeda dari kata sandi lama.");
      }
      return "";
    case "konfirmasi_password": {
      const sandi =
        document.getElementById("password_baru") ||
        document.getElementById("password");
      if (!kolom.value) return window.sehatiT("Konfirmasi kata sandi wajib diisi.");
      return kolom.value === sandi.value ? "" : "Kedua kata sandi belum sama.";
    }
    default:
      return "";
  }
}

const formulir = document.querySelector("[data-auth-form]");
if (formulir) {
  const daftarKolom = formulir.querySelectorAll("[data-validasi]");
  let pernahDikirim = false;
  formulir.noValidate = true;

  // Umpan balik per kolom dan penentuan kolom pertama yang perlu diperbaiki.
  function periksaFormulir() {
    let pertama = null;

    for (const kolom of daftarKolom) {
      const pesan = pesanKesalahanAkun(kolom, formulir.dataset.authForm);
      const salah = Boolean(pesan);
      kolom.classList.toggle("is-invalid", salah);
      kolom.setAttribute("aria-invalid", String(salah));

      const umpanBalik = document.getElementById("pesan-" + kolom.id);
      if (umpanBalik) {
        umpanBalik.textContent = pesan;
        umpanBalik.classList.toggle("d-block", salah);
      }
      if (salah && !pertama) pertama = kolom;
    }
    return pertama;
  }

  // Pengiriman pertama mengaktifkan validasi ulang saat pengguna mengubah isian.
  formulir.addEventListener("submit", (peristiwa) => {
    pernahDikirim = true;
    const kolomSalah = periksaFormulir();
    if (kolomSalah) {
      peristiwa.preventDefault();
      kolomSalah.focus();
    }
  });

  for (const kolom of daftarKolom) {
    const peristiwa = kolom.tagName === "SELECT" ? "change" : "input";
    kolom.addEventListener(peristiwa, () => {
      if (pernahDikirim) periksaFormulir();
    });
  }
}
