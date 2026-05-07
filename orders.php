<?php
// ========== EN-TÊTES CORS ==========
$origin = $_SERVER['HTTP_ORIGIN'] ?? 'http://localhost:3000';
$allowedOrigins = ['http://localhost:3000', 'http://localhost:5173'];
if (in_array($origin, $allowedOrigins)) {
    header("Access-Control-Allow-Origin: $origin");
}
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}
// ===================================

session_start();
require_once __DIR__ . '/config/mailer.php';  // ← AJOUTE CETTE LIGNE

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Vous devez être connecté"]);
    exit();
}

$client_id = $_SESSION['user_id'];
$role = $_SESSION['user_role'] ?? 'client';

$host = "localhost";
$dbname = "benna_tounsiya";
$username = "root";
$password = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(["success" => false, "message" => "Erreur BDD: " . $e->getMessage()]);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

try {
    if ($method === 'GET') {
        if ($id > 0) {
            getOrderById($pdo, $id, $client_id, $role);
        } else {
            getUserOrders($pdo, $client_id, $role);
        }
    } elseif ($method === 'POST' && $action === 'create') {
        createOrder($pdo, $client_id);
    } elseif ($method === 'PUT' && $action === 'cancel' && $id > 0) {
        cancelOrder($pdo, $id, $client_id);
    } elseif ($method === 'PUT' && $role === 'admin' && $action === 'status' && $id > 0) {
        updateOrderStatus($pdo, $id);
    } elseif ($method === 'DELETE' && $role === 'admin' && $id > 0) {
        deleteOrder($pdo, $id);
    } else {
        echo json_encode(["success" => false, "message" => "Action non trouvée"]);
    }
} catch(Exception $e) {
    echo json_encode(["success" => false, "message" => "Erreur: " . $e->getMessage()]);
}

// ============ FONCTIONS ============

function getUserOrders($pdo, $client_id, $role) {
    try {
        if ($role === 'admin') {
            // ✅ Ajout des champs nom et prenom pour l'admin
            $sql = "SELECT o.*, u.nom, u.prenom 
                    FROM orders o 
                    LEFT JOIN utilisateurs u ON o.client_id = u.id 
                    ORDER BY o.order_date DESC";
            $stmt = $pdo->query($sql);
        } else {
            $sql = "SELECT o.*, u.nom, u.prenom 
                    FROM orders o 
                    LEFT JOIN utilisateurs u ON o.client_id = u.id 
                    WHERE o.client_id = ? 
                    ORDER BY o.order_date DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$client_id]);
        }
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(["success" => true, "data" => $orders]);
    } catch(PDOException $e) {
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}
function getOrderById($pdo, $order_id, $client_id, $role) {
    try {
        if ($role === 'admin') {
            $sql = "SELECT o.*, u.nom, u.prenom 
                    FROM orders o 
                    LEFT JOIN utilisateurs u ON o.client_id = u.id 
                    WHERE o.id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$order_id]);
        } else {
            $sql = "SELECT o.*, u.nom, u.prenom 
                    FROM orders o 
                    LEFT JOIN utilisateurs u ON o.client_id = u.id 
                    WHERE o.id = ? AND o.client_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$order_id, $client_id]);
        }
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            $sqlItems = "SELECT oi.*, p.nom as plat_name 
                         FROM order_items oi 
                         LEFT JOIN plats p ON oi.dish_id = p.id 
                         WHERE oi.order_id = ?";
            $stmtItems = $pdo->prepare($sqlItems);
            $stmtItems->execute([$order_id]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            $order['items'] = $items;
            echo json_encode(["success" => true, "data" => $order]);
        } else {
            echo json_encode(["success" => false, "message" => "Commande non trouvée"]);
        }
    } catch(PDOException $e) {
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}

