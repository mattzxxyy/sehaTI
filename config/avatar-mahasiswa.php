<?php
// Pembentukan avatar bersama berdasarkan inisial nama dan pilihan corak yang konsisten untuk setiap ID pengguna.
// Inisial diambil dari kata pertama dan terakhir nama; satu kata cukup menghasilkan satu huruf. Nama kosong memakai M sebagai nilai pengganti.
function sehatiInisial(string $nama): string
{
    $kata = preg_split('/\s+/u', trim($nama), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$kata)
        return 'M';
    $pilihan = count($kata) === 1 ? [$kata[0]] : [$kata[0], end($kata)];
    $hasil = '';
    foreach ($pilihan as $bagian) {
        if (preg_match('/^./u', $bagian, $huruf))
            $hasil .= $huruf[0];
    }
    return function_exists('mb_strtoupper') ? mb_strtoupper($hasil, 'UTF-8') : strtoupper($hasil);
}
// Menyusun HTML avatar dengan corak berdasarkan ID dan teks yang telah diamankan untuk HTML.
function sehatiAvatar(int $id, string $nama, string $kelas = ''): string
{
    $aman = static fn(string $teks): string => htmlspecialchars($teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<span class="sehati-avatar sehati-corak-' . (max(0, $id) % 4) . ' ' . $aman($kelas) . '" aria-hidden="true">' . $aman(sehatiInisial($nama)) . '</span>';
}
