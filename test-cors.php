<?php
/**
 * Script de test CORS
 * Testez avec : curl -X OPTIONS -H "Origin: http://localhost:61259" -H "Access-Control-Request-Method: POST" -v http://localhost:8000/api/register-militaire
 */

header('Access-Control-Allow-Origin: http://localhost:61259');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Credentials: true');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

echo json_encode([
    'message' => 'CORS test successful',
    'origin' => $_SERVER['HTTP_ORIGIN'] ?? 'No origin',
]);

