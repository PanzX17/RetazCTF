<?php
require_once __DIR__ . '/config.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Portal Inventaris Perangkat Laboratorium</title>
  <style>
    body { font-family: sans-serif; background: #fdfbf7; color: #1c1917; margin: 40px auto; max-width: 720px; line-height: 1.6; }
    h1 { color: #8f2d19; border-bottom: 2px solid #e7e0d3; padding-bottom: 8px; }
    .card { background: #fff; border: 1px solid #e7e0d3; border-radius: 4px; padding: 20px; margin-top: 20px; }
    .badge { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 12px; background: #e5ede3; color: #2e5927; font-weight: bold; }
    table { width: 100%; border-collapse: collapse; margin-top: 14px; }
    th, td { border: 1px solid #e7e0d3; padding: 8px 12px; text-align: left; }
    th { background: #f7f3ea; }
  </style>
</head>
<body>
  <h1>Portal Inventaris Perangkat Laboratorium</h1>
  <!-- Catatan Administrator Sistem: Berkas config.php baru saja dicadangkan ke config.php.bak sebelum pemeliharaan basis data. Segera hapus berkas cadangan setelah verifikasi selesai! -->
  
  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <h2 style="margin:0; font-size:18px;">Daftar Perangkat Aktif</h2>
      <span class="badge">Status: Operasional</span>
    </div>
    <table>
      <thead>
        <tr>
          <th>Kode Aset</th>
          <th>Nama Perangkat</th>
          <th>Lokasi Rak</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>SRV-LAB-01</td>
          <td>Peladen Otentikasi Utama</td>
          <td>Rak A-01</td>
          <td>Aktif</td>
        </tr>
        <tr>
          <td>SW-CORE-02</td>
          <td>Switch Distribusi Jaringan</td>
          <td>Rak B-04</td>
          <td>Aktif</td>
        </tr>
        <tr>
          <td>FW-EDGE-01</td>
          <td>Firewall Perimeter</td>
          <td>Rak B-01</td>
          <td>Aktif</td>
        </tr>
      </tbody>
    </table>
  </div>
</body>
</html>

