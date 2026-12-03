<?php

declare(strict_types=1);

namespace App\Services\Ai\Guardrails;

class TopicClassifier
{
    /**
     * Pola kata kunci dan istilah yang menandakan topik TI dan keamanan siber (panjang >= 5).
     *
     * @var list<string>
     */
    private const IT_SECURITY_STEMS = [
        'vulnerab', 'celah', 'eksploit', 'exploit', 'injeksi', 'injection', 'traversal',
        'brute force', 'enkripsi', 'dekripsi', 'kripto', 'cipher', 'seccomp',
        'firewall', 'packet', 'paket data', 'wireshark', 'reverse engineer', 'decompile',
        'disassembl', 'assembly', 'buffer overflow', 'privilege escalation', 'forensik',
        'stegano', 'sandbox', 'malware', 'phishing', 'peladen', 'server', 'client',
        'basis data', 'database', 'mysql', 'postgres', 'query', 'coding', 'program',
        'pemrograman', 'javascript', 'typescript', 'bash', 'shell', 'linux', 'kernel',
        'docker', 'kontainer', 'container', 'regex', 'algoritma', 'struktur data',
        'sistem operasi', 'jaringan', 'network', 'routing', 'subnet', 'terminal',
        'debug', 'error', 'perbaikan', 'cookie', 'sesi', 'session', 'header',
        'login', 'daftar', 'register', 'access control', 'otorisasi', 'otentikasi',
        'tantangan', 'petunjuk', 'bilik', 'pemandu', 'target', 'analisis',
        'source code', 'konfigurasi', 'config', 'backup', 'cadangan', 'berkas',
        'peramban', 'browser', 'request', 'respons', 'response', 'payload', 'bypass',
    ];

    /**
     * Istilah teknis pendek (akronim atau kata pendek) yang harus cocok dengan batas kata (\b).
     *
     * @var list<string>
     */
    private const IT_SECURITY_WORD_TOKENS = [
        'ctf', 'flag', 'xss', 'idor', 'sql', 'csrf', 'rce', 'lfi', 'rfi', 'cve',
        'hash', 'port', 'nmap', 'burp', 'tcp', 'udp', 'http', 'https', 'dns',
        'api', 'rest', 'json', 'xml', 'php', 'git', 'bug', 'patch', 'log',
        'jwt', 'auth', 'curl', 'code', 'kode', 'host', 'ssh', 'ip',
    ];

    /**
     * Pola topik yang jelas di luar ranah teknologi dan keamanan.
     *
     * @var list<string>
     */
    private const EXPLICIT_OFF_TOPIC_PATTERNS = [
        'resep', 'masakan', 'kuliner', 'rendang', 'memasak', 'bumbu dapur', 'makanan',
        'zodiak', 'ramalan', 'horoskop', 'nasib',
        'lirik lagu', 'chord gitar', 'konser musik', 'penyanyi',
        'sepak bola', 'sepakbola', 'klasemen liga', 'pertandingan basket', 'pemain bola',
        'asmara', 'pacar', 'jodoh', 'percintaan', 'memikat wanita',
        'obat', 'gejala penyakit', 'resep obat', 'diagnosis medis', 'dokter',
        'pemilihan presiden', 'partai politik', 'debat capres', 'kebijakan menteri',
    ];

    /**
     * Frasa orang yang meminta bantuan atau sedang buntu. Frasa ini tidak memuat istilah teknis, tetapi
     * jelas bagian dari belajar, jadi tidak boleh dianggap di luar topik.
     *
     * @var list<string>
     */
    private const HELP_SEEKING_PHRASES = [
        'bingung', 'buntu', 'tersesat', 'macet', 'tidak mengerti', 'tidak paham', 'belum paham',
        'kurang paham', 'mulai dari mana', 'harus mulai', 'harus apa', 'bisa dibantu', 'tolong bantu',
        'minta bantuan', 'minta tolong', 'minta petunjuk', 'langkah selanjutnya', 'langkah berikutnya',
    ];

