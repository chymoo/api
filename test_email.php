<?php
require_once __DIR__ . '/config/mailer.php';

$result = sendReservationEmail(
    'tonemail@gmail.com',  // ← Remplace par ton email
    'Test Client',
    [
        'date' => date('Y-m-d'),
        'heure' => '20:00:00',
        'couverts' => 4
    ]
);

echo $result ? "✅ Email envoyé !" : "❌ Erreur d'envoi";
?>