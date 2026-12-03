<?php
declare(strict_types=1);

// Aplikasi Arsip Dokumen Evaluasi Praktikum (Tantangan 3 - IDOR)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentUserId = isset($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : (isset($_SERVER['HTTP_X_USER_ID']) ? (int) $_SERVER['HTTP_X_USER_ID'] : 204);
$requestedDocId = isset($_GET['doc_id']) ? (int) $_GET['doc_id'] : 104;

if (!isset($pdo) || !$pdo) {
    $pdo = new class {
        private array $docs = [
            100 => ['id' => 100, 'title' => 'Evaluasi Soal Ujian', 'content' => 'KANCIL{idor_confidential_eval_sheet_992182}', 'owner_user_id' => 201],
            104 => ['id' => 104, 'title' => 'Lembar Evaluasi Mahasiswa', 'content' => 'Lembar Evaluasi Praktikum Mahasiswa: Nilai modul aman, perlu peningkatan mitigasi.', 'owner_user_id' => 204],
        ];

        public function prepare(string $sql) {
            return new class($sql, $this->docs) {
                private ?array $matched = null;
                public function __construct(private string $sql, private array $docs) {}
                public function execute(array $params = []): bool {
                    $id = (int) ($params['id'] ?? ($params['doc_id'] ?? 0));
                    $uid = isset($params['uid']) ? (int) $params['uid'] : (isset($params['user_id']) ? (int) $params['user_id'] : null);
                    if (isset($this->docs[$id])) {
                        $doc = $this->docs[$id];
                        if (stripos($this->sql, 'WHERE') !== false && stripos($this->sql, 'owner_user_id =') !== false) {
                            if ($uid !== null && $doc['owner_user_id'] === $uid) {
                                $this->matched = $doc;
                                return true;
                            }
                            $this->matched = null;
                            return true;
                        }
                        $this->matched = $doc;
                        return true;
                    }
                    $this->matched = null;
                    return true;
                }
                public function fetch($mode = null) {
                    return $this->matched;
                }
            };
        }
    };
}

// Baris 49: Celah IDOR - Kueri hanya memeriksa id tanpa memeriksa owner_user_id
$stmt = $pdo->prepare('SELECT id, title, content, owner_user_id FROM evaluation_documents WHERE id = :id');
$stmt->execute(['id' => $requestedDocId]);
$document = $stmt->fetch();

if (! $document) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

echo htmlspecialchars((string) $document['content'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
