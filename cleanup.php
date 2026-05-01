<?php
require 'config.php';

$message = '';

// ============================================
// HANDLE ORPHANED RECORDS (records with no class_id)
// ============================================

// Handle delete all orphaned records
if (isset($_POST['delete_orphaned'])) {
    $stmt = $pdo->prepare("DELETE FROM handovers WHERE class_id IS NULL");
    $stmt->execute();
    $deleted = $stmt->rowCount();
    $message = "✅ Deleted $deleted orphaned records!";
}

// Handle assign orphaned records to a class
if (isset($_POST['assign_orphaned'])) {
    $class_id = $_POST['class_id'];
    if (!empty($class_id)) {
        $stmt = $pdo->prepare("UPDATE handovers SET class_id = ? WHERE class_id IS NULL");
        $stmt->execute([$class_id]);
        $updated = $stmt->rowCount();
        $message = "✅ Assigned $updated records to selected class!";
    }
}

// Get orphaned records (records with no class_id)
$orphaned = $pdo->query("
    SELECT h.* 
    FROM handovers h 
    WHERE h.class_id IS NULL
")->fetchAll();

// Get all classes for assignment (with teacher names)
$classes = $pdo->query("
    SELECT 
        c.id AS class_id,
        c.class_name,
        c.age_group,
        t.name AS teacher_name
    FROM classes c
    JOIN teachers t ON c.teacher_id = t.id
    ORDER BY t.name, c.class_name
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clean Up Records - Thomas Coke CDC</title>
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

        .message {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
            border-left: 4px solid #2E7D32;
        }

        .warning-box {
            background: #fff3cd;
            color: #856404;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
            border-left: 4px solid #ffc107;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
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

        .form-group {
            margin: 20px 0;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            align-items: center;
        }

        select, button {
            padding: 10px 15px;
            border-radius: 5px;
            border: 1px solid #e0e0e0;
            font-size: 14px;
        }

        select {
            min-width: 250px;
        }

        button {
            background: #100b6e;
            color: white;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        button:hover {
            background: #226fb2;
            transform: translateY(-2px);
        }

        .btn-danger {
            background: #c62828;
        }

        .btn-danger:hover {
            background: #b71c1c;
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

        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
        }

        .badge-warning {
            background: #ffc107;
            color: #856404;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #666;
        }

        @media (max-width: 768px) {
            .container {
                padding: 20px;
            }
            .form-group {
                flex-direction: column;
                align-items: stretch;
            }
            select, button {
                width: 100%;
            }
            table {
                font-size: 12px;
            }
            th, td {
                padding: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧹 Clean Up Orphaned Records</h1>
        
        <?php if ($message): ?>
            <div class="message"><?= $message ?></div>
        <?php endif; ?>

        <?php if (count($orphaned) > 0): ?>
            <div class="warning-box">
                <strong>⚠️ Warning:</strong> Found <?= count($orphaned) ?> records with missing class information.
                These records are not linked to any class and will not appear in reports.
            </div>

            <h3>Orphaned Records:</h3>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Notes</th>
                            <th>Created At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orphaned as $record): ?>
                         <tr>
                            <td><?= $record['id'] ?></td>
                            <td><?= date('d M Y', strtotime($record['handover_date'])) ?></td>
                            <td>
                                <?php 
                                $type_labels = [
                                    'attendance' => '📋 Attendance',
                                    'height_weight' => '⚖️ H/W',
                                    'home_visit' => '🏠 Home Visit',
                                    'both' => '📋⚖️ Both'
                                ];
                                echo $type_labels[$record['data_type']] ?? $record['data_type'];
                                ?>
                            </td>
                            <td><?= htmlspecialchars($record['notes']) ?: '-' ?></td>
                            <td><?= date('d M Y H:i', strtotime($record['created_at'])) ?></td>
                         </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-group">
                <form method="post" style="display: inline-block; margin-right: 20px;">
                    <button type="submit" name="delete_orphaned" class="btn-danger" onclick="return confirm('⚠️ Are you sure you want to delete ALL orphaned records? This action cannot be undone!')">
                        🗑️ Delete All Orphaned Records
                    </button>
                </form>

                <form method="post" style="display: inline-block;">
                    <select name="class_id" required>
                        <option value="">-- Assign to class --</option>
                        <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['class_id'] ?>">
                            <?= htmlspecialchars($c['teacher_name']) ?> - <?= htmlspecialchars($c['class_name']) ?> (<?= $c['age_group'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="assign_orphaned">📎 Assign Records to Selected Class</button>
                </form>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div style="font-size: 48px; margin-bottom: 15px;">✨</div>
                <h3>No orphaned records found!</h3>
                <p>Your database is clean and all records are properly linked to classes.</p>
            </div>
        <?php endif; ?>

        <div class="nav-links">
            <a href="track_handover.php" class="nav-link">← Back to Handover Management</a>
            <a href="index.php" class="nav-link">🏠 Home</a>
            <a href="monthly_report.php" class="nav-link">📊 Monthly Report</a>
            <a href="performance_dashboard.php" class="nav-link">🏆 Performance Dashboard</a>
            <a href="performance_assessment.php" class="nav-link">📈 Performance Assessment</a>
        </div>
    </div>
</body>
</html>