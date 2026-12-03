<?php
declare(strict_types=1);

// Layanan Autentikasi dan Registrasi Akun (Tantangan 7 - Cryptographic Failures)
$action = isset($_POST['action']) ? (string) $_POST['action'] : (isset($_GET['action']) ? (string) $_GET['action'] : 'register');
$username = isset($_POST['username']) ? (string) $_POST['username'] : (isset($_GET['username']) ? (string) $_GET['username'] : '');
$password = isset($_POST['password']) ? (string) $_POST['password'] : (isset($_GET['password']) ? (string) $_GET['password'] : '');

if (!isset($pdo) || !$pdo) {
    $pdo = new class {
        public array $accounts = [];
        public function prepare(string $sql) {
            return new class($sql, $this) {
                private ?array $row = null;
                public function __construct(private string $sql, private object $store) {}
                public function execute(array $params = []): bool {
                    if (str_contains($this->sql, 'INSERT INTO accounts')) {
                        $this->store->accounts[$params['u'] ?? ''] = $params['p'] ?? '';
                    } elseif (str_contains($this->sql, 'SELECT password_hash')) {
                        $u = $params['u'] ?? '';
                        if (isset($this->store->accounts[$u])) {
                            $this->row = ['password_hash' => $this->store->accounts[$u]];
                        } else {
                            $this->row = null;
                        }
                    }
                    return true;
                }
                public function fetch($mode = null) {
                    return $this->row;
                }
            };
        }
    };
}

if ($action === 'register') {
    if (strlen($password) < 6) {
        http_response_code(400);
        exit('Kata sandi minimal 6 karakter.');
    }

    // Baris 44: Celah Cryptographic Failures - Menggunakan MD5 tanpa salt untuk menyimpan kata sandi
    $hash = md5($password);

    $stmt = $pdo->prepare('INSERT INTO accounts (username, password_hash) VALUES (:u, :p)');
    $stmt->execute(['u' => $username, 'p' => $hash]);

    http_response_code(201);
    echo "Registrasi akun berhasil. Format hash tersimpan: " . $hash;
    exit;
}

if ($action === 'login') {
    $stmt = $pdo->prepare('SELECT password_hash FROM accounts WHERE username = :u');
    $stmt->execute(['u' => $username]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    // Baris 60: Verifikasi pencocokan MD5
    if ($row && md5($password) === $row['password_hash']) {
        http_response_code(200);
        echo "Login berhasil untuk pengguna " . htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
    } else {
        http_response_code(401);
        echo "Login gagal: Kredensial tidak cocok.";
    }
}
