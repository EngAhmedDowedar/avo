<?php
session_start();
require_once 'includes/db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Check if case_id is provided in the URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: cases.php");
    exit();
}

// Get logged-in user info from session
$user_name = $_SESSION['user_name'];
$user_role = $_SESSION['user_role'];
$case_id = (int)$_GET['id'];

// Fetch case details from the database
try {
    $stmt_case = $pdo->prepare("SELECT ca.*, cl.name AS client_name FROM cases ca JOIN clients cl ON ca.client_id = cl.client_id WHERE ca.case_id = ?");
    $stmt_case->execute([$case_id]);
    $case = $stmt_case->fetch(PDO::FETCH_ASSOC);

    // If case not found, redirect back
    if (!$case) {
        header("Location: cases.php");
        exit();
    }
    
    // Fetch sessions related to this case
    $stmt_sessions = $pdo->prepare("SELECT * FROM sessions WHERE case_id = ? ORDER BY session_date DESC");
    $stmt_sessions->execute([$case_id]);
    $sessions = $stmt_sessions->fetchAll(PDO::FETCH_ASSOC);

    // Fetch files related to this case
    $stmt_files = $pdo->prepare("SELECT * FROM files WHERE case_id = ? ORDER BY created_at DESC");
    $stmt_files->execute([$case_id]);
    $files = $stmt_files->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("A database error occurred: " . $e->getMessage());
}

// Fetch statistics for the sidebar (counts)
$stats_sidebar = [
    'active_cases' => 0,
    'clients' => 0,
    'files' => 0 // Added a new entry for files count
];
$stmt_cases_count = $pdo->query("SELECT COUNT(*) FROM cases WHERE status = 'مستمرة'");
$stats_sidebar['active_cases'] = $stmt_cases_count->fetchColumn() ?: 0;

$stmt_clients_count = $pdo->query("SELECT COUNT(*) FROM clients");
$stats_sidebar['clients'] = $stmt_clients_count->fetchColumn() ?: 0;

