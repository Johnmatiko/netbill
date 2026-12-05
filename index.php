<?php
require_once __DIR__ . '/config/app.php';

// Send signed-in users to their dashboard
if (!empty($_SESSION['logged_in'])) {
    redirect(($_SESSION['role'] ?? '') === 'SuperAdmin' ? 'admin/' : 'provider/');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NetBill Cloud | Smart WiFi Billing & Network Management</title>
    <meta name="description" content="NetBill Cloud helps WiFi providers manage routers, customers, internet packages, vouchers, M-Pesa payments and network revenue from one platform.">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
    
    <style>
        /* Overriding global styles for Landing Page specifically */
        body.landing-page {
            background: #07111f;
            color: #f4f8ff;
            font-family: 'Inter', sans-serif;
            line-height: 1.7;
            overflow-x: hidden;
            display: block; /* Override flex from style.css */
        }

        :root {
            --bg: #07111f;
            --surface: #0d1b2d;
            --surface-light: #12243a;
            --primary: #3185ff;
            --primary-light: #62a5ff;
            --cyan: #29d3e8;
            --text: #f4f8ff;
            --muted: #94a8c2;
            --border: rgba(148, 168, 194, .15);
            --success: #28c997;
        }

        .container { width: min(1160px, 92%); margin: auto; }
        
        /* Navbar */
        .navbar {
            height: 82px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--border);
            background: rgba(7, 17, 31, .92);
            position: sticky;
            top: 0;
            z-index: 100;
            backdrop-filter: blur(16px);
            padding: 0 4%;
        }

        .brand { display: flex; align-items: center; gap: 12px; font-size: 21px; font-weight: 800; letter-spacing: -.7px; color: white; text-decoration: none; }
        .brand-icon { width: 39px; height: 39px; border-radius: 12px; display: grid; place-items: center; background: linear-gradient(135deg, var(--primary), var(--cyan)); color: white; font-size: 22px; }
        .brand span { color: var(--primary-light); }

        .nav-links { display: flex; align-items: center; gap: 30px; color: var(--muted); font-size: 13px; font-weight: 600; }
        .nav-links a:hover { color: white; }
        .nav-actions { display: flex; align-items: center; gap: 20px; }
        .login-link { font-size: 13px; font-weight: 700; color: white; text-decoration: none; }
        
        .btn { display: inline-flex; justify-content: center; align-items: center; padding: 13px 23px; border-radius: 9px; font-size: 13px; font-weight: 700; transition: .25s; cursor: pointer; text-decoration: none; }
        .btn-primary { background: linear-gradient(135deg, #2879f5, #399bff); color: white; box-shadow: 0 8px 25px rgba(49, 133, 255, .2); border: none; }
        .btn-primary:hover { transform: translateY(-3px); box-shadow: 0 12px 30px rgba(49, 133, 255, .35); }
        .btn-outline { border: 1px solid var(--border); color: white; background: transparent; }
        .btn-outline:hover { border-color: var(--primary); background: rgba(49, 133, 255, .08); }

        /* Hero */
        .hero { position: relative; padding: 105px 0 95px; overflow: hidden; background: radial-gradient(ellipse at 15% 20%, rgba(49,133,255,.15), transparent 42%), radial-gradient(ellipse at 85% 65%, rgba(41,211,232,.08), transparent 40%); }
        .hero-grid { display: grid; grid-template-columns: 1fr 1fr; align-items: center; gap: 65px; }
        
        .eyebrow { display: inline-flex; align-items: center; gap: 9px; padding: 7px 13px; border: 1px solid rgba(49,133,255,.3); background: rgba(49,133,255,.08); border-radius: 50px; color: #8ebeff; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 25px; }
        .eyebrow-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--success); box-shadow: 0 0 10px var(--success); }
        
        .hero h1 { font-size: clamp(38px, 5vw, 61px); line-height: 1.13; letter-spacing: -2.8px; font-weight: 900; margin-bottom: 23px; color: white; }
        .gradient-text { background: linear-gradient(90deg, #4c99ff, #35d3e5); -webkit-background-clip: text; background-clip: text; color: transparent; }
        
        .hero-description { max-width: 510px; font-size: 15px; color: var(--muted); margin-bottom: 32px; line-height: 1.9; }
        .hero-buttons { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 35px; }
        
        .trust-line { display: flex; align-items: center; gap: 10px; color: var(--muted); font-size: 11px; }
        .trust-line span { color: var(--success); }

        /* Dashboard Preview Mockup */
        .dashboard-wrap { position: relative; }
        .dashboard { position: relative; background: #0c1b2e; border: 1px solid rgba(125,170,225,.22); border-radius: 17px; padding: 19px; box-shadow: 0 35px 100px rgba(0,0,0,.4); transform: perspective(1000px) rotateY(-5deg); }
        .dashboard-top { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); padding-bottom: 16px; margin-bottom: 18px; }
        .dashboard-title { font-size: 12px; font-weight: 800; color: white; }
        .live-label { font-size: 9px; color: var(--success); background: rgba(40,201,151,.1); padding: 5px 9px; border-radius: 30px; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .stat-card { background: var(--surface-light); border: 1px solid var(--border); padding: 17px; border-radius: 10px; }
        .stat-label { color: var(--muted); font-size: 9px; margin-bottom: 8px; }
        .stat-number { font-size: 22px; font-weight: 800; letter-spacing: -.5px; color: white; }
        .stat-change { color: var(--success); font-size: 9px; margin-top: 5px; }
        
        .chart-box { margin-top: 13px; padding: 17px; border-radius: 10px; background: var(--surface-light); border: 1px solid var(--border); }
        .chart-heading { display: flex; justify-content: space-between; font-size: 10px; margin-bottom: 15px; color: white; }
        .chart { height: 105px; display: flex; align-items: end; gap: 9px; border-bottom: 1px solid rgba(148,168,194,.2); }
        .bar { flex: 1; background: linear-gradient(to top, #2879f5, #39d4e4); border-radius: 4px 4px 0 0; min-height: 10px; opacity: .9; }
        .chart-days { display: flex; justify-content: space-between; color: var(--muted); font-size: 8px; padding-top: 7px; }
        
        .floating-card { position: absolute; bottom: -23px; left: -30px; background: #132b43; border: 1px solid rgba(41,211,232,.3); padding: 14px 18px; border-radius: 12px; box-shadow: 0 15px 35px rgba(0,0,0,.3); font-size: 10px; color: white; }
        .floating-card strong { display: block; font-size: 17px; color: var(--cyan); }

        /* Sections */
        .section { padding: 90px 0; }
        .section-heading { text-align: center; max-width: 650px; margin: 0 auto 50px; }
        .section-heading h2 { font-size: clamp(28px, 4vw, 39px); letter-spacing: -1.3px; line-height: 1.25; margin-bottom: 15px; color: white; }
        .section-heading p { color: var(--muted); font-size: 13px; }
        
        .features-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .feature-card { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 28px; transition: .25s; }
        .feature-card:hover { transform: translateY(-5px); border-color: rgba(49,133,255,.5); background: #10223a; }
        .feature-icon { width: 47px; height: 47px; display: grid; place-items: center; background: rgba(49,133,255,.12); border-radius: 12px; font-size: 22px; margin-bottom: 20px; }
        .feature-card h3 { font-size: 15px; margin-bottom: 10px; color: white; }
        .feature-card p { color: var(--muted); font-size: 12px; line-height: 1.9; }

        .pricing-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .price-card { padding: 30px; background: var(--surface); border: 1px solid var(--border); border-radius: 15px; }
        .price-card.popular { border-color: var(--primary); background: linear-gradient(180deg, rgba(49,133,255,.12), var(--surface) 55%); box-shadow: 0 15px 40px rgba(49,133,255,.1); }
        .popular-tag { color: #8ebeff; font-size: 9px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px; }
        .price-card h3 { font-size: 17px; margin-bottom: 8px; color: white; }
        .price { font-size: 31px; font-weight: 900; margin: 22px 0; color: white; }
        .price small { font-size: 11px; color: var(--muted); font-weight: 500; }
        .price-features { list-style: none; margin: 22px 0 28px; }
        .price-features li { font-size: 11px; color: #b7c7dc; padding: 9px 0; border-bottom: 1px solid var(--border); }
        .price-features li::before { content: "✓"; color: var(--success); margin-right: 10px; font-weight: 800; }
        .price-card .btn { width: 100%; }

        footer { border-top: 1px solid var(--border); padding: 35px 0; background: #050d18; }
        .footer-inner { display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap; }
        .footer-copy { color: var(--muted); font-size: 10px; }
        .footer-links { display: flex; gap: 22px; color: var(--muted); font-size: 10px; }
        .footer-links a:hover { color: white; }

        .mobile-menu { display: none; border: 0; background: transparent; color: white; font-size: 25px; cursor: pointer; }

        @media (max-width: 900px) {
            .hero-grid { grid-template-columns: 1fr; gap: 55px; }
            .hero-content { text-align: center; }
            .hero-description { margin-left: auto; margin-right: auto; }
            .hero-buttons, .trust-line { justify-content: center; }
            .dashboard { max-width: 550px; margin: auto; transform: none; }
            .features-grid, .pricing-grid { grid-template-columns: repeat(2, 1fr); }
        }

        @media (max-width: 650px) {
            .navbar { height: 70px; }
            .nav-links { display: none; position: absolute; top: 70px; left: 0; right: 0; padding: 22px; background: #0d1b2d; border-bottom: 1px solid var(--border); flex-direction: column; align-items: flex-start; gap: 20px; }
            .nav-links.active { display: flex; }
            .mobile-menu { display: block; }
            .features-grid, .pricing-grid { grid-template-columns: 1fr; }
            .footer-inner { justify-content: center; text-align: center; }
        }
    </style>
</head>

<body class="landing-page">

<!-- NAVIGATION -->
<nav class="navbar">
    <a href="index.php" class="brand">
        <div class="brand-icon">N</div>
        <div>NetBill <span>Cloud</span></div>
    </a>

    <div class="nav-links" id="navLinks">
        <a href="#features">Features</a>
        <a href="#how-it-works">How It Works</a>
        <a href="#pricing">Pricing</a>
    </div>

    <div class="nav-actions">
        <a href="login.php" class="login-link">Sign In</a>
        <a href="register.php" class="btn btn-primary">Get Started</a>
        <button class="mobile-menu" id="menuToggle" aria-label="Toggle navigation">☰</button>
    </div>
</nav>

<!-- HERO -->
<section class="hero">
    <div class="container hero-grid">
        <div class="hero-content">
            <div class="eyebrow">
                <span class="eyebrow-dot"></span>
                Smart WiFi Management Platform
            </div>
            <h1>
                Turn Your WiFi Network Into A
                <span class="gradient-text">Growing Business.</span>
            </h1>
            <p class="hero-description">
                Manage WiFi customers, routers, internet packages, vouchers
                and M-Pesa payments from one powerful platform. NetBill Cloud
                gives internet providers the tools to operate, automate
                and grow their businesses securely.
            </p>
            <div class="hero-buttons">
                <a href="register.php" class="btn btn-primary">Create Provider Account →</a>
                <a href="#features" class="btn btn-outline">Explore Platform</a>
            </div>
            <div class="trust-line">
                <span>✓</span> Centralized billing
                <span>✓</span> Automated access
                <span>✓</span> Multi-location support
            </div>
        </div>

        <!-- Dashboard Preview -->
        <div class="dashboard-wrap">
            <div class="dashboard">
                <div class="dashboard-top">
                    <div class="dashboard-title">Network Overview</div>
                    <div class="live-label">● LIVE DEMO</div>
                </div>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-label">TOTAL CUSTOMERS</div>
                        <div class="stat-number">2,840</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">ACTIVE SESSIONS</div>
                        <div class="stat-number">186</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">MONTHLY REVENUE</div>
                        <div class="stat-number">KES 485K</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">CONNECTED ROUTERS</div>
                        <div class="stat-number">24</div>
                    </div>
                </div>
                <div class="chart-box">
                    <div class="chart-heading">
                        <strong>Revenue Activity</strong>
                        <span>Last 7 Days</span>
                    </div>
                    <div class="chart">
                        <div class="bar" style="height:35%"></div>
                        <div class="bar" style="height:55%"></div>
                        <div class="bar" style="height:43%"></div>
                        <div class="bar" style="height:75%"></div>
                        <div class="bar" style="height:60%"></div>
                        <div class="bar" style="height:88%"></div>
                        <div class="bar" style="height:100%"></div>
                    </div>
                    <div class="chart-days">
                        <span>MON</span><span>TUE</span><span>WED</span><span>THU</span><span>FRI</span><span>SAT</span><span>SUN</span>
                    </div>
                </div>
            </div>
            <div class="floating-card">
                <strong>24/7</strong>
                Network management
            </div>
        </div>
    </div>
</section>

<!-- FEATURES -->
<section class="section" id="features">
    <div class="container">
        <div class="section-heading">
            <div class="eyebrow">Platform Capabilities</div>
            <h2>Everything You Need To Manage Your WiFi Business</h2>
            <p>One integrated platform for billing, network access, customer management and business operations.</p>
        </div>
        <div class="features-grid">
            <div class="feature-card">
                <div class="feature-icon">🌐</div>
                <h3>Multi-Location Management</h3>
                <p>Manage multiple WiFi locations, service areas, routers and customer networks from one account.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">📡</div>
                <h3>MikroTik Integration</h3>
                <p>Connect compatible MikroTik RouterOS devices to manage network access, bandwidth and sessions.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">💳</div>
                <h3>M-Pesa Payments</h3>
                <p>Integrate M-Pesa STK Push payments and verify successful transactions before activating internet.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">🎟️</div>
                <h3>Smart Voucher System</h3>
                <p>Generate, distribute and redeem WiFi vouchers with configurable time and data allowances.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">👥</div>
                <h3>Customer Management</h3>
                <p>Manage customer accounts, connected devices, subscriptions, payments and internet usage.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">📊</div>
                <h3>Revenue & Analytics</h3>
                <p>Monitor sales, commissions, provider earnings, payments, expenses and business performance.</p>
            </div>
        </div>
    </div>
</section>

<!-- PRICING -->
<section class="section" id="pricing" style="background: #0a1727;">
    <div class="container">
        <div class="section-heading">
            <div class="eyebrow">Flexible Plans</div>
            <h2>Plans That Grow With Your Business</h2>
            <p>Choose a starting plan based on your network size.</p>
        </div>
        <div class="pricing-grid">
            <div class="price-card">
                <h3>Starter</h3>
                <p style="color:var(--muted); font-size:11px;">For small WiFi operators.</p>
                <div class="price">KES 500 <small>/ month</small></div>
                <ul class="price-features">
                    <li>1 router</li>
                    <li>1 location</li>
                    <li>Customer management</li>
                    <li>Basic reports</li>
                </ul>
                <a href="register.php" class="btn btn-outline">Get Started</a>
            </div>
            <div class="price-card popular">
                <div class="popular-tag">Recommended Plan</div>
                <h3>Growth</h3>
                <p style="color:var(--muted); font-size:11px;">For expanding WiFi businesses.</p>
                <div class="price">KES 1,500 <small>/ month</small></div>
                <ul class="price-features">
                    <li>Up to 5 routers</li>
                    <li>Up to 3 locations</li>
                    <li>M-Pesa integration support</li>
                    <li>Advanced reporting</li>
                </ul>
                <a href="register.php" class="btn btn-primary">Choose Growth</a>
            </div>
            <div class="price-card">
                <h3>Business</h3>
                <p style="color:var(--muted); font-size:11px;">For established network providers.</p>
                <div class="price">KES 3,500 <small>/ month</small></div>
                <ul class="price-features">
                    <li>Up to 20 routers</li>
                    <li>Up to 10 locations</li>
                    <li>Financial reporting</li>
                    <li>Priority support</li>
                </ul>
                <a href="register.php" class="btn btn-outline">Choose Business</a>
            </div>
        </div>
    </div>
</section>

<!-- FOOTER -->
<footer>
    <div class="container footer-inner">
        <div class="brand">
            <div class="brand-icon">N</div>
            <div>NetBill <span>Cloud</span></div>
        </div>
        <div class="footer-copy">© <?= date('Y') ?> NetBill Cloud. All rights reserved.</div>
        <div class="footer-links">
            <a href="login.php">Login</a>
            <a href="register.php">Register</a>
            <a href="#features">Features</a>
        </div>
    </div>
</footer>

<script src="assets/js/app.js"></script>
<script>
    // Simple Mobile Menu Toggle
    const menuToggle = document.getElementById('menuToggle');
    const navLinks = document.getElementById('navLinks');
    menuToggle.addEventListener('click', () => {
        navLinks.classList.toggle('active');
        menuToggle.textContent = navLinks.classList.contains('active') ? '✕' : '☰';
    });
</script>

</body>
</html>