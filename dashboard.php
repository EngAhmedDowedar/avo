<?php
session_start();
require_once 'includes/db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Redirect admin users to their specific dashboard
if ($_SESSION['user_role'] === 'admin') {
    header("Location: admin/dashboard.php");
    exit();
}

// Get logged-in user info for lawyer dashboard
$user_name = $_SESSION['user_name'];
$user_role = $_SESSION['user_role'];


$stmt_cases = $pdo->query("SELECT COUNT(*) FROM cases WHERE status = 'مستمرة'");
$stats['active_cases'] = $stmt_cases->fetchColumn();

$stmt_clients = $pdo->query("SELECT COUNT(*) FROM clients");
$stats['clients'] = $stmt_clients->fetchColumn();

// Corrected file count query using prepare and execute
$stmt_files = $pdo->prepare("SELECT COUNT(*) FROM files WHERE user_id = ?");
$stmt_files->execute([$_SESSION['user_id']]); // Pass the user_id from the session
$stats['files'] = $stmt_files->fetchColumn();

$stmt_files = $pdo->prepare("SELECT COUNT(*) FROM files WHERE user_id = ?");
$stmt_files->execute([$_SESSION['user_id']]);
$stats['files_uploaded'] = $stmt_files->fetchColumn() ?: 0; 

$stmt_revenue = $pdo->query("SELECT SUM(amount) FROM transactions WHERE type = 'payment' AND MONTH(created_at) = MONTH(NOW()) AND YEAR(created_at) = YEAR(NOW())");
$stats['monthly_revenue'] = $stmt_revenue->fetchColumn() ?: 0;

