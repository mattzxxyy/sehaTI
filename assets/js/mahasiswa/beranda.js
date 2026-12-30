// Interaksi Beranda: dialog penulis, editor, menu postingan, penghitung karakter, dan pengelolaan panel komentar.
(() => {
  // Setiap formulir memakai handler PHP yang sama saat dibuka dengan atau tanpa JavaScript.
  const kartuPenulis = document.getElementById("buat-postingan");
  const editor = document.getElementById("editor-postingan");
  const pemicuPenulis =
    document.querySelector('.tombol-tulis[aria-controls="buat-postingan"]') ||
    document.querySelector('[aria-controls="buat-postingan"]');
  const isiPostingan = document.getElementById("isiPostingan");

  if (
    kartuPenulis &&
    editor &&
    pemicuPenulis &&
    typeof editor.showModal === "function"
  ) {
    const formulir = editor.querySelector("form");
    const bidang = formulir.elements;
    const kembaliFokus = new WeakMap();
    for (const dialog of [kartuPenulis, editor])
      dialog.classList.add("dialog-interaktif");

    // Parameter editor di alamat dibersihkan ketika dialog ditutup agar tidak dibuka ulang saat refresh.
    function bersihkanAlamat(dialog) {
      const alamat = new URL(location.href);
      if (dialog === kartuPenulis) {
        alamat.searchParams.delete("buat");
        if (alamat.hash === "#buat-postingan") alamat.hash = "";
      } else {
        alamat.searchParams.delete("editor");
        if (!alamat.searchParams.has("opsi"))
          alamat.searchParams.delete("pilih");
      }
      if (alamat.href !== location.href)
        history.replaceState(history.state, "", alamat);
    }

    // Dialog dibuka dan elemen pemicu disimpan sebagai tujuan pengembalian fokus.
    function buka(dialog, kembali) {
      if (dialog.open) return;
      if (document.querySelector("dialog:modal")) return;
      kembaliFokus.set(dialog, kembali || pemicuPenulis);
      dialog.showModal();
      bersihkanAlamat(dialog);
      dialog.querySelector("textarea")?.focus();
    }

    // Data mode, ID, dan isi dari tautan menentukan apakah editor mengubah postingan atau melanjutkan utas.
    function aturEditor(tautan) {
      const lanjut = tautan.dataset.mode === "utas";
      const id = tautan.dataset.item;
      editor.querySelector("h2").textContent = lanjut
        ? window.sehatiT("Lanjutkan Utas")
        : window.sehatiT("Ubah postingan");
      editor.querySelector('[for="isiEditor"]').textContent = lanjut
        ? window.sehatiT("Tulis lanjutan utas")
        : window.sehatiT("Isi postingan");
      editor.querySelector('[type="submit"]').textContent = lanjut
        ? window.sehatiT("Terbitkan Lanjutan")
        : window.sehatiT("Simpan Perubahan");
      editor.querySelector('[role="alert"]')?.remove();
      bidang.namedItem("aksi").value = lanjut
        ? "lanjutkan_utas"
        : "edit_postingan";
      bidang.namedItem("sumber_id").value = bidang.namedItem("id").value = id;
      bidang.namedItem("id").disabled = lanjut;
      bidang.namedItem("induk_id").value = tautan.dataset.akar || "";
      bidang.namedItem("induk_id").disabled = !lanjut;
      bidang.namedItem("isi").value = lanjut ? "" : tautan.dataset.isi;
      bidang.namedItem("kategori").value = tautan.dataset.kategori || "Cerita";
      bidang.namedItem("kategori").disabled = lanjut;
      editor.querySelector(".kategori-editor").hidden = lanjut;
    }

    // Penangan klik mencegat tautan yang dapat dibuka sebagai dialog; jalur navigasi biasa tetap tersedia.
    document.addEventListener("click", (event) => {
      if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey)
        return;
      const tautan = event.target.closest("a");
      if (!tautan) return;
      if (tautan.matches('[aria-controls="buat-postingan"]')) {
        event.preventDefault();
        buka(kartuPenulis, tautan);
      } else if (tautan.matches(".menu-aksi-sendiri [data-mode]")) {
        event.preventDefault();
        const menu = tautan.closest("details");
        menu.open = false;
        aturEditor(tautan);
        buka(editor, menu.querySelector("summary"));
      } else if (tautan.matches("[data-tutup]")) {
        event.preventDefault();
        const dialog = tautan.closest("dialog");
        if (dialog?.open) dialog.close();
      }
    });

    for (const dialog of [kartuPenulis, editor]) {
      dialog.addEventListener("close", () => {
        if (dialog.open) return;
        bersihkanAlamat(dialog);
        const asal = kembaliFokus.get(dialog);
        if (!document.querySelector("dialog:modal")) {
          (asal?.isConnected && asal.getClientRects().length
            ? asal
            : pemicuPenulis
          )?.focus({ preventScroll: true });
        }
      });
    }

    // GET langsung dan kesalahan validasi juga membuka dialog sebagai modal.
    if (editor.open) {
      editor.removeAttribute("open");
      const asal = document.getElementById(
        "postingan-" + bidang.namedItem("sumber_id").value,
      );
      buka(editor, asal?.querySelector(".pilihan-postingan > summary"));
    } else if (kartuPenulis.open || location.hash === "#buat-postingan") {
      kartuPenulis.removeAttribute("open");
      buka(kartuPenulis, pemicuPenulis);
    }
    window.addEventListener("hashchange", () => {
      if (location.hash === "#buat-postingan" && !editor.open)
        buka(kartuPenulis, pemicuPenulis);
      else if (kartuPenulis.open && location.hash) kartuPenulis.close();
    });
  }

  if (isiPostingan) {
    // Panjang isi dihitung dari karakter Unicode untuk memperbarui indikator batas postingan.
    const hitung = document.getElementById("batasPostingan");
    const perbaruiHitung = () => {
      hitung.textContent =
        isiPostingan.value.length.toLocaleString("id-ID") + window.sehatiT(" / 1.000 karakter");
    };
    isiPostingan.addEventListener("input", perbaruiHitung);
    perbaruiHitung();
  }

  // Buka percakapan yang dituju oleh notifikasi atau alihan setelah mengirim komentar.
  function bukaKomentarTujuan() {
    if (!/^#(?:komentar-(?:item-)?|balasan-)\d+$/.test(location.hash)) return;
    const tujuan = document.getElementById(location.hash.slice(1));
    const diskusi = tujuan?.closest("details.diskusi-postingan");
    if (diskusi && !diskusi.open) {
      diskusi.open = true;
      tujuan.scrollIntoView({ block: "start" });
    }
  }
  window.addEventListener("hashchange", bukaKomentarTujuan);
  bukaKomentarTujuan();

  // Menu titik tiga hilang setelah pengguna berpindah ke postingan lain.
  document.addEventListener("click", (event) => {
    for (const menu of document.querySelectorAll(".pilihan-postingan[open]")) {
      if (!menu.contains(event.target)) menu.open = false;
    }
  });
  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    const menu = document.activeElement?.closest(".pilihan-postingan[open]");
    if (menu) {
      menu.open = false;
      menu.querySelector("summary").focus();
    }
  });
})();

