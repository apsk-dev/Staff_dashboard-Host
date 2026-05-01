<?php
// ============================================
// SET CORRECT TIMEZONE (Add this at the very top)
// ============================================
date_default_timezone_set('Asia/Colombo'); // For Sri Lanka time
// Alternative timezones:
// date_default_timezone_set('Asia/Kolkata'); // For India
// date_default_timezone_set('Asia/Dubai'); // For UAE
// date_default_timezone_set('UTC'); // For UTC

require 'config.php';

$message = '';
$edit_mode = false;
$edit_id = null;
$edit_class_id = '';
$edit_handover_date = '';
$edit_data_type = '';
$edit_notes = '';
$edit_manual_time = '';

// Handle Delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM handovers WHERE id = ?");
        $stmt->execute([$id]);
        $message = '<div class="message success">✅ Record deleted successfully! Statistics updated.</div>';
    } catch (PDOException $e) {
        $message = '<div class="message error">❌ Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle Edit - Load data
if (isset($_GET['edit'])) {
    $edit_mode = true;
    $edit_id = $_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM handovers WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_data = $stmt->fetch();
    
    if ($edit_data) {
        $edit_class_id = $edit_data['class_id'];
        $edit_handover_date = $edit_data['handover_date'];
        $edit_data_type = $edit_data['data_type'];
        $edit_notes = $edit_data['notes'];
        $edit_manual_time = date('H:i', strtotime($edit_data['created_at']));
    }
}

// Handle form submission (Add/Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_id = $_POST['class_id'];
    $handover_date = $_POST['handover_date'];
    $data_type = $_POST['data_type'];
    $notes = $_POST['notes'];
    $manual_time = isset($_POST['manual_time']) ? $_POST['manual_time'] : '';
    $record_id = isset($_POST['record_id']) ? $_POST['record_id'] : null;

    // Validate class_id is not empty
    if (empty($class_id)) {
        $message = '<div class="message error">❌ Please select a class!</div>';
    } else {
        // Check time limit for early bird (based on manual time or current time)
        if (!empty($manual_time)) {
            $is_early_bird = $manual_time < '12:00';
            $display_time = $manual_time;
        } else {
            $current_time = date('H:i');
            $is_early_bird = $current_time < '12:00';
            $display_time = $current_time;
        }
        
        try {
            if ($record_id) {
                // Update existing record
                if (!empty($manual_time)) {
                    // Update with manual time
                    $manual_datetime = $handover_date . ' ' . $manual_time . ':00';
                    $stmt = $pdo->prepare("UPDATE handovers SET class_id = ?, handover_date = ?, data_type = ?, notes = ?, created_at = ? WHERE id = ?");
                    $stmt->execute([$class_id, $handover_date, $data_type, $notes, $manual_datetime, $record_id]);
                } else {
                    // Update without changing time
                    $stmt = $pdo->prepare("UPDATE handovers SET class_id = ?, handover_date = ?, data_type = ?, notes = ? WHERE id = ?");
                    $stmt->execute([$class_id, $handover_date, $data_type, $notes, $record_id]);
                }
                $message = '<div class="message success">✅ Record updated successfully!</div>';
            } else {
                // Insert new record
                if (!empty($manual_time)) {
                    // Insert with manual time
                    $manual_datetime = $handover_date . ' ' . $manual_time . ':00';
                    $stmt = $pdo->prepare("INSERT INTO handovers (class_id, handover_date, data_type, notes, created_at) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$class_id, $handover_date, $data_type, $notes, $manual_datetime]);
                } else {
                    // Insert with current timestamp
                    $stmt = $pdo->prepare("INSERT INTO handovers (class_id, handover_date, data_type, notes) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$class_id, $handover_date, $data_type, $notes]);
                }
                
                if ($is_early_bird) {
                    $message = '<div class="message success early-bird-message">🐦 Early Bird! Recorded before 12:00 PM - Extra points awarded! (Time: ' . $display_time . ')</div>';
                } else {
                    $message = '<div class="message success">✅ Handover recorded successfully! (Time: ' . $display_time . ')</div>';
                }
            }
        } catch (PDOException $e) {
            $message = '<div class="message error">❌ Error: ' . $e->getMessage() . '</div>';
        }
    }
}

// ============================================
// GET ALL CLASSES WITH TEACHER INFORMATION
// ============================================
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

// ============================================
// GET ALL HANDOVERS WITH PAGINATION
// ============================================
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$limit_int = (int)$limit;
$offset_int = (int)$offset;

$total_records = $pdo->query("SELECT COUNT(*) FROM handovers WHERE class_id IS NOT NULL")->fetchColumn();
$total_pages = ceil($total_records / $limit);

$all_handovers = $pdo->prepare("
    SELECT 
        h.*,
        c.class_name,
        c.age_group,
        t.name AS teacher_name,
        DATE_FORMAT(h.created_at, '%H:%i') AS handover_time,
        DATE_FORMAT(h.created_at, '%d %b %Y') AS formatted_date
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.class_id IS NOT NULL 
    ORDER BY h.handover_date DESC, h.created_at DESC 
    LIMIT $limit_int OFFSET $offset_int
");
$all_handovers->execute();
$handovers_list = $all_handovers->fetchAll();

// ============================================
// GET TODAY'S HANDOVERS
// ============================================
$today = date('Y-m-d');
$today_handovers = $pdo->prepare("
    SELECT 
        h.*,
        c.class_name,
        c.age_group,
        t.name AS teacher_name,
        DATE_FORMAT(h.created_at, '%H:%i') AS handover_time
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.handover_date = ? AND h.class_id IS NOT NULL
    ORDER BY h.created_at ASC
");
$today_handovers->execute([$today]);
$today_data = $today_handovers->fetchAll();

// ============================================
// CHECK FOR ORPHANED RECORDS
// ============================================
$orphaned_count = $pdo->query("SELECT COUNT(*) FROM handovers WHERE class_id IS NULL")->fetchColumn();
if ($orphaned_count > 0) {
    $message .= '<div class="message warning">⚠️ Found ' . $orphaned_count . ' records with missing class information. <a href="cleanup.php" style="color: #856404;">Click here to clean up</a></div>';
}

// ============================================
// GROUP TEACHERS WITH MULTIPLE CLASSES
// ============================================
$teacher_class_count = [];
foreach ($classes as $c) {
    $teacher = $c['teacher_name'];
    if (!isset($teacher_class_count[$teacher])) {
        $teacher_class_count[$teacher] = 0;
    }
    $teacher_class_count[$teacher]++;
}

// ============================================
// GET CURRENT TIME WITH CORRECT TIMEZONE
// ============================================
$current_time = date('H:i:s');
$current_time_12h = date('h:i:s A');
$current_date = date('l, d F Y');
$timezone_name = date_default_timezone_get();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Handovers - Thomas Coke CDC</title>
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
            max-width: 1400px;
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
            font-size: 28px;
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
            transition: all 0.3s ease;
        }

        .nav-btn:hover {
            background: #226fb2;
            transform: translateY(-2px);
        }

        .nav-btn-assessment {
            background: #FF8C00;
            color: white;
        }

        .nav-btn-assessment:hover {
            background: #FFA500;
        }

        .main-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            background: #f5f7fa;
            padding: 20px;
            border-radius: 0 0 15px 15px;
        }

        .card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border: 1px solid #e0e0e0;
            animation: fadeIn 0.5s ease;
        }

        .full-width {
            grid-column: span 2;
        }

        h2 {
            color: #100b6e;
            margin-bottom: 20px;
            border-bottom: 2px solid #FFD700;
            padding-bottom: 10px;
            font-family: 'Times New Roman', serif;
            font-size: 22px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
            font-size: 14px;
        }

        select, input, textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        select:focus, input:focus, textarea:focus {
            border-color: #FFD700;
            outline: none;
            box-shadow: 0 0 0 3px rgba(255, 215, 0, 0.1);
        }

        .radio-group {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            padding: 10px 0;
        }

        .radio-group label {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: #f8f9fa;
            border-radius: 5px;
            cursor: pointer;
            font-weight: normal;
            border: 1px solid #e0e0e0;
            transition: all 0.3s ease;
        }

        .radio-group label:hover {
            background: #e8f0fe;
            border-color: #100b6e;
        }

        .radio-group input[type="radio"] {
            width: auto;
            margin-right: 5px;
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
            animation: slideIn 0.3s ease;
        }

        .success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #2E7D32;
        }

        .early-bird-message {
            background: #fff3cd;
            color: #856404;
            border-left: 4px solid #FFD700;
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

        .warning a {
            color: #856404;
            font-weight: bold;
        }

        .early-notice {
            background: #e8f0fe;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #FFD700;
            font-size: 14px;
        }

        .time-open {
            color: #2E7D32;
            font-weight: bold;
        }

        .time-closed {
            color: #c62828;
            font-weight: bold;
        }

        .time-display {
            background: linear-gradient(135deg, #f0f8ff, #e6f3ff);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #FFD700;
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .time-icon {
            font-size: 48px;
            background: #100b6e;
            color: white;
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .time-info {
            flex: 1;
        }

        .time-current {
            font-size: 36px;
            font-weight: bold;
            color: #100b6e;
            font-family: monospace;
            line-height: 1.2;
        }

        .time-current small {
            font-size: 16px;
            font-weight: normal;
            color: #666;
            margin-left: 10px;
        }

        .time-date {
            font-size: 16px;
            color: #666;
            margin-top: 5px;
        }

        .timezone {
            font-size: 14px;
            color: #888;
            margin-top: 5px;
            font-style: italic;
        }

        .time-status {
            text-align: center;
            padding: 10px 20px;
            border-radius: 50px;
            font-weight: bold;
        }

        .status-open {
            background: #d4edda;
            color: #155724;
            border: 2px solid #2E7D32;
        }

        .status-closed {
            background: #f8d7da;
            color: #721c24;
            border: 2px solid #c62828;
        }

        .manual-time-toggle {
            margin: 15px 0;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid #e0e0e0;
            transition: all 0.3s ease;
        }

        .manual-time-toggle:hover {
            background: #e8f0fe;
            border-color: #100b6e;
        }

        .manual-time-section {
            display: none;
            margin-top: 15px;
            padding: 20px;
            background: #fff9e6;
            border-radius: 8px;
            border: 2px solid #FFD700;
        }

        .manual-time-section.show {
            display: block;
        }

        .today-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .today-item {
            display: flex;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
            transition: background 0.3s ease;
        }

        .today-item:hover {
            background: #f8f9fa;
        }

        .today-time {
            background: #e8f0fe;
            color: #100b6e;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-right: 15px;
            min-width: 70px;
            text-align: center;
        }

        .early-time {
            background: #FFD700;
            color: #100b6e;
        }

        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-both {
            background: #100b6e;
            color: white;
        }

        .badge-attendance {
            background: #2E7D32;
            color: white;
        }

        .badge-hw {
            background: #FF8C00;
            color: white;
        }

        .badge-home {
            background: #9c27b0;
            color: white;
        }

        .badge-early {
            background: #FFD700;
            color: #100b6e;
        }

        .badge-multiple {
            background: #FFD700;
            color: #100b6e;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            margin-left: 5px;
            font-weight: bold;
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

        .delete-icon {
            background: #c62828;
        }

        .action-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }

        .table-container {
            overflow-x: auto;
            margin-top: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        th {
            background: #f8f9fa;
            padding: 15px 12px;
            text-align: left;
            color: #100b6e;
            font-weight: 600;
            border-bottom: 2px solid #FFD700;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
        }

        tr:hover {
            background: #f5f5f5;
        }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 30px;
        }

        .page-link {
            padding: 8px 15px;
            background: white;
            border: 1px solid #e0e0e0;
            color: #100b6e;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .page-link:hover {
            background: #e8f0fe;
            border-color: #100b6e;
        }

        .page-link.active {
            background: #100b6e;
            color: white;
            border-color: #100b6e;
        }

        .cancel-edit {
            display: block;
            text-align: center;
            margin-top: 10px;
            color: #100b6e;
            text-decoration: none;
            font-size: 14px;
        }

        .cancel-edit:hover {
            text-decoration: underline;
        }

        .empty-state {
            text-align: center;
            color: #999;
            padding: 40px 20px;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }

        @media (max-width: 1024px) {
            .main-grid {
                grid-template-columns: 1fr;
            }
            .full-width {
                grid-column: span 1;
            }
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            .page-header {
                flex-direction: column;
                text-align: center;
            }
            .radio-group {
                flex-direction: column;
            }
            .radio-group label {
                width: 100%;
            }
            .time-display {
                flex-direction: column;
                text-align: center;
            }
            .time-current {
                font-size: 28px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>📋 Handover Management</h1>
            <div class="nav-buttons">
                <a href="index.php" class="nav-btn">🏠 Home</a>
                <a href="monthly_report.php" class="nav-btn">📊 Report</a>
                <a href="performance_dashboard.php" class="nav-btn">🏆 Performance</a>
                <a href="performance_assessment.php" class="nav-btn nav-btn-assessment">📈 Assessment</a>
                <a href="reassign_class.php" class="nav-btn" style="background: #FF8C00;">🔄 Reassign</a>
                <a href="add_teacher.php" class="nav-btn" style="background: #FFD700; color: #100b6e;">➕ Add Teacher</a>
            </div>
            <!--<div class="nav-buttons">
                <a href="index.php" class="nav-btn">🏠 Home</a>
                <a href="monthly_report.php" class="nav-btn">📊 Report</a>
                <a href="performance_dashboard.php" class="nav-btn">🏆 Performance</a>
                <a href="performance_assessment.php" class="nav-btn nav-btn-assessment">📈 Assessment</a>
                <a href="add_teacher.php" class="nav-btn" style="background: #FFD700; color: #100b6e;">➕ Add Teacher</a>
            </div>-->
        </div>

        <div class="main-grid">
            <!-- Left Column - Handover Form -->
            <div class="card">
                <h2><?= $edit_mode ? '✏️ Edit Handover Record' : '📝 Record New Handover' ?></h2>
                <?= $message ?>
                
                <!-- Time Display with Correct Timezone -->
                <div class="time-display">
                    <div class="time-icon">🕐</div>
                    <div class="time-info">
                        <div class="time-current">
                            <?= $current_time ?> 
                            <small><?= $current_time_12h ?></small>
                        </div>
                        <div class="time-date"><?= $current_date ?></div>
                        <div class="timezone">Timezone: <?= $timezone_name ?></div>
                    </div>
                    <div class="time-status <?= date('H:i') < '12:00' ? 'status-open' : 'status-closed' ?>">
                        <?php if (date('H:i') < '12:00'): ?>
                            🐦 Early Bird Window OPEN
                        <?php else: ?>
                            ⏰ Regular Window
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Manual Time Toggle -->
                <div class="manual-time-toggle" onclick="toggleManualTime()">
                    <span style="font-size: 24px;">⏱️</span>
                    <span style="flex: 1; font-weight: 600;">Click to <?= $edit_mode ? 'edit' : 'set' ?> manual time (optional)</span>
                    <span style="font-size: 20px;">▼</span>
                </div>

                <form method="post">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="record_id" value="<?= $edit_id ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label>👩‍🏫 Select Class <span style="color: #c62828;">*</span>:</label>
                        <select name="class_id" required>
                            <option value="">-- Choose Class --</option>
                            <?php 
                            $current_teacher = '';
                            foreach ($classes as $c): 
                                $has_multiple = ($teacher_class_count[$c['teacher_name']] ?? 0) > 1;
                                // Add teacher separator if teacher changes
                                if ($current_teacher != $c['teacher_name']):
                                    if ($current_teacher != '') echo '</optgroup>';
                                    echo '<optgroup label="' . htmlspecialchars($c['teacher_name']) . '">';
                                    $current_teacher = $c['teacher_name'];
                                endif;
                            ?>
                            <option value="<?= $c['class_id'] ?>" <?= ($edit_class_id == $c['class_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['class_name']) ?> (Age <?= $c['age_group'] ?>) 
                                <?= $has_multiple ? '⭐' : '' ?>
                            </option>
                            <?php endforeach; ?>
                            </optgroup>
                        </select>
                        <small style="color: #666;">⭐ indicates teachers with multiple classes</small>
                    </div>

                    <div class="form-group">
                        <label>📅 Handover Date <span style="color: #c62828;">*</span>:</label>
                        <input type="date" name="handover_date" value="<?= $edit_handover_date ?: date('Y-m-d') ?>" required>
                    </div>

                    <!-- Manual Time Section (Hidden by default) -->
                    <div id="manualTimeSection" class="manual-time-section <?= ($edit_mode && $edit_manual_time) ? 'show' : '' ?>">
                        <div class="form-group">
                            <label>⏱️ Manual Time:</label>
                            <input type="time" name="manual_time" value="<?= $edit_manual_time ?: date('H:i') ?>" step="1">
                            <small style="color: #666; display: block; margin-top: 5px;">
                                <i class="fas fa-info-circle"></i> 
                                Set specific time for this handover. Leave empty to use current time.
                            </small>
                        </div>
                        <div style="background: #fff3cd; padding: 10px; border-radius: 5px; font-size: 13px;">
                            <strong>⚠️ Note:</strong> Manual time affects early bird status and statistics
                        </div>
                    </div>

                    <div class="form-group">
                        <label>📦 Data Type <span style="color: #c62828;">*</span>:</label>
                        <div class="radio-group">
                            <label>
                                <input type="radio" name="data_type" value="both" <?= ($edit_data_type == 'both' || !$edit_mode) ? 'checked' : '' ?> required> 
                                📋⚖️ Both (Attendance + H/W)
                            </label>
                            <label>
                                <input type="radio" name="data_type" value="attendance" <?= ($edit_data_type == 'attendance') ? 'checked' : '' ?>> 
                                📋 Attendance Only
                            </label>
                            <label>
                                <input type="radio" name="data_type" value="height_weight" <?= ($edit_data_type == 'height_weight') ? 'checked' : '' ?>> 
                                ⚖️ Height/Weight Only
                            </label>
                            <label>
                                <input type="radio" name="data_type" value="home_visit" <?= ($edit_data_type == 'home_visit') ? 'checked' : '' ?>> 
                                🏠 Home Visit
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>📝 Notes (Optional):</label>
                        <textarea name="notes" rows="2" placeholder="Any additional notes..."><?= htmlspecialchars($edit_notes) ?></textarea>
                    </div>

                    <button type="submit" class="btn">
                        <?= $edit_mode ? '✏️ Update Record' : '✅ Record Handover' ?>
                    </button>
                    
                    <?php if ($edit_mode): ?>
                        <a href="track_handover.php" class="cancel-edit">Cancel Edit</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Right Column - Today's Handovers -->
            <div class="card">
                <h2>📅 Today's Handovers (<?= date('d M Y') ?>)</h2>
                <div class="today-list">
                    <?php if (count($today_data) > 0): ?>
                        <?php foreach ($today_data as $h): 
                            $handover_time = $h['handover_time'];
                            $is_early = $handover_time < '12:00';
                            $has_multiple = ($teacher_class_count[$h['teacher_name']] ?? 0) > 1;
                        ?>
                        <div class="today-item">
                            <span class="today-time <?= $is_early ? 'early-time' : '' ?>">
                                <?= $handover_time ?>
                                <?php if ($is_early): ?>🐦<?php endif; ?>
                            </span>
                            <div style="flex: 1;">
                                <strong><?= htmlspecialchars($h['teacher_name']) ?></strong>
                                <?php if ($has_multiple): ?><span class="badge-multiple">⭐</span><?php endif; ?>
                                <br>
                                <small><?= htmlspecialchars($h['class_name']) ?> (<?= $h['age_group'] ?>)</small>
                            </div>
                            <div>
                                <?php if ($h['data_type'] == 'both'): ?>
                                    <span class="badge badge-both">Both</span>
                                <?php elseif ($h['data_type'] == 'attendance'): ?>
                                    <span class="badge badge-attendance">Attend</span>
                                <?php elseif ($h['data_type'] == 'height_weight'): ?>
                                    <span class="badge badge-hw">H/W</span>
                                <?php elseif ($h['data_type'] == 'home_visit'): ?>
                                    <span class="badge badge-home">🏠 Home</span>
                                <?php endif; ?>
                            </div>
                            <div class="action-icons" style="margin-left: 10px;">
                                <a href="?edit=<?= $h['id'] ?>" class="action-icon edit-icon" title="Edit">✏️</a>
                                <a href="?delete=<?= $h['id'] ?>" onclick="return confirm('Delete this record?')" class="action-icon delete-icon" title="Delete">🗑️</a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <p>No handovers recorded today</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- All Handovers Table -->
            <div class="card full-width">
                <h2>📋 All Handover Records</h2>
                
                <div class="table-container">
                     <table>
                        <thead>
                             <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Teacher</th>
                                <th>Class</th>
                                <th>Type</th>
                                <th>Notes</th>
                                <th>Status</th>
                                <th>Actions</th>
                             </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($handovers_list as $h): 
                                $is_early = $h['handover_time'] < '12:00';
                                $has_multiple = ($teacher_class_count[$h['teacher_name']] ?? 0) > 1;
                            ?>
                             <tr>
                                <td><?= $h['id'] ?></td>
                                <td><?= date('d M Y', strtotime($h['handover_date'])) ?></td>
                                <td><strong><?= $h['handover_time'] ?></strong></td>
                                <td>
                                    <strong><?= htmlspecialchars($h['teacher_name']) ?></strong>
                                    <?php if ($has_multiple): ?><span class="badge-multiple">⭐</span><?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($h['class_name']) ?> (<?= $h['age_group'] ?>)</td>
                                <td>
                                    <?php if ($h['data_type'] == 'both'): ?>
                                        <span class="badge badge-both">Both</span>
                                    <?php elseif ($h['data_type'] == 'attendance'): ?>
                                        <span class="badge badge-attendance">Attendance</span>
                                    <?php elseif ($h['data_type'] == 'height_weight'): ?>
                                        <span class="badge badge-hw">H/W</span>
                                    <?php elseif ($h['data_type'] == 'home_visit'): ?>
                                        <span class="badge badge-home">🏠 Home Visit</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($h['notes']) ?: '-' ?></td>
                                <td>
                                    <?php if ($is_early): ?>
                                        <span class="badge badge-early">🐦 Early Bird (+10)</span>
                                    <?php else: ?>
                                        <span class="badge" style="background: #e0e0e0; color: #666;">Regular</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-icons">
                                        <a href="?edit=<?= $h['id'] ?>" class="action-icon edit-icon" title="Edit">✏️</a>
                                        <a href="?delete=<?= $h['id'] ?>" onclick="return confirm('Are you sure you want to delete this record?')" class="action-icon delete-icon" title="Delete">🗑️</a>
                                    </div>
                                </td>
                              </tr>
                            <?php endforeach; ?>
                        </tbody>
                     </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?= $i ?>" class="page-link <?= ($page == $i) ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    

    <script>
        function toggleManualTime() {
            var section = document.getElementById('manualTimeSection');
            section.classList.toggle('show');
        }
    </script>
</body>
</html>