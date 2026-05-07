<?php
session_start();

// ========== CORS ==========
$allowed_origins = ['http://localhost:3000', 'http://localhost:5173'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
}
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }
// ==========================

require_once '../config/database.php';

$data = json_decode(file_get_contents("php://input"), true);
if (!$data || !isset($data['email'], $data['password'])) {
    echo json_encode(["success" => false, "message" => "Email et mot de passe requis"]);
    exit();
}

$email = trim(strtolower($data['email']));
$password = $data['password'];

$sql = "SELECT id, nom, prenom, email, phone, password, role, address FROM utilisateurs WHERE email = ?";
$stmt = $db->prepare($sql);
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["success" => false, "message" => "Email ou mot de passe incorrect"]);
    exit();
}

$user = $result->fetch_assoc();

if (!password_verify($password, $user['password'])) {
    echo json_encode(["success" => false, "message" => "Email ou mot de passe incorrect"]);
    exit();
}

$_SESSION['user_id'] = $user['id'];
$_SESSION['user_nom'] = $user['nom'];
$_SESSION['user_prenom'] = $user['prenom'];
$_SESSION['user_email'] = $user['email'];
$_SESSION['user_role'] = $user['role'];
$_SESSION['user_address'] = $user['address'];

$welcome = ($user['role'] === 'admin')
    ? "Bienvenue Administrateur {$user['prenom']}"
    : "Bienvenue {$user['prenom']} {$user['nom']}";

echo json_encode([
    "success" => true,
    "message" => $welcome,
    "user" => [
        "id" => $user['id'],
        "nom" => $user['nom'],
        "prenom" => $user['prenom'],
        "email" => $user['email'],
        "phone" => $user['phone'],
        "role" => $user['role'],
        "address" => $user['address']
    ]
]);
$stmt->close();
?>