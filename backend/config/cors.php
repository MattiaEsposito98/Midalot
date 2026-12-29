<?php

$allowedOrigins = array_values(array_filter(array_map(
    fn (string $origin): string => rtrim(trim($origin), '/'),
    explode(',', env(
        'CORS_ALLOWED_ORIGINS',
        env('FRONTEND_URL', 'http://localhost:5173') . ',' . env('APP_URL', 'http://localhost:8000')
    ))
)));

return [
    'paths' => ['api/*', 'cities/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $allowedOrigins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    // Il browser ricorda il permesso per 2 ore (massimo di Chrome): con 0 ogni chiamata ne faceva
    // due, e dal telefono ogni risposta del Midalario partiva con un giro di rete in piu'.
    'max_age' => 7200,
    'supports_credentials' => false,
];