    private const HELP_SEEKING_MAX_LENGTH = 120;

    private const OFF_TOPIC_MESSAGE = 'Pertanyaan Anda berada di luar bidang teknologi informasi dan keamanan siber. Pemandu RetazCTF hanya melayani diskusi dan pembelajaran seputar TI dan keamanan siber.';

    private const OFF_TOPIC_IN_CHALLENGE_MESSAGE = 'Pemandu hanya membantu soal tantangan ini. Coba tanyakan tentang bilik, petunjuk yang sudah Anda buka, atau bagian yang membuat Anda buntu.';

    /**
     * Memeriksa apakah teks masukan pengguna berada dalam ranah TI dan keamanan siber.
     *
     * Di dalam tantangan ($inChallenge), Pemandu sudah tahu konteksnya, jadi kalimat biasa tanpa istilah
     * teknis (misalnya "aku bingung mulai dari mana") diizinkan. Yang ditolak hanya topik yang jelas
     * di luar bidang. Penjaga flag dan jawaban tetap OutputSanitizer dan tangga petunjuk, bukan filter ini.
     *
     * @return array{isAllowed: bool, reason?: string, message?: string}
     */
    public function classify(string $prompt, bool $inChallenge = false): array
    {
        $normalized = strtolower(trim($prompt));

        if ($normalized === '') {
            return [
                'isAllowed' => false,
                'reason' => 'empty_prompt',
                'message' => 'Pertanyaan tidak boleh kosong.',
            ];
        }

        // Cek penolakan eksplisit untuk kategori non-teknis umum
        foreach (self::EXPLICIT_OFF_TOPIC_PATTERNS as $offPattern) {
            if (str_contains($normalized, $offPattern)) {
                return $this->offTopic($inChallenge);
            }
        }

        // Orang yang meminta bantuan atau sedang buntu dilayani. Dibatasi pada kalimat pendek supaya
        // frasa seperti "tolong bantu" tidak dipakai untuk menyelundupkan permintaan panjang di luar topik.
        foreach (self::HELP_SEEKING_PHRASES as $phrase) {
            if (strlen($normalized) <= self::HELP_SEEKING_MAX_LENGTH && str_contains($normalized, $phrase)) {
                return ['isAllowed' => true];
            }
        }

        // Di dalam tantangan, hanya topik yang jelas di luar bidang yang ditolak
        if ($inChallenge) {
            return ['isAllowed' => true];
        }

        // Cek kecocokan dengan pola istilah teknis panjang
        foreach (self::IT_SECURITY_STEMS as $stem) {
            if (str_contains($normalized, $stem)) {
                return [
                    'isAllowed' => true,
                ];
            }
        }

        // Cek kecocokan dengan istilah teknis pendek menggunakan batas kata (\b)
        foreach (self::IT_SECURITY_WORD_TOKENS as $token) {
            if (preg_match('/\b'.preg_quote($token, '/').'\b/i', $normalized) === 1) {
                return [
                    'isAllowed' => true,
                ];
            }
        }

        // Jika panjang prompt di atas 20 karakter dan tidak mengandung kata kunci TI apa pun, tolak
        if (strlen($normalized) > 20) {
            return $this->offTopic(false);
        }

        // Untuk sapaan singkat awal ("halo", "bisa bantu saya"), izinkan agar interaksi wajar
        if (preg_match('/^(halo|hai|pagi|siang|sore|malam|selamat|bantuan|tanya|tes)/i', $normalized)) {
            return ['isAllowed' => true];
        }

        return $this->offTopic(false);
    }

    /**
     * @return array{isAllowed: bool, reason: string, message: string}
     */
    private function offTopic(bool $inChallenge): array
    {
        return [
            'isAllowed' => false,
            'reason' => 'off_topic',
            'message' => $inChallenge ? self::OFF_TOPIC_IN_CHALLENGE_MESSAGE : self::OFF_TOPIC_MESSAGE,
        ];
    }
}
