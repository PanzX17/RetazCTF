<?php
declare(strict_types=1);

// Aplikasi Portal Pengumuman Praktikum (Tantangan 0 - Pengenalan)
$instanceFlag = getenv('KANCIL_INSTANCE_FLAG') ?: 'KANCIL{flag_simulasi_lokal}';

// Baris 12: Header diagnostik masih aktif dan mengekspos token internal ke klien
header('X-Kancil-Diagnostik: mode=debug; token=' . $instanceFlag);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <title>Portal Jadwal Praktikum</title>
</head>
<body>
  <!-- Baris 18: Catatan pengembang sementara untuk pengecekan bilik -->
  <h1>Jadwal Praktikum Keamanan Jaringan</h1>
  <p>Sesi praktikum minggu ini membahas pengamatan lalu lintas HTTP.</p>
</body>
</html>

