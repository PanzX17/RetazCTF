<?php
// router.php untuk simulasi web server pada bilik tantangan 1
$requestedUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$publicDir = __DIR__ . '/public';
$filePath = $publicDir . $requestedUri;

// Salinan cadangan berisi flag bilik disuntikkan orchestrator ke /var/www/kancil
// (root filesystem bilik read-only) dan tampak seolah berada di folder public.
if ($requestedUri === '/config.php.bak') {
    $filePath = '/var/www/kancil/config.php.bak';
}

// Bila root request, layani index.php
if ($requestedUri === '/' || $requestedUri === '') {
    require $publicDir . '/index.php';
    exit;
}

// Celah keamanan: Berkas dengan ekstensi cadangan (.bak, .old, .txt, .swp)
// disajikan langsung sebagai teks biasa tanpa dieksekusi interpreter PHP!
if (file_exists($filePath) && !is_dir($filePath)) {
    if (preg_match('/\.(bak|old|swp|txt)$/i', $filePath)) {
        header('Content-Type: text/plain; charset=utf-8');
        readfile($filePath);
        exit;
    }
    
    if (preg_match('/\.php$/i', $filePath)) {
        require $filePath;
        exit;
    }

    return false; // Serahkan ke web server bawaan untuk file statis
}

http_response_code(404);
echo "404 Halaman Tidak Ditemukan";

