<?php

/*
 * Product identity. The displayed name lives only here (docs/KEPUTUSAN.md items 1, 27 and 31).
 * Every page, email, page title and AI persona reads it from this file. Change it in one place
 * or set the environment variables, never inside a view or a stylesheet.
 */
return [
    'nama' => env('IDENTITAS_NAMA', 'RetazCTF'),
    'tagline' => env('IDENTITAS_TAGLINE', 'Latihan keamanan siber di lingkungan terisolasi'),
    'subjudul' => env('IDENTITAS_SUBJUDUL', 'Serang aplikasi rentan di dalam bilik, perbaiki kodenya, lalu buktikan perbaikannya lolos uji otomatis.'),
];
