<?php
require 'config.php';

// Handle Delete from dashboard
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM handovers WHERE id = ?");
        $stmt->execute([$id]);
        $delete_message = "Record deleted successfully! Statistics updated.";
    } catch (PDOException $e) {
        $delete_message = "Error deleting record: " . $e->getMessage();
    }
}

// Get filter parameters
$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$view = isset($_GET['view']) ? $_GET['view'] : 'classes'; // 'classes' or 'teachers'
$year = substr($month, 0, 4);
$month_num = substr($month, 5, 2);

// Get date range
$first_day = "$year-$month_num-01";
$last_day = date("Y-m-t", strtotime($first_day));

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

// Get all teachers
$teachers = $pdo->query("SELECT id, name FROM teachers ORDER BY name")->fetchAll();

// ============================================
// GET ALL HANDOVERS FOR THIS MONTH
// ============================================
$stmt = $pdo->prepare("
    SELECT 
        h.*,
        c.class_name,
        c.age_group,
        t.name AS teacher_name,
        t.id AS teacher_id
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.handover_date BETWEEN ? AND ?
    ORDER BY h.handover_date, h.created_at
");
$stmt->execute([$first_day, $last_day]);
$handovers = $stmt->fetchAll();

// ============================================
// ORGANIZE DATA BY CLASS
// ============================================
$class_data = [];
$daily_stats = [];

// Initialize all classes with zero values
foreach ($classes as $class) {
    $class_id = $class['class_id'];
    $class_data[$class_id] = [
        'class_id' => $class_id,
        'teacher_id' => $class['teacher_id'],
        'teacher_name' => $class['teacher_name'],
        'class_name' => $class['class_name'],
        'age_group' => $class['age_group'],
        'handovers' => [],
        'total_handovers' => 0,
        'both_count' => 0,
        'attendance_count' => 0,
        'hw_count' => 0,
        'home_visit_count' => 0,
        'early_bird_count' => 0,
        'earliest_time' => null,
        'average_time' => null,
        'has_submissions' => false
    ];
}

// Process handovers by class
foreach ($handovers as $h) {
    $class_id = $h['class_id'];
    $handover_time = date('H:i', strtotime($h['created_at']));
    $is_early = $handover_time < '12:00';
    
    if (!isset($class_data[$class_id])) continue;
    
    $class_data[$class_id]['handovers'][] = $h;
    $class_data[$class_id]['total_handovers']++;
    $class_data[$class_id]['has_submissions'] = true;
    
    if ($is_early) {
        $class_data[$class_id]['early_bird_count']++;
    }
    
    if ($h['data_type'] == 'both') {
        $class_data[$class_id]['both_count']++;
    } elseif ($h['data_type'] == 'attendance') {
        $class_data[$class_id]['attendance_count']++;
    } elseif ($h['data_type'] == 'height_weight') {
        $class_data[$class_id]['hw_count']++;
    } elseif ($h['data_type'] == 'home_visit') {
        $class_data[$class_id]['home_visit_count']++;
    }
    
    // Track earliest handover time for each day (by class)
    $date = $h['handover_date'];
    $time = $handover_time;
    
    if (!isset($daily_stats[$date][$class_id]) || $time < $daily_stats[$date][$class_id]) {
        $daily_stats[$date][$class_id] = $time;
    }
}

// ============================================
// CALCULATE PERFORMANCE METRICS BY CLASS
// ============================================
$class_performance = [];
foreach ($class_data as $class_id => $data) {
    if (!$data['has_submissions']) continue; // Only include classes with submissions
    
    // Calculate average handover time - FIXED
    $times = [];
    foreach ($data['handovers'] as $h) {
        $times[] = strtotime($h['created_at']);
    }
    
    if (!empty($times)) {
        $sum = array_sum($times);
        $count = count($times);
        // Convert to int explicitly to avoid float conversion warning
        $avg_timestamp = (int)($sum / $count);
        $avg_time = date('H:i', $avg_timestamp);
    } else {
        $avg_time = 'N/A';
    }
    
    // Find earliest handover - FIXED
    if (!empty($times)) {
        $earliest_timestamp = (int)min($times);
        $earliest = date('H:i', $earliest_timestamp);
    } else {
        $earliest = 'N/A';
    }
    
    // Calculate early bird score (10 points per early submission)
    $early_score = $data['early_bird_count'] * 10;
    
    $class_performance[] = [
        'id' => $class_id,
        'teacher_name' => $data['teacher_name'],
        'class_name' => $data['class_name'],
        'age_group' => $data['age_group'],
        'total_handovers' => $data['total_handovers'],
        'both' => $data['both_count'],
        'attendance' => $data['attendance_count'],
        'hw' => $data['hw_count'],
        'home_visit' => $data['home_visit_count'],
        'early_bird_count' => $data['early_bird_count'],
        'avg_time' => $avg_time,
        'earliest' => $earliest,
        'early_score' => $early_score,
        'consistency' => count($data['handovers'])
    ];
}

// ============================================
// ORGANIZE DATA BY TEACHER (GROUP CLASSES)
// ============================================
$teacher_data = [];
foreach ($teachers as $teacher) {
    $teacher_id = $teacher['id'];
    $teacher_data[$teacher_id] = [
        'teacher_id' => $teacher_id,
        'teacher_name' => $teacher['name'],
        'classes' => [],
        'total_handovers' => 0,
        'early_bird_count' => 0,
        'earliest_time' => '23:59',
        'has_submissions' => false
    ];
}

foreach ($handovers as $h) {
    $teacher_id = $h['teacher_id'];
    $handover_time = date('H:i', strtotime($h['created_at']));
    $is_early = $handover_time < '12:00';
    
    if (!isset($teacher_data[$teacher_id])) continue;
    
    // Track class
    $class_key = $h['class_name'];
    if (!isset($teacher_data[$teacher_id]['classes'][$class_key])) {
        $teacher_data[$teacher_id]['classes'][$class_key] = 0;
    }
    $teacher_data[$teacher_id]['classes'][$class_key]++;
    
    $teacher_data[$teacher_id]['total_handovers']++;
    $teacher_data[$teacher_id]['has_submissions'] = true;
    
    if ($is_early) {
        $teacher_data[$teacher_id]['early_bird_count']++;
    }
    
    // Track earliest time
    if ($handover_time < $teacher_data[$teacher_id]['earliest_time']) {
        $teacher_data[$teacher_id]['earliest_time'] = $handover_time;
    }
}

// Calculate teacher performance

$teacher_performance = [];
foreach ($teacher_data as $teacher_id => $data) {
    if (!$data['has_submissions']) continue;
    
    $early_score = $data['early_bird_count'] * 10;
    $class_list = implode(', ', array_keys($data['classes']));
    
    $teacher_performance[] = [
        'teacher_id' => $teacher_id,
        'teacher_name' => $data['teacher_name'],
        'classes' => $class_list,
        'class_count' => count($data['classes']),
        'total_handovers' => $data['total_handovers'],
        'early_bird_count' => $data['early_bird_count'],
        'earliest' => $data['earliest_time'],
        'early_score' => $early_score
    ];
}

// Sort by early score
usort($class_performance, function($a, $b) {
    if ($b['early_score'] != $a['early_score']) {
        return $b['early_score'] - $a['early_score'];
    }
    if ($a['earliest'] != 'N/A' && $b['earliest'] != 'N/A') {
        return strcmp($a['earliest'], $b['earliest']);
    }
    return 0;
});

usort($teacher_performance, function($a, $b) {
    if ($b['early_score'] != $a['early_score']) {
        return $b['early_score'] - $a['early_score'];
    }
    return strcmp($a['earliest'], $b['earliest']);
});

// ============================================
// DAILY WINNERS (by class)
// ============================================
$daily_winners = [];
foreach ($daily_stats as $date => $classes_on_day) {
    if (empty($classes_on_day)) continue;
    asort($classes_on_day);
    $fastest_class_id = array_key_first($classes_on_day);
    $fastest_time = $classes_on_day[$fastest_class_id];
    
    // Get teacher name for this class
    $teacher_name = '';
    foreach ($classes as $c) {
        if ($c['class_id'] == $fastest_class_id) {
            $teacher_name = $c['teacher_name'] . ' (' . $c['class_name'] . ')';
            break;
        }
    }
    
    $daily_winners[$date] = [
        'class_id' => $fastest_class_id,
        'teacher_name' => $teacher_name,
        'time' => $fastest_time
    ];
}

// ============================================
// CLASSES WITH NO SUBMISSIONS
// ============================================
$no_submissions_classes = [];
foreach ($class_data as $class_id => $data) {
    if (!$data['has_submissions']) {
        $no_submissions_classes[] = [
            'teacher_name' => $data['teacher_name'],
            'class_name' => $data['class_name'],
            'age_group' => $data['age_group']
        ];
    }
}

// ============================================
// CALCULATE TOTALS FOR STATS
// ============================================
$total_handovers = array_sum(array_column($class_performance, 'total_handovers'));
$total_early_birds = array_sum(array_column($class_performance, 'early_bird_count'));
$total_home_visit = array_sum(array_column($class_performance, 'home_visit'));
$active_classes = count($class_performance);
$active_teachers = count($teacher_performance);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Performance Dashboard - Thomas Coke CDC</title>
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

        /* Header */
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

        .nav-btn-assessment {
            background: #FF8C00;
            color: white;
        }

        .nav-btn-assessment:hover {
            background: #FFA500;
        }

        /* Main Content */
        .main-content {
            background: #f5f7fa;
            padding: 20px;
            border-radius: 0 0 15px 15px;
        }

        /* Filters */
        .filters {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
            display: flex;
            gap: 20px;
            align-items: center;
            border: 1px solid #e0e0e0;
            flex-wrap: wrap;
        }

        .filters input, .filters select {
            padding: 10px;
            border: 1px solid #e0e0e0;
            border-radius: 5px;
        }

        .filters button {
            padding: 10px 20px;
            background: #100b6e;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .view-toggle {
            display: flex;
            gap: 10px;
            margin-left: auto;
        }

        .view-btn {
            padding: 8px 15px;
            background: #f0f0f0;
            border: 1px solid #e0e0e0;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            color: #333;
        }

        .view-btn.active {
            background: #100b6e;
            color: white;
            border-color: #100b6e;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            border: 1px solid #e0e0e0;
            border-top: 3px solid #FFD700;
        }

        .stat-card h3 {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 28px;
            font-weight: bold;
            color: #100b6e;
        }

        /* Leaderboard */
        .leaderboard {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 30px;
            border: 1px solid #e0e0e0;
        }

        .leaderboard h2 {
            color: #100b6e;
            margin-bottom: 20px;
            border-bottom: 2px solid #FFD700;
            padding-bottom: 10px;
            font-family: 'Times New Roman', serif;
        }

        .rank-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
            transition: all 0.3s ease;
            flex-wrap: wrap;
            gap: 10px;
        }

        .rank-item:hover {
            background: #f8f9fa;
            transform: translateX(10px);
        }

        .rank-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }

        .rank-1 { background: #FFD700; color: #100b6e; }
        .rank-2 { background: #C0C0C0; color: #100b6e; }
        .rank-3 { background: #CD7F32; color: white; }
        .rank-other { background: #e0e0e0; color: #333; }

        .teacher-info {
            flex: 2;
            min-width: 250px;
        }

        .teacher-name {
            font-weight: bold;
            color: #100b6e;
            font-size: 16px;
        }

        .class-detail {
            font-size: 13px;
            color: #666;
            margin-top: 3px;
        }

        .badge-multiple {
            display: inline-block;
            background: #FFD700;
            color: #100b6e;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            margin-left: 8px;
            font-weight: bold;
        }

        .stats {
            text-align: center;
            min-width: 70px;
        }

        .stats .number {
            font-size: 20px;
            font-weight: bold;
            color: #100b6e;
        }

        .stats .label {
            font-size: 10px;
            color: #999;
            text-transform: uppercase;
        }

        .score-badge {
            background: #100b6e;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: bold;
            min-width: 80px;
            text-align: center;
        }

        .time-badge {
            background: #f0f0f0;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 13px;
            min-width: 80px;
            text-align: center;
        }

        .early-bird-badge {
            background: #FFD700;
            color: #100b6e;
            font-weight: bold;
        }

        /* No Submissions Section */
        .no-submissions {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 30px;
            border: 1px solid #e0e0e0;
        }

        .no-submissions h2 {
            color: #100b6e;
            margin-bottom: 20px;
            border-bottom: 2px solid #FFD700;
            padding-bottom: 10px;
        }

        .no-sub-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 15px;
        }

        .no-sub-item {
            background: #fff3cd;
            padding: 15px;
            border-radius: 5px;
            border-left: 4px solid #ffc107;
        }

        .no-sub-item .name {
            font-weight: bold;
            color: #856404;
            font-size: 15px;
        }

        .no-sub-item .class {
            font-size: 13px;
            color: #666;
            margin-top: 5px;
        }

        /* Daily Winners */
        .daily-winners {
            background: white;
            border-radius: 10px;
            padding: 25px;
            border: 1px solid #e0e0e0;
        }

        .daily-winners h2 {
            color: #100b6e;
            margin-bottom: 20px;
            border-bottom: 2px solid #FFD700;
            padding-bottom: 10px;
        }

        .winners-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 15px;
        }

        .winner-card {
            background: linear-gradient(135deg, #FFD700 0%, #FFE55C 100%);
            padding: 15px;
            border-radius: 8px;
            color: #100b6e;
            text-align: center;
            border: 1px solid #100b6e;
        }

        .winner-date {
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .winner-teacher {
            font-weight: bold;
            margin: 5px 0;
        }

        .winner-time {
            font-size: 14px;
            background: rgba(255,255,255,0.3);
            padding: 3px 10px;
            border-radius: 15px;
            display: inline-block;
        }

        .delete-message {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #2E7D32;
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                text-align: center;
            }
            .filters {
                flex-direction: column;
            }
            .view-toggle {
                margin-left: 0;
            }
            .rank-item {
                flex-direction: column;
                text-align: center;
            }
            .rank-number {
                margin-right: 0;
            }
            .teacher-info {
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1>🏆 Early Bird Performance Dashboard</h1>
            <div class="nav-buttons">
                <a href="index.php" class="nav-btn">🏠 Home</a>
                <a href="track_handover.php" class="nav-btn">📝 Record</a>
                <a href="monthly_report.php" class="nav-btn">📊 Report</a>
                <a href="performance_assessment.php" class="nav-btn nav-btn-assessment">📈 Assessment</a>
            </div>
        </div>

        <div class="main-content">
            <?php if (isset($delete_message)): ?>
                <div class="delete-message">✅ <?= $delete_message ?></div>
            <?php endif; ?>

            <!-- Filters -->
            <div class="filters">
                <label for="month">Select Month:</label>
                <input type="month" id="month" name="month" value="<?= $month ?>" onchange="window.location.href='?month='+this.value">
                <button onclick="window.location.href='?month=<?= date('Y-m') ?>'">Current Month</button>
                
                <div class="view-toggle">
                    <a href="?month=<?= $month ?>&view=classes" class="view-btn <?= $view == 'classes' ? 'active' : '' ?>">📚 By Class</a>
                    <a href="?month=<?= $month ?>&view=teachers" class="view-btn <?= $view == 'teachers' ? 'active' : '' ?>">👥 By Teacher</a>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Handovers</h3>
                    <div class="stat-value"><?= $total_handovers ?></div>
                </div>
                <div class="stat-card">
                    <h3>Early Birds</h3>
                    <div class="stat-value"><?= $total_early_birds ?></div>
                </div>
                <div class="stat-card">
                    <h3>Active Classes</h3>
                    <div class="stat-value"><?= $active_classes ?></div>
                </div>
                <div class="stat-card">
                    <h3>Active Teachers</h3>
                    <div class="stat-value"><?= $active_teachers ?></div>
                </div>
                <div class="stat-card">
                    <h3>Home Visits</h3>
                    <div class="stat-value"><?= $total_home_visit ?></div>
                </div>
            </div>

            <!-- Main Leaderboard -->
            <div class="leaderboard">
                <h2>⭐ <?= $view == 'classes' ? 'Classes' : 'Teachers' ?> with Submissions (Ranked by Early Bird Score)</h2>
                
                <?php if ($view == 'classes'): ?>
                    <!-- CLASS VIEW -->
                    <?php if (count($class_performance) > 0): ?>
                        <?php foreach ($class_performance as $index => $p): ?>
                        <div class="rank-item">
                            <div class="rank-number rank-<?= $index + 1 <= 3 ? $index + 1 : 'other' ?>">
                                #<?= $index + 1 ?>
                            </div>
                            <div class="teacher-info">
                                <div class="teacher-name">
                                    <?= htmlspecialchars($p['teacher_name']) ?>
                                    <?php 
                                    // Check if teacher has multiple classes
                                    $teacher_classes = array_filter($classes, function($c) use ($p) {
                                        return $c['teacher_name'] == $p['teacher_name'];
                                    });
                                    if (count($teacher_classes) > 1): 
                                    ?>
                                        <span class="badge-multiple">⭐ Multiple Classes</span>
                                    <?php endif; ?>
                                </div>
                                <div class="class-detail">
                                    <?= htmlspecialchars($p['class_name']) ?> (Age <?= $p['age_group'] ?>)
                                </div>
                            </div>
                            <div class="stats">
                                <div class="number"><?= $p['total_handovers'] ?></div>
                                <div class="label">Total</div>
                            </div>
                            <div class="stats">
                                <div class="number"><?= $p['early_bird_count'] ?></div>
                                <div class="label">Early</div>
                            </div>
                            <div class="score-badge">
                                🏆 <?= $p['early_score'] ?> pts
                            </div>
                            <div class="time-badge <?= ($p['earliest'] < '12:00') ? 'early-bird-badge' : '' ?>">
                                ⏰ <?= $p['earliest'] ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="text-align: center; color: #999; padding: 20px;">No submissions for this month</p>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- TEACHER VIEW (Grouped) -->
                    <?php if (count($teacher_performance) > 0): ?>
                        <?php foreach ($teacher_performance as $index => $p): ?>
                        <div class="rank-item">
                            <div class="rank-number rank-<?= $index + 1 <= 3 ? $index + 1 : 'other' ?>">
                                #<?= $index + 1 ?>
                            </div>
                            <div class="teacher-info">
                                <div class="teacher-name">
                                    <?= htmlspecialchars($p['teacher_name']) ?>
                                    <?php if ($p['class_count'] > 1): ?>
                                        <span class="badge-multiple">⭐ <?= $p['class_count'] ?> Classes</span>
                                    <?php endif; ?>
                                </div>
                                <div class="class-detail">
                                    Classes: <?= htmlspecialchars($p['classes']) ?>
                                </div>
                            </div>
                            <div class="stats">
                                <div class="number"><?= $p['total_handovers'] ?></div>
                                <div class="label">Total</div>
                            </div>
                            <div class="stats">
                                <div class="number"><?= $p['early_bird_count'] ?></div>
                                <div class="label">Early</div>
                            </div>
                            <div class="score-badge">
                                🏆 <?= $p['early_score'] ?> pts
                            </div>
                            <div class="time-badge <?= ($p['earliest'] < '12:00') ? 'early-bird-badge' : '' ?>">
                                ⏰ <?= $p['earliest'] ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="text-align: center; color: #999; padding: 20px;">No submissions for this month</p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Classes with No Submissions -->
            <?php if (count($no_submissions_classes) > 0 && $view == 'classes'): ?>
            <div class="no-submissions">
                <h2>⚠️ Classes with No Submissions This Month</h2>
                <div class="no-sub-grid">
                    <?php foreach ($no_submissions_classes as $ns): ?>
                    <div class="no-sub-item">
                        <div class="name"><?= htmlspecialchars($ns['teacher_name']) ?></div>
                        <div class="class"><?= htmlspecialchars($ns['class_name']) ?> (Age <?= $ns['age_group'] ?>)</div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Daily Winners -->
            <div class="daily-winners">
                <h2>⚡ Daily Early Bird Winners (By Class)</h2>
                <div class="winners-grid">
                    <?php if (count($daily_winners) > 0): ?>
                        <?php foreach ($daily_winners as $date => $winner): ?>
                        <div class="winner-card">
                            <div class="winner-date"><?= date('d M', strtotime($date)) ?></div>
                            <div class="winner-teacher"><?= htmlspecialchars($winner['teacher_name']) ?></div>
                            <div class="winner-time">🐦 <?= $winner['time'] ?></div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="grid-column: 1/-1; text-align: center; color: #999; padding: 20px;">No early birds this month</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>