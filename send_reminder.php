<?php
require 'config.php';

$message = '';
$late_teachers = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_teachers = $_POST['teachers'] ?? [];
    $reminder_type = $_POST['reminder_type'] ?? 'late';
    
    if (!empty($selected_teachers)) {
        // In a real app, you'd send emails/SMS here
        // For now, we'll just show a success message
        $message = '<div class="message success">✅ Reminders sent to ' . count($selected_teachers) . ' teachers!</div>';
    }
}

// Get current month
$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$year = substr($month, 0, 4);
$month_num = substr($month, 5, 2);
$first_day = "$year-$month_num-01";
$last_day = date("Y-m-t", strtotime($first_day));

// ============================================
// FIND TEACHERS WHO SUBMIT ON SATURDAYS (LATE)
// ============================================
$stmt = $pdo->prepare("
    SELECT 
        t.id,
        t.name AS teacher_name,
        COUNT(CASE WHEN WEEKDAY(h.handover_date) = 5 THEN 1 END) as saturday_count,
        COUNT(h.id) as total_submissions,
        GROUP_CONCAT(DISTINCT c.class_name SEPARATOR ', ') as classes
    FROM teachers t
    LEFT JOIN classes c ON t.id = c.teacher_id
    LEFT JOIN handovers h ON c.id = h.class_id 
        AND h.handover_date BETWEEN ? AND ?
    GROUP BY t.id
    HAVING saturday_count > 0
    ORDER BY saturday_count DESC
");
$stmt->execute([$first_day, $last_day]);
$late_teachers = $stmt->fetchAll();

// ============================================
// FIND TEACHERS WITH NO SUBMISSIONS (MISSING)
// ============================================
$missing_teachers = $pdo->prepare("
    SELECT 
        t.id,
        t.name AS teacher_name,
        GROUP_CONCAT(DISTINCT c.class_name SEPARATOR ', ') as classes
    FROM teachers t
    LEFT JOIN classes c ON t.id = c.teacher_id
    LEFT JOIN handovers h ON c.id = h.class_id 
        AND h.handover_date BETWEEN ? AND ?
    WHERE h.id IS NULL
    GROUP BY t.id
    HAVING COUNT(c.id) > 0
    ORDER BY t.name
");
$missing_teachers->execute([$first_day, $last_day]);
$missing_teachers_list = $missing_teachers->fetchAll();

// ============================================
// FIND EARLY BIRD TEACHERS
// ============================================
$early_birds = $pdo->prepare("
    SELECT 
        t.id,
        t.name AS teacher_name,
        COUNT(h.id) as total_submissions,
        COUNT(CASE WHEN TIME(h.created_at) < '12:00:00' THEN 1 END) as early_count,
        GROUP_CONCAT(DISTINCT c.class_name SEPARATOR ', ') as classes
    FROM teachers t
    LEFT JOIN classes c ON t.id = c.teacher_id
    LEFT JOIN handovers h ON c.id = h.class_id 
        AND h.handover_date BETWEEN ? AND ?
    GROUP BY t.id
    HAVING early_count > 0 AND early_count = COUNT(h.id)
    ORDER BY early_count DESC
");
$early_birds->execute([$first_day, $last_day]);
$early_birds_list = $early_birds->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Reminders - Thomas Coke CDC</title>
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
            max-width: 700px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }

        h2 {
            color: #100b6e;
            margin-bottom: 25px;
            border-bottom: 3px solid #FFD700;
            padding-bottom: 10px;
            font-family: 'Times New Roman', serif;
        }

        h3 {
            color: #100b6e;
            margin: 20px 0 10px;
            font-size: 18px;
        }

        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #2E7D32;
        }

        .reminder-type {
            margin-bottom: 20px;
        }

        .reminder-type label {
            display: block;
            font-weight: 600;
            color: #555;
            margin-bottom: 8px;
        }

        .reminder-type select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        .reminder-type select:focus {
            border-color: #FFD700;
            outline: none;
        }

        .teacher-list {
            margin: 20px 0;
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 10px;
        }

        .teacher-item {
            display: flex;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
            transition: background 0.3s ease;
        }

        .teacher-item:hover {
            background: #f8f9fa;
        }

        .teacher-item:last-child {
            border-bottom: none;
        }

        .teacher-item input {
            margin-right: 12px;
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .teacher-item label {
            flex: 1;
            cursor: pointer;
            font-weight: 500;
        }

        .teacher-name {
            font-weight: bold;
            color: #100b6e;
        }

        .teacher-classes {
            font-size: 12px;
            color: #666;
            margin-top: 3px;
        }

        .badge {
            background: #c62828;
            color: white;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            margin-left: 10px;
        }

        .badge-early {
            background: #2E7D32;
        }

        .badge-missing {
            background: #FF8C00;
        }

        .btn {
            background: linear-gradient(135deg, #100b6e 0%, #226fb2 100%);
            color: white;
            border: none;
            padding: 15px;
            font-size: 16px;
            font-weight: bold;
            border-radius: 8px;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s ease;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16, 11, 110, 0.3);
        }

        .empty-state {
            text-align: center;
            padding: 30px;
            color: #999;
        }

        .nav-links {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            justify-content: center;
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
            .teacher-item {
                flex-wrap: wrap;
            }
            .teacher-item label {
                width: 100%;
                margin-top: 5px;
                margin-left: 30px;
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
        <h2>📧 Send Reminders to Teachers</h2>
        
        <?= $message ?>

        <form method="post">
            <div class="reminder-type">
                <label for="reminder_type">Reminder Type:</label>
                <select name="reminder_type" id="reminder_type" onchange="filterTeachers(this.value)">
                    <option value="late">⚠️ Late Submissions (Saturday)</option>
                    <option value="missing">❌ No Submissions This Month</option>
                    <option value="early">🌟 Early Bird Champions</option>
                </select>
            </div>

            <!-- Late Teachers Section -->
            <div id="late-section" class="teacher-list-section">
                <h3>📋 Teachers with Saturday Submissions (<?= count($late_teachers) ?>)</h3>
                <div class="teacher-list">
                    <?php if (empty($late_teachers)): ?>
                        <div class="empty-state">🎉 No late submitters this month!</div>
                    <?php else: ?>
                        <?php foreach ($late_teachers as $teacher): ?>
                        <div class="teacher-item">
                            <input type="checkbox" name="teachers[]" value="<?= $teacher['id'] ?>" id="late_<?= $teacher['id'] ?>">
                            <label for="late_<?= $teacher['id'] ?>">
                                <div class="teacher-name"><?= htmlspecialchars($teacher['teacher_name']) ?></div>
                                <div class="teacher-classes">📚 <?= htmlspecialchars($teacher['classes']) ?></div>
                            </label>
                            <span class="badge"><?= $teacher['saturday_count'] ?> Saturday submissions</span>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Missing Teachers Section (Hidden by default) -->
            <div id="missing-section" class="teacher-list-section" style="display: none;">
                <h3>📋 Teachers with No Submissions (<?= count($missing_teachers_list) ?>)</h3>
                <div class="teacher-list">
                    <?php if (empty($missing_teachers_list)): ?>
                        <div class="empty-state">🎉 All teachers have submitted this month!</div>
                    <?php else: ?>
                        <?php foreach ($missing_teachers_list as $teacher): ?>
                        <div class="teacher-item">
                            <input type="checkbox" name="teachers[]" value="<?= $teacher['id'] ?>" id="missing_<?= $teacher['id'] ?>">
                            <label for="missing_<?= $teacher['id'] ?>">
                                <div class="teacher-name"><?= htmlspecialchars($teacher['teacher_name']) ?></div>
                                <div class="teacher-classes">📚 <?= htmlspecialchars($teacher['classes']) ?></div>
                            </label>
                            <span class="badge badge-missing">No submissions</span>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Early Bird Section (Hidden by default) -->
            <div id="early-section" class="teacher-list-section" style="display: none;">
                <h3>🌟 Early Bird Champions (<?= count($early_birds_list) ?>)</h3>
                <div class="teacher-list">
                    <?php if (empty($early_birds_list)): ?>
                        <div class="empty-state">No early birds this month yet!</div>
                    <?php else: ?>
                        <?php foreach ($early_birds_list as $teacher): ?>
                        <div class="teacher-item">
                            <input type="checkbox" name="teachers[]" value="<?= $teacher['id'] ?>" id="early_<?= $teacher['id'] ?>">
                            <label for="early_<?= $teacher['id'] ?>">
                                <div class="teacher-name"><?= htmlspecialchars($teacher['teacher_name']) ?></div>
                                <div class="teacher-classes">📚 <?= htmlspecialchars($teacher['classes']) ?></div>
                            </label>
                            <span class="badge badge-early">🐦 All Early! (<?= $teacher['early_count'] ?>/<?= $teacher['total_submissions'] ?>)</span>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <button type="submit" class="btn">📧 Send Selected Reminders</button>
        </form>

        <div class="nav-links">
            <a href="dashboard.php?view=late" class="nav-link">← Back to Dashboard</a>
            <a href="index.php" class="nav-link">🏠 Home</a>
            <a href="track_handover.php" class="nav-link">📝 Record Handover</a>
            <a href="monthly_report.php" class="nav-link">📊 Monthly Report</a>
            <a href="performance_dashboard.php" class="nav-link">🏆 Performance Dashboard</a>
            <a href="performance_assessment.php" class="nav-link">📈 Performance Assessment</a>
        </div>
    </div>

    <script>
        function filterTeachers(type) {
            // Hide all sections
            document.getElementById('late-section').style.display = 'none';
            document.getElementById('missing-section').style.display = 'none';
            document.getElementById('early-section').style.display = 'none';
            
            // Show selected section
            if (type === 'late') {
                document.getElementById('late-section').style.display = 'block';
            } else if (type === 'missing') {
                document.getElementById('missing-section').style.display = 'block';
            } else if (type === 'early') {
                document.getElementById('early-section').style.display = 'block';
            }
        }
        
        // Set initial view based on selected reminder type
        document.addEventListener('DOMContentLoaded', function() {
            const select = document.getElementById('reminder_type');
            filterTeachers(select.value);
        });
    </script>
</body>
</html>