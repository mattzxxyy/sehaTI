// Navigasi responsif, pengelolaan fokus, ukuran bilah ponsel, dan pencegahan pengiriman formulir ganda.
(() => {
  const tombol = document.querySelector(".buka-menu");
  const menu = document.getElementById("menu-mahasiswa");
  if (!tombol || !menu) return;
  const kecil = matchMedia("(max-width: 767.98px)");
  const latar = document.querySelector(".latar-menu-ponsel");
  const konten = document.getElementById("konten");
  const bawah = document.querySelector(".pintasan-ponsel");
  const atas = document.querySelector(".bilah-ponsel");
  const terbuka = () => menu.classList.contains("menu-terbuka");
  // Status menu diselaraskan dengan breakpoint ponsel, kelas CSS, atribut ARIA, serta fokus pengguna.
  function atur(buka, fokus = false) {
    buka = buka && kecil.matches;
    const sebelumnya = terbuka();
    if (!buka && sebelumnya && menu.contains(document.activeElement))
      tombol.focus({ preventScroll: true });
    menu.classList.toggle("menu-terbuka", buka);
    document.body.classList.toggle("menu-ponsel-aktif", buka);
    tombol.setAttribute("aria-expanded", String(buka));
    if (latar) latar.hidden = !buka;
    // Selama menu terbuka, konten di belakangnya tidak dapat diaktifkan.
    for (const el of [konten, bawah]) if (el) el.inert = buka;
    if (fokus && buka)
      menu.querySelector("input, a, button")?.focus({ preventScroll: true });
    if (fokus && !buka && sebelumnya) tombol.focus({ preventScroll: true });
  }
  tombol.hidden = false;
  menu.classList.add("menu-interaktif");
  tombol.addEventListener("click", () => atur(!terbuka()));
  kecil.addEventListener("change", () => atur(false));
  latar?.addEventListener("click", () => atur(false, true));
  // Escape menutup menu dan Tab berputar di antara kontrol yang terlihat selama menu aktif.
  document.addEventListener("keydown", (event) => {
    if (!terbuka() || document.querySelector("dialog:modal")) return;
    if (event.key === "Escape") {
      event.preventDefault();
      atur(false, true);
    }
    if (event.key === "Tab") {
      const daftar = [
        tombol,
        ...menu.querySelectorAll(
          "a[href], input:not([type=hidden]), button:not([disabled])",
        ),
      ].filter((el) => el.getClientRects().length);
      const awal = daftar[0],
        akhir = daftar.at(-1);
      if (event.shiftKey && document.activeElement === awal) {
        event.preventDefault();
        akhir?.focus();
      } else if (!event.shiftKey && document.activeElement === akhir) {
        event.preventDefault();
        awal?.focus();
      }
    }
  });
  document.addEventListener("click", (event) => {
    if (
      terbuka() &&
      !menu.contains(event.target) &&
      !tombol.contains(event.target)
    )
      atur(false);
  });
  menu.addEventListener("click", (event) => {
    if (event.target.closest("a") && kecil.matches) atur(false);
  });
  // Tinggi bilah atas dan bawah diukur agar konten tidak tertutup, termasuk ruang aman (safe area) perangkat.
  function ukur() {
    if (!kecil.matches) return;
    const h = atas?.getBoundingClientRect().height;
    const b = bawah?.getBoundingClientRect().height;
    if (h) document.body.style.setProperty("--bilah-atas", `${h}px`);
    if (b) document.body.style.setProperty("--bilah-bawah", `${b}px`);
  }
  if ("ResizeObserver" in window) {
    const ro = new ResizeObserver(ukur);
    for (const el of [atas, bawah]) if (el) ro.observe(el);
  }
  window.addEventListener("resize", ukur);
  ukur();
})();


// Penanda pengiriman mencegah formulir yang sama dikirim berulang selama navigasi masih berlangsung.
// Tombol submit tetap aktif secara atribut agar nama dan nilai tombol ikut dikirim sebagai bagian data formulir.
(() => {
  const pending = new Map();
  // Penanda pengiriman dilepas setelah batas waktu atau saat halaman kembali ditampilkan dari cache.
  function lepas(form) {
    clearTimeout(pending.get(form));
    pending.delete(form);
    form.removeAttribute("aria-busy");
    form.removeAttribute("data-mengirim");
  }
  document.addEventListener("submit", (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== "post" || event.defaultPrevented) return;
    if (pending.has(form)) { event.preventDefault(); return; }
    // Formulir tidak dikunci apabila pengiriman sudah dibatalkan oleh penangan peristiwa lain.
    queueMicrotask(() => {
      if (event.defaultPrevented || pending.has(form)) return;
      form.setAttribute("aria-busy", "true");
      form.setAttribute("data-mengirim", "");
      pending.set(form, setTimeout(() => lepas(form), 15000));
    });
  });
  window.addEventListener("pageshow", () => {
    for (const form of pending.keys()) lepas(form);
  });
})();