// Fetch recent activities (limit to 4 for the dashboard)
$stmt_activities = $pdo->query("
    SELECT 'قضية جديدة' AS type, CONCAT('قضية: ', ca.case_number, ' - العميل: ', c.name) AS details, ca.created_at
    FROM cases ca JOIN clients c ON ca.client_id = c.client_id
    UNION ALL
    SELECT 'دفعة مالية' AS type, CONCAT(t.amount, ' ر.س من العميل: ', c.name) AS details, t.created_at
    FROM transactions t JOIN clients c ON t.client_id = c.client_id WHERE t.type = 'payment'
    ORDER BY created_at DESC LIMIT 4
");
$recent_activities = $stmt_activities->fetchAll(PDO::FETCH_ASSOC);

// Fetch upcoming cases for the week
$stmt_upcoming = $pdo->prepare("
    SELECT s.session_date, s.session_type, c.case_number, c.title, cl.name AS client_name
    FROM sessions s
    JOIN cases c ON s.case_id = c.case_id
    JOIN clients cl ON c.client_id = cl.client_id
    WHERE s.session_date >= CURDATE() AND s.session_date < CURDATE() + INTERVAL 7 DAY
    ORDER BY s.session_date ASC
");
$stmt_upcoming->execute();
$upcoming_cases = $stmt_upcoming->fetchAll(PDO::FETCH_ASSOC);

// Fetch tomorrow's session for the popup reminder
$stmt_tomorrow_session = $pdo->prepare("
    SELECT s.session_date, s.session_type, c.case_number, c.title, c.court_name
    FROM sessions s
    JOIN cases c ON s.case_id = c.case_id
    WHERE DATE(s.session_date) = CURDATE() + INTERVAL 1 DAY
    ORDER BY s.session_date ASC
    LIMIT 1
");
$stmt_tomorrow_session->execute();
$tomorrow_session = $stmt_tomorrow_session->fetch(PDO::FETCH_ASSOC);

// Prepare data for the revenue chart (last 12 months)
$revenue_data = [];
$labels = [];
for ($i = 11; $i >= 0; $i--) {
    $month_year = date('Y-m', strtotime("-$i months"));
    $labels[] = strftime('%B', strtotime($month_year));
    $stmt = $pdo->prepare("SELECT SUM(amount) FROM transactions WHERE type = 'payment' AND DATE_FORMAT(created_at, '%Y-%m') = ?");
    $stmt->execute([$month_year]);
    $revenue_data[] = round($stmt->fetchColumn() / 1000) ?: 0; // in thousands
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>لوحة التحكم - نظام الأفوكاتو</title>
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <style>
        :root {
            --brown-900:#3a271d; --brown-800:#4a3124; --brown-700:#5c3d2e; --brown-600:#704b38; --brown-500:#896047; --brown-400:#a97959; --brown-300:#c69676; --brown-200:#e2c4ab; --brown-100:#f4e6d7; --gold-500:#c9a227; --gold-400:#d9b54d; --gold-300:#e6c875; --accent:#c9a227; --success:#3fa872; --danger:#d3504a; --warning:#d1a540; --info:#5c81d9; --bg-light:#f9f6f2; --bg-alt:#f3ece6; --bg-card:#ffffff; --bg-soft:#f8f2ec; --border:#eadfd6; --text:#2e1e16; --text-soft:#6d5648; --bg-dark:#181310; --bg-dark-alt:#201a16; --bg-card-dark:#241d18; --border-dark:#3d3027; --text-dark:#f4e6d7; --text-dark-soft:#c9b6a7;
        }
        body { font-family: 'Almarai', sans-serif; background: var(--bg-light); color: var(--text); transition: background .35s, color .35s; min-height: 100vh; }
        body.dark { background: linear-gradient(145deg,var(--bg-dark) 0%,var(--bg-dark-alt) 100%); color: var(--text-dark); }
        .sidebar { width: 260px; background: linear-gradient(160deg, var(--brown-800) 0%, var(--brown-700) 45%, var(--brown-600) 100%); color:#f9f3ed; position: fixed; top:0; right:0; bottom:0; z-index:60; display:flex; flex-direction:column; box-shadow:-4px 0 18px -6px rgba(0,0,0,.35); backdrop-filter:blur(6px); transition:transform .45s cubic-bezier(.68,-0.4,.32,1.2), opacity .35s; }
        .sidebar-header { padding:1.4rem 1.4rem 1rem; border-bottom:1px solid rgba(255,255,255,.08); }
        .sidebar.closed { transform:translateX(110%); opacity:0; pointer-events:none; }
        .nav-group-title { font-size:.65rem; letter-spacing:.08em; opacity:.7; margin:.75rem 1.25rem .4rem; font-weight:700; }
        .nav-item { display:flex; align-items:center; gap:.9rem; padding:.75rem 1.1rem; margin:.25rem .6rem; font-size:.9rem; border-radius:10px; position:relative; font-weight:500; color:#f2e8df; transition:background .25s, transform .25s; }
        .nav-item .count-badge { margin-right:auto; background:rgba(255,255,255,.15); padding:.15rem .6rem; font-size:.65rem; border-radius:1rem; font-weight:600; }
        .nav-item i { font-size:.95rem; width:22px; text-align:center; opacity:.85; }
        .nav-item:hover { background:rgba(255,255,255,.08); transform:translateX(-4px); }
        .nav-item.active { background:linear-gradient(115deg,var(--gold-500), var(--gold-300)); color:#2f2116; font-weight:700; box-shadow:0 4px 12px -4px rgba(201,162,39,.45); }
        .nav-item.active i { opacity:1; }
        .user-panel { padding:1rem 1.1rem; border-top:1px solid rgba(255,255,255,.08); background:linear-gradient(180deg,rgba(255,255,255,.04),rgba(255,255,255,.02)); }
        .user-avatar { width:46px; height:46px; border-radius:50%; border:2px solid var(--gold-400); object-fit:cover; box-shadow:0 0 0 3px rgba(0,0,0,.25); }
        .main-wrapper { padding-right:260px; transition:padding-right .45s; }
        .sidebar.closed + .main-wrapper { padding-right:0; }
        .app-header { position:sticky; top:0; backdrop-filter:blur(10px); z-index:50; background:rgba(255,255,255,.78); border-bottom:1px solid var(--border); transition:background .35s, border-color .35s; }
        body.dark .app-header { background:rgba(32,26,22,.72); border-color:var(--border-dark); }
        .btn { display:inline-flex; align-items:center; gap:.45rem; padding:.65rem 1.1rem; border-radius:10px; font-size:.8rem; font-weight:600; cursor:pointer; transition:.3s; position:relative; overflow:hidden; }
        .btn-primary { background:linear-gradient(125deg,var(--brown-700),var(--brown-500)); color:#fff; box-shadow:0 4px 12px -4px rgba(92,61,46,.55); }
        .btn-primary:hover { background:linear-gradient(130deg,var(--brown-600),var(--brown-400)); transform:translateY(-2px); }
        .btn-outline { background:transparent; color:var(--brown-700); border:1px solid var(--brown-300); }
        body.dark .btn-outline { color:var(--gold-300); border-color:var(--brown-500); }
        .btn-outline:hover { background:var(--brown-100); }
        body.dark .btn-outline:hover { background:var(--brown-700); }
        .card { background:var(--bg-card); border:1px solid var(--border); border-radius:18px; padding:1.25rem 1.35rem; box-shadow:0 4px 16px -6px rgba(0,0,0,.12); position:relative; overflow:hidden; transition:background .35s, border-color .35s, transform .35s, box-shadow .35s; }
        body.dark .card { background:linear-gradient(160deg,var(--bg-card-dark),var(--bg-dark-alt)); border-color:var(--border-dark); box-shadow:0 4px 18px -4px rgba(0,0,0,.5); }
        .card:hover { transform:translateY(-4px); box-shadow:0 10px 26px -6px rgba(0,0,0,.18); }
        .stat-card { display:flex; flex-direction:column; gap:.95rem; }
        .stat-top { display:flex; justify-content:space-between; align-items:flex-start; }
        .stat-icon { width:54px; height:54px; display:flex; align-items:center; justify-content:center; background:linear-gradient(145deg,var(--brown-700),var(--brown-500)); border-radius:14px; color:#fff; font-size:1.25rem; box-shadow:0 6px 14px -6px rgba(92,61,46,.55); position:relative; overflow:hidden; }
        .stat-icon:after { content:""; position:absolute; inset:0; background:radial-gradient(circle at 30% 30%,rgba(255,255,255,.25),transparent 70%); opacity:.4; }
        .trend-up { color:var(--success); font-size:.75rem; font-weight:600; display:inline-flex; align-items:center; gap:.25rem; background:rgba(63,168,114,.12); padding:.25rem .55rem; border-radius:8px; }
        .progress-bar { height:8px; background:var(--bg-alt); border-radius:10px; overflow:hidden; position:relative; }
        body.dark .progress-bar { background:#2e2621; }
        .progress-value { height:100%; background:linear-gradient(90deg,var(--gold-500),var(--gold-300)); transition:width 1.2s cubic-bezier(.68,-0.2,.22,1); position:relative; }
        .progress-value:after { content:""; position:absolute; inset:0; background:linear-gradient(90deg,rgba(255,255,255,.25),transparent); mix-blend-mode:overlay; }
        table { width:100%; border-collapse:separate; border-spacing:0; }
        thead th { font-size:.72rem; text-transform:uppercase; letter-spacing:.08em; font-weight:700; padding:.85rem .9rem; color:var(--brown-600); background:var(--bg-soft); border-bottom:1px solid var(--border); }
        body.dark thead th { background:#2b241f; color:var(--gold-300); border-color:var(--border-dark); }
        tbody td { padding:.95rem .9rem; font-size:.83rem; border-bottom:1px solid var(--border); }
        body.dark tbody td { border-color:var(--border-dark); }
        tbody tr { transition:background .25s; }
        tbody tr:hover { background:var(--brown-100); }
        body.dark tbody tr:hover { background:#2d251f; }
        .badge { display:inline-flex; align-items:center; padding:.3rem .65rem; font-size:.65rem; font-weight:700; border-radius:10px; letter-spacing:.5px; }
        .badge-warning { background:var(--warning); color:#2d1f11;}
        .badge-info { background:var(--info); color:#fff;}
        .badge-danger { background:var(--danger); color:#fff;}
        .badge-live { background:var(--success); color:#fff;}
        .badge-pulse { position:relative; overflow:visible; }
        .badge-pulse:after { content:""; position:absolute; top:50%;right:-6px; width:8px;height:8px; background:var(--success); border-radius:50%; transform:translateY(-50%); animation:pulse 1.6s infinite; box-shadow:0 0 0 0 rgba(63,168,114,.6); }
        @keyframes pulse { 0% {box-shadow:0 0 0 0 rgba(63,168,114,.6);} 70% {box-shadow:0 0 0 8px rgba(63,168,114,0);} 100% {box-shadow:0 0 0 0 rgba(63,168,114,0);} }
        .ai-box { background:linear-gradient(140deg,var(--brown-700),var(--brown-500)); color:#fff; position:relative; }
        .ai-box:before { content:""; position:absolute; inset:0; background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.25),transparent 60%); opacity:.35; }
        .glass-input { background:rgba(255,255,255,.15); border:1px solid rgba(255,255,255,.25); color:#fff; border-radius:12px; padding:.85rem 1rem; width:100%; outline:none; font-size:.85rem; transition:.3s; }
        .glass-input::placeholder { color:rgba(255,255,255,.65); }
        .glass-input:focus { background:rgba(255,255,255,.22); border-color:var(--gold-400); box-shadow:0 0 0 3px rgba(201,162,39,.25); }
        @media (max-width: 1150px) { .main-wrapper { padding-right:0; } .sidebar { transform:translateX(110%); opacity:0; } .sidebar.open { transform:translateX(0); opacity:1; pointer-events:auto; } body.sidebar-open { overflow:hidden; } body.sidebar-open:before { content:""; position:fixed; inset:0; backdrop-filter:blur(3px); background:rgba(0,0,0,.35); z-index:40; animation:fadeIn .35s; } @keyframes fadeIn { from {opacity:0;} to {opacity:1;} } }
        .toggle-btn { display:none; }
        .mobile-header-toggle {
            display: inline-flex;
            cursor: pointer;
        }
        @media (min-width: 1151px) {
            .toggle-btn {
                display: inline-flex;
            }
            .sidebar {
                transform: translateX(0);
                opacity: 1;
                pointer-events: auto;
            }
            .sidebar.closed {
                transform: translateX(110%);
                opacity: 0;
            }
            .main-wrapper.sidebar-open {
                padding-right: 0;
            }
        }
        .theme-switch { position:relative; width:50px;height:26px; }
        .theme-switch input { opacity:0;width:0;height:0; }
        .theme-slider { position:absolute; inset:0; cursor:pointer; background:var(--brown-200); border:1px solid var(--brown-400); border-radius:30px; transition:.5s; }
        body.dark .theme-slider { background:#3d3027; border-color:#5c4639; }
        .theme-slider:before { content:""; position:absolute; width:20px; height:20px; background:linear-gradient(140deg,var(--brown-700),var(--brown-500)); border-radius:50%; top:2px; right:3px; transition:.5s; box-shadow:0 2px 6px rgba(0,0,0,.4); }
        input:checked + .theme-slider:before { transform:translateX(-22px); background:linear-gradient(140deg,var(--gold-500),var(--gold-300)); }
        .search-wrap { position:relative; }
        .search-wrap input { background:var(--bg-soft); border:1px solid var(--border); padding:.65rem .9rem .65rem 2.1rem; border-radius:12px; font-size:.8rem; outline:none; width:250px; transition:.3s; }
        body.dark .search-wrap input { background:#2c241f; border-color:#3d3027; color:var(--text-dark); }
        .search-wrap input:focus { border-color:var(--gold-400); box-shadow:0 0 0 3px rgba(201,162,39,.25); }
        .search-wrap i { position:absolute; top:50%;left:12px; transform:translateY(-50%); color:var(--brown-500); font-size:.85rem; }
        body.dark .search-wrap i { color:var(--gold-400); }
        .dot { position:absolute; top:-3px; right:-3px; width:12px; height:12px; background:linear-gradient(120deg,var(--danger),#ff7d75); border-radius:50%; box-shadow:0 0 0 0 rgba(211,80,74,.5); animation:ping 1.8s infinite; }
        @keyframes ping { 0% {box-shadow:0 0 0 0 rgba(211,80,74,.6);} 70% {box-shadow:0 0 0 8px rgba(63,168,114,0);} 100% {box-shadow:0 0 0 0 rgba(211,80,74,0);} }
        .text-gradient { background:linear-gradient(120deg,var(--brown-700),var(--gold-500)); -webkit-background-clip:text; color:transparent; }
        ::-webkit-scrollbar { width:10px; height:10px; }
        ::-webkit-scrollbar-track { background:var(--bg-soft); }
        ::-webkit-scrollbar-thumb { background:linear-gradient(var(--brown-600),var(--brown-500)); border-radius:10px; border:2px solid var(--bg-soft); }
        body.dark ::-webkit-scrollbar-track { background:#241d18; }
        body.dark ::-webkit-scrollbar-thumb { background:linear-gradient(var(--brown-600),var(--brown-700)); border-color:#241d18; }
        @media (max-width: 920px) { .stats-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media (max-width: 620px) { .stats-grid { grid-template-columns:repeat(1,minmax(0,1fr)); } .search-wrap input { width:170px; } }
    </style>
</head>
<body>
    <aside id="sidebar" class="sidebar closed" aria-label="القائمة الرئيسية">
        <div class="sidebar-header">
            <div class="flex items-center justify-center mb-3">
                <div class="w-14 h-14 rounded-2xl flex items-center justify-center"
                     style="background:linear-gradient(145deg,var(--gold-500),var(--gold-300)); box-shadow:0 6px 18px -6px rgba(201,162,39,.55);">
                    <i class="fas fa-scale-balanced text-brown-900 text-2xl"></i>
                </div>
            </div>
            <h1 class="text-center text-xl font-extrabold tracking-wide">نظام الأفوكاتو</h1>
            <p class="text-center text-xs opacity-70 mt-1">منصة إدارة المكتب القانوني</p>
        </div>

        <nav class="flex-1 overflow-y-auto mt-2 pb-4">
            <p class="nav-group-title">القائمة الرئيسية</p>
            <a href="dashboard.php" class="nav-item active" aria-current="page">
                <i class="fas fa-home"></i> <span>لوحة التحكم</span>
            </a>
            <a href="cases.php" class="nav-item">
                <i class="fas fa-gavel"></i> <span>إدارة القضايا</span>
                <span class="count-badge"><?php echo $stats['active_cases']; ?></span>
            </a>
            <a href="clients.php" class="nav-item">
                <i class="fas fa-users"></i> <span>إدارة العملاء</span>
                <span class="count-badge"><?php echo $stats['clients']; ?></span>
            </a>
            <a href="files.php" class="nav-item">
                <i class="fas fa-file-contract"></i> <span>المستندات</span>
                <span class="count-badge"><?php echo $stats['files']; ?></span>
            </a>
            <a href="appointments.php" class="nav-item">
                <i class="fas fa-calendar-day"></i> <span>المواعيد</span>
            </a>
            <a href="financials.php" class="nav-item">
                <i class="fas fa-coins"></i> <span>المالية</span>
            </a>

            <p class="nav-group-title mt-5">التحليلات</p>
            <a href="#" class="nav-item">
                <i class="fas fa-chart-line"></i> <span>التقارير</span>
            </a>
            <a href="chatbot.php" class="nav-item">
                <i class="fas fa-robot"></i> <span>المساعد الذكي</span>
            </a>

            <?php if ($_SESSION['user_role'] === 'admin'): ?>
            <p class="nav-group-title mt-5">الإعدادات</p>
            <a href="#" class="nav-item">
                <i class="fas fa-cog"></i> <span>الإعدادات العامة</span>
            </a>
            <a href="#" class="nav-item">
                <i class="fas fa-users-gear"></i> <span>إدارة المستخدمين</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="user-panel">
            <div class="flex items-center gap-3">
                <div class="relative">
                    <img src="https://randomuser.me/api/portraits/men/75.jpg" alt="صورة المستخدم" class="user-avatar" />
                    <span class="dot"></span>
                </div>
                <div class="flex-1">
                    <p class="text-sm font-bold"><?php echo htmlspecialchars($user_name); ?></p>
                    <p class="text-xs opacity-70"><?php echo htmlspecialchars($user_role); ?></p>
                </div>
                <a href="profile.php" title="إعدادات الحساب" class="text-xs px-2 py-1 rounded bg-black/20 hover:bg-black/30 transition">
                    <i class="fas fa-user-cog"></i>
                </a>
                <button title="تسجيل خروج" onclick="confirmLogout()" class="text-xs px-2 py-1 rounded bg-black/20 hover:bg-black/30 transition">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </div>
        </div>
    </aside>

    <div class="main-wrapper" id="main-wrapper">
        <header class="app-header">
            <div class="flex items-center justify-between px-5 sm:px-8 py-4 gap-4 flex-wrap">
                <div class="flex items-center gap-4">
                    <button id="toggleSidebar" class="toggle-btn btn btn-outline !px-3 !py-2"
                            aria-label="فتح/إغلاق القائمة" aria-expanded="false" aria-controls="sidebar">
                        <i class="fas fa-bars text-lg"></i>
                    </button>
                    <div>
                        <h2 class="text-xl md:text-2xl font-extrabold text-gradient">لوحة التحكم الرئيسية</h2>
                        <p class="text-xs md:text-sm text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
                            مرحباً بعودتك، إليك آخر الإحصائيات والنشاطات
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-5 flex-wrap">
                    <div class="search-wrap">
                        <input type="text" placeholder="بحث عن قضية / عميل..." aria-label="بحث" />
                        <i class="fas fa-search"></i>
                    </div>
                    <label class="theme-switch cursor-pointer" title="تبديل الوضع">
                        <input id="themeToggle" type="checkbox" aria-label="الوضع الليلي">
                        <span class="theme-slider"></span>
                    </label>
                    <button class="relative text-[var(--brown-600)] dark:text-[var(--gold-300)] hover:text-[var(--gold-500)] transition p-2"
                            aria-label="إشعارات">
                        <i class="fas fa-bell text-lg"></i>
                        <span class="dot"></span>
                    </button>
                    <button class="p-2 text-[var(--brown-600)] dark:text-[var(--gold-300)] hover:text-[var(--gold-500)] transition"
                            aria-label="مركز المساعدة">
                        <i class="fas fa-circle-question text-lg"></i>
                    </button>
                </div>
            </div>
        </header>

        <main class="p-5 sm:p-8 space-y-10">
            <section>
                <div class="grid stats-grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-6">
                    <div class="card stat-card">
                        <div class="stat-top">
                            <div>
                                <p class="text-xs uppercase tracking-wide text-[var(--text-soft)] dark:text-[var(--text-dark-soft)] font-semibold">القضايا النشطة</p>
                                <h3 class="text-2xl font-extrabold mt-1"><?php echo $stats['active_cases']; ?></h3>
                            </div>
                            <div class="stat-icon"><i class="fas fa-gavel"></i></div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="trend-up"><i class="fas fa-arrow-trend-up"></i> +5%</span>
                        </div>
                        <div class="progress-bar mt-1">
                            <div class="progress-value" style="width:75%"></div>
                        </div>
                    </div>

                    <div class="card stat-card">
                        <div class="stat-top">
                            <div>
                                <p class="text-xs uppercase tracking-wide text-[var(--text-soft)] dark:text-[var(--text-dark-soft)] font-semibold">العملاء المسجلون</p>
                                <h3 class="text-2xl font-extrabold mt-1"><?php echo $stats['clients']; ?></h3>
                            </div>
                            <div class="stat-icon"><i class="fas fa-users"></i></div>
                        </div>
                        <span class="trend-up"><i class="fas fa-arrow-trend-up"></i> +12%</span>
                        <div class="progress-bar mt-1">
                            <div class="progress-value" style="width:82%"></div>
                        </div>
                    </div>

                    <div class="card stat-card">
                        <div class="stat-top">
                            <div>
                                <p class="text-xs uppercase tracking-wide text-[var(--text-soft)] dark:text-[var(--text-dark-soft)] font-semibold">الإيرادات الشهرية</p>
                                <h3 class="text-xl font-extrabold mt-2 flex items-baseline gap-1">
                                    <?php echo number_format($stats['monthly_revenue'], 0); ?> <span class="text-xs font-bold opacity-70">ر.س</span>
                                </h3>
                            </div>
                            <div class="stat-icon"><i class="fas fa-sack-dollar"></i></div>
                        </div>
                        <span class="trend-up"><i class="fas fa-arrow-trend-up"></i> +8%</span>
                        <div class="progress-bar mt-1">
                            <div class="progress-value" style="width:66%"></div>
                        </div>
                    </div>

                    <div class="card stat-card">
                        <div class="stat-top">
                            <div>
                                <p class="text-xs uppercase tracking-wide text-[var(--text-soft)] dark:text-[var(--text-dark-soft)] font-semibold">الملفات المرفوعة</p>
                                <h3 class="text-2xl font-extrabold mt-1"><?php echo $stats['files_uploaded']; ?></h3>
                            </div>
                            <div class="stat-icon"><i class="fas fa-file-alt"></i></div>
                        </div>
                        <span class="trend-up"><i class="fas fa-arrow-trend-up"></i> +4%</span>
                        <div class="progress-bar mt-1">
                            <div class="progress-value" style="width:50%"></div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="grid grid-cols-1 xl:grid-cols-3 gap-7 items-start">
                <div class="card xl:col-span-2">
                    <div class="flex items-start justify-between mb-4">
                        <h3 class="text-lg font-extrabold">الإيرادات خلال السنة</h3>
                        <button class="btn btn-primary text-xs"><i class="fas fa-file-lines"></i> تقرير كامل</button>
                    </div>
                    <div style="height:320px">
                        <canvas id="revenueChart" aria-label="مخطط الإيرادات السنوي"></canvas>
                    </div>
                </div>

                <div class="card space-y-5">
                    <h3 class="text-lg font-extrabold">أحدث النشاطات</h3>
                    <?php if (empty($recent_activities)): ?>
                        <p class="text-center text-[var(--text-soft)]">لا توجد نشاطات حديثة حتى الآن.</p>
                    <?php else: ?>
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="flex gap-3">
                                <div class="w-11 h-11 rounded-xl flex items-center justify-center bg-gradient-to-br from-yellow-500 to-yellow-300 text-brown-900">
                                    <i class="fas fa-<?php echo ($activity['type'] == 'قضية جديدة') ? 'file-contract' : 'money-bill-wave'; ?>"></i>
                                </div>
                                <div class="flex-1">
                                    <p class="font-semibold"><?php echo htmlspecialchars($activity['type']); ?></p>
                                    <p class="text-xs text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
                                        <?php echo htmlspecialchars($activity['details']); ?>
                                    </p>
                                    <span class="text-[10px] opacity-60"><i class="far fa-clock"></i>
                                        <?php echo htmlspecialchars($activity['created_at']); ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
            
            <section class="card">
                <div class="flex items-center justify-between mb-5">
                    <h3 class="text-lg font-extrabold">القضايا القادمة خلال الأسبوع</h3>
                    <button class="btn btn-outline text-xs"><i class="fas fa-list"></i> عرض الكل</button>
                </div>
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                        <tr>
                            <th>رقم القضية</th>
                            <th>الموضوع</th>
                            <th>العميل</th>
                            <th>موعد الجلسة</th>
                            <th>الحالة</th>
                            <th>إجراءات</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($upcoming_cases)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-[var(--text-soft)] py-4">لا توجد قضايا قادمة خلال الأسبوع.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($upcoming_cases as $case): ?>
                                <tr>
                                    <td class="font-semibold"><?php echo htmlspecialchars($case['case_number']); ?></td>
                                    <td><?php echo htmlspecialchars($case['title']); ?></td>
                                    <td><?php echo htmlspecialchars($case['client_name']); ?></td>
                                    <td><?php echo htmlspecialchars($case['session_date']); ?></td>
                                    <td><span class="badge badge-warning"><?php echo htmlspecialchars($case['session_type']); ?></span></td>
                                    <td class="flex gap-2 text-sm">
                                        <button class="text-[var(--info)] hover:opacity-70" title="عرض"><i class="fas fa-eye"></i></button>
                                        <button class="text-[var(--success)] hover:opacity-70" title="تعديل"><i class="fas fa-edit"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="card ai-box">
                <div class="relative z-10">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-extrabold">المساعد القانوني الذكي</h3>
                        <span class="badge badge-live badge-pulse">متصل</span>
                    </div>
                    <div class="mb-4 space-y-2 text-sm leading-relaxed">
                        <p class="text-white/90">
                            مرحباً، كيف أقدر أساعدك اليوم؟ يمكنني:
                        </p>
                        <ul class="grid sm:grid-cols-3 gap-2 text-xs text-white/80 list-none">
                            <li class="flex gap-2 items-start"><i class="fas fa-check text-emerald-300 mt-[2px]"></i> البحث في السوابق القضائية</li>
                            <li class="flex gap-2 items-start"><i class="fas fa-check text-emerald-300 mt-[2px]"></i> مراجعة المستندات</li>
                            <li class="flex gap-2 items-start"><i class="fas fa-check text-emerald-300 mt-[2px]"></i> تذكير بالمواعيد</li>
                        </ul>
                    </div>
                    <form onsubmit="event.preventDefault(); sendAssistant();" class="flex mt-4">
                        <input id="assistantInput" type="text" class="glass-input rounded-l-none rounded-r-xl"
                               placeholder="اكتب استفسارك هنا..." aria-label="سؤال للمساعد" />
                        <button type="submit" class="btn btn-primary rounded-l-xl rounded-r-none !py-3 px-5 text-sm">
                            <i class="fas fa-paper-plane"></i> إرسال
                        </button>
                    </form>
                </div>
            </section>
        </main>

        <footer class="px-6 py-8 text-center text-xs text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </footer>
    </div>
    
    <script>
        const body = document.body;
        const themeToggle = document.getElementById('themeToggle');
        if (localStorage.getItem('law-theme') === 'dark') {
            body.classList.add('dark');
            themeToggle.checked = true;
        }
        themeToggle.addEventListener('change', () => {
            if (themeToggle.checked) {
                body.classList.add('dark');
                localStorage.setItem('law-theme','dark');
            } else {
                body.classList.remove('dark');
                localStorage.setItem('law-theme','light');
            }
            if (window.revenueChart) {
                updateRevenueChartColors();
            }
        });
        const sidebar = document.getElementById('sidebar');
        const toggleBtn = document.getElementById('toggleSidebar');

        toggleBtn.style.display = 'inline-flex';

        function confirmLogout() {
            Swal.fire({
                title: 'تأكيد تسجيل الخروج',
                text: 'هل أنت متأكد من أنك تريد تسجيل الخروج؟',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d3504a',
                cancelButtonColor: '#c9a227',
                confirmButtonText: 'نعم، تسجيل الخروج',
                cancelButtonText: 'إلغاء',
                reverseButtons: true,
                background: body.classList.contains('dark') ? '#2c241f' : '#fff',
                color: body.classList.contains('dark') ? '#f4e6d7' : '#2e1e16'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'logout.php';
                }
            });
        }

        function openSidebar() {
            sidebar.classList.add('open');
            sidebar.classList.remove('closed');
            toggleBtn.setAttribute('aria-expanded','true');
            body.classList.add('sidebar-open');
        }
        function closeSidebar() {
            sidebar.classList.remove('open');
            sidebar.classList.add('closed');
            toggleBtn.setAttribute('aria-expanded','false');
            body.classList.remove('sidebar-open');
        }
        toggleBtn.addEventListener('click', () => {
            const isOpen = sidebar.classList.contains('open');
            isOpen ? closeSidebar() : openSidebar();
        });
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 1150) {
                if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
                    if (sidebar.classList.contains('open')) closeSidebar();
                }
            }
        });
        document.addEventListener('keyup',(e)=>{
            if(e.key==='Escape' && sidebar.classList.contains('open')){
                closeSidebar();
            }
        });
        document.getElementById('year').textContent = new Date().getFullYear();
        let revenueChart;
        function initRevenueChart() {
            const ctx = document.getElementById('revenueChart').getContext('2d');
            const gradient = ctx.createLinearGradient(0,0,0,300);
            gradient.addColorStop(.05,'rgba(201,162,39,.55)');
            gradient.addColorStop(.5,'rgba(201,162,39,.12)');
            gradient.addColorStop(1,'rgba(201,162,39,0)');
            revenueChart = new Chart(ctx, {
                type:'line',
                data:{
                    labels: <?php echo json_encode($labels); ?>,
                    datasets:[{
                        label:'الإيرادات (ألف ر.س)',
                        data: <?php echo json_encode($revenue_data); ?>,
                        tension:.38,
                        fill:true,
                        backgroundColor:gradient,
                        borderColor:'#c9a227',
                        borderWidth:2.4,
                        pointBackgroundColor:'#c9a227',
                        pointRadius:4,
                        pointHoverRadius:6,
                        pointBorderColor:'#ffffff',
                        pointBorderWidth:1.6
                    }]
                },
                options:{
                    responsive:true,
                    maintainAspectRatio:false,
                    plugins:{
                        legend:{ display:false },
                        tooltip:{
                            backgroundColor: body.classList.contains('dark') ? '#3a2a1f' : '#ffffff',
                            titleColor: body.classList.contains('dark') ? '#f4e6d7' : '#2e1e16',
                            bodyColor: body.classList.contains('dark') ? '#e2c4ab' : '#4a3124',
                            borderColor: body.classList.contains('dark') ? '#5c3d2e' : '#e2c4ab',
                            borderWidth:1, padding:12, cornerRadius:10, displayColors:false,
                            callbacks:{ label:(ctx)=> ` ${ctx.parsed.y} ألف ر.س` }
                        }
                    },
                    scales:{
                        y:{ grid:{ color: body.classList.contains('dark') ? '#3d3027' : '#eadfd6' }, ticks:{ color: body.classList.contains('dark') ? '#e2c4ab' : '#5c3d2e', font:{size:11} } },
                        x:{ grid:{ display:false }, ticks:{ color: body.classList.contains('dark') ? '#e2c4ab' : '#5c3d2e', font:{size:11} } }
                    }
                }
            });
        }
        function updateRevenueChartColors() {
            const dark = body.classList.contains('dark');
            const yGrid = dark ? '#3d3027' : '#eadfd6';
            const tick = dark ? '#e2c4ab' : '#5c3d2e';
            const tooltipBg = dark ? '#3a2a1f' : '#ffffff';
            const tooltipTitle = dark ? '#f4e6d7' : '#2e1e16';
            const tooltipBody = dark ? '#e2c4ab' : '#4a3124';
            const tooltipBorder = dark ? '#5c3d2e' : '#e2c4ab';
            revenueChart.options.scales.y.grid.color = yGrid;
            revenueChart.options.scales.y.ticks.color = tick;
            revenueChart.options.scales.x.ticks.color = tick;
            revenueChart.options.plugins.tooltip.backgroundColor = tooltipBg;
            revenueChart.options.plugins.tooltip.titleColor = tooltipTitle;
            revenueChart.options.plugins.tooltip.bodyColor = tooltipBody;
            revenueChart.options.plugins.tooltip.borderColor = tooltipBorder;
            revenueChart.update();
        }
        document.addEventListener('DOMContentLoaded', () => {
            initRevenueChart();

            // **الجزء الجديد من الكود للتنبيه المشروط**
            const tomorrowSession = <?php echo json_encode($tomorrow_session); ?>;

            if (tomorrowSession) {
                const sessionDate = new Date(tomorrowSession.session_date);
                const formattedTime = sessionDate.toLocaleTimeString('ar-EG', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true
                });

                setTimeout(() => {
                    Swal.fire({
                        title: 'تذكير بجلسة قضائية',
                        html: `<div class="text-right leading-relaxed">
                                <p>جلسة قضية رقم <strong>${tomorrowSession.case_number}</strong> غداً الساعة <strong>${formattedTime}</strong></p>
                                <p class="text-sm opacity-70 mt-2">${tomorrowSession.court_name} - ${tomorrowSession.session_type}</p>
                              </div>`,
                        icon: 'info',
                        confirmButtonText: 'تم',
                        confirmButtonColor: '#c9a227',
                        background: body.classList.contains('dark') ? '#2c241f' : '#fff',
                        color: body.classList.contains('dark') ? '#f4e6d7' : '#2e1e16'
                    });
                }, 1800);
            }
        });
        function sendAssistant(){
            const input = document.getElementById('assistantInput');
            const value = input.value.trim();
            if(!value) return;
            Swal.fire({
                title:'جارٍ المعالجة...',
                text:'تحليل طلبك القانوني',
                allowOutsideClick:false,
                didOpen:()=>Swal.showLoading()
            });
            setTimeout(()=>{
                Swal.fire({
                    icon:'success', title:'تم',
                    html:'<p class="leading-relaxed text-sm">تم استلام سؤالك:<br><strong>'+value+'</strong><br>سيتم توفير تحليل أولي خلال دقائق.</p>',
                    confirmButtonColor:'#c9a227'
                });
            },1200);
            input.value='';
        }
    </script>
</body>
</html>