// Satu kolom penulisan per postingan: komentar utama atau balasan.
(() => {
  const perbaruiKomentarUtama = (panel) => {
    if (!panel) return;
    const utama = panel.querySelector("[data-komentar-utama]");
    if (utama)
      utama.hidden = !!panel.querySelector(".sh-form-balasan:not([hidden])");
  };
  const tutup = (form, fokus = false) => {
    if (!form) return;
    form.hidden = true;
    const tombol = document.querySelector('[data-balas="' + form.id + '"]');
    tombol?.setAttribute("aria-expanded", "false");
    perbaruiKomentarUtama(form.closest(".blok-komentar"));
    if (fokus) tombol?.focus();
  };
  // Tombol balas mengaktifkan formulir terkait dan menyembunyikan penulis komentar utama pada panel yang sama.
  document.addEventListener("click", (event) => {
    const tombol = event.target.closest("[data-balas]");
    const batal = event.target.closest("[data-batal-balas]");
    if (batal) {
      tutup(batal.closest(".sh-form-balasan"), true);
      return;
    }
    if (!tombol) return;
    const panel = tombol.closest(".blok-komentar");
    const form = document.getElementById(tombol.dataset.balas);
    if (!panel || !form || !panel.contains(form)) return;
    if (!form.hidden) {
      tutup(form, true);
      return;
    }
    for (const lain of panel.querySelectorAll(".sh-form-balasan:not([hidden])"))
      tutup(lain);
    form.hidden = false;
    tombol.setAttribute("aria-expanded", "true");
    perbaruiKomentarUtama(panel);
    form.querySelector("textarea")?.focus();
  });
  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    const panel = event.target.closest(".blok-komentar");
    const form = panel?.querySelector(".sh-form-balasan:not([hidden])");
    if (form) {
      event.preventDefault();
      tutup(form, true);
    }
  });
  // Saat percakapan ditutup, kembali ke mode komentar tanpa membuang draf.
  for (const diskusi of document.querySelectorAll(
    "details.diskusi-postingan",
  )) {
    diskusi.addEventListener("toggle", () => {
      if (!diskusi.open) {
        for (const form of diskusi.querySelectorAll(
          ".sh-form-balasan:not([hidden])",
        ))
          tutup(form);
      }
    });
    perbaruiKomentarUtama(diskusi.querySelector(".blok-komentar"));
  }
})();
