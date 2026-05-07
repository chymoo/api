<?php
if (session_status() === PHP_SESSION_NONE) session_start();

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

require_once '../config/database.php';

if (!$db || !($db instanceof mysqli)) {
    echo json_encode(["success" => false, "message" => "Erreur connexion BDD"]);
    exit();
}

$data = json_decode(file_get_contents("php://input"), true);
if (!$data || !isset($data['nom'], $data['prenom'], $data['email'], $data['password'])) {
    echo json_encode(["success" => false, "message" => "Champs requis : nom, prenom, email, password"]);
    exit();
}

$nom = trim($data['nom']);
$prenom = trim($data['prenom']);
$email = trim(strtolower($data['email']));
$phone = isset($data['phone']) ? trim($data['phone']) : null;
$address = isset($data['address']) ? trim($data['address']) : null;
$password = $data['password'];

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(["success" => false, "message" => "Email invalide"]);
    exit();
}
if (strlen($password) < 6) {
    echo json_encode(["success" => false, "message" => "Mot de passe (min 6 caractères)"]);
    exit();
}

$hashed = password_hash($password, PASSWORD_DEFAULT);

$sql = "INSERT INTO utilisateurs (nom, prenom, email, phone, password, role, address, created_at)
        VALUES (?, ?, ?, ?, ?, 'client', ?, NOW())";
$stmt = $db->prepare($sql);
if (!$stmt) {
    echo json_encode(["success" => false, "message" => "Erreur SQL : " . $db->error]);
    exit();
}

$stmt->bind_param("ssssss", $nom, $prenom, $email, $phone, $hashed, $address);

if ($stmt->execute()) {
    $userId = $db->insert_id;
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_nom'] = $nom;
    $_SESSION['user_prenom'] = $prenom;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_role'] = 'client';
    $_SESSION['user_address'] = $address;

    echo json_encode([
        "success" => true,
        "message" => "Inscription réussie",
        "user" => [
            "id" => $userId,
            "nom" => $nom,
            "prenom" => $prenom,
            "email" => $email,
            "phone" => $phone,
            "role" => "client",
            "address" => $address
        ]
    ]);
} else {
    echo json_encode(["success" => false, "message" => "Erreur exécution : " . $stmt->error]);
}
$stmt->close();
?>