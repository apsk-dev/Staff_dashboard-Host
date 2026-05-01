<?php
require 'config.php';

// Get filter parameters
$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$year = substr($month, 0, 4);
$month_num = substr($month, 5, 2);
$view = isset($_GET['view']) ? $_GET['view'] : 'early';

// Get date range
$first_day = "$year-$month_num-01";
$last_day = date("Y-m-t", strtotime($first_day));

// Get all days in month
$all_days = [];
$current = strtotime($first_day);
while ($current <= strtotime($last_day)) {
    $all_days[] = date('Y-m-d', $current);
    $current = strtotime('+1 day', $current);
}

// Get all teachers
$teachers = $pdo->query("SELECT id, name, class_name, age_group FROM teachers ORDER BY name")->fetchAll();

// Get all submissions for this month with submission time
$stmt = $pdo->prepare("SELECT * FROM submissions WHERE submission_date BETWEEN ? AND ? ORDER BY submission_time ASC");
$stmt->execute([$first_day, $last_day]);
$submissions = $stmt->fetchAll();

// Build data structure and calculate early submission scores
$submission_data = [];
$teacher_stats = [];
$early_bird_scores = [];

foreach ($submissions as $s) {
    $submission_data[$s['teacher_id']][$s['submission_date']] = $s;
}

// Calculate statistics and early submission scores
foreach ($teachers as $teacher) {
    $total_hw_days = 0;
    $hw_submitted_days = 0;
    $attendance_days = 0;
    $early_hw_count = 0; // HW submitted before Saturday
    $early_attendance_count = 0; // Attendance submitted before Saturday
    
    foreach ($all_days as $day) {
        $weekday = date('w', strtotime($day));
        $day_of_week = date('D', strtotime($day));
        $is_hw_day = ($weekday >= 2 && $weekday <= 6); // Tue-Sat for HW
        $is_friday = ($weekday == 5); // Friday
        $is_saturday = ($weekday == 6); // Saturday
        
        if ($is_hw_day) {
            $total_hw_days++;
        }
        
        if (isset($submission_data[$teacher['id']][$day])) {
            $sub = $submission_data[$teacher['id']][$day];
            
            // Count attendance
            if ($sub['attendance_submitted']) {
                $attendance_days++;
                // Early attendance = submitted before Saturday
                if ($weekday >= 2 && $weekday <= 5) { // Tue-Fri
                    $early_attendance_count++;
                }
            }
            
            // Count height/weight
            if (!empty($sub['height_data']) || !empty($sub['weight_data'])) {
                $hw_submitted_days++;
                
                // EARLY BIRD SCORE: Height/Weight submitted before Saturday = GOOD!
                if ($weekday >= 2 && $weekday <= 5) { // Tue-Fri = Early
                    $early_hw_count++;
                } else if ($weekday == 6) { // Saturday = On time but late
                    // Still count but less points
                }
            }
        }
    }
    
    // Calculate early bird score
    // Formula: (Early HW * 2) + (On-time HW * 1) + (Early Attendance * 0.5)
    $early_score = ($early_hw_count * 2) + (($hw_submitted_days - $early_hw_count) * 1) + ($early_attendance_count * 0.5);
    
    $teacher_stats[$teacher['id']] = [
        'attendance' => $attendance_days,
        'height_weight' => $hw_submitted_days,
        'total_possible' => $total_hw_days,
        'hw_percentage' => $total_hw_days > 0 ? round(($hw_submitted_days / $total_hw_days) * 100) : 0,
        'early_hw' => $early_hw_count,
        'early_attendance' => $early_attendance_count,
        'early_score' => $early_score
    ];
    
    $early_bird_scores[] = [
        'id' => $teacher['id'],
        'name' => $teacher['name'],
        'class' => $teacher['class_name'],
        'age_group' => $teacher['age_group'],
        'early_hw' => $early_hw_count,
        'total_hw' => $hw_submitted_days,
        'early_attendance' => $early_attendance_count,
        'early_score' => $early_score,
        'hw_percentage' => $teacher_stats[$teacher['id']]['hw_percentage']
    ];
}

// Sort by early score (highest first)
usort($early_bird_scores, function($a, $b) {
    if ($b['early_score'] == $a['early_score']) {
        return $b['hw_percentage'] - $a['hw_percentage'];
    }
    return $b['early_score'] - $a['early_score'];
});

