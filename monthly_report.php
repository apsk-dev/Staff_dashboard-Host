<?php
require 'config.php';

// Get selected month
$selected_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$year = substr($selected_month, 0, 4);
$month_num = substr($selected_month, 5, 2);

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

// Group classes by teacher name for multiple classes detection
$classes_by_teacher = [];
$teacher_class_count = [];
foreach ($classes as $c) {
    $classes_by_teacher[$c['teacher_name']][] = $c;
    $teacher_class_count[$c['teacher_name']] = isset($teacher_class_count[$c['teacher_name']]) ? 
                                               $teacher_class_count[$c['teacher_name']] + 1 : 1;
}

// ============================================
// GET ALL HANDOVERS FOR THIS MONTH
// ============================================
$stmt = $pdo->prepare("
    SELECT 
        h.*,
        c.class_name,
        c.age_group,
        t.name AS teacher_name
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.handover_date BETWEEN ? AND ?
    ORDER BY h.handover_date, t.name, c.class_name, h.created_at
");
$stmt->execute([$first_day, $last_day]);
$handovers = $stmt->fetchAll();

// ============================================
// INITIALIZE DATA STRUCTURE FOR ALL CLASSES
// ============================================
$month_data = [];
foreach ($classes as $class) {
    $class_id = $class['class_id'];
    $month_data[$class_id] = [
        'class_id' => $class_id,
        'teacher_name' => $class['teacher_name'],
        'class_name' => $class['class_name'],
        'age_group' => $class['age_group'],
        'attendance_count' => 0,
        'hw_count' => 0,
        'home_visit_count' => 0,
        'both_count' => 0,
        'attendance_dates' => [],
        'hw_dates' => [],
        'home_visit_dates' => [],
        'both_dates' => [],
        'all_dates' => [],
        'all_records' => [],
        'has_attendance' => false,
        'has_hw' => false,
        'has_home_visit' => false,
        'has_any' => false,
        'submission_details' => []
    ];
}

// ============================================
// PROCESS HANDOVERS AND UPDATE COUNTS
// ============================================
foreach ($handovers as $h) {
    $class_id = $h['class_id'];
    $date = $h['handover_date'];
    $type = $h['data_type'];
    
    if (!isset($month_data[$class_id])) {
        continue;
    }
    
    $month_data[$class_id]['all_records'][] = $h;
    $month_data[$class_id]['all_dates'][$date] = true;
    $month_data[$class_id]['has_any'] = true;
    
    // Store detailed submission info
    if (!isset($month_data[$class_id]['submission_details'][$date])) {
        $month_data[$class_id]['submission_details'][$date] = [
            'attendance' => false,
            'hw' => false,
            'home_visit' => false,
            'both' => false
        ];
    }
    
    if ($type == 'attendance') {
        $month_data[$class_id]['attendance_count']++;
        $month_data[$class_id]['attendance_dates'][$date] = true;
        $month_data[$class_id]['has_attendance'] = true;
        $month_data[$class_id]['submission_details'][$date]['attendance'] = true;
    } elseif ($type == 'height_weight') {
        $month_data[$class_id]['hw_count']++;
        $month_data[$class_id]['hw_dates'][$date] = true;
        $month_data[$class_id]['has_hw'] = true;
        $month_data[$class_id]['submission_details'][$date]['hw'] = true;
    } elseif ($type == 'home_visit') {
        $month_data[$class_id]['home_visit_count']++;
        $month_data[$class_id]['home_visit_dates'][$date] = true;
        $month_data[$class_id]['has_home_visit'] = true;
        $month_data[$class_id]['submission_details'][$date]['home_visit'] = true;
    } elseif ($type == 'both') {
        $month_data[$class_id]['both_count']++;
        $month_data[$class_id]['both_dates'][$date] = true;
        $month_data[$class_id]['attendance_dates'][$date] = true;
        $month_data[$class_id]['hw_dates'][$date] = true;
        $month_data[$class_id]['has_attendance'] = true;
        $month_data[$class_id]['has_hw'] = true;
        $month_data[$class_id]['submission_details'][$date]['both'] = true;
        $month_data[$class_id]['submission_details'][$date]['attendance'] = true;
        $month_data[$class_id]['submission_details'][$date]['hw'] = true;
    }
}

// ============================================
// CALCULATE SUMMARY STATISTICS
// ============================================
$summary = [
    'total_classes' => count($classes),
    'unique_teachers' => count(array_unique(array_column($classes, 'teacher_name'))),
    'total_attendance' => 0,
    'total_hw' => 0,
    'total_home_visit' => 0,
    'total_both' => 0,
    'classes_with_attendance' => 0,
    'classes_with_hw' => 0,
    'classes_with_home_visit' => 0,
    'classes_with_both' => 0,
    'classes_with_any' => 0,
    'classes_with_nothing' => 0
];

foreach ($month_data as $data) {
    $summary['total_attendance'] += $data['attendance_count'];
    $summary['total_hw'] += $data['hw_count'];
    $summary['total_home_visit'] += $data['home_visit_count'];
    $summary['total_both'] += $data['both_count'];
    
    if ($data['has_attendance']) $summary['classes_with_attendance']++;
    if ($data['has_hw']) $summary['classes_with_hw']++;
    if ($data['has_home_visit']) $summary['classes_with_home_visit']++;
    if ($data['both_count'] > 0) $summary['classes_with_both']++;
    if ($data['has_any']) $summary['classes_with_any']++;
    
    if (!$data['has_any']) {
        $summary['classes_with_nothing']++;
    }
}

// Group data by teacher for teacher-level summary
$teacher_summary = [];
foreach ($month_data as $data) {
    $teacher = $data['teacher_name'];
    if (!isset($teacher_summary[$teacher])) {
        $teacher_summary[$teacher] = [
            'teacher_name' => $teacher,
            'total_classes' => 0,
            'classes' => [],
            'total_attendance' => 0,
            'total_hw' => 0,
            'total_home_visit' => 0,
            'total_both' => 0,
            'has_any' => false
        ];
    }
    $teacher_summary[$teacher]['total_classes']++;
    $teacher_summary[$teacher]['classes'][] = $data['class_name'];
    $teacher_summary[$teacher]['total_attendance'] += $data['attendance_count'];
    $teacher_summary[$teacher]['total_hw'] += $data['hw_count'];
    $teacher_summary[$teacher]['total_home_visit'] += $data['home_visit_count'];
    $teacher_summary[$teacher]['total_both'] += $data['both_count'];
    if ($data['has_any']) {
        $teacher_summary[$teacher]['has_any'] = true;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Report - Thomas Coke CDC</title>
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

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 15px;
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

        .stat-number {
            font-size: 28px;
            font-weight: bold;
            color: #100b6e;
        }

        .stat-label {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }

        /* Month Selector */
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

        /* Tabs */
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .tab {
            padding: 10px 20px;
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .tab:hover {
            background: #e8f0fe;
        }

        .tab.active {
            background: #100b6e;
            color: white;
            border-color: #100b6e;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Class Cards */
        .class-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .class-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border: 1px solid #e0e0e0;
            transition: all 0.3s ease;
        }

        .class-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }

        .class-card.multiple-classes {
            border-left: 4px solid #FFD700;
            background: linear-gradient(to right, white, #fff9e6);
        }

        .class-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }

        .teacher-name {
            font-size: 18px;
            font-weight: bold;
            color: #100b6e;
        }

        .class-name {
            background: #e8f0fe;
            color: #100b6e;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .age-group {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        /* Submission Stats */
        .submission-stats {
            display: flex;
            gap: 10px;
            margin: 15px 0;
            flex-wrap: wrap;
        }

        .stat-badge {
            padding: 8px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .stat-attendance {
            background: #2E7D32;
            color: white;
        }

        .stat-hw {
            background: #FF8C00;
            color: white;
        }

        .stat-home {
            background: #9c27b0;
            color: white;
        }

        .stat-both {
            background: #100b6e;
            color: white;
        }

        /* Date Grid */
        .dates-grid {
            margin-top: 15px;
            border-top: 1px solid #f0f0f0;
            padding-top: 15px;
        }

        .date-row {
            display: flex;
            align-items: center;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 5px;
            margin-bottom: 5px;
        }

        .date-label {
            font-weight: 600;
            min-width: 80px;
            color: #100b6e;
        }

        .submission-icons {
            display: flex;
            gap: 8px;
            margin-left: 10px;
        }

        .submission-icon {
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
        }

        .icon-attendance {
            background: #2E7D32;
            color: white;
        }

        .icon-hw {
            background: #FF8C00;
            color: white;
        }

        .icon-home {
            background: #9c27b0;
            color: white;
        }

        .icon-both {
            background: #100b6e;
            color: white;
        }

        /* Status Badge */
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            margin-top: 10px;
        }

        .status-submitted {
            background: #d4edda;
            color: #155724;
        }

        .status-missing {
            background: #f8d7da;
            color: #721c24;
        }

        /* Missing Grid */
        .missing-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }

        .missing-card {
            background: #fff3cd;
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #ffc107;
        }

        .missing-card .teacher {
            font-weight: bold;
            color: #856404;
            font-size: 16px;
        }

        .missing-card .class {
            color: #666;
            margin: 5px 0;
        }

        .missing-types {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            flex-wrap: wrap;
        }

        .missing-type {
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 11px;
            background: #fff;
            border: 1px solid #ffc107;
        }

        /* Teacher Summary Cards */
        .teacher-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .teacher-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border: 1px solid #e0e0e0;
            border-left: 4px solid #FFD700;
        }

        .teacher-card h3 {
            color: #100b6e;
            margin-bottom: 10px;
        }

        .class-list {
            margin: 10px 0;
            padding-left: 20px;
            color: #666;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                text-align: center;
            }
            .month-selector {
                flex-direction: column;
            }
            .class-grid, .teacher-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>📊 Monthly Report - <?= date('F Y', strtotime($first_day)) ?></h1>
            <div class="nav-buttons">
                <a href="index.php" class="nav-btn">🏠 Home</a>
                <a href="track_handover.php" class="nav-btn">📝 Record</a>
                <a href="performance_dashboard.php" class="nav-btn">🏆 Performance</a>
                <a href="performance_assessment.php" class="nav-btn nav-btn-assessment">📈 Assessment</a>
            </div>
        </div>

        <div class="main-content">
            <div class="month-selector">
                <label for="month">Select Month:</label>
                <input type="month" id="month" name="month" value="<?= $selected_month ?>" onchange="window.location.href='?month='+this.value">
                <button onclick="window.location.href='?month=<?= date('Y-m') ?>'">Current Month</button>
            </div>

            <!-- Summary Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Classes</h3>
                    <div class="stat-number"><?= $summary['total_classes'] ?></div>
                    <div class="stat-label">9 Classes Total</div>
                </div>
                <div class="stat-card">
                    <h3>Teachers</h3>
                    <div class="stat-number"><?= $summary['unique_teachers'] ?></div>
                    <div class="stat-label">8 Teachers</div>
                </div>
                <div class="stat-card">
                    <h3>📋 Attendance</h3>
                    <div class="stat-number"><?= $summary['total_attendance'] ?></div>
                    <div class="stat-label"><?= $summary['classes_with_attendance'] ?> classes</div>
                </div>
                <div class="stat-card">
                    <h3>⚖️ H/W</h3>
                    <div class="stat-number"><?= $summary['total_hw'] ?></div>
                    <div class="stat-label"><?= $summary['classes_with_hw'] ?> classes</div>
                </div>
                <div class="stat-card">
                    <h3>🏠 Home Visit</h3>
                    <div class="stat-number"><?= $summary['total_home_visit'] ?></div>
                    <div class="stat-label"><?= $summary['classes_with_home_visit'] ?> classes</div>
                </div>
                <div class="stat-card">
                    <h3>✅ Active</h3>
                    <div class="stat-number"><?= $summary['classes_with_any'] ?></div>
                    <div class="stat-label">Classes with submissions</div>
                </div>
            </div>

            <!-- Main Tabs -->
            <div class="tabs">
                <div class="tab active" onclick="showTab('all')">📋 All Classes</div>
                <div class="tab" onclick="showTab('attendance')">📋 Attendance</div>
                <div class="tab" onclick="showTab('hw')">⚖️ Height/Weight</div>
                <div class="tab" onclick="showTab('home')">🏠 Home Visit</div>
                <div class="tab" onclick="showTab('missing')">❌ Missing</div>
                <div class="tab" onclick="showTab('teachers')">👥 By Teacher</div>
            </div>

            <!-- ALL CLASSES TAB -->
            <div id="tab-all" class="tab-content active">
                <h2 style="color: #100b6e; margin: 20px 0;">📚 All Classes - Detailed Submissions</h2>
                
                <?php 
                // Separate classes with and without submissions
                $with_submissions = array_filter($month_data, function($c) { return $c['has_any']; });
                $without_submissions = array_filter($month_data, function($c) { return !$c['has_any']; });
                ?>
                
                <!-- Classes WITH Submissions -->
                <h3 style="color: #2E7D32; margin: 20px 0 10px;">✅ With Submissions (<?= count($with_submissions) ?>)</h3>
                <div class="class-grid">
                    <?php foreach ($with_submissions as $class): 
                        $has_multiple = ($teacher_class_count[$class['teacher_name']] ?? 0) > 1;
                    ?>
                    <div class="class-card <?= $has_multiple ? 'multiple-classes' : '' ?>">
                        <div class="class-header">
                            <div>
                                <div class="teacher-name"><?= htmlspecialchars($class['teacher_name']) ?></div>
                                <div class="age-group">Age Group: <?= $class['age_group'] ?></div>
                            </div>
                            <div class="class-name"><?= htmlspecialchars($class['class_name']) ?></div>
                        </div>

                        <!-- Submission Stats -->
                        <div class="submission-stats">
                            <?php if ($class['attendance_count'] > 0): ?>
                                <span class="stat-badge stat-attendance">
                                    📋 <?= $class['attendance_count'] ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($class['hw_count'] > 0): ?>
                                <span class="stat-badge stat-hw">
                                    ⚖️ <?= $class['hw_count'] ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($class['home_visit_count'] > 0): ?>
                                <span class="stat-badge stat-home">
                                    🏠 <?= $class['home_visit_count'] ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($class['both_count'] > 0): ?>
                                <span class="stat-badge stat-both">
                                    📋⚖️ <?= $class['both_count'] ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- Detailed Breakdown by Date -->
                        <?php if (!empty($class['submission_details'])): ?>
                            <div class="dates-grid">
                                <strong>Submission Details:</strong>
                                <?php 
                                $dates = array_keys($class['submission_details']);
                                sort($dates);
                                foreach ($dates as $date): 
                                    $details = $class['submission_details'][$date];
                                ?>
                                <div class="date-row">
                                    <span class="date-label"><?= date('d M', strtotime($date)) ?></span>
                                    <div class="submission-icons">
                                        <?php if ($details['attendance']): ?>
                                            <span class="submission-icon icon-attendance">📋 A</span>
                                        <?php endif; ?>
                                        <?php if ($details['hw']): ?>
                                            <span class="submission-icon icon-hw">⚖️ H</span>
                                        <?php endif; ?>
                                        <?php if ($details['home_visit']): ?>
                                            <span class="submission-icon icon-home">🏠 V</span>
                                        <?php endif; ?>
                                        <?php if ($details['both']): ?>
                                            <span class="submission-icon icon-both">📋⚖️ B</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <span class="status-badge status-submitted">✅ Has Submissions</span>
                        <?php if ($has_multiple): ?>
                            <div style="margin-top: 10px; font-size: 11px; color: #FFD700; text-align: right;">
                                ⭐ Teacher has multiple classes
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Classes WITHOUT Submissions -->
                <?php if (count($without_submissions) > 0): ?>
                <h3 style="color: #c62828; margin: 30px 0 10px;">❌ No Submissions (<?= count($without_submissions) ?>)</h3>
                <div class="missing-grid">
                    <?php foreach ($without_submissions as $class): ?>
                    <div class="missing-card">
                        <div class="teacher"><?= htmlspecialchars($class['teacher_name']) ?></div>
                        <div class="class"><?= htmlspecialchars($class['class_name']) ?> (Age <?= $class['age_group'] ?>)</div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- ATTENDANCE TAB -->
            <div id="tab-attendance" class="tab-content">
                <h2 style="color: #2E7D32; margin: 20px 0;">📋 Classes That Gave Attendance</h2>
                
                <?php 
                $attendance_classes = array_filter($month_data, function($c) { return $c['has_attendance']; });
                $missing_attendance = array_filter($month_data, function($c) { return !$c['has_attendance']; });
                ?>
                
                <div class="class-grid">
                    <?php foreach ($attendance_classes as $class): ?>
                    <div class="class-card">
                        <div class="class-header">
                            <div class="teacher-name"><?= htmlspecialchars($class['teacher_name']) ?></div>
                            <div class="class-name"><?= htmlspecialchars($class['class_name']) ?></div>
                        </div>
                        <div class="submission-stats">
                            <span class="stat-badge stat-attendance">📋 <?= $class['attendance_count'] ?> times</span>
                        </div>
                        <div class="dates-grid">
                            <?php foreach (array_keys($class['attendance_dates']) as $date): ?>
                                <div class="date-row">
                                    <span class="date-label"><?= date('d M', strtotime($date)) ?></span>
                                    <span class="submission-icon icon-attendance">📋 Attendance</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h3 style="color: #c62828; margin: 30px 0 10px;">❌ Missing Attendance (<?= count($missing_attendance) ?> classes)</h3>
                <div class="missing-grid">
                    <?php foreach ($missing_attendance as $class): ?>
                    <div class="missing-card">
                        <div class="teacher"><?= htmlspecialchars($class['teacher_name']) ?></div>
                        <div class="class"><?= htmlspecialchars($class['class_name']) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- H/W TAB -->
            <div id="tab-hw" class="tab-content">
                <h2 style="color: #FF8C00; margin: 20px 0;">⚖️ Classes That Gave Height/Weight</h2>
                
                <?php 
                $hw_classes = array_filter($month_data, function($c) { return $c['has_hw']; });
                $missing_hw = array_filter($month_data, function($c) { return !$c['has_hw']; });
                ?>
                
                <div class="class-grid">
                    <?php foreach ($hw_classes as $class): ?>
                    <div class="class-card">
                        <div class="class-header">
                            <div class="teacher-name"><?= htmlspecialchars($class['teacher_name']) ?></div>
                            <div class="class-name"><?= htmlspecialchars($class['class_name']) ?></div>
                        </div>
                        <div class="submission-stats">
                            <span class="stat-badge stat-hw">⚖️ <?= $class['hw_count'] ?> times</span>
                        </div>
                        <div class="dates-grid">
                            <?php foreach (array_keys($class['hw_dates']) as $date): ?>
                                <div class="date-row">
                                    <span class="date-label"><?= date('d M', strtotime($date)) ?></span>
                                    <span class="submission-icon icon-hw">⚖️ H/W</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h3 style="color: #c62828; margin: 30px 0 10px;">❌ Missing Height/Weight (<?= count($missing_hw) ?> classes)</h3>
                <div class="missing-grid">
                    <?php foreach ($missing_hw as $class): ?>
                    <div class="missing-card">
                        <div class="teacher"><?= htmlspecialchars($class['teacher_name']) ?></div>
                        <div class="class"><?= htmlspecialchars($class['class_name']) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- HOME VISIT TAB -->
            <div id="tab-home" class="tab-content">
                <h2 style="color: #9c27b0; margin: 20px 0;">🏠 Classes That Did Home Visits</h2>
                
                <?php 
                $home_classes = array_filter($month_data, function($c) { return $c['has_home_visit']; });
                $missing_home = array_filter($month_data, function($c) { return !$c['has_home_visit']; });
                ?>
                
                <div class="class-grid">
                    <?php foreach ($home_classes as $class): ?>
                    <div class="class-card">
                        <div class="class-header">
                            <div class="teacher-name"><?= htmlspecialchars($class['teacher_name']) ?></div>
                            <div class="class-name"><?= htmlspecialchars($class['class_name']) ?></div>
                        </div>
                        <div class="submission-stats">
                            <span class="stat-badge stat-home">🏠 <?= $class['home_visit_count'] ?> times</span>
                        </div>
                        <div class="dates-grid">
                            <?php foreach (array_keys($class['home_visit_dates']) as $date): ?>
                                <div class="date-row">
                                    <span class="date-label"><?= date('d M', strtotime($date)) ?></span>
                                    <span class="submission-icon icon-home">🏠 Home Visit</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h3 style="color: #c62828; margin: 30px 0 10px;">❌ Missing Home Visits (<?= count($missing_home) ?> classes)</h3>
                <div class="missing-grid">
                    <?php foreach ($missing_home as $class): ?>
                    <div class="missing-card">
                        <div class="teacher"><?= htmlspecialchars($class['teacher_name']) ?></div>
                        <div class="class"><?= htmlspecialchars($class['class_name']) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- MISSING TAB -->
            <div id="tab-missing" class="tab-content">
                <h2 style="color: #c62828; margin: 20px 0;">❌ Classes with NO Submissions at All</h2>
                
                <?php 
                $nothing_classes = array_filter($month_data, function($c) { return !$c['has_any']; });
                ?>
                
                <?php if (count($nothing_classes) > 0): ?>
                <div class="missing-grid">
                    <?php foreach ($nothing_classes as $class): ?>
                    <div class="missing-card">
                        <div class="teacher"><?= htmlspecialchars($class['teacher_name']) ?></div>
                        <div class="class"><?= htmlspecialchars($class['class_name']) ?> (Age <?= $class['age_group'] ?>)</div>
                        <div class="missing-types">
                            <span class="missing-type">📋 Attendance</span>
                            <span class="missing-type">⚖️ H/W</span>
                            <span class="missing-type">🏠 Home Visit</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <p style="text-align: center; padding: 40px; background: white; border-radius: 10px;">
                    🎉 All classes have submitted something this month!
                </p>
                <?php endif; ?>
            </div>

            <!-- BY TEACHER TAB -->
            <div id="tab-teachers" class="tab-content">
                <h2 style="color: #100b6e; margin: 20px 0;">👥 Summary by Teacher</h2>
                
                <div class="teacher-grid">
                    <?php foreach ($teacher_summary as $teacher): ?>
                    <div class="teacher-card">
                        <h3><?= htmlspecialchars($teacher['teacher_name']) ?></h3>
                        <p><strong>Classes:</strong> <?= $teacher['total_classes'] ?></p>
                        <div class="class-list">
                            <strong>Class List:</strong>
                            <ul>
                                <?php foreach ($teacher['classes'] as $class): ?>
                                <li><?= htmlspecialchars($class) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <div class="submission-stats">
                            <span class="stat-badge stat-attendance">📋 <?= $teacher['total_attendance'] ?></span>
                            <span class="stat-badge stat-hw">⚖️ <?= $teacher['total_hw'] ?></span>
                            <span class="stat-badge stat-home">🏠 <?= $teacher['total_home_visit'] ?></span>
                            <span class="stat-badge stat-both">📋⚖️ <?= $teacher['total_both'] ?></span>
                        </div>
                        <?php if ($teacher['total_classes'] > 1): ?>
                        <div style="margin-top: 10px; color: #FFD700; font-weight: bold;">
                            ⭐ Teachers with multiple classes
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        function showTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            document.getElementById('tab-' + tabName).classList.add('active');
            
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            event.target.classList.add('active');
        }
    </script>
</body>
</html>