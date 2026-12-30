// Pembaruan badge melalui endpoint jumlah-notifikasi; indikator dibuat pada tautan navigasi yang sesuai.
// Badge dipasang hanya pada tautan navigasi, bukan pada tautan konten.
(() => {
  // Penanda global mencegah pemasangan badge dan interval polling lebih dari sekali.
  if (window.sehatiBadgeAktif) return;
  window.sehatiBadgeAktif = true;
  // URL endpoint dan stylesheet dihitung relatif terhadap lokasi script agar nama folder proyek tidak menjadi syarat.
  const script = document.currentScript;
  const endpoint = new URL("../../../mahasiswa/jumlah-notifikasi.php", script.src);
  const stylesheet = new URL("../../css/umum/notifikasi-sidebar.css", script.src);
  const link = document.createElement("link");
  stylesheet.searchParams.set("v", "final1");
  link.rel = "stylesheet";
  link.href = stylesheet.href;
  document.head.append(link);
  let running = false,
    stopped = false,
    timer;
  const navs =
    '.bilah-ponsel, .sidebar, .pintasan-ponsel';
  const target = { "notifikasi.php": "notifikasi", "pesan.php": "pesan" };
  // Tautan navigasi tanpa query disaring berdasarkan halaman tujuan; nol disembunyikan dan nilai di atas 99 diringkas.
  function render(data) {
    for (const a of document.querySelectorAll(
      navs
        .split(", ")
        .map((n) => n + " a[href]")
        .join(","),
    )) {
      const url = new URL(a.href, location.href);
      const kind = target[url.pathname.split("/").pop().toLowerCase()];
      if (!kind || url.origin !== location.origin || url.search) continue;
      let badge = a.querySelector(".sehati-badge-notif");
      if (!badge) {
        badge = document.createElement("span");
        badge.className = "sehati-badge-notif";
        a.append(badge);
      }
      const count = Math.max(0, Number(data[kind]) || 0);
      badge.hidden = count === 0;
      badge.textContent = count > 99 ? "99+" : String(count);
      badge.setAttribute(
        "aria-label",
        `${count} ${window.sehatiT(kind === "pesan" ? "pesan belum dibaca" : "notifikasi belum dibaca")}`,
      );
    }
  }
  // Polling hanya berjalan saat halaman terlihat; satu permintaan berjalan pada satu waktu dengan batas waktu delapan detik.
  async function sync() {
    if (running || stopped || document.hidden) return;
    running = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    try {
      const res = await fetch(endpoint.href, {
        credentials: "same-origin",
        cache: "no-store",
        signal: controller.signal,
      });
      if (res.status === 401 || res.status === 403) {
        stopped = true;
        clearInterval(timer);
        render({ notifikasi: 0, pesan: 0 });
        return;
      }
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const data = await res.json();
      if (data.ok === true) render(data);
    } catch (e) {
      // Pertahankan angka terakhir bila jaringan gagal; coba lagi pada interval berikutnya.
    } finally {
      clearTimeout(timeout);
      running = false;
    }
  }
  // Pembaruan dilakukan saat halaman siap, setiap lima detik, dan saat pengguna kembali melihat halaman.
  function start() {
    sync();
    timer = setInterval(sync, 5000);
    window.addEventListener("focus", sync);
    window.addEventListener("pageshow", sync);
    document.addEventListener("visibilitychange", () => {
      if (!document.hidden) sync();
    });
  }
  if (document.readyState === "loading")
    document.addEventListener("DOMContentLoaded", start, { once: true });
  else start();
})();
