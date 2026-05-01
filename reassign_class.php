<?php
require 'config.php';

$message = '';
$selected_class_id = null;
$new_teacher_id = null;

// Get all classes with current teachers
$classes = $pdo->query("
    SELECT 
        c.id AS class_id,
        c.class_name,
        c.age_group,
        t.id AS teacher_id,
        t.name AS teacher_name
    FROM classes c
    JOIN teachers t ON c.teacher_id = t.id
    ORDER BY t.name, c.class_name
")->fetchAll();

// Get all teachers for dropdown
$teachers = $pdo->query("SELECT id, name FROM teachers ORDER BY name")->fetchAll();

// Handle reassignment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_id = $_POST['class_id'];
    $new_teacher_id = $_POST['new_teacher_id'];
    
    if ($class_id && $new_teacher_id) {
        try {
            // Get current teacher info for logging
            $current = $pdo->prepare("
                SELECT c.class_name, t.name as current_teacher 
                FROM classes c
                JOIN teachers t ON c.teacher_id = t.id
                WHERE c.id = ?
            ");
            $current->execute([$class_id]);
            $current_info = $current->fetch();
            
            $new_teacher = $pdo->prepare("SELECT name FROM teachers WHERE id = ?");
            $new_teacher->execute([$new_teacher_id]);
            $new_teacher_info = $new_teacher->fetch();
            
            // Update the class
            $stmt = $pdo->prepare("UPDATE classes SET teacher_id = ? WHERE id = ?");
            $stmt->execute([$new_teacher_id, $class_id]);
            
            $message = '<div class="message success">✅ Class "' . htmlspecialchars($current_info['class_name']) . '" reassigned from ' . 
                       htmlspecialchars($current_info['current_teacher']) . ' to ' . 
                       htmlspecialchars($new_teacher_info['name']) . '!</div>';
            
            // Refresh classes list
            $classes = $pdo->query("
                SELECT 
                    c.id AS class_id,
                    c.class_name,
                    c.age_group,
                    t.id AS teacher_id,
                    t.name AS teacher_name
                FROM classes c
                JOIN teachers t ON c.teacher_id = t.id
                ORDER BY t.name, c.class_name
            ")->fetchAll();
            
        } catch (PDOException $e) {
            $message = '<div class="message error">❌ Error: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="message error">❌ Please select both a class and a teacher.</div>';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reassign Class - Thomas Coke CDC</title>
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

        select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
        }

        select:focus {
            border-color: #FFD700;
            outline: none;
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

        .badge-multiple {
            background: #FFD700;
            color: #100b6e;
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
        <h1>🔄 Reassign Class to Another Teacher</h1>
        
        <?= $message ?>

        <div class="warning">
            <strong>⚠️ Note:</strong> When you reassign a class, all future handovers will be associated with the new teacher. 
            Past handovers will remain with the original teacher for historical records.
        </div>

        <form method="post">
            <div class="form-group">
                <label>📚 Select Class to Reassign:</label>
                <select name="class_id" required>
                    <option value="">-- Choose Class --</option>
                    <?php foreach ($classes as $class): ?>
                    <option value="<?= $class['class_id'] ?>">
                        <?= htmlspecialchars($class['class_name']) ?> (Age <?= $class['age_group'] ?>) - 
                        Current: <?= htmlspecialchars($class['teacher_name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>👩‍🏫 Assign to New Teacher:</label>
                <select name="new_teacher_id" required>
                    <option value="">-- Choose Teacher --</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?= $teacher['id'] ?>"><?= htmlspecialchars($teacher['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn">🔄 Reassign Class</button>
        </form>

        <h2>📋 Current Class Assignments</h2>
        
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Class Name</th>
                        <th>Age Group</th>
                        <th>Current Teacher</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $teacher_class_counts = [];
                    foreach ($classes as $class) {
                        if (!isset($teacher_class_counts[$class['teacher_name']])) {
                            $teacher_class_counts[$class['teacher_name']] = 0;
                        }
                        $teacher_class_counts[$class['teacher_name']]++;
                    }
                    ?>
                    <?php foreach ($classes as $class): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($class['class_name']) ?></strong></td>
                        <td><?= $class['age_group'] ?></td>
                        <td>
                            <?= htmlspecialchars($class['teacher_name']) ?>
                            <?php if ($teacher_class_counts[$class['teacher_name']] > 1): ?>
                                <span class="badge badge-multiple">⭐ <?= $teacher_class_counts[$class['teacher_name']] ?> classes</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($teacher_class_counts[$class['teacher_name']] > 1): ?>
                                <span style="color: #FFD700;">Multiple classes</span>
                            <?php else: ?>
                                <span style="color: #2E7D32;">Single class</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="nav-links">
            <a href="index.php" class="nav-link">🏠 Home</a>
            <a href="add_teacher.php" class="nav-link">➕ Add Teacher</a>
            <a href="track_handover.php" class="nav-link">📝 Record Handover</a>
            <a href="monthly_report.php" class="nav-link">📊 Monthly Report</a>
            <a href="performance_assessment.php" class="nav-link">📈 Performance Assessment</a>
        </div>
    </div>
</body>
</html>