function createOrder($pdo, $client_id) {
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!$data || !isset($data['items']) || empty($data['items'])) {
        echo json_encode(["success" => false, "message" => "Panier vide"]);
        return;
    }
    
    $delivery_address = isset($data['delivery_address']) ? trim($data['delivery_address']) : '';
    $payment_method = isset($data['payment_method']) ? trim($data['payment_method']) : 'cash';
    $notes = isset($data['notes']) ? trim($data['notes']) : null;
    $delivery_date = $data['delivery_date'] ?? null;
    $delivery_time = $data['delivery_time'] ?? null;
    
    if (empty($delivery_address)) {
        echo json_encode(["success" => false, "message" => "Adresse de livraison requise"]);
        return;
    }
    
    $total_amount = 0;
    $validItems = [];
    
    foreach ($data['items'] as $item) {
        if (!isset($item['dish_id']) || !isset($item['quantity']) || $item['quantity'] <= 0) continue;
        
        // 🔥 CORRECTION : utiliser 'prix' au lieu de 'price'
        $stmt = $pdo->prepare("SELECT id, prix FROM plats WHERE id = ?");
        $stmt->execute([$item['dish_id']]);
        $plat = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($plat) {
            $prix_unitaire = floatval($plat['prix']);
            $qty = intval($item['quantity']);
            $subtotal = $prix_unitaire * $qty;
            $total_amount += $subtotal;
            $validItems[] = [
                'dish_id' => $item['dish_id'],
                'quantity' => $qty,
                'unit_price' => $prix_unitaire,
                'subtotal' => $subtotal,
                'special_instructions' => isset($item['special_instructions']) ? trim($item['special_instructions']) : null
            ];
        }
    }
    
    if (count($validItems) === 0) {
        echo json_encode(["success" => false, "message" => "Aucun article valide"]);
        return;
    }
    
    try {
        $pdo->beginTransaction();
        
        $sql = "INSERT INTO orders (client_id, total_amount, delivery_address, status, payment_method, delivery_date, delivery_time, notes) 
                VALUES (?, ?, ?, 'pending', ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$client_id, $total_amount, $delivery_address, $payment_method, $delivery_date, $delivery_time, $notes]);
        $order_id = $pdo->lastInsertId();
        
        $sqlItem = "INSERT INTO order_items (order_id, dish_id, quantity, unit_price, subtotal, special_instructions) 
                    VALUES (?, ?, ?, ?, ?, ?)";
        $stmtItem = $pdo->prepare($sqlItem);
        foreach ($validItems as $item) {
            $stmtItem->execute([
                $order_id,
                $item['dish_id'],
                $item['quantity'],
                $item['unit_price'],
                $item['subtotal'],
                $item['special_instructions']
            ]);
        }
        
        $pdo->commit();
        
        echo json_encode([
            "success" => true,
            "message" => "Commande créée",
            "order_id" => $order_id,
            "total" => $total_amount
        ]);
    } catch(PDOException $e) {
        $pdo->rollBack();
        echo json_encode(["success" => false, "message" => "Erreur: " . $e->getMessage()]);
    }
}

function cancelOrder($pdo, $order_id, $client_id) {
    try {
        $role = $_SESSION['user_role'] ?? 'client';
        if ($role === 'admin') {
            $sql = "SELECT status FROM orders WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$order_id]);
        } else {
            $sql = "SELECT status FROM orders WHERE id = ? AND client_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$order_id, $client_id]);
        }
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$order) {
            echo json_encode(["success" => false, "message" => "Commande non trouvée"]);
            return;
        }
        
        if ($order['status'] !== 'pending') {
            echo json_encode(["success" => false, "message" => "Impossible d'annuler"]);
            return;
        }
        
        $sql = "UPDATE orders SET status = 'cancelled' WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$order_id]);
        
        echo json_encode(["success" => true, "message" => "Commande annulée"]);
    } catch(PDOException $e) {
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}
function updateOrderStatus($pdo, $order_id) {
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!isset($data['status'])) {
        echo json_encode(["success" => false, "message" => "Statut requis"]);
        return;
    }
    
    $allowed = ['pending', 'preparing', 'ready', 'delivered', 'cancelled'];
    if (!in_array($data['status'], $allowed)) {
        echo json_encode(["success" => false, "message" => "Statut invalide"]);
        return;
    }
    
    try {
        // 🔥 CORRECTION : utiliser $order_id (déjà passé en paramètre)
        $sql = "UPDATE orders SET status = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$data['status'], $order_id]);
        
        $emailSent = false;
        $emailMessage = '';
        
        // ✉️ Envoyer email si statut = 'delivered' (livrée)
        if ($data['status'] === 'delivered') {
            try {
                $stmt2 = $pdo->prepare("
                    SELECT o.*, u.nom, u.prenom, u.email 
                    FROM orders o
                    LEFT JOIN utilisateurs u ON o.client_id = u.id
                    WHERE o.id = ?
                ");
                $stmt2->execute([$order_id]);
                $order = $stmt2->fetch(PDO::FETCH_ASSOC);
                
                if ($order && !empty($order['email'])) {
                    if (function_exists('sendOrderDeliveryEmail')) {
                        $emailSent = sendOrderDeliveryEmail(
                            $order['email'],
                            trim($order['prenom'] . ' ' . $order['nom']),
                            [
                                'order_id' => $order['id'],
                                'total' => $order['total_amount'],
                                'date' => $order['order_date'],
                                'address' => $order['delivery_address']
                            ]
                        );
                        $emailMessage = $emailSent ? " et email de livraison envoyé ✉️" : " (email non envoyé)";
                    } else {
                        $emailMessage = " (fonction email non disponible)";
                    }
                } else {
                    $emailMessage = " (email client manquant)";
                }
            } catch (Exception $emailError) {
                error_log("Erreur email livraison: " . $emailError->getMessage());
                $emailMessage = " (erreur email)";
            }
        }
        
        echo json_encode([
            "success" => true, 
            "message" => "Statut mis à jour" . $emailMessage,
            "email_sent" => $emailSent
        ]);
    } catch(PDOException $e) {
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}

function deleteOrder($pdo, $order_id) {
    try {
        $sql = "DELETE FROM orders WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$order_id]);
        
        echo json_encode(["success" => true, "message" => "Commande supprimée"]);
    } catch(PDOException $e) {
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}
?>