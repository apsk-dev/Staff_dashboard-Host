<?php
require 'config.php';
$message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $teacher_name = trim($_POST['teacher_name']);
    $class_name = trim($_POST['class_name']);
    $age_group = $_POST['age_group'];
    $action = $_POST['action'];
    $existing_teacher_id = isset($_POST['existing_teacher_id']) ? $_POST['existing_teacher_id'] : null;

    if ($action == 'new_teacher') {
        $phone = trim($_POST['phone']);
        $email = trim($_POST['email']);
        
        if ($teacher_name && $class_name && $age_group) {
            try {
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare("INSERT INTO teachers (name, phone, email, status) VALUES (?, ?, ?, 'active')");
                $stmt->execute([$teacher_name, $phone, $email]);
                $teacher_id = $pdo->lastInsertId();
                
                $stmt = $pdo->prepare("INSERT INTO classes (class_name, age_group, teacher_id) VALUES (?, ?, ?)");
                $stmt->execute([$class_name, $age_group, $teacher_id]);
                
                $pdo->commit();
                $message = '<div class="message success">✅ New teacher and class added successfully!</div>';
            } catch (PDOException $e) {
                $pdo->rollBack();
                $message = '<div class="message error">❌ Error: ' . $e->getMessage() . '</div>';
            }
        } else {
            $message = '<div class="message error">❌ Teacher name, class name and age group are required.</div>';
        }
    } else {
        if ($existing_teacher_id && $class_name && $age_group) {
            try {
                $check = $pdo->prepare("SELECT id FROM classes WHERE teacher_id = ? AND class_name = ?");
                $check->execute([$existing_teacher_id, $class_name]);
                
                if ($check->rowCount() > 0) {
                    $message = '<div class="message error">❌ This class already exists for this teacher!</div>';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO classes (class_name, age_group, teacher_id) VALUES (?, ?, ?)");
                    $stmt->execute([$class_name, $age_group, $existing_teacher_id]);
                    $message = '<div class="message success">✅ New class added to existing teacher!</div>';
                }
            } catch (PDOException $e) {
                $message = '<div class="message error">❌ Error: ' . $e->getMessage() . '</div>';
            }
        } else {
            $message = '<div class="message error">❌ Please select a teacher and enter class details.</div>';
        }
    }
}

// Get all active teachers for dropdown
$teachers = $pdo->query("SELECT id, name FROM teachers WHERE status = 'active' ORDER BY name")->fetchAll();

