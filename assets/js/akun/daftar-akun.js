// Interaksi pendaftaran: penampil sandi dan validasi identitas di browser sebelum pemeriksaan server.
// Kontrol mata mengubah tipe input sandi dan menyelaraskan ikon serta label aksesibilitas.
for (const tombol of document.querySelectorAll('[data-toggle-password]')) {
    tombol.addEventListener('click', () => {
        const input = document.getElementById(tombol.dataset.togglePassword);
        if (!input) return;
        const tampil = input.type === 'password';
        input.type = tampil ? 'text' : 'password';
        tombol.setAttribute('aria-pressed', String(tampil));
        tombol.setAttribute('aria-label', (tampil ? window.sehatiT('Sembunyikan ') : window.sehatiT('Tampilkan ')) + tombol.dataset.label);
        tombol.querySelector('.garis-mata').classList.toggle('d-none', !tampil);
    });
}

// Validasi di browser memberikan umpan balik pada isian sebelum formulir diteruskan ke server.
const formulir = document.querySelector('[data-auth-form]');
if (formulir) {
    const kolom = Array.from(formulir.querySelectorAll('[data-validasi]'));
    let sudahDicoba = false;
    formulir.noValidate = true;

    // Aturan validasi dipilih dari jenis formulir dan ID kolom yang sedang diperiksa.
    function pesanError(input) {
        const v = input.value.trim();
        const id = input.id;
        const tipe = formulir.dataset.authForm;
        if (id === 'nama') return v ? '' : 'Nama lengkap wajib diisi.';
        if (id === 'nim') {
            if (!v) return window.sehatiT('NIM wajib diisi.');
            if (!/^\d{9}$/.test(v)) return window.sehatiT('Masukkan NIM yang terdiri dari 9 angka.');
            if (tipe !== 'login' && (+v < 990000001 || +v > 990000149)) return window.sehatiT('Gunakan NIM demo 990000001 sampai 990000149.');
            return '';
        }
        if (id === 'kom') return v ? '' : 'Pilih KOM terlebih dahulu.';
        if (id === 'nomor_wa') {
            const wa = v.replace(/[\s-]/g, '');
            return /^(?:08\d{8,11}|(?:\+?62)8\d{8,11})$/.test(wa) ? '' : window.sehatiT('Masukkan nomor WhatsApp aktif yang diawali 08 atau +62.');
        }
        if (id === 'password') {
            if (!v) return window.sehatiT('Kata sandi wajib diisi.');
            if (tipe === 'daftar' && Array.from(input.value).length < 12) return window.sehatiT('Gunakan minimal 12 karakter.');
            if (tipe === 'daftar' && new TextEncoder().encode(input.value).length > 72) return window.sehatiT('Kata sandi terlalu panjang. Coba gunakan kata sandi yang lebih pendek.');
            return '';
        }
        if (id === 'password_lama') return v ? '' : window.sehatiT('Kata sandi lama wajib diisi.');
        if (id === 'password_baru') {
            if (Array.from(input.value).length < 12) return window.sehatiT('Kata sandi baru minimal 12 karakter.');
            if (input.value === document.getElementById('password_lama').value) return window.sehatiT('Kata sandi baru harus berbeda dari kata sandi lama.');
            return '';
        }
        if (id === 'konfirmasi_password') {
            const baru = document.getElementById('password_baru') || document.getElementById('password');
            if (!input.value) return window.sehatiT('Konfirmasi kata sandi wajib diisi.');
            return input.value === baru.value ? '' : 'Kedua kata sandi belum sama.';
        }
        return '';
    }

    // Setiap kolom diperiksa dan pesan kesalahan ditampilkan sebelum formulir boleh dikirim.
    function periksa() {
        let pertama = null;
        kolom.forEach(input => {
            const pesan = pesanError(input);
            input.classList.toggle('is-invalid', Boolean(pesan));
            input.setAttribute('aria-invalid', String(Boolean(pesan)));
            const tampil = document.getElementById('pesan-' + input.id);
            if (tampil) {
                tampil.textContent = pesan;
                tampil.classList.toggle('d-block', Boolean(pesan));
            }
            if (pesan && !pertama) pertama = input;
        });
        return pertama;
    }

    formulir.addEventListener('submit', e => {
        sudahDicoba = true;
        const salah = periksa();
        if (salah) { e.preventDefault(); salah.focus(); }
    });
    kolom.forEach(input => input.addEventListener(input.tagName === 'SELECT' ? 'change' : 'input', () => {
        if (sudahDicoba) periksa();
    }));
}
