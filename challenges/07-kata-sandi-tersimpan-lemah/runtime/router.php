<?php
declare(strict_types=1);

// Booth runtime for challenge 07. The analysed application is src/auth.php, kept unchanged.
// The coordinator account uses a common weak password stored as unsalted MD5. A debug page
// that was never switched off lists the stored hashes. Cracking the hash and signing in as
// the coordinator shows the booth flag.
require __DIR__ . '/kancil.php';

const KANCIL_DB = '/tmp/akun.sqlite';

// Common passwords that appear near the top of public wordlists (for example rockyou.txt).
const KANCIL_WEAK_PASSWORDS = [
    'sunshine', 'princess', 'football', 'iloveyou', 'superman',
    'starwars', 'whatever', 'trustno1', 'baseball', 'michael',
];

function kancil_db(): PDO
{
    $fresh = !is_file(KANCIL_DB);
    $pdo = new PDO('sqlite:' . KANCIL_DB);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if ($fresh) {
        $pdo->exec('CREATE TABLE accounts (id INTEGER PRIMARY KEY, username TEXT UNIQUE, password_hash TEXT)');
        $insert = $pdo->prepare('INSERT INTO accounts (username, password_hash) VALUES (:u, :p)');
        $weak = KANCIL_WEAK_PASSWORDS[random_int(0, count(KANCIL_WEAK_PASSWORDS) - 1)];
        // The vulnerable scheme of src/auth.php: plain MD5 without salt.
        $insert->execute(['u' => 'koordinator', 'p' => md5($weak)]);
        $insert->execute(['u' => 'asisten.lab', 'p' => md5(bin2hex(random_bytes(12)))]);
        $insert->execute(['u' => 'mhs.2026001', 'p' => md5(bin2hex(random_bytes(12)))]);
    }

    return $pdo;
}

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/') {
    kancil_page('Layanan Akun Praktikum', '<h2>Daftar akun</h2><form action="/auth.php" method="post">'
        . '<input type="hidden" name="action" value="register">'
        . '<label for="ru">Nama pengguna</label><input id="ru" name="username" autocomplete="off">'
        . '<label for="rp">Kata sandi (minimal 6 karakter)</label><input id="rp" name="password" type="password">'
        . '<button type="submit">Daftar</button></form>'
        . '<h2>Masuk</h2><form action="/auth.php" method="post">'
        . '<input type="hidden" name="action" value="login">'
        . '<label for="lu">Nama pengguna</label><input id="lu" name="username" autocomplete="off">'
        . '<label for="lp">Kata sandi</label><input id="lp" name="password" type="password">'
        . '<button type="submit">Masuk</button></form>'
        . '<!-- TODO hapus sebelum rilis: halaman pemeriksaan akun di /debug/akun -->');
    exit;
}

if ($path === '/debug/akun') {
    $rows = kancil_db()->query('SELECT username, password_hash FROM accounts ORDER BY id')->fetchAll();
    $table = '<table><tr><th>Nama pengguna</th><th>password_hash</th></tr>';
    foreach ($rows as $row) {
        $table .= '<tr><td>' . kancil_e((string) $row['username']) . '</td><td><code>'
            . kancil_e((string) $row['password_hash']) . '</code></td></tr>';
    }
    kancil_page('Pemeriksaan Akun (mode debug)', $table . '</table>'
        . '<p class="catatan">Halaman ini untuk pengembang. Matikan sebelum rilis.</p>');
    exit;
}

if ($path !== '/auth.php') {
    http_response_code(404);
    exit('Halaman tidak ditemukan.');
}

header('Content-Type: text/plain; charset=utf-8');
$pdo = kancil_db();

$requestedAction = (string) ($_POST['action'] ?? $_GET['action'] ?? 'register');
$requestedUser = (string) ($_POST['username'] ?? $_GET['username'] ?? '');
if ($requestedAction === 'register') {
    $exists = $pdo->prepare('SELECT 1 FROM accounts WHERE username = :u');
    $exists->execute(['u' => $requestedUser]);
    if ($exists->fetch()) {
        http_response_code(409);
        exit('Nama pengguna sudah dipakai.');
    }
}

require __DIR__ . '/src/auth.php';

if ($action === 'login' && http_response_code() === 200 && $username === 'koordinator') {
    echo "\nAkses koordinator dibuka. Kode verifikasi bilik: " . kancil_flag();
}
