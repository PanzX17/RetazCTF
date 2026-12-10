<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProviderInterface;

class MockAiProvider implements AiProviderInterface
{
    public function __construct(
        private readonly string $modelName = 'mock-pemandu-v1'
    ) {}

    public function getName(): string
    {
        return 'mock';
    }

    public function isHealthy(): bool
    {
        return true;
    }

    /**
     * @param array{
     *   systemPrompt: string,
     *   messages: list<array{role: string, content: string}>,
     *   temperature?: float,
     *   maxTokens?: int
     * } $payload
     * @param  array<string, mixed>  $options
     * @return array{
     *   content: string,
     *   promptTokens: int,
     *   completionTokens: int,
     *   totalTokens: int,
     *   model: string,
     *   provider: string
     * }
     */
    public function generateResponse(array $payload, array $options = []): array
    {
        $system = $payload['systemPrompt'] ?? '';
        $messages = $payload['messages'] ?? [];
        $lastUserMsg = '';
        foreach (array_reverse($messages) as $m) {
            if (($m['role'] ?? '') === 'user') {
                $lastUserMsg = (string) ($m['content'] ?? '');
                break;
            }
        }

        $lowerMsg = strtolower($lastUserMsg);

        // Respons Peran 2, langkah skenario: tiga opsi tetap, berlabel simulasi di sisi pemanggil
        if (str_contains($system, 'PERAN: PENYUSUN SKENARIO')) {
            $reply = (string) json_encode(['opsi' => [
                ['judul' => 'Portal nilai dengan parameter mudah ditebak', 'pola' => 'Parameter pada alamat halaman dipercaya begitu saja sehingga data pengguna lain bisa dibuka dengan mengubah nilainya.', 'kesulitan' => 'mudah', 'langkahRantai' => 2],
                ['judul' => 'Formulir pencarian yang memantulkan masukan', 'pola' => 'Masukan pada kolom pencarian ditampilkan kembali tanpa penyaringan sehingga halaman dapat dimanipulasi.', 'kesulitan' => 'sedang', 'langkahRantai' => 3],
                ['judul' => 'Rantai dua celah pada layanan arsip', 'pola' => 'Dua kelemahan kecil yang digabung membuka akses ke berkas yang seharusnya tertutup.', 'kesulitan' => 'sulit', 'langkahRantai' => 5],
            ]], JSON_UNESCAPED_UNICODE);
            $promptTokens = (int) ceil((strlen($system) + strlen($lastUserMsg)) / 4);
            $completionTokens = (int) ceil(strlen($reply) / 4);

            return [
                'content' => $reply,
                'promptTokens' => $promptTokens,
                'completionTokens' => $completionTokens,
                'totalTokens' => $promptTokens + $completionTokens,
                'model' => $this->modelName,
                'provider' => 'mock',
            ];
        }

        // Respons Peran 2: Penyusun Tantangan
        if (str_contains($system, 'PERAN: PENYUSUN TANTANGAN')) {
            $reply = $this->generateMockChallengeDraft($lastUserMsg);
            $promptTokens = (int) ceil((strlen($system) + strlen($lastUserMsg)) / 4);
            $completionTokens = (int) ceil(strlen($reply) / 4);

            return [
                'content' => $reply,
                'promptTokens' => $promptTokens,
                'completionTokens' => $completionTokens,
                'totalTokens' => $promptTokens + $completionTokens,
                'model' => $this->modelName,
                'provider' => 'mock',
            ];
        }

        // Respons Peran 3, mode perbaikan: teks biasa berlabel simulasi (bukan JSON)
        if (str_contains($system, 'PATCH_FAILURE_EXPLAINER')) {
            $reply = '(Jawaban simulasi: layanan AI sungguhan sedang tidak aktif.) Baca hasil uji di atas: uji yang gagal menunjukkan bagian mana yang belum benar. Coba telusuri bagian kode yang menangani permintaan tersebut, lalu ubah dan verifikasi lagi.';
            $promptTokens = (int) ceil((strlen($system) + strlen($lastUserMsg)) / 4);
            $completionTokens = (int) ceil(strlen($reply) / 4);

            return [
                'content' => $reply,
                'promptTokens' => $promptTokens,
                'completionTokens' => $completionTokens,
                'totalTokens' => $promptTokens + $completionTokens,
                'model' => $this->modelName,
                'provider' => 'mock',
            ];
        }

        // Respons Peran 3: Evaluator (selalu JSON valid dan berlabel simulasi)
        if (str_contains($system, 'PERAN: EVALUATOR')) {
            $reply = (string) json_encode([
                'konsep' => 1, 'dampak' => 1, 'mitigasi' => 1,
                'umpan_balik' => '(Jawaban simulasi: layanan AI sungguhan sedang tidak aktif.) Penjelasan Anda sudah menyentuh celahnya. Tambahkan dampaknya dan cara memperbaikinya dengan lebih rinci.',
            ], JSON_UNESCAPED_UNICODE);
            $promptTokens = (int) ceil((strlen($system) + strlen($lastUserMsg)) / 4);
            $completionTokens = (int) ceil(strlen($reply) / 4);

            return [
                'content' => $reply,
                'promptTokens' => $promptTokens,
                'completionTokens' => $completionTokens,
                'totalTokens' => $promptTokens + $completionTokens,
                'model' => $this->modelName,
                'provider' => 'mock',
            ];
        }

        // Respons cerdas berbasis konteks Pemandu
        if (str_contains($lowerMsg, 'minta petunjuk') || str_contains($lowerMsg, 'petunjuk')) {
            if (str_contains($system, '[PETUNJUK TINGKAT 3: LANGKAH]')) {
                $reply = 'Untuk langkah praktisnya, periksa berkas cadangan yang tersisa di direktori publik peladen web. Buka jalur berkas tersebut secara langsung melalui peramban atau curl untuk mengamati isi konfigurasi aslinya.';
            } elseif (str_contains($system, '[PETUNJUK TINGKAT 2: ARAH]')) {
                $reply = 'Coba telusuri berkas-berkas umum yang sering ditinggalkan editor teks atau pengembang saat melakukan pencadangan manual, seperti berkas berekstensi .bak atau .old pada nama konfigurasi utama.';
            } elseif (str_contains($system, '[PETUNJUK TINGKAT 1: KONSEP]')) {
                $reply = 'Konsep dasarnya berkaitan dengan kesalahan konfigurasi keamanan (Security Misconfiguration). Editor teks sering kali meninggalkan salinan cadangan yang tidak diproses oleh modul interpreter dan dibiarkan dapat diunduh langsung sebagai teks polos.';
            } else {
                $reply = 'Anda belum membuka petunjuk di peladen. Silakan gunakan tombol "Minta Petunjuk" untuk membuka petunjuk tingkat konsep terlebih dahulu.';
            }
        } elseif (str_contains($lowerMsg, 'xss') || str_contains($lowerMsg, 'cross-site')) {
            $reply = 'Cross-Site Scripting (XSS) terjadi ketika data masukan pengguna ditampilkan kembali ke halaman web tanpa proses sanitasi atau penyandian (output encoding) yang tepat. Untuk mencegahnya, selalu lakukan htmlspecialchars pada titik keluaran.';
        } elseif (str_contains($lowerMsg, 'idor') || str_contains($lowerMsg, 'broken access')) {
            $reply = 'Insecure Direct Object References (IDOR) terjadi ketika aplikasi menggunakan parameter identitas objek secara langsung tanpa memvalidasi hak kepemilikan pengguna di peladen. Pencegahannya adalah selalu memeriksa relasi objek dengan sesi pengguna yang aktif.';
        } elseif (str_contains($lowerMsg, 'sql injection') || str_contains($lowerMsg, 'sqli')) {
            $reply = 'SQL Injection terjadi karena penggabungan parameter pengguna langsung ke sintaks query. Solusi paling kokoh adalah menggunakan prepared statements dengan query berparameter.';
        } else {
            $reply = 'Halo! Saya Pemandu '.config('identitas.nama').'. Saya siap membantu Anda memahami konsep celah keamanan, logika pemrograman aman, dan analisis kode. Silakan ajukan pertanyaan seputar skenario atau konsep yang ingin didiskusikan.';
        }

        $promptTokens = (int) ceil((strlen($system) + strlen($lastUserMsg)) / 4);
        $completionTokens = (int) ceil(strlen($reply) / 4);

        return [
            'content' => $reply,
            'promptTokens' => $promptTokens,
            'completionTokens' => $completionTokens,
            'totalTokens' => $promptTokens + $completionTokens,
            'model' => $this->modelName,
            'provider' => 'mock',
        ];
    }

