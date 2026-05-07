<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/config/database.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];

// Routeur simplifié
if (strpos($path, 'contact') !== false) {
    require_once __DIR__ . '/contact.php';
} 
elseif (strpos($path, 'plats') !== false) {
    require_once __DIR__ . '/plats.php';
}
else {
    echo json_encode(["success" => false, "message" => "API Benna Tounsiya"]);
}
?>