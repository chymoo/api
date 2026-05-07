<?php
require_once __DIR__ . '/config/mailer.php';

$result = sendOrderDeliveryEmail(
    'ghada77lemjid@gmail.com',
    'Test Client',
    [
        'order_id' => 99,
        'total' => 15.98,
        'date' => date('Y-m-d H:i:s'),
        'address' => 'Adresse test'
    ]
);

echo $result ? "✅ Email envoyé" : "❌ Erreur";
?>