    /**
     * Menghasilkan draf tantangan tiruan dalam format JSON terstruktur untuk pengujian.
     */
    private function generateMockChallengeDraft(string $userPrompt): string
    {
        $category = 'A03:2021-Injection';
        if (preg_match('/Kategori OWASP:\s*([^\n]+)/i', $userPrompt, $m)) {
            $category = trim($m[1]);
        }

        $level = 'Dasar';
        if (preg_match('/Tingkat Kesulitan:\s*([^\n]+)/i', $userPrompt, $m)) {
            $level = trim($m[1]);
        }

        $systemTarget = 'Linux Alpine + Node.js Express';
        if (preg_match('/Target Sistem[^\n]*:\s*([^\n]+)/i', $userPrompt, $m)) {
            $systemTarget = trim($m[1]);
        }

        $technique = 'SQL Injection';
        if (preg_match('/Bentuk Rintangan[^\n]*:\s*([^\n]+)/i', $userPrompt, $m)) {
            $technique = trim($m[1]);
        }

        $whatToGet = 'Flag dinamis format KANCIL{...}';
        if (preg_match('/Target Perolehan[^\n]*:\s*([^\n]+)/i', $userPrompt, $m)) {
            $whatToGet = trim($m[1]);
        }

        $story = 'Sebuah aplikasi internal kampus digunakan untuk mengelola data akademik. Terdeteksi adanya kelemahan penanganan masukan pengguna pada endpoint sensitif.';
        if (preg_match('/Konteks Cerita[^\n]*:\s*([^\n]+)/i', $userPrompt, $m)) {
            $story = trim($m[1]);
        }

        $slug = 'tantangan-'.strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', substr($technique, 0, 24))).'-'.bin2hex(random_bytes(3));

        $draft = [
            'id' => $slug,
            'title' => 'Eksploitasi Celah '.$technique,
            'summary' => 'Skenario pembelajaran praktis celah '.$technique.' pada '.$systemTarget.' dengan mitigasi kode aman.',
            'owasp_category' => $category,
            'skill_level' => $level,
            'estimated_minutes' => 25,
            'base_points' => 100,
            'container_template' => 'node-express-sqlite',
            'attack_card' => [
                'target' => $systemTarget,
                'celah' => 'Kurangnya sanitasi dan validasi masukan pada mekanisme '.$technique,
                'cara_kerja' => 'Penyerang menyisipkan muatan eksploitasi khusus untuk memanipulasi alur logika aplikasi',
                'keuntungan' => 'Memperoleh '.$whatToGet.' dan akses tidak sah ke data sensitif',
                'pertahanan' => 'Terapkan validasi skema masukan ketat dan praktik secure coding',
            ],
            'animation' => [
                'pelaku' => ['pengguna', 'aplikasi', 'penyerang'],
                'langkah' => [
                    ['dari' => 'pengguna', 'ke' => 'aplikasi', 'teks' => 'Pengguna mengirimkan permintaan normal ke sistem.'],
                    ['dari' => 'penyerang', 'ke' => 'aplikasi', 'teks' => 'Penyerang mengirimkan muatan eksploitasi '.$technique.'.'],
                    ['dari' => 'aplikasi', 'ke' => 'penyerang', 'teks' => 'Sistem mengeksekusi celah dan menghasilkan '.$whatToGet.'.'],
                ],
            ],
            'story' => $story,
            'tasks' => [
                [
                    'task_number' => 1,
                    'question' => 'Identifikasi titik masuk rentan '.$technique.' pada sistem target',
                    'type' => 'text',
                    'base_points' => 30,
                    'hints' => [
                        ['hint_level' => 1, 'deduction_percent' => 10, 'content' => 'Pelajari bagaimana parameter masukan diproses oleh peladen.'],
                        ['hint_level' => 2, 'deduction_percent' => 25, 'content' => 'Gunakan masukan uji untuk mengamati perubahan perilaku respon peladen.'],
                        ['hint_level' => 3, 'deduction_percent' => 40, 'content' => 'Periksa kolom masukan utama dan analisis format respons HTTP.'],
                    ],
                ],
                [
                    'task_number' => 2,
                    'question' => 'Lakukan eksploitasi terkontrol untuk memperoleh '.$whatToGet,
                    'type' => 'flag',
                    'base_points' => 70,
                    'hints' => [
                        ['hint_level' => 1, 'deduction_percent' => 10, 'content' => 'Pahami konsep eksploitasi teknik '.$technique.'.'],
                        ['hint_level' => 2, 'deduction_percent' => 25, 'content' => 'Susun payload khusus yang memanfaatkan celah tersebut.'],
                        ['hint_level' => 3, 'deduction_percent' => 40, 'content' => 'Kirimkan muatan eksploitasi final untuk membaca flag rahasia.'],
                    ],
                ],
            ],
            'rubric' => [
                'konsep' => 'Kemampuan mahasiswa menguraikan akar penyebab celah '.$technique.'.',
                'dampak' => 'Kemampuan mahasiswa menganalisis dampak eksploitasi terhadap kerahasiaan data.',
                'mitigasi' => 'Kemampuan mahasiswa merancang dan menerapkan perbaikan kode aman.',
            ],
            'creator_guide' => [
                'langkah' => [
                    ['alat' => 'Peramban dan curl', 'keluaran' => 'Respons halaman normal untuk masukan biasa.', 'hampir' => 'Respons berubah ukuran atau memuat pesan galat.'],
                    ['alat' => 'Burp Suite Repeater', 'keluaran' => 'Respons berbeda saat parameter diubah.', 'hampir' => 'Data yang bukan milik akun mulai muncul sebagian.'],
                    ['alat' => 'Peramban', 'keluaran' => 'Flag tampil pada halaman hasil.', 'hampir' => 'Halaman memuat data tetapi flag belum terlihat.'],
                ],
            ],
            'code_skeleton' => "// DRAF kerangka kode rentan: tinjau sebelum publish.\napp.get('/cari', (req, res) => {\n  const q = req.query.q;\n  res.send('Hasil untuk: ' + q);\n});\n",
            'application_blueprint' => [
                'system_target' => $systemTarget,
                'vulnerability_type' => $technique,
                'target_reward' => $whatToGet,
                'learning_objective' => 'Mahasiswa memahami alur celah '.$technique.' dan mampu memperbaikinya secara tuntas.',
            ],
        ];

        return (string) json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
