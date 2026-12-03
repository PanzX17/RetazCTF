<?php
declare(strict_types=1);

// Booth runtime helpers. This file is not part of the code students analyse or patch.
// Booth images copy it from the named build context "booth-runtime" (scripts/build-challenge-images.sh).

const KANCIL_FLAG_FILE = '/var/www/kancil/flag.txt';

/** Returns the per-booth flag injected by the orchestrator, or stops with 503 if it is missing. */
function kancil_flag(): string
{
    $flag = is_readable(KANCIL_FLAG_FILE) ? trim((string) file_get_contents(KANCIL_FLAG_FILE)) : '';
    if ($flag === '') {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Bilik belum siap: flag bilik tidak ditemukan. Akhiri bilik, lalu mulai lagi.');
    }

    return $flag;
}

function kancil_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Minimal page frame so every booth looks like a small, plausible campus application. */
function kancil_page(string $title, string $bodyHtml): void
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>' . kancil_e($title) . '</title>'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<style>body{font-family:system-ui,sans-serif;max-width:46rem;margin:2rem auto;padding:0 1rem;'
        . 'color:#1d2a24;background:#f6f8f7}header{border-bottom:1px solid #c9d3ce;margin-bottom:1.5rem}'
        . 'label{display:block;margin:.6rem 0 .2rem}input{padding:.45rem;width:100%;max-width:22rem}'
        . 'button{margin-top:.8rem;padding:.45rem 1rem}table{border-collapse:collapse}'
        . 'td,th{border:1px solid #c9d3ce;padding:.35rem .6rem;text-align:left}'
        . '.catatan{color:#5a6b63;font-size:.9rem}.sukses{background:#e3f1e9;padding:.8rem}</style>'
        . '</head><body><header><h1>' . kancil_e($title) . '</h1></header>' . $bodyHtml . '</body></html>';
}
