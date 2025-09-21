<?php
session_start();
require_once 'includes/db.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Redirect admin users to their specific dashboard
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
    header("Location: admin/dashboard.php");
    exit();
}

// Get logged-in user info
$user_name = $_SESSION['user_name'] ?? '';
$user_role = $_SESSION['user_role'] ?? '';

// Sidebar stats
$stats = [
    'active_cases' => 0,
    'clients' => 0,
    'files' => 0,
];
try {
    $stats['active_cases'] = (int)($pdo->query("SELECT COUNT(*) FROM cases WHERE status = 'مستمرة'")->fetchColumn() ?: 0);
    $stats['clients'] = (int)($pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn() ?: 0);
    $stmt_files = $pdo->prepare("SELECT COUNT(*) FROM files WHERE user_id = ?");
    $stmt_files->execute([$_SESSION['user_id']]);
    $stats['files'] = (int)($stmt_files->fetchColumn() ?: 0);
} catch (PDOException $e) {}

// Data for selects
try {
    $clients_list = $pdo->query("SELECT client_id, name FROM clients ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $clients_list = []; }

try {
    $cases_list = $pdo->query("SELECT case_id, case_number FROM cases ORDER BY case_number ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $cases_list = []; }

// Transactions list
try {
    $transactions = $pdo->query("
        SELECT t.*, c.name AS client_name, ca.case_number
        FROM transactions t
        LEFT JOIN clients c ON t.client_id = c.client_id
        LEFT JOIN cases ca ON t.case_id = ca.case_id
        ORDER BY t.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $transactions = []; }

// Invoices list
try {
    $invoices = $pdo->query("
        SELECT i.*, c.name AS client_name, ca.case_number
        FROM invoices i
        LEFT JOIN clients c ON i.client_id = c.client_id
        LEFT JOIN cases ca ON i.case_id = ca.case_id
        ORDER BY i.issue_date DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $invoices = []; }

// Totals
try {
    $total_income  = (float)($pdo->query("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = 'income'")->fetchColumn() ?: 0);
    $total_expense = (float)($pdo->query("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = 'expense'")->fetchColumn() ?: 0);
} catch (PDOException $e) { $total_income = 0; $total_expense = 0; }
$net_total = $total_income - $total_expense;

function money_fmt($n) {
    return number_format((float)$n, 2) . ' ر.س';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>المالية - نظام الأفوكاتو</title>
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <style>
        :root {
            --brown-900:#3a271d; --brown-800:#4a3124; --brown-700:#5c3d2e; --brown-600:#704b38; --brown-500:#896047; --brown-400:#a97959; --brown-300:#c69676; --brown-200:#e2c4ab; --brown-100:#f4e6d7;
            --gold-600:#b7901f; --gold-500:#c9a227; --gold-400:#d9b54d; --gold-300:#e6c875;
            --accent:#c9a227; --success:#3fa872; --danger:#d3504a; --warning:#d1a540; --info:#5c81d9;
            --bg-light:#f9f6f2; --bg-alt:#f3ece6; --bg-card:#ffffff; --bg-soft:#f8f2ec;
            --border:#eadfd6; --text:#2e1e16; --text-soft:#6d5648;
            --bg-dark:#181310; --bg-dark-alt:#201a16; --bg-card-dark:#241d18; --border-dark:#3d3027; --text-dark:#f4e6d7; --text-dark-soft:#c9b6a7;
        }
        body { font-family: 'Almarai', sans-serif; background: var(--bg-light); color: var(--text); transition: background .35s, color .35s; min-height: 100vh; }
        body.dark { background: linear-gradient(145deg,var(--bg-dark) 0%,var(--bg-dark-alt) 100%); color: var(--text-dark); }

        /* Sidebar: تدرج أغمق وتباين أعلى */
        .sidebar {
            width: 260px;
            background: linear-gradient(165deg, var(--brown-900) 0%, var(--brown-800) 40%, var(--brown-700) 100%);
            color:#f9f3ed;
            position: fixed; top:0; right:0; bottom:0; z-index:60;
            display:flex; flex-direction:column;
            box-shadow:-6px 0 22px -8px rgba(0,0,0,.45);
            backdrop-filter:blur(6px);
            transition:transform .45s cubic-bezier(.68,-0.4,.32,1.2), opacity .35s;
        }
        .sidebar-header { padding:1.4rem 1.4rem 1rem; border-bottom:1px solid rgba(255,255,255,.08); }
        .sidebar.closed { transform:translateX(110%); opacity:0; pointer-events:none; }

        .nav-group-title { font-size:.65rem; letter-spacing:.08em; opacity:.75; margin:.75rem 1.25rem .4rem; font-weight:800; }
        .nav-item { display:flex; align-items:center; gap:.9rem; padding:.75rem 1.1rem; margin:.25rem .6rem; font-size:.9rem; border-radius:10px; position:relative; font-weight:600; color:#f2e8df; transition:background .25s, transform .25s, color .25s; }
        .nav-item .count-badge { margin-right:auto; background:rgba(255,255,255,.15); padding:.15rem .6rem; font-size:.65rem; border-radius:1rem; font-weight:700; }
        .nav-item i { font-size:.95rem; width:22px; text-align:center; opacity:.9; }
        .nav-item:hover { background:rgba(201,162,39,.15); transform:translateX(-4px); color:#fff; }
        .nav-item.active { background:linear-gradient(115deg,var(--gold-500), var(--gold-300)); color:#2f2116; font-weight:800; box-shadow:0 6px 14px -6px rgba(201,162,39,.5); }

        .user-panel { padding:1rem 1.1rem; border-top:1px solid rgba(255,255,255,.08); background:linear-gradient(180deg,rgba(255,255,255,.04),rgba(255,255,255,.02)); }
        .user-avatar { width:46px; height:46px; border-radius:50%; border:2px solid var(--gold-400); object-fit:cover; box-shadow:0 0 0 3px rgba(0,0,0,.25); position:relative; }

        .main-wrapper { padding-right:260px; transition:padding-right .45s; }
        .sidebar.closed + .main-wrapper { padding-right:0; }

        .app-header { position:sticky; top:0; backdrop-filter:blur(10px); z-index:50; background:rgba(255,255,255,.78); border-bottom:1px solid var(--border); transition:background .35s, border-color .35s; }
        body.dark .app-header { background:rgba(32,26,22,.72); border-color:var(--border-dark); }

        .btn { display:inline-flex; align-items:center; gap:.45rem; padding:.65rem 1.1rem; border-radius:10px; font-size:.8rem; font-weight:700; cursor:pointer; transition:.25s; position:relative; overflow:hidden; }
        .btn-outline { background:transparent; color:var(--brown-700); border:1px solid var(--brown-300); }
        body.dark .btn-outline { color:var(--gold-300); border-color:var(--brown-500); }
        .btn-outline:hover { background:var(--brown-100); }
        body.dark .btn-outline:hover { background:var(--brown-700); }

        /* زر إضافة معاملة: ذهبي واضح مع فوكس */
        .btn-accent {
            background: linear-gradient(125deg, var(--gold-500), var(--gold-300));
            color: #2e1e16; /* تباين أفضل فوق الذهبي */
            border: 1px solid rgba(0,0,0,.06);
            box-shadow: 0 8px 18px -10px rgba(201,162,39,.7);
        }
        .btn-accent:hover { filter: brightness(1.02); transform: translateY(-2px); box-shadow: 0 12px 22px -10px rgba(201,162,39,.75); }
        .btn-accent:focus { outline: none; box-shadow: 0 0 0 3px rgba(201,162,39,.35); }
        
        .btn-invoice {
            background: linear-gradient(125deg, var(--brown-700), var(--brown-500));
            color: #fff;
        }

        .card { background:var(--bg-card); border:1px solid var(--border); border-radius:18px; padding:1.25rem 1.35rem; box-shadow:0 4px 16px -6px rgba(0,0,0,.12); position:relative; overflow:hidden; transition:background .35s, border-color .35s, transform .35s, box-shadow .35s; }
        body.dark .card { background:linear-gradient(160deg,var(--bg-card-dark),var(--bg-dark-alt)); border-color:var(--border-dark); box-shadow:0 4px 18px -4px rgba(0,0,0,.5); }
        .card:hover { transform:translateY(-4px); box-shadow:0 10px 26px -6px rgba(0,0,0,.18); }

        .stat { display:flex; align-items:center; justify-content:space-between; padding:1rem 1.2rem; border-radius:14px; border:1px solid var(--border); background:var(--bg-card); }
        body.dark .stat { border-color:var(--border-dark); background:linear-gradient(160deg,var(--bg-card-dark),var(--bg-dark-alt)); }

        .badge { display:inline-flex; align-items:center; padding:.3rem .65rem; font-size:.65rem; font-weight:700; border-radius:10px; letter-spacing:.5px; }
        .badge-income { background:#2f9e62; color:#fff; }
        .badge-expense { background:#d3504a; color:#fff; }
        .badge-paid { background:var(--success); color:#fff; }
        .badge-unpaid { background:var(--danger); color:#fff; }
        .badge-draft { background:var(--warning); color:#2d1f11; }
        .badge-overdue { background:var(--danger); color:#fff; }


        table { width:100%; border-collapse:separate; border-spacing:0; }
        thead th { font-size:.72rem; text-transform:uppercase; letter-spacing:.08em; font-weight:700; padding:.85rem .9rem; color:var(--brown-600); background:var(--bg-soft); border-bottom:1px solid var(--border); }
        body.dark thead th { background:#2b241f; color:var(--gold-300); border-color:var(--border-dark); }
        tbody td { padding:.95rem .9rem; font-size:.83rem; border-bottom:1px solid var(--border); }
        body.dark tbody td { border-color:var(--border-dark); }

        /* Hover للمعاملات: إبراز ذهبي وحد أيمن في RTL */
        #txTable tbody tr { transition: background .22s ease, border-color .22s ease; border-right: 3px solid transparent; }
        #txTable tbody tr:hover { background: rgba(201,162,39,.12) !important; border-right-color: var(--gold-500); }
        body.dark #txTable tbody tr:hover { background: rgba(201,162,39,.18) !important; }

        #invoiceTable tbody tr { transition: background .22s ease, border-color .22s ease; border-right: 3px solid transparent; }
        #invoiceTable tbody tr:hover { background: rgba(92,61,46,.12) !important; border-right-color: var(--brown-700); }
        body.dark #invoiceTable tbody tr:hover { background: rgba(92,61,46,.18) !important; }


        .search-wrap { position:relative; }
        .search-wrap input { background:var(--bg-soft); border:1px solid var(--border); padding:.65rem .9rem .65rem 2.1rem; border-radius:12px; font-size:.8rem; outline:none; width:250px; transition:.3s; }
        body.dark .search-wrap input { background:#2c241f; border-color:#3d3027; color:var(--text-dark); }
        .search-wrap input:focus { border-color:var(--gold-400); box-shadow:0 0 0 3px rgba(201,162,39,.25); }
        .search-wrap i { position:absolute; top:50%;left:12px; transform:translateY(-50%); color:var(--brown-500); font-size:.85rem; }
        body.dark .search-wrap i { color:var(--gold-400); }

        .theme-switch { position:relative; width:50px;height:26px; }
        .theme-switch input { opacity:0;width:0;height:0; }
        .theme-slider { position:absolute; inset:0; cursor:pointer; background:var(--brown-200); border:1px solid var(--brown-400); border-radius:30px; transition:.5s; }
        body.dark .theme-slider { background:#3d3027; border-color:#5c4639; }
        .theme-slider:before { content:""; position:absolute; width:20px; height:20px; background:linear-gradient(140deg,var(--brown-700),var(--brown-500)); border-radius:50%; top:2px; right:3px; transition:.5s; box-shadow:0 2px 6px rgba(0,0,0,.4); }
        input:checked + .theme-slider:before { transform:translateX(-22px); background:linear-gradient(140deg,var(--gold-500),var(--gold-300)); }

        .dot { position:absolute; top:-3px; right:-3px; width:12px; height:12px; background:linear-gradient(120deg,var(--danger),#ff7d75); border-radius:50%; box-shadow:0 0 0 0 rgba(211,80,74,.5); animation:ping 1.8s infinite; }

        /* ===== Scrollbars (Global + Sidebar + Tables) ===== */
        html::-webkit-scrollbar, body::-webkit-scrollbar { width:12px; height:12px; }
        html::-webkit-scrollbar-track, body::-webkit-scrollbar-track { background:var(--bg-soft); }
        html::-webkit-scrollbar-thumb, body::-webkit-scrollbar-thumb {
            background:linear-gradient(180deg,var(--brown-600),var(--brown-500));
            border-radius:10px; border:2px solid var(--bg-soft); background-clip:padding-box;
        }
        body.dark ::-webkit-scrollbar-track { background:#241d18; }
        body.dark ::-webkit-scrollbar-thumb { background:linear-gradient(180deg,var(--brown-600),var(--brown-700)); border-color:#241d18; }
        html, body { scrollbar-width:thin; scrollbar-color:var(--brown-500) var(--bg-soft); }
        body.dark { scrollbar-color:var(--brown-600) #241d18; }

        .sidebar nav::-webkit-scrollbar { width:10px; }
        .sidebar nav::-webkit-scrollbar-track { background:rgba(255,255,255,0.08); border-radius:10px; }
        .sidebar nav::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, var(--gold-500), var(--gold-300));
            border-radius: 10px;
            border: 2px solid rgba(255,255,255,0.08);
            background-clip: padding-box;
        }
        .sidebar nav::-webkit-scrollbar-thumb:hover { background: linear-gradient(180deg, var(--gold-400), var(--gold-300)); }
        .sidebar nav { scrollbar-width: thin; scrollbar-color: var(--gold-500) rgba(255,255,255,0.08); }

        .card .overflow-x-auto::-webkit-scrollbar { height:10px; }
        .card .overflow-x-auto::-webkit-scrollbar-track { background:var(--bg-soft); border-radius:10px; }
        .card .overflow-x-auto::-webkit-scrollbar-thumb {
            background:linear-gradient(90deg,var(--brown-600),var(--brown-500));
            border-radius:10px; border:2px solid var(--bg-soft); background-clip:padding-box;
        }
        body.dark .card .overflow-x-auto::-webkit-scrollbar-track { background:#241d18; }
        body.dark .card .overflow-x-auto::-webkit-scrollbar-thumb { background:linear-gradient(90deg,var(--brown-600),var(--brown-700)); border-color:#241d18; }

        /* SweetAlert2 theme (مطابقة إضافة قضية) */
        .swal2-popup {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 18px;
            box-shadow: 0 4px 16px -6px rgba(0,0,0,.12);
        }
        body.dark .swal2-popup {
            background: linear-gradient(160deg, var(--bg-card-dark), var(--bg-dark-alt));
            border-color: var(--border-dark);
            box-shadow: 0 4px 18px -4px rgba(0,0,0,.5);
        }
        .swal2-title { color: var(--text) !important; }
        body.dark .swal2-title { color: var(--text-dark) !important; }
        .swal2-html-container { color: var(--text-soft) !important; text-align: right !important; }
        body.dark .swal2-html-container { color: var(--text-dark-soft) !important; }
        .swal2-actions button { transition: transform .25s !important; }
        .swal2-actions button:hover { transform: translateY(-2px) !important; }

        .swal2-input-custom, .swal2-select-custom, .swal2-textarea-custom {
            width: 100% !important; padding: 0.75rem 1rem !important; border-radius: 12px !important;
            font-size: 0.9rem !important; border: 1px solid var(--border) !important;
            background-color: var(--bg-soft) !important; color: var(--text) !important;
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
        .swal2-label-custom {
            display: block !important; font-size: 0.9rem !important; font-weight: 500 !important;
            color: var(--text-soft) !important; margin-bottom: 0.25rem !important; text-align: right !important;
        }
        body.dark .swal2-label-custom { color: var(--text-dark-soft) !important; }

        @media (max-width: 1150px) {
            .main-wrapper { padding-right:0; }
            .sidebar { transform:translateX(110%); opacity:0; }
            .sidebar.open { transform:translateX(0); opacity:1; pointer-events:auto; }
            body.sidebar-open { overflow:hidden; }
            body.sidebar-open:before { content:""; position:fixed; inset:0; backdrop-filter:blur(3px); background:rgba(0,0,0,.35); z-index:40; animation:fadeIn .35s; }
        }
        .toggle-btn { display:none; }
        .mobile-header-toggle { display: inline-flex; cursor: pointer; }
        @media (min-width: 1151px) {
            .toggle-btn { display: inline-flex; }
            .sidebar { transform: translateX(0); opacity: 1; pointer-events: auto; }
            .sidebar.closed { transform: translateX(110%); opacity: 0; }
            .main-wrapper.sidebar-open { padding-right: 0; }
        }
        @media (max-width: 620px) { .search-wrap input { width:170px; } }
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
                        <h2 class="text-xl md:text-2xl font-extrabold text-gradient">المالية</h2>
                        <p class="text-xs md:text-sm text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
                            إدارة المعاملات المالية للملفات والعملاء
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-5 flex-wrap">
                    <div class="search-wrap">
                        <input type="text" id="searchInput" placeholder="بحث عن معاملة / عميل..." aria-label="بحث" oninput="filterTransactions(); filterInvoices();" />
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

        <main class="p-5 sm:p-8 space-y-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="stat">
                    <div>
                        <div class="text-sm opacity-70">إجمالي الإيرادات</div>
                        <div class="text-lg font-extrabold mt-1 text-green-700"><?php echo money_fmt($total_income); ?></div>
                    </div>
                    <i class="fas fa-arrow-trend-up text-green-600 text-2xl"></i>
                </div>
                <div class="stat">
                    <div>
                        <div class="text-sm opacity-70">إجمالي المصروفات</div>
                        <div class="text-lg font-extrabold mt-1 text-red-700"><?php echo money_fmt($total_expense); ?></div>
                    </div>
                    <i class="fas fa-arrow-trend-down text-red-600 text-2xl"></i>
                </div>
                <div class="stat">
                    <div>
                        <div class="text-sm opacity-70">الصافي</div>
                        <div class="text-lg font-extrabold mt-1 <?php echo $net_total>=0?'text-green-700':'text-red-700'; ?>">
                            <?php echo money_fmt($net_total); ?>
                        </div>
                    </div>
                    <i class="fas fa-scale-balanced text-brown-600 text-2xl"></i>
                </div>
            </div>

            <div class="flex flex-wrap gap-4 justify-between items-center">
                <h3 class="text-xl font-bold">الفواتير</h3>
                <button class="btn btn-invoice text-xs" onclick="addInvoice()">
                    <i class="fas fa-file-invoice-dollar ml-2"></i> إضافة فاتورة جديدة
                </button>
            </div>

            <div class="card p-6">
                <div class="overflow-x-auto">
                    <table class="w-full" id="invoiceTable">
                        <thead>
                            <tr class="text-right">
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">رقم الفاتورة</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">العميل</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">رقم القضية</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">المبلغ</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">تاريخ الاستحقاق</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">الحالة</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($invoices)): ?>
                                <tr><td colspan="7" class="text-center text-[var(--text-soft)] py-4">لا توجد فواتير حتى الآن.</td></tr>
                            <?php else: ?>
                                <?php foreach ($invoices as $i): ?>
                                    <tr class="transition-colors">
                                        <td class="py-3 px-4 text-sm font-semibold"><?php echo htmlspecialchars($i['invoice_number']); ?></td>
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($i['client_name'] ?? ''); ?></td>
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($i['case_number'] ?? ''); ?></td>
                                        <td class="py-3 px-4 text-sm font-bold"><?php echo money_fmt($i['amount']); ?></td>
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($i['due_date']); ?></td>
                                        <td class="py-3 px-4 text-sm">
                                            <?php
                                                $badge_class = 'badge-draft';
                                                if ($i['status'] === 'مدفوع') $badge_class = 'badge-paid';
                                                elseif ($i['status'] === 'متأخر') $badge_class = 'badge-overdue';
                                                elseif ($i['status'] === 'مرسل') $badge_class = 'badge-unpaid';
                                            ?>
                                            <span class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($i['status']); ?></span>
                                        </td>
                                        <td class="py-3 px-4">
                                            <div class="flex gap-3">
                                                <button class="text-[var(--brown-500)] hover:text-[var(--brown-700)] dark:text-[var(--gold-300)] dark:hover:text-[var(--gold-500)] transition-colors" title="عرض" onclick="viewInvoice(<?php echo (int)$i['id']; ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button class="text-[var(--success)] hover:opacity-70" title="تعديل" onclick='editInvoice(<?php echo json_encode($i, JSON_UNESCAPED_UNICODE); ?>)'>
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="text-[var(--danger)] hover:opacity-70" title="حذف" onclick="deleteInvoice(<?php echo (int)$i['id']; ?>)">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-wrap gap-4 justify-between items-center">
                <h3 class="text-xl font-bold">المعاملات المالية</h3>
                <button class="btn btn-accent text-xs" onclick="addTransaction()">
                    <i class="fas fa-plus ml-2"></i> إضافة معاملة
                </button>
            </div>

            <div class="card p-6">
                <div class="overflow-x-auto">
                    <table class="w-full" id="txTable">
                        <thead>
                            <tr class="text-right">
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">التاريخ</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">العميل</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">رقم القضية</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">النوع</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">المبلغ</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">طريقة الدفع</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">ملاحظات</th>
                                <th class="py-3 px-4 font-semibold text-xs uppercase tracking-wider">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr><td colspan="8" class="text-center text-[var(--text-soft)] py-4">لا توجد معاملات حتى الآن.</td></tr>
                            <?php else: ?>
                                <?php foreach ($transactions as $t): ?>
                                    <tr class="transition-colors">
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($t['created_at']); ?></td>
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($t['client_name'] ?? ''); ?></td>
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($t['case_number'] ?? ''); ?></td>
                                        <td class="py-3 px-4 text-sm">
                                            <?php if (($t['type'] ?? '') === 'income'): ?>
                                                <span class="badge badge-income">إيراد</span>
                                            <?php else: ?>
                                                <span class="badge badge-expense">مصروف</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 px-4 text-sm font-bold"><?php echo money_fmt($t['amount']); ?></td>
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($t['payment_method'] ?? ''); ?></td>
                                        <td class="py-3 px-4 text-sm"><?php echo htmlspecialchars($t['notes'] ?? ''); ?></td>
                                        <td class="py-3 px-4">
                                            <div class="flex gap-3">
                                                <button class="text-[var(--info)] hover:opacity-70" title="تعديل"
                                                    onclick='editTransaction(<?php echo json_encode([
                                                        "transaction_id" => (int)$t["transaction_id"],
                                                        "client_id" => (int)($t["client_id"] ?? 0),
                                                        "case_id" => (int)($t["case_id"] ?? 0),
                                                        "type" => $t["type"],
                                                        "amount" => (float)$t["amount"],
                                                        "payment_method" => $t["payment_method"],
                                                        "notes" => $t["notes"]
                                                    ], JSON_UNESCAPED_UNICODE); ?>)'>
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="text-[var(--danger)] hover:opacity-70" title="حذف"
                                                    onclick="deleteTransaction(<?php echo (int)$t['transaction_id']; ?>)">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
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
        });

        // Sidebar toggle
        const sidebar = document.getElementById('sidebar');
        const toggleBtn = document.getElementById('toggleSidebar');
        toggleBtn.style.display = 'inline-flex';
        function openSidebar() { sidebar.classList.add('open'); sidebar.classList.remove('closed'); toggleBtn.setAttribute('aria-expanded','true'); body.classList.add('sidebar-open'); }
        function closeSidebar() { sidebar.classList.remove('open'); sidebar.classList.add('closed'); toggleBtn.setAttribute('aria-expanded','false'); body.classList.remove('sidebar-open'); }
        toggleBtn.addEventListener('click', () => { const isOpen = sidebar.classList.contains('open'); isOpen ? closeSidebar() : openSidebar(); });
        document.addEventListener('click', (e) => { if (window.innerWidth <= 1150) { if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) { if (sidebar.classList.contains('open')) closeSidebar(); } }});
        document.addEventListener('keyup',(e)=>{ if(e.key==='Escape' && sidebar.classList.contains('open')){ closeSidebar(); }});
        document.getElementById('year').textContent = new Date().getFullYear();

        // Filter table by search
        function filterTransactions() {
            const q = (document.getElementById('searchInput').value || '').toLowerCase();
            const rows = document.querySelectorAll('#txTable tbody tr');
            rows.forEach(r => {
                const text = r.innerText.toLowerCase();
                r.style.display = text.includes(q) ? '' : 'none';
            });
        }
        
        function filterInvoices() {
            const q = (document.getElementById('searchInput').value || '').toLowerCase();
            const rows = document.querySelectorAll('#invoiceTable tbody tr');
            rows.forEach(r => {
                const text = r.innerText.toLowerCase();
                r.style.display = text.includes(q) ? '' : 'none';
            });
        }
        document.getElementById('searchInput').addEventListener('input', () => {
            filterTransactions();
            filterInvoices();
        });


        // SweetAlert actions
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
                if (result.isConfirmed) window.location.href = 'logout.php';
            });
        }
        window.confirmLogout = confirmLogout;

        // إضافة معاملة (مطابقة تنسيق إضافة قضية)
        function addTransaction() {
            const clients = <?php echo json_encode($clients_list, JSON_UNESCAPED_UNICODE); ?>;
            const casesList = <?php echo json_encode($cases_list, JSON_UNESCAPED_UNICODE); ?>;
            const clientOptions = ['<option value="" selected>بدون</option>'].concat(
                (clients||[]).map(c => `<option value="${c.client_id}">${c.name}</option>`)
            ).join('');
            const caseOptions = ['<option value="" selected>بدون</option>'].concat(
                (casesList||[]).map(c => `<option value="${c.case_id}">${c.case_number}</option>`)
            ).join('');

            Swal.fire({
                title: 'إضافة معاملة جديدة',
                html: `
                    <div class="text-right space-y-4">
                        <div>
                            <label class="swal2-label-custom" for="tx_client_id">العميل (اختياري)</label>
                            <select id="tx_client_id" class="swal2-select-custom">
                                ${clientOptions}
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_case_id">رقم القضية (اختياري)</label>
                            <select id="tx_case_id" class="swal2-select-custom">
                                ${caseOptions}
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_type">نوع المعاملة</label>
                            <select id="tx_type" class="swal2-select-custom" required>
                                <option value="income">إيراد</option>
                                <option value="expense">مصروف</option>
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_amount">المبلغ</label>
                            <input type="number" step="0.01" min="0.01" id="tx_amount" class="swal2-input-custom" placeholder="0.00" required>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_method">طريقة الدفع</label>
                            <select id="tx_method" class="swal2-select-custom" required>
                                <option value="نقدي">نقدي</option>
                                <option value="تحويل بنكي">تحويل بنكي</option>
                                <option value="بطاقة">بطاقة</option>
                                <option value="شيك">شيك</option>
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_notes">ملاحظات (اختياري)</label>
                            <textarea id="tx_notes" class="swal2-textarea-custom" rows="3" placeholder="اكتب ملاحظاتك هنا..."></textarea>
                        </div>
                    </div>
                `,
                showCancelButton: true,
                confirmButtonText: 'إضافة',
                cancelButtonText: 'إلغاء',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    const popup = Swal.getPopup();
                    const payload = {
                        action: 'add_transaction',
                        client_id: popup.querySelector('#tx_client_id').value,
                        case_id: popup.querySelector('#tx_case_id').value,
                        type: popup.querySelector('#tx_type').value,
                        amount: popup.querySelector('#tx_amount').value,
                        payment_method: popup.querySelector('#tx_method').value,
                        notes: popup.querySelector('#tx_notes').value
                    };

                    if (!payload.type || !payload.amount || parseFloat(payload.amount) <= 0 || !payload.payment_method) {
                        Swal.showValidationMessage('الرجاء تعبئة جميع الحقول المطلوبة بشكل صحيح.');
                        return false;
                    }

                    const formData = new FormData();
                    Object.entries(payload).forEach(([k,v]) => formData.append(k, v));

                    return fetch('case_actions.php', { method:'POST', body: formData })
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
                    Swal.fire({
                        icon: 'success',
                        title: 'تم الإضافة!',
                        text: result.value.message || 'تمت إضافة المعاملة بنجاح.',
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#c9a227'
                    }).then(() => window.location.reload());
                } else if (result.isConfirmed && result.value && !result.value.success) {
                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ',
                        text: result.value.message || 'تعذر إضافة المعاملة.',
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#d3504a'
                    });
                }
            });
        }

        function editTransaction(tx) {
            const clients = <?php echo json_encode($clients_list, JSON_UNESCAPED_UNICODE); ?>;
            const casesList = <?php echo json_encode($cases_list, JSON_UNESCAPED_UNICODE); ?>;
            const clientOptions = ['<option value="">بدون</option>'].concat(
                (clients||[]).map(c => `<option value="${c.client_id}" ${String(c.client_id)===String(tx.client_id)?'selected':''}>${c.name}</option>`)
            ).join('');
            const caseOptions = ['<option value="">بدون</option>'].concat(
                (casesList||[]).map(c => `<option value="${c.case_id}" ${String(c.case_id)===String(tx.case_id)?'selected':''}>${c.case_number}</option>`)
            ).join('');

            Swal.fire({
                title: 'تعديل معاملة',
                html: `
                    <div class="text-right space-y-4">
                        <input type="hidden" id="tx_id_edit" value="${tx.transaction_id}">
                        <div>
                            <label class="swal2-label-custom" for="tx_client_id_edit">العميل (اختياري)</label>
                            <select id="tx_client_id_edit" class="swal2-select-custom">${clientOptions}</select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_case_id_edit">رقم القضية (اختياري)</label>
                            <select id="tx_case_id_edit" class="swal2-select-custom">${caseOptions}</select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_type_edit">نوع المعاملة</label>
                            <select id="tx_type_edit" class="swal2-select-custom" required>
                                <option value="income" ${tx.type==='income'?'selected':''}>إيراد</option>
                                <option value="expense" ${tx.type==='expense'?'selected':''}>مصروف</option>
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_amount_edit">المبلغ</label>
                            <input type="number" step="0.01" min="0.01" id="tx_amount_edit" class="swal2-input-custom" required value="${tx.amount}">
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_method_edit">طريقة الدفع</label>
                            <select id="tx_method_edit" class="swal2-select-custom" required>
                                <option value="نقدي" ${tx.payment_method==='نقدي'?'selected':''}>نقدي</option>
                                <option value="تحويل بنكي" ${tx.payment_method==='تحويل بنكي'?'selected':''}>تحويل بنكي</option>
                                <option value="بطاقة" ${tx.payment_method==='بطاقة'?'selected':''}>بطاقة</option>
                                <option value="شيك" ${tx.payment_method==='شيك'?'selected':''}>شيك</option>
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="tx_notes_edit">ملاحظات (اختياري)</label>
                            <textarea id="tx_notes_edit" class="swal2-textarea-custom" rows="3">${tx.notes||''}</textarea>
                        </div>
                    </div>
                `,
                showCancelButton: true,
                confirmButtonText: 'تحديث',
                cancelButtonText: 'إلغاء',
                showLoaderOnConfirm: true,
                focusConfirm: false,
                preConfirm: () => {
                    const popup = Swal.getPopup();
                    const payload = {
                        action: 'edit_transaction',
                        transaction_id: popup.querySelector('#tx_id_edit').value,
                        client_id: popup.querySelector('#tx_client_id_edit').value,
                        case_id: popup.querySelector('#tx_case_id_edit').value,
                        type: popup.querySelector('#tx_type_edit').value,
                        amount: popup.querySelector('#tx_amount_edit').value,
                        payment_method: popup.querySelector('#tx_method_edit').value,
                        notes: popup.querySelector('#tx_notes_edit').value
                    };
                    if (!payload.amount || parseFloat(payload.amount) <= 0) {
                        Swal.showValidationMessage('أدخل مبلغًا صحيحًا.');
                        return false;
                    }
                    const fd = new FormData(); Object.entries(payload).forEach(([k,v])=> fd.append(k, v));
                    return fetch('case_actions.php', { method:'POST', body: fd })
                        .then(r => r.json())
                        .catch(err => Swal.showValidationMessage('فشل التحديث: ' + err));
                },
                allowOutsideClick: () => !Swal.isLoading()
            }).then(res => {
                if (res.isConfirmed && res.value && res.value.success) {
                    Swal.fire({
                        icon:'success',
                        title:'تم التحديث!',
                        text: res.value.message,
                        confirmButtonText:'حسناً',
                        confirmButtonColor:'#c9a227'
                    }).then(()=>location.reload());
                } else if (res.isConfirmed && res.value) {
                    Swal.fire({
                        icon:'error',
                        title:'خطأ',
                        text: res.value.message,
                        confirmButtonText:'حسناً',
                        confirmButtonColor:'#d3504a'
                    });
                }
            });
        }

        function deleteTransaction(id) {
            Swal.fire({
                title: 'حذف المعاملة؟',
                text: 'سيتم حذف هذه المعاملة نهائياً',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'نعم، حذف',
                cancelButtonText: 'إلغاء',
                confirmButtonColor: '#d3504a',
                cancelButtonColor: '#c9a227',
                reverseButtons: true
            }).then(res => {
                if (res.isConfirmed) {
                    const fd = new FormData();
                    fd.append('action', 'delete_transaction');
                    fd.append('transaction_id', id);
                    fetch('case_actions.php', { method: 'POST', body: fd })
                        .then(r=>r.json())
                        .then(data=>{
                            if (data.success) Swal.fire('تم!', data.message, 'success').then(()=>location.reload());
                            else Swal.fire('خطأ', data.message, 'error');
                        })
                        .catch(()=> Swal.fire('خطأ', 'فشل حذف المعاملة.', 'error'));
                }
            });
        }
        
        function viewInvoice(invoiceId) {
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
                body: `action=get_invoice_details&invoice_id=${invoiceId}`
            })
            .then(response => response.json())
            .then(data => {
                Swal.close();
                if (data.success) {
                    const i = data.invoice || {};
                    let invoiceHtml = `
                        <div class="text-right space-y-2 text-sm leading-relaxed">
                            <p><strong>رقم الفاتورة:</strong> ${i.invoice_number}</p>
                            <p><strong>العميل:</strong> ${i.client_name || 'غير محدد'}</p>
                            <p><strong>القضية:</strong> ${i.case_number || 'غير محدد'}</p>
                            <p><strong>المبلغ:</strong> ${i.amount} ر.س</p>
                            <p><strong>تاريخ الإصدار:</strong> ${i.issue_date}</p>
                            <p><strong>تاريخ الاستحقاق:</strong> ${i.due_date}</p>
                            <p><strong>الحالة:</strong> <span class="badge ${i.status === 'مدفوع' ? 'badge-paid' : i.status === 'متأخر' ? 'badge-overdue' : 'badge-unpaid'}">${i.status}</span></p>
                            <p><strong>ملاحظات:</strong> ${i.notes || 'لا يوجد'}</p>
                        </div>
                    `;

                    Swal.fire({
                        title: `تفاصيل الفاتورة #${i.invoice_number}`,
                        html: invoiceHtml,
                        confirmButtonText: 'إغلاق',
                        confirmButtonColor: '#c9a227',
                        background: document.body.classList.contains('dark') ? '#2c241f' : '#fff',
                        color: document.body.classList.contains('dark') ? '#f4e6d7' : '#2e1e16'
                    });
                } else {
                    Swal.fire('خطأ', data.message, 'error');
                }
            })
            .catch(() => {
                Swal.close();
                Swal.fire('خطأ', 'فشل تحميل تفاصيل الفاتورة.', 'error');
            });
        }
        window.viewInvoice = viewInvoice;

        function addInvoice() {
            const clients = <?php echo json_encode($clients_list, JSON_UNESCAPED_UNICODE); ?>;
            const casesList = <?php echo json_encode($cases_list, JSON_UNESCAPED_UNICODE); ?>;
            const clientOptions = ['<option value="" selected>اختر عميل</option>'].concat(
                (clients||[]).map(c => `<option value="${c.client_id}">${c.name}</option>`)
            ).join('');
            const caseOptions = ['<option value="" selected>بدون</option>'].concat(
                (casesList||[]).map(c => `<option value="${c.case_id}">${c.case_number}</option>`)
            ).join('');

            Swal.fire({
                title: 'إضافة فاتورة جديدة',
                html: `
                    <div class="text-right space-y-4">
                        <div>
                            <label class="swal2-label-custom" for="invoice_number">رقم الفاتورة</label>
                            <input type="text" id="invoice_number" class="swal2-input-custom" required>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_client_id">العميل</label>
                            <select id="invoice_client_id" class="swal2-select-custom" required>
                                ${clientOptions}
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_case_id">رقم القضية (اختياري)</label>
                            <select id="invoice_case_id" class="swal2-select-custom">
                                ${caseOptions}
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_amount">المبلغ</label>
                            <input type="number" step="0.01" min="0.01" id="invoice_amount" class="swal2-input-custom" placeholder="0.00" required>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_issue_date">تاريخ الإصدار</label>
                            <input type="date" id="invoice_issue_date" class="swal2-input-custom" value="${new Date().toISOString().slice(0, 10)}" required>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_due_date">تاريخ الاستحقاق</label>
                            <input type="date" id="invoice_due_date" class="swal2-input-custom" required>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_status">الحالة</label>
                            <select id="invoice_status" class="swal2-select-custom" required>
                                <option value="مسودة" selected>مسودة</option>
                                <option value="مرسل">مرسل</option>
                                <option value="مدفوع">مدفوع</option>
                                <option value="متأخر">متأخر</option>
                            </select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_notes">ملاحظات (اختياري)</label>
                            <textarea id="invoice_notes" class="swal2-textarea-custom" rows="3" placeholder="اكتب ملاحظاتك هنا..."></textarea>
                        </div>
                    </div>
                `,
                showCancelButton: true,
                confirmButtonText: 'إضافة',
                cancelButtonText: 'إلغاء',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    const popup = Swal.getPopup();
                    const payload = {
                        action: 'add_invoice',
                        invoice_number: popup.querySelector('#invoice_number').value,
                        client_id: popup.querySelector('#invoice_client_id').value,
                        case_id: popup.querySelector('#invoice_case_id').value,
                        amount: popup.querySelector('#invoice_amount').value,
                        issue_date: popup.querySelector('#invoice_issue_date').value,
                        due_date: popup.querySelector('#invoice_due_date').value,
                        status: popup.querySelector('#invoice_status').value,
                        notes: popup.querySelector('#invoice_notes').value
                    };

                    if (!payload.invoice_number || !payload.client_id || !payload.amount || parseFloat(payload.amount) <= 0 || !payload.issue_date || !payload.due_date || !payload.status) {
                        Swal.showValidationMessage('الرجاء تعبئة جميع الحقول المطلوبة بشكل صحيح.');
                        return false;
                    }

                    const formData = new FormData();
                    Object.entries(payload).forEach(([k,v]) => formData.append(k, v));

                    return fetch('case_actions.php', { method:'POST', body: formData })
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
                    Swal.fire({
                        icon: 'success',
                        title: 'تم الإضافة!',
                        text: result.value.message || 'تمت إضافة الفاتورة بنجاح.',
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#c9a227'
                    }).then(() => window.location.reload());
                } else if (result.isConfirmed && result.value && !result.value.success) {
                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ',
                        text: result.value.message || 'تعذر إضافة الفاتورة.',
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#d3504a'
                    });
                }
            });
        }
        window.addInvoice = addInvoice;

        function editInvoice(invoice) {
            const clients = <?php echo json_encode($clients_list, JSON_UNESCAPED_UNICODE); ?>;
            const casesList = <?php echo json_encode($cases_list, JSON_UNESCAPED_UNICODE); ?>;
            const clientOptions = (clients||[]).map(c => `<option value="${c.client_id}" ${String(c.client_id)===String(invoice.client_id)?'selected':''}>${c.name}</option>`).join('');
            const caseOptions = ['<option value="">بدون</option>'].concat(
                (casesList||[]).map(c => `<option value="${c.case_id}" ${String(c.case_id)===String(invoice.case_id)?'selected':''}>${c.case_number}</option>`)
            ).join('');
            const statusOptions = ['مسودة', 'مرسل', 'مدفوع', 'متأخر'].map(s => `<option value="${s}" ${s===invoice.status?'selected':''}>${s}</option>`).join('');

            Swal.fire({
                title: 'تعديل فاتورة',
                html: `
                    <div class="text-right space-y-4">
                        <input type="hidden" id="invoice_id_edit" value="${invoice.id}">
                        <div>
                            <label class="swal2-label-custom" for="invoice_number_edit">رقم الفاتورة</label>
                            <input type="text" id="invoice_number_edit" class="swal2-input-custom" required value="${invoice.invoice_number}">
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_client_id_edit">العميل</label>
                            <select id="invoice_client_id_edit" class="swal2-select-custom" required>${clientOptions}</select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_case_id_edit">رقم القضية (اختياري)</label>
                            <select id="invoice_case_id_edit" class="swal2-select-custom">${caseOptions}</select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_amount_edit">المبلغ</label>
                            <input type="number" step="0.01" min="0.01" id="invoice_amount_edit" class="swal2-input-custom" required value="${invoice.amount}">
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_issue_date_edit">تاريخ الإصدار</label>
                            <input type="date" id="invoice_issue_date_edit" class="swal2-input-custom" required value="${invoice.issue_date}">
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_due_date_edit">تاريخ الاستحقاق</label>
                            <input type="date" id="invoice_due_date_edit" class="swal2-input-custom" required value="${invoice.due_date}">
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_status_edit">الحالة</label>
                            <select id="invoice_status_edit" class="swal2-select-custom" required>${statusOptions}</select>
                        </div>
                        <div>
                            <label class="swal2-label-custom" for="invoice_notes_edit">ملاحظات (اختياري)</label>
                            <textarea id="invoice_notes_edit" class="swal2-textarea-custom" rows="3">${invoice.notes||''}</textarea>
                        </div>
                    </div>
                `,
                showCancelButton: true,
                confirmButtonText: 'تحديث',
                cancelButtonText: 'إلغاء',
                showLoaderOnConfirm: true,
                focusConfirm: false,
                preConfirm: () => {
                    const popup = Swal.getPopup();
                    const payload = {
                        action: 'edit_invoice',
                        invoice_id: popup.querySelector('#invoice_id_edit').value,
                        invoice_number: popup.querySelector('#invoice_number_edit').value,
                        client_id: popup.querySelector('#invoice_client_id_edit').value,
                        case_id: popup.querySelector('#invoice_case_id_edit').value,
                        amount: popup.querySelector('#invoice_amount_edit').value,
                        issue_date: popup.querySelector('#invoice_issue_date_edit').value,
                        due_date: popup.querySelector('#invoice_due_date_edit').value,
                        status: popup.querySelector('#invoice_status_edit').value,
                        notes: popup.querySelector('#invoice_notes_edit').value
                    };
                    if (!payload.amount || parseFloat(payload.amount) <= 0) {
                        Swal.showValidationMessage('أدخل مبلغًا صحيحًا.');
                        return false;
                    }
                    const fd = new FormData(); Object.entries(payload).forEach(([k,v])=> fd.append(k, v));
                    return fetch('case_actions.php', { method:'POST', body: fd })
                        .then(r => r.json())
                        .catch(err => Swal.showValidationMessage('فشل التحديث: ' + err));
                },
                allowOutsideClick: () => !Swal.isLoading()
            }).then(res => {
                if (res.isConfirmed && res.value && res.value.success) {
                    Swal.fire({
                        icon:'success',
                        title:'تم التحديث!',
                        text: res.value.message,
                        confirmButtonText:'حسناً',
                        confirmButtonColor:'#c9a227'
                    }).then(()=>location.reload());
                } else if (res.isConfirmed && res.value) {
                    Swal.fire({
                        icon:'error',
                        title:'خطأ',
                        text: res.value.message,
                        confirmButtonText:'حسناً',
                        confirmButtonColor:'#d3504a'
                    });
                }
            });
        }
        window.editInvoice = editInvoice;

        function deleteInvoice(id) {
            Swal.fire({
                title: 'حذف الفاتورة؟',
                text: 'سيتم حذف هذه الفاتورة نهائياً',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'نعم، حذف',
                cancelButtonText: 'إلغاء',
                confirmButtonColor: '#d3504a',
                cancelButtonColor: '#c9a227',
                reverseButtons: true
            }).then(res => {
                if (res.isConfirmed) {
                    const fd = new FormData();
                    fd.append('action', 'delete_invoice');
                    fd.append('invoice_id', id);
                    fetch('case_actions.php', { method: 'POST', body: fd })
                        .then(r=>r.json())
                        .then(data=>{
                            if (data.success) Swal.fire('تم!', data.message, 'success').then(()=>location.reload());
                            else Swal.fire('خطأ', data.message, 'error');
                        })
                        .catch(()=> Swal.fire('خطأ', 'فشل حذف الفاتورة.', 'error'));
                }
            });
        }
        window.deleteInvoice = deleteInvoice;
    </script>
</body>
</html>