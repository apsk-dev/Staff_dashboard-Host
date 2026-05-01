<?php
require 'config.php';

$total_teachers = $pdo->query("SELECT COUNT(*) FROM teachers WHERE status='active'")->fetchColumn();
$total_classes = $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();

$PROJECT_NAME = "LK0912";
$BENEFICIARIES = 262;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thomas Coke CDC | Project <?= $PROJECT_NAME ?> | <?= number_format($BENEFICIARIES) ?> Children</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', 'Segoe UI', sans-serif;
            background: #faf9f6;
            color: #1a2c2e;
            line-height: 1.5;
        }
        :root {
            --methodist-red: #8B0000;
            --methodist-gold: #FFD700;
            --cream: #fef9e6;
        }
        h1, h2, h3 { font-family: 'Times New Roman', serif; }
        .container { max-width: 1280px; margin: 0 auto; padding: 0 24px; }

        /* Header */
        .site-header {
            background: linear-gradient(135deg, var(--methodist-red) 0%, #a52a1a 100%);
            color: white;
            padding: 16px 0;
            border-bottom: 3px solid var(--methodist-gold);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .nav-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        .logo-area { display: flex; align-items: center; gap: 16px; }
        .methodist-cross { font-size: 44px; }
        .org-title h1 { font-size: 1.8rem; }
        .org-title .tagline { font-size: 0.85rem; opacity: 0.9; font-style: italic; }
        .project-badge {
            background: rgba(255,215,0,0.2);
            padding: 4px 12px;
            border-radius: 40px;
            font-size: 0.75rem;
            font-weight: bold;
            margin-left: 12px;
            border: 1px solid var(--methodist-gold);
        }
        .nav-links { display: flex; gap: 20px; list-style: none; align-items: center; }
        .nav-links a { color: white; text-decoration: none; font-weight: 600; }
        .nav-links a:hover { color: var(--methodist-gold); }
        .btn-login {
            background: var(--methodist-gold);
            color: var(--methodist-red) !important;
            padding: 8px 24px;
            border-radius: 40px;
            font-weight: 700;
        }

        /* Hero */
        /*.hero {
            background: linear-gradient(115deg, rgba(139,0,0,0.92) 0%, rgba(165,42,26,0.88) 100%),
                        url('https://images.unsplash.com/photo-1509062522246-3755977927d7?w=1200');
            background-size: cover;
            color: white;
            padding: 80px 0;
            text-align: center;
        }*/
        .hero {
            background: linear-gradient(
                            115deg,
                            rgba(139,0,0,0.92) 0%,
                            rgba(165,42,26,0.88) 100%
                        ),
                        url('image/hero.jpg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            color: white;
            padding: 80px 0;
            text-align: center;
        }
        .hero h2 { font-size: 3.2rem; margin-bottom: 20px; }
        .hero .project-code {
            background: rgba(0,0,0,0.5);
            display: inline-block;
            padding: 8px 24px;
            border-radius: 60px;
            font-size: 1.1rem;
            margin-bottom: 20px;
            font-family: monospace;
        }
        .hero-buttons { display: flex; gap: 20px; justify-content: center; flex-wrap: wrap; margin-top: 30px; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 14px 36px;
            border-radius: 50px;
            font-weight: 700;
            text-decoration: none;
            transition: 0.25s;
        }
        .btn-primary { background: var(--methodist-gold); color: var(--methodist-red); }
        .btn-primary:hover { background: #ffe066; transform: translateY(-3px); }
        .btn-outline { background: transparent; color: white; border: 2px solid white; }
        .btn-outline:hover { background: white; color: var(--methodist-red); }

        /* Stats Ribbon */
        .stats-ribbon {
            background: white;
            margin-top: -40px;
            border-radius: 20px;
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            border: 1px solid var(--methodist-gold);
            background: var(--cream);
            text-align: center;
        }
        .stat-item { padding: 24px 16px; border-right: 1px solid #e5e0d0; }
        .stat-item:last-child { border-right: none; }
        .stat-number { font-size: 2.8rem; font-weight: 800; color: var(--methodist-red); }
        .stat-label { color: #4a5b4e; font-weight: 500; }

        /* Mission & Vision */
        .mission-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 32px;
            margin: 80px auto;
        }
        .mission-card {
            background: white;
            padding: 32px 24px;
            border-radius: 24px;
            text-align: center;
            border-bottom: 4px solid var(--methodist-gold);
        }
        .mission-card h3 { color: var(--methodist-red); margin-bottom: 16px; }
        .vision-section {
            background: linear-gradient(135deg, #f5e6d3, #fff5e6);
            padding: 70px 0;
            text-align: center;
        }
        .vision-card {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            border-radius: 30px;
            border-top: 5px solid var(--methodist-gold);
        }
        .vision-quote { margin-top: 20px; font-style: italic; color: #8B0000; }

        /* Impact */
        .impact-section {
            background: var(--cream);
            padding: 70px 0;
            text-align: center;
        }
        .impact-stats { display: flex; justify-content: center; gap: 48px; flex-wrap: wrap; margin-top: 48px; }
        .impact-stat { background: white; padding: 32px; border-radius: 32px; min-width: 200px; }
        .impact-number { font-size: 3.2rem; font-weight: 800; color: var(--methodist-red); }

        /* Donate Section */
        .donate-section {
            background: linear-gradient(135deg, #1a3c1e, #2a5a2e);
            color: white;
            padding: 70px 0;
            text-align: center;
        }
        .donate-card {
            max-width: 800px;
            margin: 0 auto;
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(8px);
            border-radius: 40px;
            padding: 48px 32px;
            border: 1px solid var(--methodist-gold);
        }
        .beneficiary-count { font-size: 3rem; font-weight: bold; color: var(--methodist-gold); margin: 20px 0; }
        .donate-btn {
            background: var(--methodist-gold);
            color: #1a3c1e;
            padding: 14px 32px;
            border-radius: 60px;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
            margin: 10px;
        }
        .donate-contact { margin-top: 25px; font-size: 0.9rem; background: rgba(0,0,0,0.3); display: inline-block; padding: 8px 20px; border-radius: 50px; }

        /* Footer */
        .footer {
            background: #1a2c1d;
            color: #ddd;
            padding: 48px 0 24px;
            border-top: 5px solid var(--methodist-gold);
        }
        .footer-content { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
        .dev-credit { color: var(--methodist-gold); font-weight: 600; }

        @media (max-width: 768px) {
            .hero h2 { font-size: 2.2rem; }
            .stats-ribbon { grid-template-columns: 1fr; margin: 20px; }
            .nav-container { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
<header class="site-header">
    <div class="container nav-container">
        <div class="logo-area">
            <div class="methodist-cross">⛪</div>
            <div class="org-title">
                <h1>Thomas Coke <span class="project-badge">Project <?= $PROJECT_NAME ?></span></h1>
                <div class="tagline">Child Development Center · Sri Lanka</div>
            </div>
        </div>
        <ul class="nav-links">
            <li><a href="index.php">Home</a></li>
            <li><a href="#mission">Our Mission</a></li>
            <li><a href="#vision">Vision</a></li>
            <li><a href="donate.php">Donate</a></li>
            <li><a href="login.php" class="btn-login">🔐 Admin Login</a></li>
        </ul>
    </div>
</header>

<section class="hero">
    <div class="container">
        <div class="project-code">📋 Project Code: <?= $PROJECT_NAME ?></div>
        <h2>Releasing <?= number_format($BENEFICIARIES) ?> Children From Poverty<br>In Jesus’ Name</h2>
        <p>Following the footsteps of Thomas Coke — nurturing young minds with faith, knowledge, and compassionate care.</p>
        <div class="hero-buttons">
            <a href="donate.php" class="btn btn-primary">❤️ Sponsor a Child</a>
            <a href="#mission" class="btn btn-outline">Learn More →</a>
        </div>
    </div>
</section>

<div class="container">
    <div class="stats-ribbon">
        <div class="stat-item"><div class="stat-number"><?= number_format($BENEFICIARIES) ?></div><div class="stat-label">Children Served</div></div>
        <div class="stat-item"><div class="stat-number"><?= $total_teachers ?></div><div class="stat-label">Active Teachers</div></div>
        <div class="stat-item"><div class="stat-number"><?= $total_classes ?></div><div class="stat-label">Classrooms</div></div>
    </div>
</div>

<section id="mission" class="container mission-grid">
    <div class="mission-card"><div class="mission-icon">📖</div><h3>Whole-Child Development</h3><p>Mind, body, and soul — holistic care through local church partnerships.</p></div>
    <div class="mission-card"><div class="mission-icon">⛪</div><h3>Methodist Heritage</h3><p>Carrying forward the legacy of Thomas Coke, first Methodist bishop.</p></div>
    <div class="mission-card"><div class="mission-icon">🌟</div><h3>Measurable Impact</h3><p>Transparent tracking of teacher handovers and early bird recognition.</p></div>
</section>

<section id="vision" class="vision-section">
    <div class="container">
        <div class="vision-card">
            <h2>🌟 Our Mission</h2>
            <p>Let's build a self sufficient society with physical, mental, cognitive, and social development!</p>
            <div class="vision-quote">“Train up a child in the way he should go; and when he is old, he will not depart from it.” — Proverbs 22:6</div>
        </div>
    </div>
</section>

<section class="impact-section">
    <div class="container">
        <h2 style="color: var(--methodist-red);">Let's Enrich the Children with benefits through creating better citizens for the future!
</h2>
        <div class="impact-stats">
            <div class="impact-stat"><div class="impact-number">97%</div><p>teachers feel valued & supported</p></div>
            <div class="impact-stat"><div class="impact-number">92%</div><p>children show improved learning</p></div>
            <div class="impact-stat"><div class="impact-number">90%</div><p>families engaged through home visits</p></div>
        </div>
    </div>
</section>

<section id="donate" class="donate-section">
    <div class="container">
        <div class="donate-card">
            <h3>❤️ Sponsor a Child · Support a Family</h3>
            <p>Your monthly gift provides nutritious food, medical care, education, and the hope of Jesus.</p>
            <div class="beneficiary-count"><?= number_format($BENEFICIARIES) ?> children <span style="font-size:1.2rem;">are waiting for your love</span></div>
            <a href="donate.php" class="donate-btn">💝 Donate Now (Credit Card)</a>
            <div class="donate-contact">📧 Questions? Email donate@thomascokecdc.org · 100% goes to child development</div>
        </div>
    </div>
</section>

<footer class="footer">
    <div class="container footer-content">
        <div>⛪ Thomas Coke Child Development Center<br>© 2025 — Nurturing young minds in faith & knowledge</div>
        <div class="dev-credit">System by <strong>Apishak_K</strong></div>
    </div>
    <div class="container footer-bottom" style="text-align:center; margin-top:20px;">"Let the little children come to me..." — Matthew 19:14</div>
</footer>
</body>
</html>