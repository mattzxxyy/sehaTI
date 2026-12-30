// Pencarian teman secara lokal, sinkronisasi percakapan, status mengetik, serta pembaruan riwayat.
// Filter lokal hanya menyaring teman yang sudah diberikan oleh server.
const pencarianTeman = document.querySelector("#filter-teman");
pencarianTeman?.addEventListener("input", () => {
  const kata = pencarianTeman.value.trim().toLocaleLowerCase("id");
  const pilihan = [...document.querySelectorAll(".pilihan-pesan")];
  for (const teman of pilihan) {
    teman.hidden = !teman.dataset.nama.toLocaleLowerCase("id").includes(kata);
  }
  document.querySelector("#teman-kosong").hidden = pilihan.some(
    (teman) => !teman.hidden,
  );
});

const panel = document.querySelector("#panel-chat");
const formulir = panel?.querySelector(".form-pesan");
const riwayat = document.querySelector("#riwayat-pesan");
if (riwayat) riwayat.scrollTop = riwayat.scrollHeight;

// Riwayat dan tanda mengetik hanya diperbarui selama percakapan sedang dilihat.
if (formulir && riwayat && panel.dataset.sinkron === "1") {
  const bidang = formulir.elements.isi;
  const kehadiran = document.querySelector("#kehadiran");
  let terakhirAktif = Date.now();
  let terakhirMengetik = 0;
  let sedangMengambil = false;
  let tandaRiwayat = "";
  let sesiBerakhir = false;
  const avatarTeman = panel.querySelector(".ps-kepala .sehati-avatar");

  // Elemen riwayat dibangun dengan textContent agar isi pesan diperlakukan sebagai teks, bukan HTML.
  function buatElemen(tag, isi, kelas) {
    const el = document.createElement(tag);
    el.textContent = isi;
    if (kelas) el.className = kelas;
    return el;
  }

  // Riwayat baru dibandingkan dengan versi sebelumnya; posisi gulir dijaga kecuali pengguna berada di bagian bawah.
  function tampilkan(daftar) {
    const tanda = JSON.stringify(daftar);
    if (tanda === tandaRiwayat) return;
    tandaRiwayat = tanda;
    const diBawah =
      riwayat.scrollHeight - riwayat.scrollTop - riwayat.clientHeight < 55;
    const posisiLama = riwayat.scrollTop;
    const fragmen = document.createDocumentFragment();
    let hariTerakhir = "";
    for (const pesan of daftar) {
      const [tanggal, jam] = pesan.dibuat_pada.split(" ");
      if (tanggal !== hariTerakhir) {
        const [tahun, bulan, hari] = tanggal.split("-");
        fragmen.append(
          buatElemen("div", [hari, bulan, tahun].join("/"), "pemisah-hari"),
        );
        hariTerakhir = tanggal;
      }
      const milikSaya = String(pesan.pengirim_id) === panel.dataset.saya;
      const balon = buatElemen(
        "div",
        "",
        "gelembung-pesan" + (milikSaya ? " keluar" : ""),
      );
      balon.append(
        buatElemen("p", pesan.isi),
        buatElemen(
          "small",
          jam.slice(0, 5) + (milikSaya && pesan.dibaca_pada ? window.sehatiT(" · Dibaca") : ""),
        ),
      );
      const baris = buatElemen(
        "div",
        "",
        "sh-baris-pesan" + (milikSaya ? " keluar" : ""),
      );
      if (!milikSaya && avatarTeman) {
        const avatar = avatarTeman.cloneNode(true);
        avatar.classList.remove("ps-avatar");
        avatar.classList.add("sh-avatar-pesan");
        baris.append(avatar);
      }
      baris.append(balon);
      fragmen.append(baris);
    }
    if (!daftar.length)
      fragmen.append(
        buatElemen(
          "p",
          window.sehatiT("Belum ada pesan. Mulai percakapan dengan temanmu."),
          "pesan-kosong",
        ),
      );
    riwayat.replaceChildren(fragmen);
    riwayat.scrollTop = diBawah ? riwayat.scrollHeight : posisiLama;
    const terakhir = daftar[daftar.length - 1];
    const pratinjau = document.querySelector(
      ".pilihan-pesan[aria-current] .pratinjau-pesan",
    );
    if (terakhir && pratinjau) {
      pratinjau.textContent =
        (String(terakhir.pengirim_id) === panel.dataset.saya ? window.sehatiT("Kamu: ") : "") +
        terakhir.isi;
    }
  }

  // Sinkronisasi mengirim token, ID teman, dan status mengetik setiap 5 detik selama halaman terlihat dan pengguna baru beraktivitas. Respons 401 atau 403 menghentikan polling dan pengiriman pesan.
  async function perbarui() {
    if (
      sesiBerakhir || sedangMengambil ||
      document.hidden ||
      Date.now() - terakhirAktif > 90000
    )
      return;
    sedangMengambil = true;
    const data = new URLSearchParams({
      aksi: "sinkron",
      csrf_token: formulir.elements.csrf_token.value,
      teman_id: formulir.elements.teman_id.value,
      mengetik:
        bidang.value && Date.now() - terakhirMengetik < 5000 ? "1" : "0",
    });
    try {
      const hasil = await fetch("pesan.php", { method: "POST", body: data, headers: { Accept: "application/json" } });
      if (hasil.status === 401 || hasil.status === 403) {
        sesiBerakhir = true;
        kehadiran.textContent = hasil.status === 401 ? window.sehatiT("Sesi berakhir. Silakan masuk kembali.") : window.sehatiT("Percakapan tidak lagi tersedia. Muat ulang halaman.");
        for (const tombol of formulir.querySelectorAll('button[type="submit"]')) tombol.disabled = true;
        return;
      }
      if (
        !hasil.ok ||
        !hasil.headers.get("content-type")?.includes("application/json")
      ) {
        kehadiran.textContent = "";
        return;
      }
      const jawaban = await hasil.json();
      if (!Array.isArray(jawaban.pesan)) return;
      kehadiran.textContent = jawaban.mengetik
        ? window.sehatiT("Sedang mengetik…")
        : jawaban.jeda !== null && jawaban.jeda <= 30
          ? window.sehatiT("Aktif di pesan")
          : jawaban.jeda !== null && jawaban.jeda <= 300
            ? window.sehatiT("Baru saja aktif")
            : window.sehatiT("Tidak aktif");
      tampilkan(jawaban.pesan);
    } catch {
      kehadiran.textContent = "";
    } finally {
      sedangMengambil = false;
    }
  }
  for (const aksi of ["pointerdown", "keydown", "focusin", "scroll"]) {
    document.addEventListener(
      aksi,
      () => {
        terakhirAktif = Date.now();
      },
      { capture: true, passive: true },
    );
  }
  bidang.addEventListener("input", () => {
    // Jika jeda input lebih dari 2,5 detik, pembaruan langsung diminta; polling berkala tetap memperbarui riwayat.
    const jeda = Date.now() - terakhirMengetik;
    terakhirMengetik = terakhirAktif = Date.now();
    if (jeda > 2500) perbarui();
  });
  document.addEventListener("visibilitychange", () => {
    if (!document.hidden) {
      terakhirAktif = Date.now();
      perbarui();
    }
  });
  perbarui();
  window.setInterval(perbarui, 5000);
}

// Panel informasi lawan bicara mengikuti keadaan percakapan pada layar kecil.
const infoTeman = document.querySelector(".ps-info");
if (infoTeman) {
  document.addEventListener("click", (event) => {
    if (infoTeman.open && !infoTeman.contains(event.target))
      infoTeman.open = false;
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && infoTeman.open) {
      infoTeman.open = false;
      infoTeman.querySelector("summary")?.focus();
    }
  });
}
