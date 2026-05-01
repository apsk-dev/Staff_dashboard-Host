<?php
require 'config.php';
requireLogin();

$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$year = substr($month, 0, 4);
$month_num = substr($month, 5, 2);
$first_day = "$year-$month_num-01";
$last_day = date("Y-m-t", strtotime($first_day));

// Get all home visit handovers with teacher and class info
$stmt = $pdo->prepare("
    SELECT 
        h.id,
        h.handover_date,
        h.created_at,
        h.notes,
        t.name AS teacher_name,
        c.class_name,
        c.age_group
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.data_type = 'home_visit'
        AND h.handover_date BETWEEN ? AND ?
    ORDER BY h.handover_date DESC, h.created_at DESC
");
$stmt->execute([$first_day, $last_day]);
$home_visits = $stmt->fetchAll();

// Get summary per teacher for this month
$summary_stmt = $pdo->prepare("
    SELECT 
        t.name AS teacher_name,
        COUNT(h.id) as visit_count,
        GROUP_CONCAT(DATE_FORMAT(h.handover_date, '%d-%m-%Y') ORDER BY h.handover_date SEPARATOR ', ') as visit_dates
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.data_type = 'home_visit'
        AND h.handover_date BETWEEN ? AND ?
    GROUP BY t.id
    ORDER BY visit_count DESC
");
$summary_stmt->execute([$first_day, $last_day]);
$teacher_summary = $summary_stmt->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home Visit Log - Thomas Coke CDC</title>
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #100b6e, #226fb2);
            padding: 20px;
            min-height: 100vh;
        }
        .container { max-width: 1400px; margin: 0 auto; }
        .page-header {
            background: white;
            border-radius: 15px 15px 0 0;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 3px solid #FFD700;
            flex-wrap: wrap;
        }
        h1 { color: #100b6e; font-family: 'Times New Roman', serif; }
        .nav-buttons { display: flex; gap: 10px; flex-wrap: wrap; }
        .nav-btn {
            background: #100b6e;
            color: white;
            padding: 10px 20px;
            text-decoration: none;
            border-radius: 5px;
        }
        .main-content {
            background: #f5f7fa;
            padding: 20px;
            border-radius: 0 0 15px 15px;
        }
        .month-selector {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            gap: 20px;
            align-items: center;
        }
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            border-left: 4px solid #9c27b0;
        }
        .card h3 { color: #100b6e; margin-bottom: 10px; }
        .visit-count { font-size: 32px; font-weight: bold; color: #9c27b0; }
        .visit-dates { font-size: 12px; color: #666; margin-top: 10px; }
        table {
            width: 100%;
            background: white;
            border-collapse: collapse;
            border-radius: 10px;
            overflow: hidden;
        }
        th { background: #f8f9fa; padding: 12px; text-align: left; color: #100b6e; border-bottom: 2px solid #FFD700; }
        td { padding: 12px; border-bottom: 1px solid #e0e0e0; }
        tr:hover { background: #f5f5f5; }
        .badge { background: #9c27b0; color: white; padding: 4px 8px; border-radius: 20px; font-size: 11px; }
        .empty-state { text-align: center; padding: 40px; color: #999; background: white; border-radius: 10px; }
        @media (max-width: 768px) {
            .page-header { flex-direction: column; text-align: center; }
            .summary-cards { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="page-header">
        <h1>🏠 Home Visit Log</h1>
        <div class="nav-buttons">
            <a href="home.php" class="nav-btn">🏠 Home</a>
            <a href="track_handover.php" class="nav-btn">📝 Record</a>
            <a href="monthly_report.php" class="nav-btn">📊 Report</a>
            <a href="logout.php" class="nav-btn" style="background:#c62828;">🚪 Logout</a>
        </div>
    </div>
    <div class="main-content">
        <div class="month-selector">
            <label for="month">Select Month:</label>
            <input type="month" id="month" value="<?= $month ?>" onchange="window.location.href='?month='+this.value">
            <button onclick="window.location.href='?month=<?= date('Y-m') ?>'" style="padding:8px 15px; background:#100b6e; color:white; border:none; border-radius:5px; cursor:pointer;">Current Month</button>
        </div>

        <!-- Teacher Summary Cards -->
        <h2 style="color:#100b6e; margin-bottom:15px;">📊 Home Visit Summary by Teacher</h2>
        <div class="summary-cards">
            <?php if (count($teacher_summary) > 0): ?>
                <?php foreach ($teacher_summary as $ts): ?>
                    <div class="card">
                        <h3><?= htmlspecialchars($ts['teacher_name']) ?></h3>
                        <div class="visit-count"><?= $ts['visit_count'] ?> home visit(s)</div>
                        <div class="visit-dates">📅 Dates: <?= htmlspecialchars($ts['visit_dates']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="card" style="grid-column:1/-1; text-align:center;">No home visits recorded this month.</div>
            <?php endif; ?>
        </div>

        <!-- Detailed Log Table -->
        <h2 style="color:#100b6e; margin:30px 0 15px;">📋 Detailed Home Visit Log</h2>
        <?php if (count($home_visits) > 0): ?>
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Teacher</th>
                            <th>Class</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($home_visits as $hv): ?>
                        <tr>
                            <td><?= date('d M Y', strtotime($hv['handover_date'])) ?></td>
                            <td><?= date('H:i', strtotime($hv['created_at'])) ?></td>
                            <td><strong><?= htmlspecialchars($hv['teacher_name']) ?></strong></td>
                            <td><?= htmlspecialchars($hv['class_name']) ?> (<?= $hv['age_group'] ?>)</td>
                            <td><?= htmlspecialchars($hv['notes']) ?: '-' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                🏠 No home visit handovers recorded for <?= date('F Y', strtotime($month)) ?>.
                <br><br>
                <a href="track_handover.php" class="nav-btn" style="display:inline-block;">➕ Record a Home Visit</a>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>