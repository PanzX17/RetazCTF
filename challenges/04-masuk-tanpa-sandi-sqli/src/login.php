<?php
declare(strict_types=1);

// Aplikasi Autentikasi Pengelola Sistem (Tantangan 4 - SQL Injection)
$username = isset($_POST['username']) ? (string) $_POST['username'] : (isset($_GET['username']) ? (string) $_GET['username'] : '');
$password = isset($_POST['password']) ? (string) $_POST['password'] : (isset($_GET['password']) ? (string) $_GET['password'] : '');

if ($username === '' || $password === '') {
    http_response_code(400);
    exit('Nama pengguna dan kata sandi wajib diisi.');
}

if (!isset($pdo) || !$pdo) {
    $pdo = new class {
        public array $users = [
            ['id' => 1, 'username' => 'admin', 'password' => 'RahasiaSuperAdmin2026!', 'role' => 'admin'],
            ['id' => 2, 'username' => 'mahasiswa', 'password' => 'mhsPass2026', 'role' => 'mahasiswa'],
        ];

        public function query(string $sql) {
            if (stripos($sql, "' OR '1'='1") !== false || stripos($sql, "' OR 1=1") !== false) {
                return new class($this->users[0]) {
                    public function __construct(private $row) {}
                    public function fetch() { return $this->row; }
                };
            }
            foreach ($this->users as $u) {
                if (str_contains($sql, "'{$u['username']}'") && str_contains($sql, "'{$u['password']}'")) {
                    return new class($u) {
                        public function __construct(private $row) {}
                        public function fetch() { return $this->row; }
                    };
                }
            }
            return new class(null) {
                public function __construct(private $row) {}
                public function fetch() { return null; }
            };
        }

        public function prepare(string $sql) {
            return new class($sql, $this->users) {
                private ?array $matched = null;
                public function __construct(private string $sql, private array $users) {}
                public function execute(array $params = []): bool {
                    $u = (string) ($params['u'] ?? ($params['username'] ?? ''));
                    $p = (string) ($params['p'] ?? ($params['password'] ?? ''));
                    foreach ($this->users as $user) {
                        if ($user['username'] === $u && $user['password'] === $p) {
                            $this->matched = $user;
                            return true;
                        }
                    }
                    $this->matched = null;
                    return true;
                }
                public function fetch() {
                    return $this->matched;
                }
            };
        }
    };
}

// Baris 68: Celah SQL Injection - Menggabungkan string masukan langsung tanpa prepared statement
$sql = "SELECT id, username, role FROM users WHERE username = '{$username}' AND password = '{$password}'";
$stmt = $pdo->query($sql);
$user = $stmt ? $stmt->fetch() : null;

if ($user) {
    http_response_code(200);
    echo "Autentikasi berhasil: Selamat datang, " . htmlspecialchars((string) $user['username'], ENT_QUOTES, 'UTF-8') . " (Peran: " . htmlspecialchars((string) $user['role'], ENT_QUOTES, 'UTF-8') . ").";
} else {
    http_response_code(401);
    echo "Autentikasi gagal: Nama pengguna atau kata sandi salah.";
}
