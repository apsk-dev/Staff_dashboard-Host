<?php
require 'config.php';

$username = 'admin';
$plain_password = 'admin123';

$stmt = $pdo->prepare("SELECT password FROM users WHERE username = ?");
$stmt->execute([$username]);
$user = $stmt->fetch();

if ($user) {
    if (password_verify($plain_password, $user['password'])) {
        echo "✅ Password matches!";
    } else {
        echo "❌ Password does NOT match. Hash in DB: " . $user['password'];
    }
} else {
    echo "❌ User 'admin' not found.";
}
?>