<?php
// Smoke test for locale helper. Run from the repository root: php tests/language.php
require __DIR__ . '/../config/bahasa.php';
function expectLanguage($actual, $expected): void
{
    if ($actual !== $expected) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
unset($_COOKIE['SEHATI_BAHASA']);
expectLanguage(sehati_bahasa(), 'id');
expectLanguage(sehati_t('Pengaturan'), 'Pengaturan');
$_COOKIE['SEHATI_BAHASA'] = 'en';
expectLanguage(sehati_bahasa(), 'en');
expectLanguage(sehati_t('Pengaturan'), 'Settings');
expectLanguage(sehati_t('Ruang Belajar'), 'Study Rooms');
expectLanguage(sehati_h('<script>&'), '&lt;script&gt;&amp;');
expectLanguage(sehati_t('untranslated sample'), 'untranslated sample');
expectLanguage(sehati_simpan_bahasa('fr'), false);
expectLanguage(sehati_bahasa(), 'en');
$_COOKIE['SEHATI_BAHASA'] = 'invalid';
expectLanguage(sehati_bahasa(), 'id');
echo "Language smoke test passed.\n";
