<?php
// ========== EN-TÊTES CORS ==========
$allowed_origins = ['http://localhost:5173', 'http://localhost:3000'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
}
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}
// ===================================

/**
 * Déconnexion
 * POST /api/auth/logout.php
 */

// Démarrer la session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vérifier si l'utilisateur est connecté
if (isset($_SESSION['user_id'])) {
    $userName = $_SESSION['user_prenom'] . ' ' . $_SESSION['user_nom'];
    
    // Détruire la session
    $_SESSION = array();
    
    // Supprimer le cookie de session
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }
    
    // Détruire la session
    session_destroy();
    
    echo json_encode([
        "success" => true,
        "message" => "Déconnexion réussie. À bientôt $userName !"
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "Aucune session active"
    ]);
}
?>