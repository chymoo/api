<?php
// Chargement manuel
require_once __DIR__ . '/../phpmailer/src/Exception.php';
require_once __DIR__ . '/../phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Envoi d'email pour réservation confirmée
 */
function sendReservationEmail(string $toEmail, string $toName, array $reservation): bool {
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'ghada7777lemjid@gmail.com';
        $mail->Password   = 'sqig tmre yrzx xerz'; // ← Ton mot de passe
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom('ghada77lemjid@gmail.com', 'Benna Tounsiya');
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = '✅ Réservation confirmée - Benna Tounsiya';
        
        $date   = date('d/m/Y', strtotime($reservation['date']));
        $heure  = substr($reservation['heure'], 0, 5);
        
        $mail->Body = "
        <h2>✅ Réservation Confirmée !</h2>
        <p>Bonjour <strong>{$toName}</strong>,</p>
        <p>Votre réservation est confirmée :</p>
        <ul>
            <li><strong>Date :</strong> {$date}</li>
            <li><strong>Heure :</strong> {$heure}</li>
            <li><strong>Couverts :</strong> {$reservation['couverts']}</li>
        </ul>
        <p>Nous vous attendons chez Benna Tounsiya !</p>
        ";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Erreur email réservation: " . $mail->ErrorInfo);
        return false;
    }
}

// ✅ AJOUT DE CETTE FONCTION
function sendOrderDeliveryEmail(string $toEmail, string $toName, array $order): bool {
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'ghada7777lemjid@gmail.com';
        $mail->Password   = 'sqig tmre yrzx xerz'; // ← Ton mot de passe
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom('ghada77lemjid@gmail.com', 'Benna Tounsiya');
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = '🚚 Votre commande est livrée - Benna Tounsiya';
        
        $date = date('d/m/Y H:i', strtotime($order['date']));
        
        $mail->Body = "
        <h2>🚚 Commande Livrée !</h2>
        <p>Bonjour <strong>{$toName}</strong>,</p>
        <p>Votre commande a été livrée avec succès.</p>
        <ul>
            <li><strong>N° commande :</strong> {$order['order_id']}</li>
            <li><strong>Montant :</strong> {$order['total']} DT</li>
            <li><strong>Date de livraison :</strong> {$date}</li>
            <li><strong>Adresse :</strong> {$order['address']}</li>
        </ul>
        <p>Merci d'avoir choisi Benna Tounsiya !</p>
        ";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Erreur email livraison: " . $mail->ErrorInfo);
        return false;
    }
}
?>