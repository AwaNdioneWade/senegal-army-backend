<?php
/**
 * Script de test pour vérifier que le serveur Laravel répond
 * Accédez à ce fichier via : http://localhost:8000/test-route.php
 * ou via votre URL Laragon
 */

echo "✅ Le serveur PHP fonctionne !\n";
echo "URL de base : " . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'Non défini') . "\n";
echo "Document root : " . (isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : 'Non défini') . "\n";

// Vérifier si Laravel est accessible
$laravelPath = __DIR__ . '/public/index.php';
if (file_exists($laravelPath)) {
    echo "✅ Fichier index.php Laravel trouvé\n";
} else {
    echo "❌ Fichier index.php Laravel non trouvé à : $laravelPath\n";
}

