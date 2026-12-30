// Interaksi jadwal, sinkronisasi linimasa, panel komentar, dan pengiriman reaksi tanpa memuat ulang halaman.
/* JavaScript meningkatkan interaksi Ruang Belajar; formulir POST tetap menjadi jalur dasar saat script tidak tersedia. */
(() => {
  "use strict";
  const wrap = document.querySelector(".rb-wrap");
  if (!wrap) return;
  const notice = document.querySelector("#rb-notice");
  const tell = (message, error = false) => {
    if (!notice) return;
    notice.textContent = window.sehatiT(message);
    notice.classList.toggle("rb-error", error);
    notice.hidden = false;
  };
  const clock = wrap.querySelector("[data-clock]");
  if (clock) {
    const base = Number(wrap.dataset.now) * 1000,
      initial = Date.now();
    const fmt = new Intl.DateTimeFormat("id-ID", {
      timeZone: "Asia/Jakarta",
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
      hour: "2-digit",
      minute: "2-digit",
      second: "2-digit",
      hourCycle: "h23",
    });
    const tick = () => {
      clock.textContent =
        fmt.format(new Date(base + Date.now() - initial)) + " WIB";
    };
    tick();
    setInterval(tick, 1000);
  }
  // Jadwal lokal WIB diubah ke nilai waktu untuk menghitung durasi serta menyelaraskan waktu mulai dan selesai.
  const schedule = wrap.querySelector("[data-schedule]");
  if (schedule) {
    const start = schedule.elements.mulai,
      end = schedule.elements.selesai,
      duration = schedule.querySelector("[data-duration]");
    const utc = (value) => Date.parse(value + ":00+07:00");
    const local = (ms) => new Date(ms + 7 * 3600000).toISOString().slice(0, 16);
    let customEnd = false;
    const update = (changed) => {
      if (!start.value || !end.value) return;
      if (changed && (!customEnd || utc(end.value) <= utc(start.value)))
        end.value = local(utc(start.value) + 3600000);
      end.min = local(utc(start.value) + 60000);
      const mins = Math.round((utc(end.value) - utc(start.value)) / 60000);
      end.setCustomValidity(
        mins > 0 ? "" : window.sehatiT("Jam selesai harus setelah jam mulai."),
      );
      if (duration)
        duration.textContent =
          mins > 0
            ? document.documentElement.lang === "en" ? `Duration: ${Math.floor(mins / 60)} hr ${mins % 60} min` : `Durasi: ${Math.floor(mins / 60)} jam ${mins % 60} menit`
            : window.sehatiT("Periksa jam selesai.");
    };
    start.addEventListener("change", () => update(true));
    end.addEventListener("change", () => {
      customEnd = true;
      update(false);
    });
    update(false);
  }
  const feed = wrap.querySelector("[data-feed]");
  let busy = false,
    syncing = false,
    revision = "",
    generation = 0,
    stopped = false;
  // Fragmen alamat digunakan untuk membuka panel diskusi atau komentar tujuan.
  const openHash = () => {
    if (!/^#komentar-\d+$/.test(location.hash)) return;
    const target = document.getElementById(location.hash.slice(1));
    if (target instanceof HTMLDetailsElement) target.open = true;
  };
  openHash();
  window.addEventListener("hashchange", openHash);
  // Pembaruan linimasa ditunda ketika pengguna sedang berinteraksi agar elemen tujuan tidak terganti.
  let tahanFeedSampai = 0;
  feed?.addEventListener(
    "pointerdown",
    () => {
      tahanFeedSampai = Date.now() + 1500;
    },
    true,
  );
  feed?.addEventListener(
    "click",
    () => {
      tahanFeedSampai = Date.now() + 1500;
    },
    true,
  );
  // Draf formulir yang belum dikirim menjadi alasan menunda penggantian isi linimasa.
  const hasDraft = () =>
    Date.now() < tahanFeedSampai ||
    [...(feed?.querySelectorAll("[data-draft] textarea") || [])].some(
      (x) => x.value.trim() !== "",
    ) ||
    !!feed?.querySelector(".rb-menu[open]") ||
    !!(
      feed &&
      feed.contains(document.activeElement) &&
      document.activeElement.matches(
        "input,textarea,select,summary,button:focus-visible,a:focus-visible",
      )
    );
  // Sinkronisasi memakai URL halaman saat ini dengan parameter fragmen; penanda generasi membatasi respons lama.
  async function sync(force = false) {
    if (!feed || stopped || syncing || (!force && (busy || document.hidden || hasDraft())))
      return;
    syncing = true;
    const started = generation;
    try {
      const u = new URL(location.href);
      u.hash = "";
      u.searchParams.set("fragmen", "feed");
      const res = await fetch(u, {
        credentials: "same-origin",
        cache: "no-store",
        headers: { Accept: "application/json" },
      });
      if (res.status === 401 || res.status === 403) {
        stopped = true;
        tell(res.status === 401 ? window.sehatiT("Sesi berakhir. Masuk kembali untuk melanjutkan.") : window.sehatiT("Akses ruang berubah. Muat ulang halaman untuk melihat kondisi terbaru."), true);
        return;
      }
      if (!res.ok) throw new Error(window.sehatiT("Diskusi belum dapat diperbarui."));
      const data = await res.json();
      if (!data.ok)
        throw new Error(data.message || window.sehatiT("Diskusi belum dapat diperbarui."));
      if (busy || started !== generation) return;
      const count = wrap.querySelector("[data-member-count]");
      if (count) count.textContent = data.anggota;
      const tab = wrap.querySelector(".rb-tab-count");
      if (tab) tab.textContent = data.anggota;
      const status = wrap.querySelector("[data-room-status]");
      if (status) status.textContent = window.sehatiT(data.status);
      if (revision !== data.revision && !hasDraft()) {
        const open = [...feed.querySelectorAll(".rb-comments[open]")].map(
          (el) => el.id,
        );
        // ID panel komentar terbuka dicatat sebelum fragmen diganti agar keadaan panel dapat dipulihkan; draf melindungi linimasa dari pembaruan.
        feed.innerHTML = data.html;
        revision = data.revision;
        open.forEach((id) => {
          const el = document.getElementById(id);
          if (el) el.open = true;
        });
        for (const el of feed.querySelectorAll(".rb-comments[open]"))
          if (!open.includes(el.id)) el.open = false;
      }
    } catch (e) {
      if (force)
        tell(
          window.sehatiT("Diskusi belum dapat diperbarui. Muat ulang halaman bila diperlukan."),
          true,
        );
    } finally {
      syncing = false;
    }
  }
  if (feed) {
    setInterval(() => sync(), 8000);
  }
  wrap.addEventListener("click", (e) => {
    for (const menu of wrap.querySelectorAll(".rb-menu[open]"))
      if (!menu.contains(e.target)) menu.open = false;
  });
  wrap.addEventListener("submit", async (e) => {
    // Aksi suka dicegat untuk dikirim melalui fetch; formulir lainnya tetap memakai pengiriman standar.
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
      e.preventDefault();
      return;
    }
    if (!form.hasAttribute("data-reaction") || !window.fetch) return;
    // Reaksi dikirim satu kali melalui POST; kegagalan jaringan tidak memicu pengiriman ulang otomatis karena server mungkin sudah menerima aksi.
    e.preventDefault();
    if (busy || stopped) return;
    busy = true;
    generation++;
    const button = form.querySelector("button");
    if (button) button.disabled = true;
    const data = new FormData(form);
    data.set("ajax", "1");
    let pesanGagal =
      window.sehatiT("Tindakan belum dapat dipastikan. Muat ulang halaman sebelum mencoba lagi.");
    try {
      const res = await fetch(form.action, {
        method: "POST",
        body: data,
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      });
      if (res.status === 401 || res.status === 403) {
        stopped = true;
        pesanGagal = res.status === 401 ? window.sehatiT("Sesi berakhir. Masuk kembali untuk melanjutkan.") : window.sehatiT("Akses ruang berubah. Muat ulang halaman.");
        throw new Error("akses berubah");
      }
      const result = await res.json();
      if (!res.ok || !result.ok) {
        pesanGagal =
          typeof result.message === "string" && result.message
            ? result.message
            : window.sehatiT("Tindakan belum berhasil. Coba lagi nanti.");
        throw new Error("reaksi gagal");
      }
      // Server mengirim jumlah dan status terbaru dalam respons POST yang sama.
      if (!result.reaction || !button) {
        pesanGagal =
          window.sehatiT("Suka tersimpan. Muat ulang halaman untuk melihat perubahan.");
        throw new Error("respons tidak lengkap");
      }
      const { liked, count } = result.reaction;
      button.classList.toggle("rb-liked", liked);
      button.setAttribute("aria-pressed", String(liked));
      button.setAttribute(
        "aria-label",
        liked ? window.sehatiT("Batalkan suka") : window.sehatiT("Sukai diskusi"),
      );
      button.querySelector("[data-like-count]").textContent = count;
      revision = "";
      // Status dan jumlah suka pada tombol menjadi umpan balik keberhasilan, sehingga tidak diperlukan pesan sukses tambahan.
      if (notice) { notice.hidden = true; notice.classList.remove("rb-error"); }
    } catch {
      tell(pesanGagal, true);
    } finally {
      busy = false;
      if (button) button.disabled = false;
    }
  });
})();
