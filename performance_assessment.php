<?php
require 'config.php';

// Get filter parameters
$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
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

// ============================================
// GET ALL HANDOVERS FOR THIS MONTH
// ============================================
$stmt = $pdo->prepare("
    SELECT 
        h.*,
        c.class_name,
        c.age_group,
        t.name AS teacher_name,
        t.id AS teacher_id,
        TIME(h.created_at) AS submission_time
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.handover_date BETWEEN ? AND ?
    ORDER BY t.name, c.class_name, h.handover_date
");
$stmt->execute([$first_day, $last_day]);
$handovers = $stmt->fetchAll();

// ============================================
// INITIALIZE PERFORMANCE DATA
// ============================================
$performance_data = [];

foreach ($classes as $class) {
    $teacher_name = $class['teacher_name'];
    $class_name = $class['class_name'];
    $class_id = $class['class_id'];
    $teacher_id = $class['teacher_id'];
    
    if (!isset($performance_data[$teacher_id])) {
        $performance_data[$teacher_id] = [
            'teacher_id' => $teacher_id,
            'teacher_name' => $teacher_name,
            'classes' => [],
            'total_submissions' => 0,
            'attendance_count' => 0,
            'hw_count' => 0,
            'home_visit_count' => 0,
            'both_count' => 0,
            'early_bird_count' => 0,
            'on_time_count' => 0,
            'late_count' => 0,
            'submission_dates' => [],
            'time_scores' => [],
            'handover_scores' => []
        ];
    }
    
    $performance_data[$teacher_id]['classes'][$class_id] = [
        'class_name' => $class_name,
        'age_group' => $class['age_group'],
        'submissions' => []
    ];
}

// ============================================
// PROCESS HANDOVERS
// ============================================
foreach ($handovers as $h) {
    $teacher_id = $h['teacher_id'];
    $class_id = $h['class_id'];
    $submission_time = $h['submission_time'];
    $date = $h['handover_date'];
    $type = $h['data_type'];
    
    if (!isset($performance_data[$teacher_id])) continue;
    
    // Determine time category
    if ($submission_time < '12:00:00') {
        $time_category = 'early';
        $time_score = 10;
        $performance_data[$teacher_id]['early_bird_count']++;
    } elseif ($submission_time < '17:00:00') {
        $time_category = 'on_time';
        $time_score = 5;
        $performance_data[$teacher_id]['on_time_count']++;
    } else {
        $time_category = 'late';
        $time_score = 0;
        $performance_data[$teacher_id]['late_count']++;
    }
    
    // Determine handover type score
    if ($type == 'both') {
        $handover_score = 20;
        $handover_type = 'both';
        $performance_data[$teacher_id]['both_count']++;
    } elseif ($type == 'attendance') {
        $handover_score = 10;
        $handover_type = 'attendance';
        $performance_data[$teacher_id]['attendance_count']++;
    } elseif ($type == 'height_weight') {
        $handover_score = 10;
        $handover_type = 'hw';
        $performance_data[$teacher_id]['hw_count']++;
    } elseif ($type == 'home_visit') {
        $handover_score = 15;
        $handover_type = 'home_visit';
        $performance_data[$teacher_id]['home_visit_count']++;
    } else {
        $handover_score = 0;
        $handover_type = 'unknown';
    }
    
    // Total score for this submission
    $total_score = $time_score + $handover_score;
    
    $performance_data[$teacher_id]['total_submissions']++;
    $performance_data[$teacher_id]['submission_dates'][$date] = true;
    $performance_data[$teacher_id]['time_scores'][] = $time_score;
    $performance_data[$teacher_id]['handover_scores'][] = $handover_score;
    
    $performance_data[$teacher_id]['classes'][$class_id]['submissions'][] = [
        'date' => $date,
        'type' => $type,
        'time' => $submission_time,
        'time_category' => $time_category,
        'time_score' => $time_score,
        'handover_score' => $handover_score,
        'total_score' => $total_score
    ];
}

// ============================================
// CALCULATE FINAL PERFORMANCE METRICS
// ============================================
$final_performance = [];
foreach ($performance_data as $teacher_id => $teacher) {
    $total_time_score = array_sum($teacher['time_scores']);
    $total_handover_score = array_sum($teacher['handover_scores']);
    $total_score = $total_time_score + $total_handover_score;
    $avg_score = $teacher['total_submissions'] > 0 ? round($total_score / $teacher['total_submissions'], 1) : 0;
    
    // Calculate percentages
    $attendance_percentage = $teacher['total_submissions'] > 0 ? round(($teacher['attendance_count'] / $teacher['total_submissions']) * 100) : 0;
    $hw_percentage = $teacher['total_submissions'] > 0 ? round(($teacher['hw_count'] / $teacher['total_submissions']) * 100) : 0;
    $home_visit_percentage = $teacher['total_submissions'] > 0 ? round(($teacher['home_visit_count'] / $teacher['total_submissions']) * 100) : 0;
    $both_percentage = $teacher['total_submissions'] > 0 ? round(($teacher['both_count'] / $teacher['total_submissions']) * 100) : 0;
    
    // Time management rating
    $early_percentage = $teacher['total_submissions'] > 0 ? round(($teacher['early_bird_count'] / $teacher['total_submissions']) * 100) : 0;
    if ($early_percentage >= 80) {
        $time_rating = '🌟 Excellent';
        $time_color = '#2E7D32';
    } elseif ($early_percentage >= 50) {
        $time_rating = '✅ Good';
        $time_color = '#FF8C00';
    } elseif ($early_percentage >= 20) {
        $time_rating = '⚠️ Average';
        $time_color = '#FFC107';
    } else {
        $time_rating = '❌ Needs Improvement';
        $time_color = '#c62828';
    }
    
    // Handover completion rating
    $has_attendance = $teacher['attendance_count'] > 0;
    $has_hw = $teacher['hw_count'] > 0;
    $has_home = $teacher['home_visit_count'] > 0;
    $has_both = $teacher['both_count'] > 0;
    
    if ($has_both && $has_home) {
        $handover_rating = '🏆 Complete (All Types)';
        $handover_color = '#2E7D32';
    } elseif ($has_attendance && $has_hw && $has_home) {
        $handover_rating = '✅ Full Coverage';
        $handover_color = '#4CAF50';
    } elseif (($has_attendance || $has_hw) && $has_home) {
        $handover_rating = '👍 Good (Has Home Visits)';
        $handover_color = '#FF8C00';
    } elseif ($has_attendance || $has_hw) {
        $handover_rating = '⚠️ Partial (Missing Home Visits)';
        $handover_color = '#FFC107';
    } else {
        $handover_rating = '❌ Insufficient';
        $handover_color = '#c62828';
    }
    
    // Overall performance rating
    if ($total_score >= 200) {
        $overall_rating = '🏆 Outstanding';
        $overall_color = '#2E7D32';
    } elseif ($total_score >= 150) {
        $overall_rating = '🌟 Excellent';
        $overall_color = '#4CAF50';
    } elseif ($total_score >= 100) {
        $overall_rating = '✅ Good';
        $overall_color = '#FF8C00';
    } elseif ($total_score >= 50) {
        $overall_rating = '⚠️ Average';
        $overall_color = '#FFC107';
    } else {
        $overall_rating = '❌ Needs Improvement';
        $overall_color = '#c62828';
    }
    
    $final_performance[] = [
        'teacher_id' => $teacher['teacher_id'],
        'teacher_name' => $teacher['teacher_name'],
        'class_count' => count($teacher['classes']),
        'classes' => $teacher['classes'],
        'total_submissions' => $teacher['total_submissions'],
        'attendance' => $teacher['attendance_count'],
        'hw' => $teacher['hw_count'],
        'home_visit' => $teacher['home_visit_count'],
        'both' => $teacher['both_count'],
        'early_bird' => $teacher['early_bird_count'],
        'on_time' => $teacher['on_time_count'],
        'late' => $teacher['late_count'],
        'total_time_score' => $total_time_score,
        'total_handover_score' => $total_handover_score,
        'total_score' => $total_score,
        'avg_score' => $avg_score,
        'attendance_percentage' => $attendance_percentage,
        'hw_percentage' => $hw_percentage,
        'home_visit_percentage' => $home_visit_percentage,
        'both_percentage' => $both_percentage,
        'early_percentage' => $early_percentage,
        'time_rating' => $time_rating,
        'time_color' => $time_color,
        'handover_rating' => $handover_rating,
        'handover_color' => $handover_color,
        'overall_rating' => $overall_rating,
        'overall_color' => $overall_color,
        'submission_days' => count($teacher['submission_dates'])
    ];
}

// Sort by total score (highest first)
usort($final_performance, function($a, $b) {
    return $b['total_score'] - $a['total_score'];
});

// Calculate overall statistics
$total_teachers = count($final_performance);
$total_submissions = array_sum(array_column($final_performance, 'total_submissions'));
$total_early = array_sum(array_column($final_performance, 'early_bird'));
$total_attendance = array_sum(array_column($final_performance, 'attendance'));
$total_hw = array_sum(array_column($final_performance, 'hw'));
$total_home = array_sum(array_column($final_performance, 'home_visit'));
$total_both = array_sum(array_column($final_performance, 'both'));
$avg_score = $total_teachers > 0 ? round(array_sum(array_column($final_performance, 'avg_score')) / $total_teachers, 1) : 0;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Performance Assessment - Thomas Coke CDC</title>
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

        .main-content {
            background: #f5f7fa;
            padding: 20px;
            border-radius: 0 0 15px 15px;
        }

        .month-selector {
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

        .month-selector input {
            padding: 10px;
            border: 1px solid #e0e0e0;
            border-radius: 5px;
        }

        .month-selector button {
            padding: 10px 20px;
            background: #100b6e;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        /* Summary Cards */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .summary-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            border: 1px solid #e0e0e0;
            border-top: 3px solid #FFD700;
        }

        .summary-card h3 {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .summary-number {
            font-size: 28px;
            font-weight: bold;
            color: #100b6e;
        }

        .summary-label {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }

        /* Performance Cards */
        .performance-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(500px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .performance-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }

        .performance-card:hover {
            transform: translateY(-5px);
        }

        .card-header {
            background: linear-gradient(135deg, #100b6e 0%, #226fb2 100%);
            color: white;
            padding: 20px;
            position: relative;
        }

        .rank-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #FFD700;
            color: #100b6e;
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 14px;
        }

        .teacher-name {
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .class-info {
            font-size: 14px;
            opacity: 0.9;
        }

        .card-body {
            padding: 20px;
        }

        .score-section {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }

        .score-item {
            text-align: center;
        }

        .score-value {
            font-size: 28px;
            font-weight: bold;
            color: #100b6e;
        }

        .score-label {
            font-size: 11px;
            color: #999;
            text-transform: uppercase;
        }

        .rating-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 12px;
            margin: 5px;
        }

        .submission-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin: 15px 0;
        }

        .stat-box {
            text-align: center;
            padding: 10px;
            border-radius: 8px;
            background: #f8f9fa;
        }

        .stat-number {
            font-size: 20px;
            font-weight: bold;
        }

        .stat-label {
            font-size: 10px;
            color: #666;
        }

        .progress-bar {
            height: 8px;
            background: #f0f0f0;
            border-radius: 4px;
            overflow: hidden;
            margin: 8px 0;
        }

        .progress-fill {
            height: 100%;
            border-radius: 4px;
        }

        .time-progress { background: #2E7D32; }
        .attendance-progress { background: #2E7D32; }
        .hw-progress { background: #FF8C00; }
        .home-progress { background: #9c27b0; }

        .class-list {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #f0f0f0;
        }

        .class-item {
            padding: 8px;
            background: #f8f9fa;
            border-radius: 5px;
            margin-bottom: 5px;
        }

        .submission-detail {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .early-badge { background: #FFD700; color: #100b6e; }
        .ontime-badge { background: #2E7D32; color: white; }
        .late-badge { background: #c62828; color: white; }

        /* Scoring Guide */
        .scoring-guide {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
        }

        .scoring-guide h3 {
            color: #100b6e;
            margin-bottom: 15px;
        }

        .guide-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }

        .guide-section {
            padding: 10px;
        }

        .guide-section ul {
            margin-top: 10px;
            margin-left: 20px;
        }

        @media (max-width: 768px) {
            .performance-grid {
                grid-template-columns: 1fr;
            }
            .score-section {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            .submission-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>📊 Performance Assessment</h1>
            <div class="nav-buttons">
                <a href="index.php" class="nav-btn">🏠 Home</a>
                <a href="track_handover.php" class="nav-btn">📝 Record</a>
                <a href="monthly_report.php" class="nav-btn">📊 Report</a>
                <a href="performance_dashboard.php" class="nav-btn">🏆 Dashboard</a>
            </div>
        </div>

        <div class="main-content">
            <div class="month-selector">
                <label for="month">Select Month:</label>
                <input type="month" id="month" name="month" value="<?= $month ?>" onchange="window.location.href='?month='+this.value">
                <button onclick="window.location.href='?month=<?= date('Y-m') ?>'">Current Month</button>
            </div>

            <!-- Summary Stats -->
            <div class="summary-grid">
                <div class="summary-card">
                    <h3>Total Teachers</h3>
                    <div class="summary-number"><?= $total_teachers ?></div>
                </div>
                <div class="summary-card">
                    <h3>Total Submissions</h3>
                    <div class="summary-number"><?= $total_submissions ?></div>
                </div>
                <div class="summary-card">
                    <h3>Early Birds</h3>
                    <div class="summary-number"><?= $total_early ?></div>
                    <div class="summary-label"><?= $total_submissions > 0 ? round(($total_early / $total_submissions) * 100) : 0 ?>%</div>
                </div>
                <div class="summary-card">
                    <h3>Avg Performance Score</h3>
                    <div class="summary-number"><?= $avg_score ?></div>
                </div>
            </div>

            <!-- Performance Cards -->
            <div class="performance-grid">
                <?php foreach ($final_performance as $index => $p): ?>
                <div class="performance-card">
                    <div class="card-header">
                        <div class="rank-badge">#<?= $index + 1 ?></div>
                        <div class="teacher-name"><?= htmlspecialchars($p['teacher_name']) ?></div>
                        <div class="class-info">
                            <?= $p['class_count'] ?> class<?= $p['class_count'] > 1 ? 'es' : '' ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <!-- Score Section -->
                        <div class="score-section">
                            <div class="score-item">
                                <div class="score-value"><?= $p['total_score'] ?></div>
                                <div class="score-label">Total Score</div>
                            </div>
                            <div class="score-item">
                                <div class="score-value"><?= $p['total_time_score'] ?></div>
                                <div class="score-label">Time Score</div>
                            </div>
                            <div class="score-item">
                                <div class="score-value"><?= $p['total_handover_score'] ?></div>
                                <div class="score-label">Handover Score</div>
                            </div>
                        </div>

                        <!-- Ratings -->
                        <div>
                            <span class="rating-badge" style="background: <?= $p['time_color'] ?>; color: white;">
                                ⏰ Time: <?= $p['time_rating'] ?>
                            </span>
                            <span class="rating-badge" style="background: <?= $p['handover_color'] ?>; color: white;">
                                📋 Handover: <?= $p['handover_rating'] ?>
                            </span>
                            <span class="rating-badge" style="background: <?= $p['overall_color'] ?>; color: white;">
                                🏆 Overall: <?= $p['overall_rating'] ?>
                            </span>
                        </div>

                        <!-- Submission Stats -->
                        <div class="submission-stats">
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['attendance'] ?></div>
                                <div class="stat-label">Attendance</div>
                                <div class="progress-bar">
                                    <div class="progress-fill attendance-progress" style="width: <?= $p['attendance_percentage'] ?>%"></div>
                                </div>
                            </div>
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['hw'] ?></div>
                                <div class="stat-label">H/W</div>
                                <div class="progress-bar">
                                    <div class="progress-fill hw-progress" style="width: <?= $p['hw_percentage'] ?>%"></div>
                                </div>
                            </div>
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['home_visit'] ?></div>
                                <div class="stat-label">Home Visit</div>
                                <div class="progress-bar">
                                    <div class="progress-fill home-progress" style="width: <?= $p['home_visit_percentage'] ?>%"></div>
                                </div>
                            </div>
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['both'] ?></div>
                                <div class="stat-label">Both</div>
                                <div class="progress-bar">
                                    <div class="progress-fill attendance-progress" style="width: <?= $p['both_percentage'] ?>%"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Time Management Stats -->
                        <div class="submission-stats">
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['early_bird'] ?></div>
                                <div class="stat-label">🐦 Early</div>
                            </div>
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['on_time'] ?></div>
                                <div class="stat-label">⏰ On Time</div>
                            </div>
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['late'] ?></div>
                                <div class="stat-label">⚠️ Late</div>
                            </div>
                            <div class="stat-box">
                                <div class="stat-number"><?= $p['submission_days'] ?></div>
                                <div class="stat-label">Active Days</div>
                            </div>
                        </div>

                        <!-- Class Details -->
                        <div class="class-list">
                            <strong>📚 Classes:</strong>
                            <?php foreach ($p['classes'] as $class): ?>
                            <div class="class-item">
                                <strong><?= htmlspecialchars($class['class_name']) ?></strong> (<?= $class['age_group'] ?>)
                                <div class="submission-detail">
                                    <?php 
                                    $sub_count = count($class['submissions']);
                                    if ($sub_count > 0): 
                                        $early_count = count(array_filter($class['submissions'], function($s) { return $s['time_category'] == 'early'; }));
                                        $both_count = count(array_filter($class['submissions'], function($s) { return $s['type'] == 'both'; }));
                                        $att_count = count(array_filter($class['submissions'], function($s) { return $s['type'] == 'attendance'; }));
                                        $hw_count = count(array_filter($class['submissions'], function($s) { return $s['type'] == 'height_weight'; }));
                                        $home_count = count(array_filter($class['submissions'], function($s) { return $s['type'] == 'home_visit'; }));
                                    ?>
                                    <?= $sub_count ?> submission<?= $sub_count > 1 ? 's' : '' ?> 
                                    (🐦 <?= $early_count ?> early, 
                                    📋 <?= $att_count + $both_count ?> attend, 
                                    ⚖️ <?= $hw_count + $both_count ?> H/W, 
                                    🏠 <?= $home_count ?> home)
                                    <?php else: ?>
                                    No submissions
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Scoring Guide -->
            <div class="scoring-guide">
                <h3>📖 Scoring Guide</h3>
                <div class="guide-grid">
                    <div class="guide-section">
                        <strong>⏰ Time Management Scores:</strong>
                        <ul>
                            <li>🐦 Early (before 12:00 PM): <strong>10 points</strong></li>
                            <li>⏰ On Time (12:00-5:00 PM): <strong>5 points</strong></li>
                            <li>⚠️ Late (after 5:00 PM): <strong>0 points</strong></li>
                        </ul>
                    </div>
                    <div class="guide-section">
                        <strong>📋 Handover Type Scores:</strong>
                        <ul>
                            <li>📋⚖️ Both (Attendance + H/W): <strong>20 points</strong></li>
                            <li>🏠 Home Visit: <strong>15 points</strong></li>
                            <li>📋 Attendance Only: <strong>10 points</strong></li>
                            <li>⚖️ H/W Only: <strong>10 points</strong></li>
                        </ul>
                    </div>
                    <div class="guide-section">
                        <strong>🏆 Overall Ratings:</strong>
                        <ul>
                            <li>🏆 Outstanding: 200+ points</li>
                            <li>🌟 Excellent: 150-199 points</li>
                            <li>✅ Good: 100-149 points</li>
                            <li>⚠️ Average: 50-99 points</li>
                            <li>❌ Needs Improvement: 0-49 points</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>