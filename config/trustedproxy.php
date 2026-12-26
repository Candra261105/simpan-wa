<?php

return [
    // Dibaca oleh TrustProxies setelah konfigurasi aplikasi selesai bootstrap.
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
];
