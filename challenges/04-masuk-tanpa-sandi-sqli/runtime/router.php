<?php
declare(strict_types=1);

// Booth runtime for challenge 04. The analysed application is src/login.php, kept unchanged.
// It receives a real SQLite connection, so the injection is evaluated by a real SQL engine.
require __DIR__ . '/kancil.php';

const KANCIL_DB = '/tmp/pengelola.sqlite';

function kancil_db(): PDO
{
    $fresh = !is_file(KANCIL_DB);
    $pdo = new PDO('sqlite:' . KANCIL_DB);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if ($fresh) {
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, password TEXT, role TEXT)');
        $insert = $pdo->prepare('INSERT INTO users (username, password, role) VALUES (:u, :p, :r)');
        // Random passwords: the only way in is the injection, not guessing.
        $insert->execute(['u' => 'admin', 'p' => bin2hex(random_bytes(16)), 'r' => 'admin']);
        $insert->execute(['u' => 'staf.jurusan', 'p' => bin2hex(random_bytes(16)), 'r' => 'staf']);
    }
    // Silent mode: a broken query returns false, and the error is shown below like a debug portal would.
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);

    return $pdo;
}

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/') {
    kancil_page('Portal Pengelola Inventaris Laboratorium', '<form action="/login.php" method="post">'
        . '<label for="username">Nama pengguna</label><input id="username" name="username" autocomplete="off">'
        . '<label for="password">Kata sandi</label><input id="password" name="password" type="password">'
        . '<button type="submit">Masuk</button></form>'
        . '<p class="catatan">Hanya untuk administrator dan staf jurusan.</p>');
    exit;
}

if ($path !== '/login.php') {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

header('Content-Type: text/html; charset=utf-8');
$pdo = kancil_db();
require __DIR__ . '/src/login.php';

if (empty($user)) {
    $error = $pdo->errorInfo();
    if (($error[2] ?? null) !== null) {
        echo '<p class="catatan">Galat basis data: ' . kancil_e((string) $error[2]) . '</p>';
    }
    exit;
}

if (($user['role'] ?? '') === 'admin') {
    echo '<div class="sukses"><h2>Dasbor Administrator</h2><p>Kunci sesi administrator: '
        . kancil_e(kancil_flag()) . '</p></div>';
}
