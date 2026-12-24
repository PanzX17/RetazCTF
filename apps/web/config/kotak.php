<?php

/*
 * Kotak Serang (KEPUTUSAN butir 30). Off unless set: ticking it on a lab node without the desktop image
 * makes the whole booth fail to start.
 */
return [
    'aktif' => filter_var(env('KOTAK_SERANG_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
];
