<?php
declare(strict_types=1);

// Booth runtime for challenge 02. The analysed application is src/cari.php, kept unchanged.
// The flag is never written into the page: the booth script fetches it only when
// window.ambilFlagBilik() is called, which a student triggers through the reflected XSS.
require __DIR__ . '/kancil.php';

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/verifikasi-bilik') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    if (($_SERVER['HTTP_X_KANCIL_BILIK'] ?? '') !== 'ambil-flag') {
        http_response_code(400);
        exit('Permintaan verifikasi tidak lengkap.');
    }
    exit(kancil_flag());
}

if ($path === '/bilik.js') {
    header('Content-Type: application/javascript; charset=utf-8');
    readfile(__DIR__ . '/bilik.js');
    exit;
}

if ($path === '/') {
    kancil_page('Pencarian Pengumuman Jurusan', '<form action="/cari.php" method="get">'
        . '<label for="q">Kata kunci pengumuman</label><input id="q" name="q" placeholder="misalnya: perwalian">'
        . '<button type="submit">Cari</button></form>');
    exit;
}

if ($path !== '/cari.php') {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

ob_start();
require __DIR__ . '/src/cari.php';
$html = (string) ob_get_clean();
// Load the booth script in <head> so it is defined before the reflected content runs.
echo preg_replace('/<head>/i', '<head><script src="/bilik.js"></script>', $html, 1);
