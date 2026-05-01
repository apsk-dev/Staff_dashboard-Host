<?php
$success = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $card_number = preg_replace('/\s+/', '', $_POST['card_number']);
    $expiry = $_POST['expiry'];
    $cvv = $_POST['cvv'];
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $amount = $_POST['amount'];

    // Basic validation
    if (empty($name) || empty($email) || empty($amount)) {
        $error = 'Please fill all fields.';
    } elseif (!preg_match('/^[0-9]{16}$/', $card_number)) {
        $error = 'Card number must be 16 digits.';
    } elseif (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $expiry)) {
        $error = 'Expiry must be MM/YY.';
    } elseif (!preg_match('/^[0-9]{3,4}$/', $cvv)) {
        $error = 'CVV must be 3 or 4 digits.';
    } else {
        // Simulate successful payment (no real charge)
        $success = true;
        // In real life, you would send data to payment gateway here.
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Donate - Thomas Coke CDC</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #100b6e, #226fb2);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .donate-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 500px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            border-top: 5px solid #FFD700;
        }
        h1 { color: #100b6e; margin-bottom: 10px; }
        .subtitle { color: #666; margin-bottom: 30px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; color: #555; }
        input, select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
        }
        .row { display: flex; gap: 15px; }
        .row .form-group { flex: 1; }
        button {
            width: 100%;
            padding: 14px;
            background: #100b6e;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }
        button:hover { background: #226fb2; transform: translateY(-2px); }
        .error { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 8px; margin-bottom: 20px; }
        .success { background: #d4edda; color: #155724; padding: 12px; border-radius: 8px; margin-bottom: 20px; text-align: center; }
        .back-link { display: block; text-align: center; margin-top: 20px; color: #100b6e; text-decoration: none; }
        .demo-note {
            background: #fff3cd;
            color: #856404;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
            text-align: center;
        }
        .card-icons { display: flex; gap: 10px; justify-content: center; margin-top: 10px; font-size: 24px; }
    </style>
</head>
<body>
<div class="donate-container">
    <h1>💳 Credit Card Donation</h1>
    <div class="subtitle">Support children in Sri Lanka</div>

    <div class="demo-note">
        🔒 <strong>Demo Mode</strong> – This is a simulation. No real payment is processed.<br>
        For testing, use any 16‑digit number (e.g., 4242 4242 4242 4242), any expiry MM/YY, any CVV.
    </div>

    <?php if ($success): ?>
        <div class="success">
            ✅ <strong>Thank you for your donation!</strong><br>
            A confirmation has been sent to your email.<br>
            <a href="index.php" style="color: #155724;">Return to homepage</a>
        </div>
    <?php else: ?>
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="name" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Email (for receipt)</label>
                <input type="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Donation Amount (LKR)</label>
                <select name="amount" required>
                    <option value="1000">1,000 LKR</option>
                    <option value="2500">2,500 LKR</option>
                    <option value="5000">5,000 LKR</option>
                    <option value="10000">10,000 LKR</option>
                    <option value="25000">25,000 LKR</option>
                    <option value="50000">50,000 LKR</option>
                    <option value="100000">100,000 LKR</option>
                </select>
            </div>
            <div class="form-group">
                <label>Card Number</label>
                <input type="text" name="card_number" placeholder="1234 5678 9012 3456" maxlength="19" required>
                <div class="card-icons">💳 Visa &nbsp; 💳 Mastercard &nbsp; 💳 Amex</div>
            </div>
            <div class="row">
                <div class="form-group">
                    <label>Expiry (MM/YY)</label>
                    <input type="text" name="expiry" placeholder="MM/YY" maxlength="5" required>
                </div>
                <div class="form-group">
                    <label>CVV</label>
                    <input type="text" name="cvv" placeholder="123" maxlength="4" required>
                </div>
            </div>
            <button type="submit">💝 Donate Now</button>
        </form>
    <?php endif; ?>

    <a href="index.php" class="back-link">← Back to Homepage</a>
</div>

<script>
    // Format card number with spaces
    document.querySelector('input[name="card_number"]').addEventListener('input', function(e) {
        let val = e.target.value.replace(/\s/g, '');
        if (val.length > 16) val = val.slice(0,16);
        let parts = val.match(/.{1,4}/g);
        if (parts) e.target.value = parts.join(' ');
    });
    // Auto-add slash for expiry
    document.querySelector('input[name="expiry"]').addEventListener('input', function(e) {
        let val = e.target.value.replace(/\//g, '');
        if (val.length >= 2) {
            let month = val.slice(0,2);
            let year = val.slice(2,4);
            e.target.value = month + (year ? '/' + year : '');
        }
    });
</script>
</body>
</html>