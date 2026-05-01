<?php
require 'config.php';
requireLogin();

// ============================================
// GET QUICK STATS FOR DASHBOARD
// ============================================

// Total classes (since each class has a teacher)
$total_classes = $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();

// Total unique ACTIVE teachers (only count teachers with active status)
$total_teachers = $pdo->query("
    SELECT COUNT(DISTINCT c.teacher_id) 
    FROM classes c
    JOIN teachers t ON c.teacher_id = t.id
    WHERE t.status = 'active'
")->fetchColumn();

// Today's handovers (only from active teachers)
$today = date('Y-m-d');
$today_handovers = $pdo->prepare("
    SELECT COUNT(*) FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.handover_date = ? AND t.status = 'active'
");
$today_handovers->execute([$today]);
$today_count = $today_handovers->fetchColumn();

// This month's handovers (only from active teachers)
$first_day = date('Y-m-01');
$month_handovers = $pdo->prepare("
    SELECT COUNT(*) FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.handover_date >= ? AND t.status = 'active'
");
$month_handovers->execute([$first_day]);
$month_count = $month_handovers->fetchColumn();

// ============================================
// GET RECENT ACTIVITIES (WITH CLASS INFO) - Only active teachers
// ============================================
$recent = $pdo->query("
    SELECT 
        h.*,
        t.name AS teacher_name,
        c.class_name,
        c.age_group
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE t.status = 'active'
    ORDER BY h.created_at DESC 
    LIMIT 5
")->fetchAll();

// ============================================
// GET EARLY BIRD OF THE DAY (BY CLASS) - Only active teachers
// ============================================
$early_bird = $pdo->prepare("
    SELECT 
        h.*,
        t.name AS teacher_name,
        c.class_name,
        c.age_group
    FROM handovers h
    JOIN classes c ON h.class_id = c.id
    JOIN teachers t ON c.teacher_id = t.id
    WHERE h.handover_date = ? AND t.status = 'active'
    ORDER BY h.created_at ASC 
    LIMIT 1
");
$early_bird->execute([$today]);
$early_bird_data = $early_bird->fetch();

// ============================================
// GET TEACHER WITH MULTIPLE CLASSES - Only active teachers
// ============================================
$multi_class_teachers = $pdo->query("
    SELECT 
        t.name,
        COUNT(c.id) as class_count,
        GROUP_CONCAT(c.class_name SEPARATOR ', ') as classes
    FROM teachers t
    JOIN classes c ON t.id = c.teacher_id
    WHERE t.status = 'active'
    GROUP BY t.id
    HAVING class_count > 1
")->fetchAll();

// Get resigned teachers count for badge
$resigned_count = $pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'resigned'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thomas Coke | Child Development Center</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f4f8;
            color: #2c3e50;
            line-height: 1.6;
        }

        /* Header with Methodist Influence */
        .header {
            background: linear-gradient(135deg, #0a083c 0%, #20272d 100%);
            color: white;
            padding: 15px 0;
            box-shadow: 0 4px 12px rgba(16, 11, 110, 0.3);
            border-bottom: 3px solid #FFD700;
        }

        .header-content {
            max-width: 1300px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .logo-container {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .methodist-logo {
            font-size: 48px;
            filter: drop-shadow(0 2px 5px rgba(0,0,0,0.2));
        }

        .org-info h1 {
            font-size: 28px;
            font-weight: 600;
            letter-spacing: 1px;
            font-family: 'Times New Roman', serif;
        }

        .org-info .subtitle {
            font-size: 16px;
            opacity: 0.95;
            font-style: italic;
            border-top: 1px solid rgba(255,255,255,0.3);
            padding-top: 5px;
            margin-top: 5px;
        }

        .header-stats {
            display: flex;
            gap: 30px;
            background: rgba(255,255,255,0.1);
            padding: 10px 20px;
            border-radius: 50px;
            backdrop-filter: blur(5px);
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 24px;
            font-weight: bold;
            color: #FFD700;
        }

        .stat-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Hero Section */
        .hero {
            background: linear-gradient(rgba(2, 22, 40, 0.85), rgba(2, 22, 40, 0.85)), url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" opacity="0.1"><path d="M50 15 L61 40 L88 44 L68 62 L73 90 L50 76 L27 90 L32 62 L12 44 L39 40 Z" fill="white"/></svg>');
            background-size: 60px 60px;
            color: white;
            padding: 60px 20px;
            text-align: center;
            border-bottom: 5px solid #FFD700;
        }

        .hero-content {
            max-width: 800px;
            margin: 0 auto;
        }

        .hero h2 {
            font-size: 42px;
            margin-bottom: 15px;
            font-family: 'Times New Roman', serif;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
        }

        .hero p {
            font-size: 18px;
            margin-bottom: 30px;
            opacity: 0.95;
        }

        .hero-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 35px;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: none;
            cursor: pointer;
        }

        .btn-primary {
            background: #FFD700;
            color: #100b6e;
            box-shadow: 0 4px 10px rgba(255,215,0,0.3);
        }

        .btn-primary:hover {
            background: #FFE55C;
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(255,215,0,0.4);
        }

        .btn-secondary {
            background: transparent;
            color: white;
            border: 2px solid white;
        }

        .btn-secondary:hover {
            background: white;
            color: #100b6e;
            transform: translateY(-2px);
        }

        .btn-add {
            background: #FFD700;
            color: #100b6e;
            font-weight: bold;
        }

        .btn-add:hover {
            background: #FFE55C;
            transform: translateY(-2px);
        }

        .btn-assessment {
            background: #FF8C00;
            color: white;
            font-weight: bold;
        }

        .btn-assessment:hover {
            background: #FFA500;
            transform: translateY(-2px);
        }

        .btn-resign {
            background: #c62828;
            color: white;
            font-weight: bold;
        }

        .btn-resign:hover {
            background: #b71c1c;
            transform: translateY(-2px);
        }

        /* Stats Bar */
        .stats-bar {
            background: white;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(16, 11, 110, 0.1);
            margin-top: -30px;
            border-radius: 10px;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            border: 1px solid #FFD700;
        }

        .stat-block {
            text-align: center;
            border-right: 2px solid #f0f0f0;
            padding: 10px;
        }

        .stat-block:last-child {
            border-right: none;
        }

        .stat-block .number {
            font-size: 32px;
            font-weight: bold;
            color: #100b6e;
        }

        .stat-block .label {
            color: #666;
            font-size: 14px;
            text-transform: uppercase;
        }

        /* Quick Actions */
        .quick-actions {
            max-width: 1300px;
            margin: 50px auto;
            padding: 0 20px;
        }

        .section-title {
            text-align: center;
            margin-bottom: 30px;
        }

        .section-title h3 {
            font-size: 28px;
            color: #100b6e;
            font-family: 'Times New Roman', serif;
            border-bottom: 2px solid #FFD700;
            display: inline-block;
            padding-bottom: 10px;
        }

        .action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .action-card {
            background: white;
            border-radius: 8px;
            padding: 25px;
            text-align: center;
            text-decoration: none;
            color: #2c3e50;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border: 1px solid #e0e0e0;
            border-top: 3px solid #FFD700;
        }

        .action-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(16, 11, 110, 0.15);
            border-top-color: #100b6e;
        }

        .action-icon {
            font-size: 40px;
            margin-bottom: 15px;
        }

        .action-card h4 {
            font-size: 18px;
            margin-bottom: 8px;
            color: #100b6e;
        }

        .action-card.add-card {
            border-top-color: #FFD700;
            background: #fff9e6;
        }

        .action-card.add-card:hover {
            border-top-color: #100b6e;
        }

        .action-card.assessment-card {
            border-top-color: #FF8C00;
            background: #fff5e6;
        }

        .action-card.assessment-card:hover {
            border-top-color: #100b6e;
        }

        .action-card.reassign-card {
            border-top-color: #FF8C00;
            background: #fff5e6;
        }

        .action-card.resign-card {
            border-top-color: #c62828;
            background: #ffebee;
        }

        /* Activities Section */
        .activities {
            max-width: 1300px;
            margin: 50px auto;
            padding: 0 20px;
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 25px;
        }

        .recent-card {
            background: white;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            border: 1px solid #e0e0e0;
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 15px;
        }

        .card-header h3 {
            color: #100b6e;
            font-size: 20px;
            font-family: 'Times New Roman', serif;
        }

        .view-link {
            color: #100b6e;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .recent-item {
            display: flex;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #f5f5f5;
        }

        .recent-item:last-child {
            border-bottom: none;
        }

        .time-tag {
            background: #f0f0f0;
            color: #666;
            padding: 4px 10px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: 600;
            margin-right: 15px;
            min-width: 60px;
        }

        .teacher-details {
            flex: 1;
        }

        .teacher-details .name {
            font-weight: 600;
            color: #333;
        }

        .teacher-details .class {
            font-size: 12px;
            color: #999;
        }

        .type-badge {
            padding: 4px 10px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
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

        .earlybird-card {
            background: linear-gradient(135deg, #100b6e 0%, #226fb2 100%);
            border-radius: 8px;
            padding: 25px;
            color: white;
            border: 2px solid #FFD700;
        }

        .earlybird-label {
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 2px;
            opacity: 0.9;
            margin-bottom: 15px;
        }

        .earlybird-name {
            font-size: 26px;
            font-weight: bold;
            margin-bottom: 5px;
            font-family: 'Times New Roman', serif;
        }

        .earlybird-class {
            font-size: 18px;
            opacity: 0.9;
            margin-bottom: 15px;
        }

        .earlybird-time {
            background: rgba(255,215,0,0.2);
            padding: 8px 15px;
            border-radius: 5px;
            display: inline-block;
            font-size: 14px;
            border: 1px solid #FFD700;
        }

        /* Multi-class Teacher Banner */
        .multi-class-banner {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 8px;
            padding: 15px;
            margin: 20px auto;
            max-width: 1300px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .banner-icon {
            font-size: 24px;
        }

        .banner-text {
            flex: 1;
        }

        .banner-text strong {
            color: #856404;
        }

        /* Footer */
        .footer {
            background: #2c3e50;
            color: white;
            padding: 30px 20px 15px;
            margin-top: 60px;
            border-top: 3px solid #FFD700;
        }

        .footer-content {
            max-width: 1300px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .footer-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .footer-logo {
            font-size: 32px;
            opacity: 0.9;
        }

        .footer-info p {
            opacity: 0.8;
            font-size: 14px;
        }

        .footer-right {
            text-align: right;
        }

        .developer-credit {
            font-size: 16px;
            color: #FFD700;
        }

        .developer-name {
            font-weight: bold;
            font-size: 18px;
            letter-spacing: 1px;
        }

        .copyright {
            font-size: 12px;
            opacity: 0.6;
            margin-top: 5px;
        }

        .footer-bottom {
            text-align: center;
            padding-top: 20px;
            margin-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            font-size: 12px;
            opacity: 0.6;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                text-align: center;
            }
            
            .logo-container {
                flex-direction: column;
            }
            
            .hero h2 {
                font-size: 28px;
            }
            
            .activities {
                grid-template-columns: 1fr;
            }
            
            .stats-bar {
                grid-template-columns: 1fr;
            }
            
            .stat-block {
                border-right: none;
                border-bottom: 1px solid #f0f0f0;
                padding: 15px;
            }
            
            .stat-block:last-child {
                border-bottom: none;
            }
            
            .footer-content {
                flex-direction: column;
                text-align: center;
            }
            
            .footer-right {
                text-align: center;
            }

            .multi-class-banner {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <!-- Header with Methodist Logo -->
    <header class="header">
        <div class="header-content">
            <div class="logo-container">
                <div class="methodist-logo">⛪</div>
                <div class="org-info">
                    <h1>Thomas Coke</h1>
                    <div class="subtitle">Child Development Center</div>
                </div>
            </div>
            <div class="header-stats">
                <div class="stat-item">
                    <div class="stat-number"><?= $total_teachers ?></div>
                    <div class="stat-label">Active Teachers</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?= $total_classes ?></div>
                    <div class="stat-label">Classes</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?= $today_count ?></div>
                    <div class="stat-label">Today</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?= $month_count ?></div>
                    <div class="stat-label">This Month</div>
                </div>
                <?php if ($resigned_count > 0): ?>
                <div class="stat-item">
                    <div class="stat-number"><?= $resigned_count ?></div>
                    <div class="stat-label">Resigned</div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero">
        <div class="hero-content">
            <h2>Nurturing Young Minds in Faith & Knowledge</h2>
            <p>"Train up a child in the way he should go; even when he is old he will not depart from it." - Proverbs 22:6</p>
            <div class="hero-buttons">
                <a href="track_handover.php" class="btn btn-primary">
                    <span>📋</span> Record Handover
                </a>
                <a href="performance_dashboard.php" class="btn btn-secondary">
                    <span>🏆</span> View Performance
                </a>
                <a href="monthly_report.php" class="btn btn-secondary">
                    <span>📊</span> Monthly Report
                </a>
                <a href="performance_assessment.php" class="btn btn-assessment">
                    <span>📈</span> Performance Assessment
                </a>
                <a href="resign_teacher.php" class="btn btn-resign">
                    <span>👋</span> Resign Teacher
                </a>
                
            </div>
        </div>
    </section>

    <!-- Stats Bar -->
    <div class="stats-bar">
        <div class="stat-block">
            <div class="number"><?= $total_teachers ?></div>
            <div class="label">Active Teachers</div>
        </div>
        <div class="stat-block">
            <div class="number"><?= $total_classes ?></div>
            <div class="label">Total Classes</div>
        </div>
        <div class="stat-block">
            <div class="number"><?= $month_count ?></div>
            <div class="label">Monthly Handovers</div>
        </div>
    </div>

    <!-- Multi-Class Teacher Banner (if any) -->
    <?php if (count($multi_class_teachers) > 0): ?>
        <?php foreach ($multi_class_teachers as $mct): ?>
        <div class="multi-class-banner">
            <div class="banner-icon">⭐</div>
            <div class="banner-text">
                <strong><?= htmlspecialchars($mct['name']) ?></strong> teaches <?= $mct['class_count'] ?> classes: 
                <?= htmlspecialchars($mct['classes']) ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- Quick Actions -->
    <section class="quick-actions">
        <div class="section-title">
            <h3>Ministry Tools</h3>
        </div>
        <div class="action-grid">
            <a href="track_handover.php" class="action-card">
                <div class="action-icon">📝</div>
                <h4>Record Handover</h4>
                <p>Mark attendance, H/W & home visits</p>
            </a>
            <a href="performance_dashboard.php" class="action-card">
                <div class="action-icon">🏆</div>
                <h4>Performance Dashboard</h4>
                <p>Track early birds by class or teacher</p>
            </a>
            <a href="monthly_report.php" class="action-card">
                <div class="action-icon">📊</div>
                <h4>Monthly Report</h4>
                <p>View detailed monthly statistics</p>
            </a>
            <a href="performance_assessment.php" class="action-card assessment-card">
                <div class="action-icon">📈</div>
                <h4>Performance Assessment</h4>
                <p>Complete evaluation of time & handovers</p>
            </a>
            <a href="reassign_class.php" class="action-card reassign-card">
                <div class="action-icon">🔄</div>
                <h4>Reassign Class</h4>
                <p>Move classes between teachers</p>
            </a>
            <a href="add_teacher.php" class="action-card add-card">
                <div class="action-icon">➕</div>
                <h4>Add Teacher</h4>
                <p>Register new teachers and classes</p>
            </a>
            <a href="resign_teacher.php" class="action-card resign-card">
                <div class="action-icon">👋</div>
                <h4>Resign Teacher</h4>
                <p>Mark teacher as resigned</p>
            </a>
            <a href="home_visit_log.php" class="action-card">
                <div class="action-icon">🏠</div>
                <h4>Home Visit Log</h4>
                <p>Track teacher home visits by date & time</p>
            </a>
        </div>
    </section>

    <!-- Activities Section -->
    <section class="activities">
        <!-- Recent Handovers -->
        <div class="recent-card">
            <div class="card-header">
                <h3>Recent Handovers</h3>
                <a href="track_handover.php" class="view-link">View All →</a>
            </div>
            <?php if (count($recent) > 0): ?>
                <?php foreach ($recent as $handover): ?>
                <div class="recent-item">
                    <span class="time-tag"><?= date('H:i', strtotime($handover['created_at'])) ?></span>
                    <div class="teacher-details">
                        <div class="name"><?= htmlspecialchars($handover['teacher_name']) ?></div>
                        <div class="class"><?= htmlspecialchars($handover['class_name']) ?> (<?= $handover['age_group'] ?>)</div>
                    </div>
                    <?php if ($handover['data_type'] == 'both'): ?>
                        <span class="type-badge badge-both">Both</span>
                    <?php elseif ($handover['data_type'] == 'attendance'): ?>
                        <span class="type-badge badge-attendance">Attendance</span>
                    <?php elseif ($handover['data_type'] == 'height_weight'): ?>
                        <span class="type-badge badge-hw">H/W</span>
                    <?php elseif ($handover['data_type'] == 'home_visit'): ?>
                        <span class="type-badge badge-home">Home Visit</span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color: #999; text-align: center; padding: 20px;">No handovers recorded yet</p>
            <?php endif; ?>
        </div>

        <!-- Early Bird of the Day -->
        <?php if ($early_bird_data): ?>
        <div class="earlybird-card">
            <div class="earlybird-label">⭐ Early Bird of the Day</div>
            <div class="earlybird-name"><?= htmlspecialchars($early_bird_data['teacher_name']) ?></div>
            <div class="earlybird-class">
                <?= htmlspecialchars($early_bird_data['class_name']) ?> 
                (<?= $early_bird_data['age_group'] ?>)
            </div>
            <div class="earlybird-time">
                Submitted at <?= date('H:i', strtotime($early_bird_data['created_at'])) ?>
            </div>
            <div style="margin-top: 15px;">
                <?php if ($early_bird_data['data_type'] == 'both'): ?>
                    <span class="type-badge badge-both">Completed Both</span>
                <?php elseif ($early_bird_data['data_type'] == 'attendance'): ?>
                    <span class="type-badge badge-attendance">Attendance Only</span>
                <?php elseif ($early_bird_data['data_type'] == 'height_weight'): ?>
                    <span class="type-badge badge-hw">Height/Weight Only</span>
                <?php elseif ($early_bird_data['data_type'] == 'home_visit'): ?>
                    <span class="type-badge badge-home">Home Visit</span>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="earlybird-card" style="background: linear-gradient(135deg, #95a5a6 0%, #7f8c8d 100%);">
            <div class="earlybird-label">⭐ Early Bird of the Day</div>
            <div class="earlybird-name">Waiting...</div>
            <div class="earlybird-class">No submissions today yet</div>
            <div class="earlybird-time">Be the first to record!</div>
        </div>
        <?php endif; ?>
    </section>

    <!-- Footer with Credits -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-left">
                <div class="footer-logo">⛪</div>
                <div class="footer-info">
                    <p>Thomas Coke Child Development Center</p>
                    <p>© 2024 All Rights Reserved</p>
                </div>
            </div>
            <div class="footer-right">
                <div class="developer-credit">
                    <span>System by </span>
                    <span class="developer-name">Apishak_K</span>
                </div>
                <div class="copyright">
                    CDC Staff Performance System
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <p>"Let the little children come to me..." - Matthew 19:14</p>
        </div>
    </footer>
</body>
</html>