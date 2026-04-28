<?php
/**
 * Inscription Client
 * POST /api/auth/register.php
 */

// Démarrer la session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Configuration des en-têtes CORS
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Connexion à la base de données
$host = "localhost";
$dbname = "benna_tounsiya";
$username = "root";
$password = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(["success" => false, "message" => "Erreur de connexion BDD: " . $e->getMessage()]);
    exit();
}

// Lire les données JSON
$data = json_decode(file_get_contents("php://input"), true);

// Vérifier les données
if ($data === null) {
    echo json_encode(["success" => false, "message" => "Données JSON invalides"]);
    exit();
}

// 1. VALIDATION DES CHAMPS REQUIS
$required_fields = ['nom', 'prenom', 'email', 'password'];
$missing_fields = [];

foreach ($required_fields as $field) {
    if (empty($data[$field])) {
        $missing_fields[] = $field;
    }
}

if (!empty($missing_fields)) {
    echo json_encode([
        "success" => false, 
        "message" => "Champs requis manquants: " . implode(', ', $missing_fields)
    ]);
    exit();
}

// 2. NETTOYAGE DES DONNÉES
$nom = trim($data['nom']);
$prenom = trim($data['prenom']);
$email = trim(strtolower($data['email']));
$telephone = isset($data['telephone']) ? trim($data['telephone']) : null;
$address = isset($data['address']) ? trim($data['address']) : null;
$password = $data['password'];

// 3. VALIDATION DE L'EMAIL
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(["success" => false, "message" => "Email invalide"]);
    exit();
}

// 4. VALIDATION DU MOT DE PASSE
if (strlen($password) < 6) {
    echo json_encode(["success" => false, "message" => "Le mot de passe doit contenir au moins 6 caractères"]);
    exit();
}

// 5. HASHAGE DU MOT DE PASSE
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

try {
    // 6. VÉRIFIER SI L'EMAIL EXISTE DÉJÀ
    $checkQuery = "SELECT id FROM utilisateurs WHERE email = :email";
    $checkStmt = $pdo->prepare($checkQuery);
    $checkStmt->execute([':email' => $email]);
    
    if ($checkStmt->rowCount() > 0) {
        echo json_encode(["success" => false, "message" => "Cet email est déjà utilisé"]);
        exit();
    }
    
    // 7. INSERTION DU NOUVEL UTILISATEUR
    $sql = "INSERT INTO utilisateurs (nom, prenom, email, telephone, password, role, address, created_at) 
            VALUES (:nom, :prenom, :email, :telephone, :password, 'client', :address, NOW())";
    
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([
        ':nom' => $nom,
        ':prenom' => $prenom,
        ':email' => $email,
        ':telephone' => $telephone,
        ':password' => $hashedPassword,
        ':address' => $address
    ]);
    
    if ($result) {
        $userId = $pdo->lastInsertId();
        
        // 8. CRÉER LA SESSION
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_nom'] = $nom;
        $_SESSION['user_prenom'] = $prenom;
        $_SESSION['user_email'] = $email;
        $_SESSION['user_role'] = 'client';
        $_SESSION['user_address'] = $address;
        
        // 9. RÉPONSE SUCCÈS
        echo json_encode([
            "success" => true,
            "message" => "Inscription réussie ! Bienvenue $prenom $nom",
            "user" => [
                "id" => $userId,
                "nom" => $nom,
                "prenom" => $prenom,
                "email" => $email,
                "role" => "client",
                "address" => $address
            ]
        ]);
    } else {
        echo json_encode(["success" => false, "message" => "Erreur lors de l'insertion"]);
    }
    
} catch(PDOException $e) {
    echo json_encode(["success" => false, "message" => "Erreur BDD: " . $e->getMessage()]);
}
?>