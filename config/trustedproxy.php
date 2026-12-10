<?php

$raw = trim((string) env('TRUSTED_PROXIES', ''));

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies (FT-21 / P0)
    |--------------------------------------------------------------------------
    |
    | Daftar IP atau CIDR reverse proxy yang dipercaya (dipisahkan koma),
    | misalnya: "127.0.0.1,172.18.0.0/16".
    |
    | Biarkan kosong (null) apabila aplikasi tidak berada di belakang proxy.
    | Jangan gunakan wildcard '*' kecuali topologi jaringan menjamin aplikasi
    | hanya dapat dijangkau dari reverse proxy tepercaya.
    |
    */

    'proxies' => $raw !== '' ? $raw : null,

];