// Get teachers with their current classes (only active teachers)
$teachers_with_classes = $pdo->query("
    SELECT 
        t.id,
        t.name,
        t.phone,
        t.email,
        t.status,
        COUNT(c.id) as class_count,
        GROUP_CONCAT(c.class_name, ' [', c.age_group, ']' SEPARATOR ', ') as classes
    FROM teachers t
    LEFT JOIN classes c ON t.id = c.teacher_id
    WHERE t.status = 'active'
    GROUP BY t.id
    ORDER BY t.name
")->fetchAll();

// Get resigned teachers for history display
$resigned_teachers = $pdo->query("
    SELECT id, name, resignation_date, resignation_notes 
    FROM teachers 
    WHERE status = 'resigned'
    ORDER BY resignation_date DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Teacher/Class - Thomas Coke CDC</title>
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
            max-width: 1200px;
            margin: 0 auto;
        }

        .page-header {
            background: white;
            border-radius: 15px 15px 0 0;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 3px solid #FFD700;
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-header h1 {
            color: #100b6e;
            font-family: 'Times New Roman', serif;
        }

        .nav-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .nav-btn {
            background: #100b6e;
            color: white;
            padding: 10px 20px;
            text-decoration: none;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .nav-btn:hover {
            background: #226fb2;
        }

        .nav-btn-resign {
            background: #c62828;
        }

        .nav-btn-resign:hover {
            background: #b71c1c;
        }

        .main-content {
            background: #f5f7fa;
            padding: 30px;
            border-radius: 0 0 15px 15px;
        }

        .card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border: 1px solid #e0e0e0;
        }

        h2 {
            color: #100b6e;
            margin-bottom: 20px;
            border-bottom: 2px solid #FFD700;
            padding-bottom: 10px;
            font-family: 'Times New Roman', serif;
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

        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
        }

        input:focus, select:focus {
            border-color: #FFD700;
            outline: none;
        }

        .radio-group {
            display: flex;
            gap: 20px;
            margin: 15px 0;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
            flex-wrap: wrap;
        }

        .radio-group label {
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: normal;
            cursor: pointer;
        }

        .btn {
            background: linear-gradient(135deg, #100b6e 0%, #226fb2 100%);
            color: white;
            border: none;
            padding: 15px;
            font-size: 16px;
            font-weight: bold;
            border-radius: 5px;
            cursor: pointer;
            width: 100%;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16,11,110,0.3);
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

        table {
            width: 100%;
            border-collapse: collapse;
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

        .badge {
            background: #FFD700;
            color: #100b6e;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
            margin-left: 5px;
        }

        .badge-resigned {
            background: #c62828;
            color: white;
        }

        .action-icons {
            display: flex;
            gap: 5px;
        }

        .action-icon {
            padding: 5px 10px;
            border-radius: 3px;
            color: white;
            text-decoration: none;
            font-size: 12px;
            transition: all 0.3s ease;
        }

        .edit-icon {
            background: #2E7D32;
        }

        .resign-icon {
            background: #c62828;
        }

        .hidden {
            display: none;
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            .radio-group {
                flex-direction: column;
                gap: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>➕ Add Teacher / Class</h1>
            <div class="nav-buttons">
                <a href="index.php" class="nav-btn">🏠 Home</a>
                <a href="track_handover.php" class="nav-btn">📝 Record</a>
                <a href="monthly_report.php" class="nav-btn">📊 Report</a>
                <a href="performance_dashboard.php" class="nav-btn">🏆 Performance</a>
                <a href="performance_assessment.php" class="nav-btn">📈 Assessment</a>
                <a href="reassign_class.php" class="nav-btn">🔄 Reassign</a>
                <a href="resign_teacher.php" class="nav-btn nav-btn-resign">👋 Resign Teacher</a>
            </div>
        </div>

        <div class="main-content">
            <?= $message ?>

            <!-- Add Form -->
            <div class="card">
                <h2>Add New Teacher or Class</h2>
                
                <div class="radio-group">
                    <label>
                        <input type="radio" name="action_selector" value="new_teacher" checked onclick="toggleForm('new_teacher')"> 
                        ➕ New Teacher + New Class
                    </label>
                    <label>
                        <input type="radio" name="action_selector" value="existing_teacher" onclick="toggleForm('existing_teacher')"> 
                        📚 Add Class to Existing Teacher
                    </label>
                </div>

                <!-- Form for New Teacher + New Class -->
                <form id="new_teacher_form" method="post">
                    <input type="hidden" name="action" value="new_teacher">
                    
                    <div class="form-group">
                        <label>👤 Teacher Full Name:</label>
                        <input type="text" name="teacher_name" placeholder="e.g., John Doe" required>
                    </div>

                    <div class="form-group">
                        <label>📞 Phone (Optional):</label>
                        <input type="text" name="phone" placeholder="e.g., 0771234567">
                    </div>

                    <div class="form-group">
                        <label>📧 Email (Optional):</label>
                        <input type="email" name="email" placeholder="e.g., john@example.com">
                    </div>

                    <div class="form-group">
                        <label>🏫 Class Name:</label>
                        <input type="text" name="class_name" placeholder="e.g., Butterfly 2" required>
                    </div>

                    <div class="form-group">
                        <label>📊 Age Group:</label>
                        <select name="age_group" required>
                            <option value="">-- Select Age Group --</option>
                            <option value="0-2">0-2 years</option>
                            <option value="3-5">3-5 years</option>
                            <option value="6-8">6-8 years</option>
                            <option value="9-11">9-11 years</option>
                        </select>
                    </div>

                    <button type="submit" class="btn">✅ Add Teacher & Class</button>
                </form>

                <!-- Form for Existing Teacher + New Class -->
                <form id="existing_teacher_form" method="post" class="hidden">
                    <input type="hidden" name="action" value="existing_teacher">
                    
                    <div class="form-group">
                        <label>👩‍🏫 Select Existing Teacher:</label>
                        <select name="existing_teacher_id" required>
                            <option value="">-- Choose Teacher --</option>
                            <?php foreach ($teachers as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>🏫 New Class Name:</label>
                        <input type="text" name="class_name" placeholder="e.g., Butterfly 2" required>
                    </div>

                    <div class="form-group">
                        <label>📊 Age Group:</label>
                        <select name="age_group" required>
                            <option value="">-- Select Age Group --</option>
                            <option value="0-2">0-2 years</option>
                            <option value="3-5">3-5 years</option>
                            <option value="6-8">6-8 years</option>
                            <option value="9-11">9-11 years</option>
                        </select>
                    </div>

                    <button type="submit" class="btn">✅ Add Class to Teacher</button>
                </form>
            </div>

            <!-- Current Teachers List -->
            <div class="card">
                <h2>📋 Current Teachers & Classes</h2>
                
                 <table>
                    <thead>
                         <tr>
                            <th>Teacher</th>
                            <th>Contact</th>
                            <th>Classes</th>
                            <th>Actions</th>
                         </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teachers_with_classes as $t): ?>
                         <tr>
                            <td>
                                <strong><?= htmlspecialchars($t['name']) ?></strong>
                                <?php if ($t['class_count'] > 1): ?>
                                    <span class="badge"><?= $t['class_count'] ?> classes</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t['phone']): ?>📞 <?= htmlspecialchars($t['phone']) ?><br><?php endif; ?>
                                <?php if ($t['email']): ?>✉️ <?= htmlspecialchars($t['email']) ?><?php endif; ?>
                                <?php if (!$t['phone'] && !$t['email']): ?>-<?php endif; ?>
                            </td>
                            <td>
                                <?= $t['classes'] ? htmlspecialchars($t['classes']) : 'No classes assigned' ?>
                            </td>
                            <td class="action-icons">
                                <a href="edit_teacher.php?id=<?= $t['id'] ?>" class="action-icon edit-icon" title="Edit">✏️ Edit</a>
                                <a href="resign_teacher.php?id=<?= $t['id'] ?>" class="action-icon resign-icon" title="Resign" onclick="return confirm('⚠️ Mark this teacher as resigned?')">👋 Resign</a>
                            </td>
                         </tr>
                        <?php endforeach; ?>
                    </tbody>
                 </table>
            </div>

            <!-- Resigned Teachers History -->
            <?php if (count($resigned_teachers) > 0): ?>
            <div class="card">
                <h2>📜 Resigned Teachers History</h2>
                 <table>
                    <thead>
                         <tr>
                            <th>Teacher</th>
                            <th>Resignation Date</th>
                            <th>Notes</th>
                         </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resigned_teachers as $t): ?>
                         <tr>
                            <td><strong><?= htmlspecialchars($t['name']) ?></strong></td>
                            <td><?= date('d M Y', strtotime($t['resignation_date'])) ?></td>
                            <td><?= htmlspecialchars($t['resignation_notes']) ?: '-' ?></td>
                         </tr>
                        <?php endforeach; ?>
                    </tbody>
                 </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function toggleForm(type) {
            if (type === 'new_teacher') {
                document.getElementById('new_teacher_form').classList.remove('hidden');
                document.getElementById('existing_teacher_form').classList.add('hidden');
            } else {
                document.getElementById('new_teacher_form').classList.add('hidden');
                document.getElementById('existing_teacher_form').classList.remove('hidden');
            }
        }
    </script>
</body>
</html>