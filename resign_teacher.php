<?php
require 'config.php';

$message = '';
$teacher_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Check if columns exist, if not, add them
try {
    $pdo->query("SELECT status FROM teachers LIMIT 1");
} catch (PDOException $e) {
    // Columns don't exist, add them
    $pdo->exec("ALTER TABLE teachers ADD COLUMN status ENUM('active', 'resigned') DEFAULT 'active'");
    $pdo->exec("ALTER TABLE teachers ADD COLUMN resignation_date DATE NULL");
    $pdo->exec("ALTER TABLE teachers ADD COLUMN resignation_notes TEXT NULL");
    $pdo->exec("UPDATE teachers SET status = 'active' WHERE status IS NULL");
    $message = '<div class="message success">✅ Database updated with resignation fields!</div>';
}

// Get all active teachers
$teachers = $pdo->query("
    SELECT id, name, status 
    FROM teachers 
    WHERE status = 'active'
    ORDER BY name
")->fetchAll();

// If teacher ID provided, pre-select
$selected_teacher = null;
if ($teacher_id) {
    $stmt = $pdo->prepare("SELECT * FROM teachers WHERE id = ?");
    $stmt->execute([$teacher_id]);
    $selected_teacher = $stmt->fetch();
}

// Get resigned teachers for history
$resigned_teachers = $pdo->query("
    SELECT id, name, status, resignation_date, resignation_notes 
    FROM teachers 
    WHERE status = 'resigned'
    ORDER BY resignation_date DESC
")->fetchAll();

// Handle resignation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $teacher_id = $_POST['teacher_id'];
    $reassign_to = isset($_POST['reassign_to']) ? $_POST['reassign_to'] : null;
    $resignation_notes = trim($_POST['resignation_notes']);
    
    if ($teacher_id) {
        try {
            $pdo->beginTransaction();
            
            // Get teacher name for message
            $teacher_info = $pdo->prepare("SELECT name FROM teachers WHERE id = ?");
            $teacher_info->execute([$teacher_id]);
            $teacher_name = $teacher_info->fetchColumn();
            
            // Mark teacher as resigned
            $stmt = $pdo->prepare("
                UPDATE teachers 
                SET status = 'resigned', 
                    resignation_date = CURDATE(),
                    resignation_notes = ?
                WHERE id = ?
            ");
            $stmt->execute([$resignation_notes, $teacher_id]);
            
            // Reassign classes if specified
            $reassigned_count = 0;
            if ($reassign_to && $reassign_to != 'none') {
                $stmt = $pdo->prepare("
                    UPDATE classes 
                    SET teacher_id = ? 
                    WHERE teacher_id = ?
                ");
                $stmt->execute([$reassign_to, $teacher_id]);
                $reassigned_count = $stmt->rowCount();
            }
            
            $pdo->commit();
            
            if ($reassigned_count > 0) {
                $message = '<div class="message success">✅ Teacher "' . htmlspecialchars($teacher_name) . '" marked as resigned. ' . 
                           $reassigned_count . ' class(es) reassigned successfully!</div>';
            } else {
                $message = '<div class="message success">✅ Teacher "' . htmlspecialchars($teacher_name) . '" marked as resigned. Classes need to be reassigned manually.</div>';
            }
            
            // Redirect to refresh page
            header("Location: resign_teacher.php?success=1");
            exit;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $message = '<div class="message error">❌ Error: ' . $e->getMessage() . '</div>';
        }
    }
}

// Get classes for selected teacher
$teacher_classes = [];
if ($teacher_id) {
    $stmt = $pdo->prepare("
        SELECT c.id, c.class_name, c.age_group 
        FROM classes c
        WHERE c.teacher_id = ?
    ");
    $stmt->execute([$teacher_id]);
    $teacher_classes = $stmt->fetchAll();
}

// Get all active teachers for reassignment (excluding the one being resigned)
$active_teachers = $pdo->query("
    SELECT id, name FROM teachers WHERE status = 'active' ORDER BY name
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Resignation - Thomas Coke CDC</title>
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
            max-width: 1000px;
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
            margin: 20px 0 15px;
            font-size: 18px;
        }

        .message {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #2E7D32;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #c62828;
        }

        .warning {
            background: #fff3cd;
            color: #856404;
            border-left: 4px solid #ffc107;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
        }

        select, textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
        }

        select:focus, textarea:focus {
            border-color: #FFD700;
            outline: none;
        }

        textarea {
            resize: vertical;
            min-height: 80px;
        }

        .btn {
            background: linear-gradient(135deg, #100b6e 0%, #226fb2 100%);
            color: white;
            border: none;
            padding: 12px 25px;
            font-size: 16px;
            font-weight: bold;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-danger {
            background: #c62828;
        }

        .btn-danger:hover {
            background: #b71c1c;
            transform: translateY(-2px);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16, 11, 110, 0.3);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            color: #100b6e;
            border-bottom: 2px solid #FFD700;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
        }

        tr:hover {
            background: #f5f5f5;
        }

        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
        }

        .badge-active {
            background: #2E7D32;
            color: white;
        }

        .badge-inactive {
            background: #c62828;
            color: white;
        }

        .class-list {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 0;
        }

        .class-item {
            padding: 5px;
            border-bottom: 1px solid #e0e0e0;
        }

        .class-item:last-child {
            border-bottom: none;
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
        <h1>👋 Teacher Resignation</h1>
        
        <?php if (isset($_GET['success'])): ?>
            <div class="message success">✅ Operation completed successfully!</div>
        <?php endif; ?>
        
        <?= $message ?>

        <div class="warning">
            <strong>⚠️ Important:</strong> When a teacher resigns:
            <ul style="margin-top: 10px; margin-left: 20px;">
                <li>Their historical data will be preserved</li>
                <li>They will no longer appear in active lists</li>
                <li>You can reassign their classes to another teacher</li>
                <li>This action can be reversed if needed</li>
            </ul>
        </div>

        <form method="post">
            <div class="form-group">
                <label>👩‍🏫 Select Teacher to Mark as Resigned:</label>
                <select name="teacher_id" id="teacher_id" required onchange="this.form.submit()">
                    <option value="">-- Choose Teacher --</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?= $teacher['id'] ?>" <?= ($teacher_id == $teacher['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($teacher['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if ($teacher_id && $selected_teacher): ?>
        <div style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;">
            <h3 style="color: #100b6e;">Teacher: <?= htmlspecialchars($selected_teacher['name']) ?></h3>
            
            <?php if (count($teacher_classes) > 0): ?>
            <div class="class-list">
                <strong>📚 Current Classes (<?= count($teacher_classes) ?>):</strong>
                <?php foreach ($teacher_classes as $class): ?>
                <div class="class-item">
                    <?= htmlspecialchars($class['class_name']) ?> (Age <?= $class['age_group'] ?>)
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p><em>No classes assigned to this teacher.</em></p>
            <?php endif; ?>
        </div>

        <form method="post">
            <input type="hidden" name="teacher_id" value="<?= $teacher_id ?>">
            
            <div class="form-group">
                <label>🔄 Reassign Classes To:</label>
                <select name="reassign_to">
                    <option value="none">-- Do Not Reassign (Classes will be orphaned) --</option>
                    <?php foreach ($active_teachers as $teacher): ?>
                        <?php if ($teacher['id'] != $teacher_id): ?>
                        <option value="<?= $teacher['id'] ?>"><?= htmlspecialchars($teacher['name']) ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <small style="color: #666;">Select a teacher to take over these classes</small>
            </div>

            <div class="form-group">
                <label>📝 Resignation Notes (Optional):</label>
                <textarea name="resignation_notes" placeholder="Reason for resignation, last working day, etc..."></textarea>
            </div>

            <button type="submit" class="btn-danger" onclick="return confirm('⚠️ Are you sure you want to mark this teacher as resigned? This action can be reversed but will affect class assignments.')">
                👋 Mark as Resigned
            </button>
        </form>
        <?php endif; ?>

        <h2>📋 Resigned Teachers History</h2>
        
        <?php if (count($resigned_teachers) > 0): ?>
         <table>
            <thead>
                 <tr>
                    <th>Teacher</th>
                    <th>Resignation Date</th>
                    <th>Notes</th>
                 </tr>
            </thead>
            <tbody>
                <?php foreach ($resigned_teachers as $teacher): ?>
                 <tr>
                    <td><strong><?= htmlspecialchars($teacher['name']) ?></strong></td>
                    <td><?= $teacher['resignation_date'] ? date('d M Y', strtotime($teacher['resignation_date'])) : '-' ?></td>
                    <td><?= htmlspecialchars($teacher['resignation_notes']) ?: '-' ?></td>
                 </tr>
                <?php endforeach; ?>
            </tbody>
         </table>
        <?php else: ?>
            <p style="color: #999; text-align: center; padding: 20px;">No resigned teachers recorded.</p>
        <?php endif; ?>

        <div class="nav-links">
            <a href="index.php" class="nav-link">🏠 Home</a>
            <a href="add_teacher.php" class="nav-link">➕ Add Teacher</a>
            <a href="reassign_class.php" class="nav-link">🔄 Reassign Class</a>
            <a href="track_handover.php" class="nav-link">📝 Record Handover</a>
            <a href="monthly_report.php" class="nav-link">📊 Monthly Report</a>
            <a href="performance_assessment.php" class="nav-link">📈 Performance Assessment</a>
        </div>
    </div>
</body>
</html>