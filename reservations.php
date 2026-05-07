<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

// ========== CORS ==========
$allowed_origins = ['http://localhost:3000', 'http://localhost:5173'];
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
// ==========================

session_start();
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Vous devez être connecté"]);
    exit();
}

$user_id = $_SESSION['user_id'];
$role    = $_SESSION['user_role'] ?? 'client';
$method  = $_SERVER['REQUEST_METHOD'];
$action  = $_GET['action'] ?? '';
$id      = isset($_GET['id']) ? intval($_GET['id']) : 0;

try {

    // ============ GET - Toutes les tables ============
    if ($method === 'GET' && $action === 'tables') {
        $result = $db->query("SELECT * FROM tables ORDER BY numero");
        if (!$result) throw new Exception($db->error);
        $tables = $result->fetch_all(MYSQLI_ASSOC);
        echo json_encode(["success" => true, "data" => $tables]);
    }

    // ============ GET - Tables disponibles ============
    elseif ($method === 'GET' && $action === 'disponibles') {
        $date     = $_GET['date']     ?? '';
        $heure    = $_GET['heure']    ?? '';
        $couverts = intval($_GET['couverts'] ?? 1);

        if (empty($date) || empty($heure)) {
            echo json_encode(["success" => false, "message" => "Date et heure requises"]);
            exit();
        }

        $sql = "SELECT t.* FROM tables t 
                WHERE t.capacite >= ?
                  AND t.status = 'disponible'
                  AND t.id NOT IN (
                      SELECT rt.table_id FROM reservations r
                      JOIN reservation_tables rt ON r.id = rt.reservation_id
                      WHERE r.date_reservation = ? 
                        AND r.heure_reservation = ? 
                        AND r.status NOT IN ('terminee', 'annulee')
                  )
                ORDER BY t.capacite ASC";

        $stmt = $db->prepare($sql);
        if (!$stmt) throw new Exception($db->error);
        $stmt->bind_param("iss", $couverts, $date, $heure);
        $stmt->execute();
        $tables = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        echo json_encode(["success" => true, "data" => $tables]);
    }

    // ============ GET - Toutes les réservations ============
    elseif ($method === 'GET' && $action === '') {
        if ($role === 'admin') {
            // ✅ CORRIGÉ — ajout de u.email
            $result = $db->query("
                SELECT r.*, u.nom, u.prenom, u.phone, u.email
                FROM reservations r 
                LEFT JOIN utilisateurs u ON r.client_id = u.id 
                ORDER BY r.date_reservation DESC
            ");
            if (!$result) throw new Exception($db->error);
            $data = $result->fetch_all(MYSQLI_ASSOC);
        } else {
            $stmt = $db->prepare("
                SELECT * FROM reservations 
                WHERE client_id = ? 
                ORDER BY date_reservation DESC
            ");
            if (!$stmt) throw new Exception($db->error);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        echo json_encode(["success" => true, "data" => $data]);
    }

    // ============ POST - Créer une réservation ============
    elseif ($method === 'POST' && $action === 'create') {
        $input = json_decode(file_get_contents("php://input"), true);

        if (!$input || empty($input['date_reservation']) || empty($input['heure_reservation']) 
            || empty($input['couverts']) || empty($input['table_ids'])) {
            echo json_encode(["success" => false, "message" => "Données manquantes"]);
            exit();
        }

        $date      = $input['date_reservation'];
        $heure     = $input['heure_reservation'];
        $couverts  = intval($input['couverts']);
        $table_ids = $input['table_ids'];
        $notes     = $input['notes'] ?? null;

        $placeholders = implode(',', array_fill(0, count($table_ids), '?'));
        $sqlCheck = "SELECT t.id FROM tables t 
                     WHERE t.id IN ($placeholders) 
                       AND t.status = 'disponible'
                       AND t.id NOT IN (
                           SELECT rt.table_id FROM reservations r
                           JOIN reservation_tables rt ON r.id = rt.reservation_id
                           WHERE r.date_reservation = ? 
                             AND r.heure_reservation = ? 
                             AND r.status NOT IN ('terminee', 'annulee')
                       )";

        $stmt   = $db->prepare($sqlCheck);
        if (!$stmt) throw new Exception($db->error);
        $types  = str_repeat('i', count($table_ids)) . 'ss';
        $params = array_merge($table_ids, [$date, $heure]);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows !== count($table_ids)) {
            echo json_encode(["success" => false, "message" => "Certaines tables ne sont plus disponibles"]);
            exit();
        }

        $db->begin_transaction();
        try {
            $stmt = $db->prepare("
                INSERT INTO reservations (client_id, date_reservation, heure_reservation, couverts, status, notes) 
                VALUES (?, ?, ?, ?, 'en_attente', ?)
            ");
            if (!$stmt) throw new Exception($db->error);
            $stmt->bind_param("issis", $user_id, $date, $heure, $couverts, $notes);
            $stmt->execute();
            $reservation_id = $db->insert_id;

            $stmtRel = $db->prepare("INSERT INTO reservation_tables (reservation_id, table_id) VALUES (?, ?)");
            if (!$stmtRel) throw new Exception($db->error);
            foreach ($table_ids as $tid) {
                $stmtRel->bind_param("ii", $reservation_id, $tid);
                $stmtRel->execute();
            }

            $db->commit();
            echo json_encode([
                "success"        => true,
                "message"        => "Réservation créée avec succès",
                "reservation_id" => $reservation_id
            ]);
        } catch (Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    // ============ PUT - Changer statut (admin) ============
    elseif ($method === 'PUT' && $action === 'status' && $role === 'admin' && $id > 0) {
        $input = json_decode(file_get_contents("php://input"), true);

        if (!isset($input['status'])) {
            echo json_encode(["success" => false, "message" => "Statut requis"]);
            exit();
        }

        $allowed = ['en_attente', 'confirmee', 'terminee', 'annulee'];
        if (!in_array($input['status'], $allowed)) {
            echo json_encode(["success" => false, "message" => "Statut invalide"]);
            exit();
        }

        // Mettre à jour le statut
        $stmt = $db->prepare("UPDATE reservations SET status = ? WHERE id = ?");
        if (!$stmt) throw new Exception($db->error);
        $stmt->bind_param("si", $input['status'], $id);
        $stmt->execute();

        $emailSent    = false;
        $emailMessage = '';

        // ✉️ Envoyer email si statut = confirmee
        if ($input['status'] === 'confirmee') {
            try {
                $stmt2 = $db->prepare("
                    SELECT r.date_reservation, r.heure_reservation, r.couverts,
                           u.nom, u.prenom, u.email
                    FROM reservations r
                    LEFT JOIN utilisateurs u ON r.client_id = u.id
                    WHERE r.id = ?
                ");
                if ($stmt2) {
                    $stmt2->bind_param("i", $id);
                    $stmt2->execute();
                    $res = $stmt2->get_result()->fetch_assoc();

                    // ✅ Log pour debug
                    error_log("Email client: " . ($res['email'] ?? 'VIDE'));

                    if ($res && !empty($res['email'])) {
                        // ✅ CORRIGÉ — chemin absolu
                        require_once __DIR__ . '/config/mailer.php';
                        $emailSent = sendReservationEmail(
                            $res['email'],
                            trim($res['prenom'] . ' ' . $res['nom']),
                            [
                                'date'     => $res['date_reservation'],
                                'heure'    => $res['heure_reservation'],
                                'couverts' => $res['couverts'],
                            ]
                        );
                        $emailMessage = $emailSent ? " et email envoyé ✉️" : " (email non envoyé)";
                    } else {
                        $emailMessage = " (email client manquant en base)";
                        error_log("Pas d'email pour reservation id=$id");
                    }
                }
            } catch (Exception $emailError) {
                error_log("Erreur email: " . $emailError->getMessage());
                $emailMessage = " (erreur email)";
            }
        }

        echo json_encode([
            "success"    => true,
            "message"    => "Statut mis à jour" . $emailMessage,
            "email_sent" => $emailSent
        ]);
    }

    // ============ DELETE - Supprimer (admin) ============
    elseif ($method === 'DELETE' && $role === 'admin' && $id > 0) {
        $stmt = $db->prepare("DELETE FROM reservation_tables WHERE reservation_id = ?");
        if (!$stmt) throw new Exception($db->error);
        $stmt->bind_param("i", $id);
        $stmt->execute();

        $stmt = $db->prepare("DELETE FROM reservations WHERE id = ?");
        if (!$stmt) throw new Exception($db->error);
        $stmt->bind_param("i", $id);
        $stmt->execute();

        echo json_encode(["success" => true, "message" => "Réservation supprimée"]);
    }

    else {
        http_response_code(404);
        echo json_encode(["success" => false, "message" => "Action non autorisée"]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Erreur serveur: " . $e->getMessage()]);
}
?>