<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Origines spécifiques
    'allowed_origins' => [
        env('FRONTEND_URL', 'http://localhost:4200'),
    ],

    // Autoriser tous les ports localhost en développement (nécessaire car Angular utilise des ports dynamiques)
    'allowed_origins_patterns' => [
        '#^http://localhost:\d+$#', // Tous les ports localhost
        '#^http://127\.0\.0\.1:\d+$#', // Tous les ports 127.0.0.1
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
