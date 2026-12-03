<?php
declare(strict_types=1);

// Aplikasi Pencarian Pengumuman Akademik (Tantangan 2 - Reflected XSS)
$query = isset($_GET['q']) ? (string) $_GET['q'] : '';
$announcements = [
    'Jadwal Perwalian Semester Genap 2026/2027',
    'Panduan Pengumpulan Laporan Praktikum Keamanan Siber',
    'Pengumuman Pemeliharaan Server Akademik',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <title>Pencarian Pengumuman Jurusan</title>
</head>
<body>
  <!-- Baris 19: Masukan pengguna dicetak langsung tanpa pengodean entitas HTML -->
  <p>Hasil pencarian untuk kata kunci: <?= $query ?></p>
</body>
</html>