// Fetch total number of files for the current user
$stmt_files_count = $pdo->prepare("SELECT COUNT(*) FROM files WHERE user_id = ?");
$stmt_files_count->execute([$_SESSION['user_id']]);
$stats_sidebar['files'] = $stmt_files_count->fetchColumn() ?: 0;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>تفاصيل القضية: <?php echo htmlspecialchars($case['case_number']); ?> - نظام الأفوكاتو</title>
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
        .form-input, .form-select, .form-textarea { width:100%; padding:.75rem 1rem; border-radius:12px; font-size:.9rem; border:1px solid var(--border); background-color:var(--bg-soft); color: var(--text); outline:none; transition:all 0.3s ease-in-out; }
        .form-input:focus, .form-select:focus, .form-textarea:focus { border-color: var(--gold-400); box-shadow: 0 0 0 3px rgba(201, 162, 39, 0.25); }
        .form-label { display: block; font-size: 0.9rem; font-weight: 500; color: var(--text-soft); margin-bottom: 0.5rem; text-align: right; }
        body.dark .form-input, body.dark .form-select, body.dark .form-textarea { background-color: var(--bg-card-dark); border-color: var(--border-dark); color: var(--text-dark); }
        body.dark .form-input:focus, body.dark .form-select:focus, body.dark .form-textarea:focus { background-color: var(--bg-dark); }
        body.dark .form-label { color: var(--text-dark-soft); }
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
        @keyframes pulse { 0% {box-shadow:0 0 0 0 rgba(211,80,74,.6);} 70% {box-shadow:0 0 0 8px rgba(63,168,114,0);} 100% {box-shadow:0 0 0 0 rgba(211,80,74,0);} }
        .ai-box { background:linear-gradient(140deg,var(--brown-700),var(--brown-500)); color:#fff; position:relative; }
        .ai-box:before { content:""; position:absolute; inset:0; background:radial-gradient(circle at 80% 20%,rgba(255,255,255,.25),transparent 60%); opacity:.35; }
        .glass-input { background:rgba(255,255,255,.15); border:1px solid rgba(255,255,255,.25); color:#fff; border-radius:12px; padding:.85rem 1rem; width:100%; outline:none; font-size:.85rem; transition:.3s; }
        .glass-input::placeholder { color:rgba(255,255,255,.65); }
        .glass-input:focus { background:rgba(255,255,255,.22); border-color:var(--gold-400); box-shadow:0 0 0 3px rgba(201,162,39,.25); }
        @media (max-width: 1150px) { .main-wrapper { padding-right:0; } .sidebar { transform:translateX(110%); opacity:0; } .sidebar.open { transform:translateX(0); opacity:1; pointer-events:auto; } body.sidebar-open { overflow:hidden; } body.sidebar-open:before { content:""; position:fixed; inset:0; backdrop-filter:blur(3px); background:rgba(0,0,0,.35); z-index:40; animation:fadeIn .35s; } @keyframes fadeIn { from {opacity:0;} to {opacity:1;} } }
        .toggle-btn { display:none; }
        .mobile-header-toggle { display: inline-flex; cursor: pointer; }
        @media (min-width: 1151px) {
            .toggle-btn { display: inline-flex; }
            .sidebar { transform: translateX(0); opacity: 1; pointer-events: auto; }
            .sidebar.closed { transform: translateX(110%); opacity: 0; }
            .main-wrapper.sidebar-open { padding-right: 0; }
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
        .search-wrap input:focus { border-color:var(--gold-400); box-shadow:0 0 0 3px rgba(201, 162, 39, 0.25); }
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
        .swal2-popup { background: var(--bg-card); border: 1px solid var(--border); border-radius: 18px; box-shadow: 0 4px 16px -6px rgba(0,0,0,.12); }
        .swal2-popup.swal2-show { animation: swal2-fadeIn 0.3s; }
        body.dark .swal2-popup { background: linear-gradient(160deg, var(--bg-card-dark), var(--bg-dark-alt)); border-color: var(--border-dark); box-shadow: 0 4px 18px -4px rgba(0,0,0,.5); }
        .swal2-title { color: var(--text) !important; }
        body.dark .swal2-title { color: var(--text-dark) !important; }
        .swal2-html-container { color: var(--text-soft) !important; }
        body.dark .swal2-html-container { color: var(--text-dark-soft) !important; }
        .swal2-actions button { transition: transform .25s !important; }
        .swal2-actions button:hover { transform: translateY(-2px) !important; }
        .swal2-input-custom, .swal2-select-custom, .swal2-textarea-custom {
            width: 100% !important; padding: 0.75rem 1rem !important; border-radius: 12px !important; font-size: 0.9rem !important;
            border: 1px solid var(--border) !important; background-color: var(--bg-soft) !important; color: var(--text) !important;
            outline: none !important; transition: all 0.3s ease-in-out !important;
        }
        body.dark .swal2-input-custom, body.dark .swal2-select-custom, body.dark .swal2-textarea-custom {
            background-color: var(--bg-card-dark) !important; border-color: var(--border-dark) !important; color: var(--text-dark) !important;
        }
        .swal2-input-custom:focus, .swal2-select-custom:focus, .swal2-textarea-custom:focus {
            border-color: var(--gold-400) !important; box-shadow: 0 0 0 3px rgba(201, 162, 39, 0.25) !important; background-color: var(--bg-card) !important;
        }
        body.dark .swal2-input-custom:focus, body.dark .swal2-select-custom:focus, body.dark .swal2-textarea-custom:focus {
            background-color: var(--bg-dark) !important;
        }
        .swal2-label-custom { display: block !important; font-size: 0.9rem !important; font-weight: 500 !important; color: var(--text-soft) !important; margin-bottom: 0.25rem !important; text-align: right !important; }
        body.dark .swal2-label-custom { color: var(--text-dark-soft) !important; }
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
            <a href="dashboard.php" class="nav-item">
                <i class="fas fa-home"></i> <span>لوحة التحكم</span>
            </a>
            <a href="cases.php" class="nav-item active" aria-current="page">
                <i class="fas fa-gavel"></i> <span>إدارة القضايا</span>
                <span class="count-badge"><?php echo $stats_sidebar['active_cases']; ?></span>
            </a>
            <a href="clients.php" class="nav-item">
                <i class="fas fa-users"></i> <span>إدارة العملاء</span>
                <span class="count-badge"><?php echo $stats_sidebar['clients']; ?></span>
            </a>
            <a href="files.php" class="nav-item">
                <i class="fas fa-file-contract"></i> <span>المستندات</span>
                <span class="count-badge"><?php echo $stats_sidebar['files']; ?></span>
            </a>
            <a href="#" class="nav-item">
                <i class="fas fa-calendar-day"></i> <span>المواعيد</span>
            </a>
            <a href="#" class="nav-item">
                <i class="fas fa-coins"></i> <span>المالية</span>
            </a>

            <p class="nav-group-title mt-5">التحليلات</p>
            <a href="#" class="nav-item">
                <i class="fas fa-chart-line"></i> <span>التقارير</span>
            </a>
            <a href="#" class="nav-item">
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
                        <h2 class="text-xl md:text-2xl font-extrabold text-gradient">تفاصيل القضية</h2>
                        <p class="text-xs md:text-sm text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
                            التحكم الكامل بملفات القضية وجلساتها
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-5 flex-wrap">
                    <div class="search-wrap">
                        <input type="text" placeholder="بحث عن قضية..." aria-label="بحث" />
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
            <div class="flex justify-between items-center mb-6">
                <a href="cases.php" class="btn btn-outline text-xs"><i class="fas fa-arrow-right ml-2"></i> العودة إلى القضايا</a>
            </div>

            <section class="grid grid-cols-1 md:grid-cols-2 gap-7">
                <div class="card p-6">
                    <h3 class="text-xl font-bold mb-4 pb-2 border-b border-border dark:border-border-dark">تفاصيل القضية</h3>
                    <div class="space-y-3 text-sm leading-relaxed">
                        <p><strong>رقم القضية:</strong> <?php echo htmlspecialchars($case['case_number']); ?></p>
                        <p><strong>عنوان القضية:</strong> <?php echo htmlspecialchars($case['title']); ?></p>
                        <p><strong>العميل:</strong> <?php echo htmlspecialchars($case['client_name']); ?></p>
                        <p><strong>الحالة:</strong> <span class="badge badge-warning"><?php echo htmlspecialchars($case['status']); ?></span></p>
                        <p><strong>تاريخ الإنشاء:</strong> <?php echo htmlspecialchars($case['created_at']); ?></p>
                        <p class="mt-4"><strong>الوصف:</strong></p>
                        <div class="bg-[var(--bg-soft)] dark:bg-[var(--bg-dark-alt)] p-4 rounded-xl whitespace-pre-wrap text-[var(--text)] dark:text-[var(--text-dark-soft)]">
                            <?php echo nl2br(htmlspecialchars($case['description'] ?? 'لا يوجد وصف.')); ?>
                        </div>
                    </div>
                </div>

                <div class="card p-6">
                    <div class="flex items-center justify-between mb-4 pb-2 border-b border-border dark:border-border-dark">
                        <h3 class="text-xl font-bold">الجلسات</h3>
                        <button onclick="addSession(<?php echo (int)$case['case_id']; ?>, '<?php echo htmlspecialchars($case['case_number']); ?>')" class="btn btn-primary text-xs !py-1 !px-3"><i class="fas fa-plus ml-2"></i> إضافة جلسة</button>
                    </div>
                    <div class="space-y-3 max-h-96 overflow-y-auto">
                        <?php if (empty($sessions)): ?>
                            <p class="text-center text-[var(--text-soft)] dark:text-[var(--text-dark-soft)] py-4">لا توجد جلسات مسجلة لهذه القضية.</p>
                        <?php else: ?>
                            <?php foreach ($sessions as $session): ?>
                                <?php
                                    // Prepare date/time for display
                                    $dt = strtotime($session['session_date']);
                                    $datePart = $dt ? date('Y-m-d', $dt) : htmlspecialchars($session['session_date']);
                                    $timeText = '';
                                    if (!empty($session['session_time'])) {
                                        $ts = strtotime($session['session_time']);
                                        if ($ts !== false) $timeText = date('H:i', $ts);
                                    } elseif ($dt) {
                                        $timeText = date('H:i', $dt);
                                    }
                                ?>
                                <div class="card !p-4 flex justify-between items-center hover:bg-brown-100 dark:hover:bg-brown-800 transition-colors cursor-pointer">
                                    <p class="font-bold text-sm flex items-center gap-3" onclick="viewSession(<?php echo (int)$session['session_id']; ?>)">
                                        <span class="inline-flex items-center gap-1">
                                            <i class="fas fa-calendar-day"></i>
                                            <?php echo $datePart; ?>
                                        </span>
                                        <?php if ($timeText): ?>
                                            <span class="inline-flex items-center gap-1 text-[var(--brown-700)] dark:text-white">
                                                <i class="fas fa-clock"></i>
                                                <?php echo htmlspecialchars($timeText); ?>
                                            </span>
                                        <?php endif; ?>
                                    </p>
                                    <div class="flex gap-2">
                                        <button class="text-[var(--info)] hover:opacity-70" title="عرض" onclick="viewSession(<?php echo (int)$session['session_id']; ?>)"><i class="fas fa-eye"></i></button>
                                        <button class="text-[var(--danger)] hover:opacity-70" title="حذف" onclick="deleteSession(<?php echo (int)$session['session_id']; ?>, <?php echo (int)$case['case_id']; ?>)"><i class="fas fa-trash-alt"></i></button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="card p-6">
                    <div class="flex items-center justify-between mb-4 pb-2 border-b border-border dark:border-border-dark">
                        <h3 class="text-xl font-bold">ملفات القضية</h3>
                        <button id="add-file-btn" class="btn btn-primary text-xs !py-1 !px-3" onclick="addFile(<?php echo (int)$case['case_id']; ?>)"><i class="fas fa-upload ml-2"></i> رفع ملف</button>
                    </div>
                    <div id="files-list" class="space-y-3 max-h-96 overflow-y-auto">
                        <?php if (empty($files)): ?>
                            <p class="text-center text-[var(--text-soft)] dark:text-[var(--text-dark-soft)] py-4">لا توجد ملفات مرفوعة لهذه القضية.</p>
                        <?php else: ?>
                            <?php foreach ($files as $file): ?>
                                <div class="card !p-4 flex justify-between items-center hover:bg-brown-100 dark:hover:bg-brown-800 transition-colors">
                                    <p class="font-bold text-sm">
                                        <?php echo htmlspecialchars($file['file_name']); ?>
                                    </p>
                                    <div class="flex gap-2">
                                        <a href="<?php echo htmlspecialchars($file['file_path']); ?>" target="_blank" class="text-[var(--success)] hover:opacity-70" title="عرض الملف"><i class="fas fa-file-alt"></i></a>
                                        <button onclick="deleteFile(<?php echo (int)$file['file_id']; ?>, <?php echo (int)$case['case_id']; ?>)" class="text-[var(--danger)] hover:opacity-70" title="حذف الملف"><i class="fas fa-trash-alt"></i></button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </section>
        </main>
        
        <footer class="px-6 py-8 text-center text-xs text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </footer>
    </div>
    
    <script>
        function confirmLogout() {
            Swal.fire({
                title: 'هل أنت متأكد؟',
                text: "سيتم إنهاء جلستك الحالية.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d3504a',
                cancelButtonColor: '#c9a227',
                confirmButtonText: 'نعم، تسجيل الخروج',
                cancelButtonText: 'إلغاء',
                background: document.body.classList.contains('dark') ? '#2c241f' : '#fff',
                color: document.body.classList.contains('dark') ? '#f4e6d7' : '#2e1e16'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'logout.php';
                }
            })
        }
        
        // Function to add a new session (with time)
        function addSession(caseId, caseNumber) {
            Swal.fire({
                title: `إضافة جلسة للقضية رقم: ${caseNumber}`,
                html: `
                    <div class="text-right space-y-4">
                        <div>
                            <label for="session_date" class="swal2-label-custom">تاريخ الجلسة</label>
                            <input type="date" id="session_date" name="session_date" class="swal2-input-custom" required>
                        </div>
                        <div>
                            <label for="session_time" class="swal2-label-custom">وقت الجلسة</label>
                            <input type="time" id="session_time" name="session_time" class="swal2-input-custom" required>
                        </div>
                        <div>
                            <label for="session_description" class="swal2-label-custom">وصف الجلسة</label>
                            <textarea id="session_description" name="description" class="swal2-textarea-custom" rows="3" required></textarea>
                        </div>
                    </div>
                `,
                showCancelButton: true,
                confirmButtonText: 'إضافة',
                cancelButtonText: 'إلغاء',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    const sessionDate = Swal.getPopup().querySelector('#session_date').value;
                    const sessionTime = Swal.getPopup().querySelector('#session_time').value;
                    const description = Swal.getPopup().querySelector('#session_description').value;

                    if (!sessionDate || !sessionTime || !description) {
                        Swal.showValidationMessage('الرجاء تعبئة جميع الحقول المطلوبة.');
                        return false;
                    }

                    const formData = new FormData();
                    formData.append('action', 'add_session');
                    formData.append('case_id', caseId);
                    formData.append('session_date', sessionDate);
                    formData.append('session_time', sessionTime);
                    formData.append('description', description);

                    return fetch('case_actions.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => {
                        if (!response.ok) throw new Error(response.statusText);
                        return response.json();
                    })
                    .catch(error => {
                        Swal.showValidationMessage(`فشل الإضافة: ${error}`);
                    });
                },
                allowOutsideClick: () => !Swal.isLoading()
            }).then((result) => {
                if (result.isConfirmed && result.value && result.value.success) {
                    Swal.fire('تم الإضافة!', result.value.message, 'success').then(() => {
                        window.location.reload();
                    });
                } else if (result.isConfirmed && result.value && !result.value.success) {
                    Swal.fire('خطأ', result.value.message, 'error');
                }
            });
        }

        // Helper to extract time (HH:MM) from session_date or session_time
        function extractTime(session_date, session_time) {
            if (session_time && session_time.length >= 5) {
                return session_time.slice(0,5);
            }
            if (session_date && session_date.indexOf(' ') !== -1) {
                return session_date.substr(11,5);
            }
            return '';
        }
        function extractDate(session_date) {
            if (!session_date) return '';
            if (session_date.indexOf(' ') !== -1) return session_date.split(' ')[0];
            return session_date;
        }

        // Function to view a session's details
        function viewSession(sessionId) {
            Swal.fire({
                title: 'جارٍ التحميل...',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            fetch('case_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'get_session_details', session_id: sessionId })
            })
            .then(response => response.json())
            .then(data => {
                Swal.close();
                if (data.success) {
                    const s = data.session || {};
                    const datePart = extractDate(s.session_date || '');
                    const timePart = extractTime(s.session_date || '', s.session_time || '');
                    Swal.fire({
                        title: `تفاصيل الجلسة ${datePart}${timePart ? ' - ' + timePart : ''}`,
                        html: `
                            <div class="text-right space-y-2 text-sm leading-relaxed">
                                <p><strong>تاريخ الجلسة:</strong> ${datePart}</p>
                                ${timePart ? `<p><strong>الوقت:</strong> ${timePart}</p>` : ''}
                                <p><strong>الوصف:</strong> ${s.description ? s.description : ''}</p>
                            </div>
                        `,
                        confirmButtonText: 'إغلاق',
                        confirmButtonColor: '#c9a227',
                        background: document.body.classList.contains('dark') ? '#2c241f' : '#fff',
                        color: document.body.classList.contains('dark') ? '#f4e6د7' : '#2e1e16'
                    });
                } else {
                    Swal.fire('خطأ', data.message, 'error');
                }
            })
            .catch(() => {
                Swal.close();
                Swal.fire('خطأ', 'فشل تحميل تفاصيل الجلسة.', 'error');
            });
        }

        // Function to delete a session
        function deleteSession(sessionId, caseId) {
            Swal.fire({
                title: 'هل أنت متأكد؟',
                text: "سيتم حذف هذه الجلسة نهائياً!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d3504a',
                cancelButtonColor: '#c9a227',
                confirmButtonText: 'نعم، احذف',
                cancelButtonText: 'إلغاء'
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();
                    formData.append('action', 'delete_session');
                    formData.append('session_id', sessionId);
                    
                    fetch('case_actions.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('تم الحذف!', data.message, 'success').then(() => {
                                window.location.reload();
                            });
                        } else {
                            Swal.fire('خطأ', data.message, 'error');
                        }
                    })
                    .catch(() => {
                        Swal.fire('خطأ', 'حدث خطأ أثناء الحذف.', 'error');
                    });
                }
            });
        }
        
        // Function to add a new file via SweetAlert modal
        function addFile(caseId) {
            Swal.fire({
                title: 'رفع ملف جديد',
                html: `
                    <form id="uploadForm" class="text-right space-y-4" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="add_file">
                        <input type="hidden" name="case_id" value="${caseId}">
                        <div>
                            <label for="case_file" class="swal2-label-custom">اختر ملفًا</label>
                            <input type="file" id="case_file" name="file" class="swal2-input-custom" required>
                        </div>
                    </form>
                `,
                showCancelButton: true,
                confirmButtonText: 'رفع',
                cancelButtonText: 'إلغاء',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    const fileInput = Swal.getPopup().querySelector('#case_file');
                    if (fileInput.files.length === 0) {
                        Swal.showValidationMessage('الرجاء اختيار ملف.');
                        return false;
                    }

                    const formData = new FormData(document.getElementById('uploadForm'));

                    return fetch('case_actions.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(response.statusText);
                        }
                        return response.json();
                    })
                    .catch(error => {
                        Swal.showValidationMessage(`فشل الرفع: ${error}`);
                    });
                },
                allowOutsideClick: () => !Swal.isLoading()
            }).then((result) => {
                if (result.isConfirmed && result.value && result.value.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'تم الرفع!',
                        text: result.value.message,
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#c9a227'
                    }).then(() => {
                        window.location.reload();
                    });
                } else if (result.isConfirmed && result.value && !result.value.success) {
                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ',
                        text: result.value.message,
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#d3504a'
                    });
                }
            });
        }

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
        });
        const sidebar = document.getElementById('sidebar');
        const toggleBtn = document.getElementById('toggleSidebar');

        toggleBtn.style.display = 'inline-flex';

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
    </script>
</body>
</html>