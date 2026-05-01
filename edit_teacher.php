<?php
require 'config.php';

$teacher_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$message = '';

// Get teacher details
$stmt = $pdo->prepare("SELECT * FROM teachers WHERE id = ?");
$stmt->execute([$teacher_id]);
$teacher = $stmt->fetch();

if (!$teacher) {
    header('Location: add_teacher.php');
    exit;
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    
    if ($name) {
        $stmt = $pdo->prepare("UPDATE teachers SET name = ?, phone = ?, email = ? WHERE id = ?");
        $stmt->execute([$name, $phone, $email, $teacher_id]);
        $message = '<div class="message success">✅ Teacher updated successfully!</div>';
        
        // Refresh teacher data
        $stmt = $pdo->prepare("SELECT * FROM teachers WHERE id = ?");
        $stmt->execute([$teacher_id]);
        $teacher = $stmt->fetch();
    }
}

// Get teacher's classes
$classes = $pdo->prepare("SELECT * FROM classes WHERE teacher_id = ? ORDER BY class_name");
$classes->execute([$teacher_id]);
$teacher_classes = $classes->fetchAll();

// Get total classes count for badge
$class_count = count($teacher_classes);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Teacher - Thomas Coke CDC</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #100b6e 0%, #226fb2 100%);
            padding: 20px;
            min-height: 100vh;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }

        h1 {
            color: #100b6e;
            border-bottom: 2px solid #FFD700;
            padding-bottom: 10px;
            margin-bottom: 20px;
            font-family: 'Times New Roman', serif;
        }

        h2 {
            color: #100b6e;
            margin-top: 30px;
            margin-bottom: 15px;
            font-size: 18px;
            border-left: 3px solid #FFD700;
            padding-left: 10px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #555;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        input:focus {
            border-color: #FFD700;
            outline: none;
            box-shadow: 0 0 0 3px rgba(255, 215, 0, 0.1);
        }

        .btn {
            background: linear-gradient(135deg, #100b6e 0%, #226fb2 100%);
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: all 0.3s ease;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16, 11, 110, 0.3);
        }

        .message {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-weight: 500;
        }

        .success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #2E7D32;
        }

        .class-list {
            list-style: none;
            padding: 0;
        }

        .class-list li {
            padding: 10px;
            background: #f8f9fa;
            margin-bottom: 8px;
            border-radius: 5px;
            border-left: 3px solid #FFD700;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .class-name {
            font-weight: 600;
            color: #100b6e;
        }

        .class-age {
            background: #e8f0fe;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            color: #100b6e;
        }

        .badge-multiple {
            background: #FFD700;
            color: #100b6e;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-left: 10px;
        }

        .nav-links {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .nav-link {
            display: inline-block;
            padding: 8px 15px;
            background: #f0f0f0;
            color: #100b6e;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .nav-link:hover {
            background: #e8f0fe;
            transform: translateY(-2px);
        }

        .empty-state {
            text-align: center;
            padding: 30px;
            color: #999;
            background: #f8f9fa;
            border-radius: 5px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 20px;
            }
            .nav-links {
                flex-direction: column;
            }
            .nav-link {
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>✏️ Edit Teacher: <?= htmlspecialchars($teacher['name']) ?>
            <?php if ($class_count > 1): ?>
                <span class="badge-multiple"><?= $class_count ?> Classes</span>
            <?php endif; ?>
        </h1>
        
        <?= $message ?>
        
        <form method="post">
            <div class="form-group">
                <label>👤 Name:</label>
                <input type="text" name="name" value="<?= htmlspecialchars($teacher['name']) ?>" required>
            </div>
            
            <div class="form-group">
                <label>📞 Phone:</label>
                <input type="text" name="phone" value="<?= htmlspecialchars($teacher['phone']) ?>" placeholder="Optional">
            </div>
            
            <div class="form-group">
                <label>📧 Email:</label>
                <input type="email" name="email" value="<?= htmlspecialchars($teacher['email']) ?>" placeholder="Optional">
            </div>
            
            <button type="submit" class="btn">💾 Update Teacher</button>
        </form>
        
        <h2>📚 Classes Taught (<?= $class_count ?>)</h2>
        
        <?php if (count($teacher_classes) > 0): ?>
            <ul class="class-list">
                <?php foreach ($teacher_classes as $class): ?>
                <li>
                    <span class="class-name"><?= htmlspecialchars($class['class_name']) ?></span>
                    <span class="class-age">Age <?= $class['age_group'] ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="empty-state">
                <p>No classes assigned to this teacher yet.</p>
                <a href="add_teacher.php" style="color: #100b6e; margin-top: 10px; display: inline-block;">➕ Add Class</a>
            </div>
        <?php endif; ?>
        
        <div class="nav-links">
            <a href="add_teacher.php" class="nav-link">← Back to Add Teacher</a>
            <a href="index.php" class="nav-link">🏠 Home</a>
            <a href="track_handover.php" class="nav-link">📝 Record Handover</a>
            <a href="monthly_report.php" class="nav-link">📊 Monthly Report</a>
            <a href="performance_dashboard.php" class="nav-link">🏆 Performance Dashboard</a>
            <a href="performance_assessment.php" class="nav-link">📈 Performance Assessment</a>
        </div>
    </div>
</body>
</html>