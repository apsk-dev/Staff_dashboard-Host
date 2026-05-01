<?php
require 'config.php';

// Update admin password to 'admin123'
$new_password = 'admin123';
$hashed = password_hash($new_password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
$stmt->execute([$hashed]);

echo "Admin password reset to 'admin123'.<br>";
echo "New hash: " . $hashed;
?>