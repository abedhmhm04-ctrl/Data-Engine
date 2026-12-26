<?php

return [
     'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'register'],
'allowed_methods' => ['*'],
'allowed_origins' => [
    'http://localhost:3000',
    'http://localhost:5173',
    'https://b2b-sas-system.hminabd71.workers.dev',
], // ضع روابط React هنا
'allowed_origins_patterns' => [],
'allowed_headers' => ['*'],
'exposed_headers' => [],
'max_age' => 0,
'supports_credentials' => true, // مهم جداً للمصادقة
   ];
