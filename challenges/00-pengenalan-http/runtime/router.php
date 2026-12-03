<?php
declare(strict_types=1);

// Booth runtime for challenge 00. The analysed application is src/index.php, kept unchanged.
require __DIR__ . '/kancil.php';

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/' && $path !== '/index.php') {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

// src/index.php reads the flag from this variable; give it the per-booth flag.
putenv('KANCIL_INSTANCE_FLAG=' . kancil_flag());
require __DIR__ . '/src/index.php';
