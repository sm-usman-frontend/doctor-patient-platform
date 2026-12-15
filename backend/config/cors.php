<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| Sirf apni React website ko browser se API istemal karne dein.
| CORS_ALLOWED_ORIGINS mein comma se alag mukammal origins likhein,
| masalan: https://example.com,https://www.example.com
| Agar ye khali ho to FRONTEND_URL istemal hota hai. Production mein
| wildcard (*) kabhi mat rakhein.
|
*/

$origins = array_values(array_filter(array_map(
    fn (string $origin) => rtrim(trim($origin), '/'),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:5173')))
)));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => $origins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],
    'exposed_headers' => [],
    'max_age' => 3600,
    // Token Authorization header se jata hai, cookie credentials nahi chahiyein.
    'supports_credentials' => false,
];
