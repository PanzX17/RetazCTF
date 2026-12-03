<?php
declare(strict_types=1);

// Booth runtime for challenge 03. The analysed application is src/dokumen.php, kept unchanged.
// It receives a real SQLite connection, so the in-file stand-in database is never used here.
require __DIR__ . '/kancil.php';

const KANCIL_DB = '/tmp/arsip.sqlite';

function kancil_db(): PDO
{
    $fresh = !is_file(KANCIL_DB);
    $pdo = new PDO('sqlite:' . KANCIL_DB);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if ($fresh) {
        $pdo->exec('CREATE TABLE evaluation_documents (id INTEGER PRIMARY KEY, title TEXT, content TEXT, owner_user_id INTEGER)');
        $insert = $pdo->prepare('INSERT INTO evaluation_documents VALUES (:id, :t, :c, :o)');
        $rows = [
            [100, 'Arsip Koordinator: Kunci Evaluasi', 'Catatan koordinator laboratorium. Kode arsip: ' . kancil_flag(), 201],
            [101, 'Lembar Evaluasi Asisten', 'Penilaian asisten praktikum modul 2: lengkap.', 202],
            [102, 'Lembar Evaluasi Mahasiswa', 'Nilai modul 1 sampai 3 sudah direkap.', 203],
            [103, 'Draf Soal Remedial', 'Draf soal remedial belum disetujui koordinator.', 201],
            [104, 'Lembar Evaluasi Mahasiswa', 'Lembar Evaluasi Praktikum Mahasiswa: Nilai modul aman, perlu peningkatan mitigasi.', 204],
        ];
        foreach ($rows as [$id, $title, $content, $owner]) {
            $insert->execute(['id' => $id, 't' => $title, 'c' => $content, 'o' => $owner]);
        }
    }

    return $pdo;
}

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/') {
    kancil_page('Arsip Dokumen Evaluasi Praktikum', '<p>Masuk sebagai: <strong>Mahasiswa peserta praktikum (ID 204)</strong></p>'
        . '<h2>Dokumen saya</h2><ul><li><a href="/dokumen.php?doc_id=104">Lembar Evaluasi Mahasiswa</a></li></ul>'
        . '<p class="catatan">Dokumen lain hanya bisa dibuka oleh pemiliknya.</p>');
    exit;
}

if ($path !== '/dokumen.php') {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

header('Content-Type: text/plain; charset=utf-8');
$pdo = kancil_db();
require __DIR__ . '/src/dokumen.php';