// Get late submissions (Saturday only)
$late_submissions = [];
$late_stmt = $pdo->prepare("SELECT t.name, t.class_name, s.submission_date, s.submission_time 
                           FROM submissions s 
                           JOIN teachers t ON s.teacher_id = t.id 
                           WHERE WEEKDAY(s.submission_date) = 5  // 5 = Saturday
                           AND s.submission_date BETWEEN ? AND ?
                           ORDER BY s.submission_date DESC");
$late_stmt->execute([$first_day, $last_day]);
$late_submissions = $late_stmt->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>📊 Early Bird Performance Dashboard</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f7fc;
            padding: 20px;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
        }
        h1 {
            color: #333;
            margin-bottom: 30px;
            text-align: center;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            text-align: center;
        }
        .stat-card.primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .stat-card h3 {
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 10px;
            opacity: 0.9;
        }
        .stat-number {
            font-size: 36px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .stat-label {
            font-size: 12px;
            opacity: 0.8;
        }
        .filters {
            background: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 30px;
            display: flex;
            gap: 20px;
            align-items: center;
            flex-wrap: wrap;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        .filters label {
            font-weight: 600;
            color: #555;
        }
        .filters input, .filters select {
            padding: 8px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
        }
        .filters button {
            background: #667eea;
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 8px;
            cursor: pointer;
        }
        .tab-nav {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        .tab {
            padding: 10px 20px;
            background: white;
            border-radius: 8px;
            text-decoration: none;
            color: #666;
            font-weight: 600;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .tab.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        /* Early Bird Leaderboard */
        .leaderboard {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        .leaderboard h2 {
            margin-bottom: 20px;
            color: #333;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .badge-early {
            background: #ffd700;
            color: #333;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
        }
        .rank-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .rank-item.early-bird {
            background: linear-gradient(90deg, #fff9e6, white);
        }
        .rank-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
        }
        .rank-1 { background: #ffd700; color: #333; }
        .rank-2 { background: #c0c0c0; color: #333; }
        .rank-3 { background: #cd7f32; color: white; }
        
        .teacher-info {
            flex: 2;
        }
        .teacher-name {
            font-weight: bold;
            margin-bottom: 5px;
        }
        .teacher-class {
            color: #666;
            font-size: 13px;
        }
        .stats {
            flex: 1;
            text-align: center;
        }
        .stats .number {
            font-size: 24px;
            font-weight: bold;
            color: #667eea;
        }
        .stats .number.early {
            color: #28a745;
        }
        .stats .label {
            color: #999;
            font-size: 12px;
        }
        .early-indicator {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
        }
        .early-badge {
            background: #28a745;
            color: white;
        }
        .late-badge {
            background: #dc3545;
            color: white;
        }
        
        /* Cards Grid */
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .teacher-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            position: relative;
            overflow: hidden;
        }
        .teacher-card.early-champion {
            border: 3px solid #ffd700;
        }
        .teacher-card .crown {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 24px;
        }
        .teacher-card h3 {
            margin-bottom: 5px;
            color: #333;
        }
        .teacher-card .class {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
        }
        .progress-section {
            margin: 15px 0;
        }
        .progress-label {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 13px;
        }
        .progress-bar {
            height: 8px;
            background: #f0f0f0;
            border-radius: 4px;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea, #764ba2);
            border-radius: 4px;
        }
        .stats-row {
            display: flex;
            justify-content: space-between;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #f0f0f0;
        }
        .stat-item {
            text-align: center;
        }
        .stat-value {
            font-size: 20px;
            font-weight: bold;
            color: #333;
        }
        .stat-value.early {
            color: #28a745;
        }
        
        /* Late Submissions Table */
        .late-table {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            font-weight: 600;
        }
        td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
        }
        .reminder-box {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
        }
        .btn {
            display: inline-block;
            padding: 12px 30px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
            margin: 0 10px;
        }
        .btn-small {
            padding: 5px 15px;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🐦 Early Bird Performance Dashboard</h1>

        <!-- Quick Stats -->
        <div class="stats-grid">
            <?php
            $total_teachers = count($teachers);
            $total_early_hw = array_sum(array_column($early_bird_scores, 'early_hw'));
            $total_hw = array_sum(array_column($teacher_stats, 'height_weight'));
            $avg_early_percentage = $total_hw > 0 ? round(($total_early_hw / $total_hw) * 100) : 0;
            $champion_score = !empty($early_bird_scores) ? $early_bird_scores[0]['early_score'] : 0;
            ?>
            <div class="stat-card primary">
                <h3>Early Bird Champion</h3>
                <div class="stat-number"><?= !empty($early_bird_scores) ? htmlspecialchars($early_bird_scores[0]['name']) : 'N/A' ?></div>
                <div class="stat-label"><?= !empty($early_bird_scores) ? $early_bird_scores[0]['class'] : '' ?></div>
            </div>
            <div class="stat-card">
                <h3>Early HW Submissions</h3>
                <div class="stat-number"><?= $total_early_hw ?></div>
                <div class="stat-label">Out of <?= $total_hw ?> total</div>
            </div>
            <div class="stat-card">
                <h3>Early Submission Rate</h3>
                <div class="stat-number"><?= $avg_early_percentage ?>%</div>
                <div class="stat-label">Submitted before Saturday</div>
            </div>
            <div class="stat-card">
                <h3>Total Teachers</h3>
                <div class="stat-number"><?= $total_teachers ?></div>
                <div class="stat-label">Active teachers</div>
            </div>
        </div>

        <!-- Filters and Tabs -->
        <div class="filters">
            <div class="tab-nav">
                <a href="?view=early&month=<?= $month ?>" class="tab <?= $view == 'early' ? 'active' : '' ?>">🐦 Early Birds</a>
                <a href="?view=late&month=<?= $month ?>" class="tab <?= $view == 'late' ? 'active' : '' ?>">⏰ Late Submissions</a>
                <a href="?view=cards&month=<?= $month ?>" class="tab <?= $view == 'cards' ? 'active' : '' ?>">📇 Teacher Cards</a>
            </div>
            <div style="flex:1"></div>
            <label for="month">Month:</label>
            <input type="month" id="month" value="<?= $month ?>" onchange="window.location.href='?view=<?= $view ?>&month='+this.value">
            <button onclick="window.location.href='?view=<?= $view ?>&month=<?= date('Y-m') ?>'">Current</button>
        </div>

        <?php if ($view == 'early'): ?>
        <!-- Early Bird Leaderboard -->
        <div class="leaderboard">
            <h2>
                🐦 Early Bird Leaderboard 
                <span class="badge-early">Early = Tue-Fri</span>
            </h2>
            
            <div class="reminder-box">
                <strong>⭐ Scoring System:</strong>
                <ul style="margin-top: 10px; margin-left: 20px;">
                    <li>Early Height/Weight (Tue-Fri): <strong>2 points</strong> each</li>
                    <li>Saturday Height/Weight: <strong>1 point</strong> each</li>
                    <li>Early Attendance (Tue-Fri): <strong>0.5 points</strong> each</li>
                </ul>
            </div>

            <?php foreach ($early_bird_scores as $index => $teacher): ?>
            <div class="rank-item <?= $teacher['early_hw'] > 0 ? 'early-bird' : '' ?>">
                <div class="rank-number rank-<?= $index + 1 ?>">#<?= $index + 1 ?></div>
                <div class="teacher-info">
                    <div class="teacher-name"><?= htmlspecialchars($teacher['name']) ?></div>
                    <div class="teacher-class"><?= htmlspecialchars($teacher['class']) ?> (Age <?= $teacher['age_group'] ?>)</div>
                </div>
                <div class="stats">
                    <div class="number early"><?= $teacher['early_hw'] ?></div>
                    <div class="label">Early HW</div>
                </div>
                <div class="stats">
                    <div class="number"><?= $teacher['total_hw'] ?></div>
                    <div class="label">Total HW</div>
                </div>
                <div class="stats">
                    <div class="number"><?= $teacher['early_attendance'] ?></div>
                    <div class="label">Early Att</div>
                </div>
                <div class="stats">
                    <div class="number" style="color: #ffc107;"><?= number_format($teacher['early_score'], 1) ?></div>
                    <div class="label">Score</div>
                </div>
                <?php if ($teacher['early_hw'] == $teacher['total_hw'] && $teacher['total_hw'] > 0): ?>
                <span class="early-indicator early-badge">💯 Always Early!</span>
                <?php elseif ($teacher['early_hw'] == 0 && $teacher['total_hw'] > 0): ?>
                <span class="early-indicator late-badge">⚠️ Always Saturday</span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <?php elseif ($view == 'late'): ?>
        <!-- Late Submissions (Saturday only) -->
        <div class="late-table">
            <h2 style="margin-bottom: 20px;">⏰ Late Submissions (Submitted on Saturday)</h2>
            
            <?php if (empty($late_submissions)): ?>
            <div class="reminder-box" style="background: #d4edda; color: #155724;">
                <strong>🎉 Great job!</strong> No late submissions this month!
            </div>
            <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Teacher</th>
                        <th>Class</th>
                        <th>Date</th>
                        <th>Submission Time</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($late_submissions as $late): ?>
                    <tr>
                        <td><?= htmlspecialchars($late['name']) ?></td>
                        <td><?= htmlspecialchars($late['class_name']) ?></td>
                        <td><?= date('d M Y', strtotime($late['submission_date'])) ?></td>
                        <td><?= $late['submission_time'] ? date('h:i A', strtotime($late['submission_time'])) : 'N/A' ?></td>
                        <td><span class="early-indicator late-badge">⚠️ Late (Saturday)</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <!-- Teacher Cards View -->
        <div class="cards-grid">
            <?php foreach ($early_bird_scores as $index => $teacher): 
                $is_champion = ($index == 0 && $teacher['total_hw'] > 0);
            ?>
            <div class="teacher-card <?= $is_champion ? 'early-champion' : '' ?>">
                <?php if ($is_champion): ?>
                <div class="crown">👑</div>
                <?php endif; ?>
                <h3><?= htmlspecialchars($teacher['name']) ?></h3>
                <div class="class"><?= htmlspecialchars($teacher['class']) ?> (Age <?= $teacher['age_group'] ?>)</div>
                
                <div class="progress-section">
                    <div class="progress-label">
                        <span>Height/Weight Completion</span>
                        <span><?= $teacher['hw_percentage'] ?>%</span>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?= $teacher['hw_percentage'] ?>%"></div>
                    </div>
                </div>

                <div class="stats-row">
                    <div class="stat-item">
                        <div class="stat-value early"><?= $teacher['early_hw'] ?></div>
                        <div class="label">Early HW</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $teacher['total_hw'] - $teacher['early_hw'] ?></div>
                        <div class="label">Sat HW</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $teacher['early_attendance'] ?></div>
                        <div class="label">Early Att</div>
                    </div>
                </div>

                <?php if ($teacher['early_hw'] == $teacher['total_hw'] && $teacher['total_hw'] > 0): ?>
                <div style="text-align: center; margin-top: 10px;">
                    <span class="early-indicator early-badge">🌟 Always Early!</span>
                </div>
                <?php elseif ($teacher['early_hw'] == 0 && $teacher['total_hw'] > 0): ?>
                <div style="text-align: center; margin-top: 10px;">
                    <span class="early-indicator late-badge">⚠️ Needs to submit earlier</span>
                </div>
                <?php endif; ?>

                <div style="margin-top: 15px; text-align: center;">
                    <a href="index.php?teacher_id=<?= $teacher['id'] ?>" class="btn-small" style="background: #667eea; color: white; padding: 5px 15px; border-radius: 5px; text-decoration: none;">View History</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Reminder Section -->
        <div class="reminder-box" style="margin-top: 30px;">
            <strong>📢 Quick Reminder:</strong>
            <ul style="margin-top: 10px; margin-left: 20px;">
                <li>✅ Height/Weight should ideally be submitted <strong>Tuesday-Friday</strong> (before Saturday)</li>
                <li>📋 Attendance is optional but also better when early</li>
                <li>🏆 Teachers who submit early get higher scores on the leaderboard!</li>
            </ul>
        </div>

        <div style="text-align: center; margin: 30px 0;">
            <a href="index.php" class="btn">✅ Teacher Submission Form</a>
            <a href="send_reminder.php" class="btn" style="background: #ffc107; color: #333;">📧 Send Reminders</a>
        </div>
    </div>
</body>
</html>