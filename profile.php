<?php
session_start();
require_once 'includes/db.php';

// 1) Auth checks
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
    header("Location: admin/dashboard.php");
    exit();
}

$user_id   = (int)$_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? '';
$user_role = $_SESSION['user_role'] ?? '';

// 2) Sidebar stats (optional, like other pages)
$stats = ['active_cases' => 0, 'clients' => 0, 'files' => 0];
try {
    $stats['active_cases'] = (int)($pdo->query("SELECT COUNT(*) FROM cases WHERE status = 'مستمرة'")->fetchColumn() ?: 0);
    $stats['clients'] = (int)($pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn() ?: 0);
    $stmt_files = $pdo->prepare("SELECT COUNT(*) FROM files WHERE user_id = ?");
    $stmt_files->execute([$user_id]);
    $stats['files'] = (int)($stmt_files->fetchColumn() ?: 0);
} catch (PDOException $e) {}

// 3) Fetch profile (includes profile_image)
try {
    $stmt = $pdo->prepare("SELECT user_id, name, email, phone, bio, skills, website, twitter, linkedin, github, profile_image, created_at
                           FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $profile = [];
}

// 4) Avatars: if no profile_image, use unknown fallback
$unknown_img = 'assets/img/unknown-user.png'; // ضع الصورة هنا أو استبدل برابط خارجي ثابت
$avatar_raw  = $profile['profile_image'] ?? '';
$avatar_url  = $avatar_raw !== '' ? $avatar_raw : $unknown_img;

// Helpers
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function v($arr,$k,$d=''){ return h($arr[$k] ?? $d); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>الملف الشخصي - نظام الأفوكاتو</title>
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

        /* Sidebar */
        .sidebar {
            width: 260px;
            background: linear-gradient(165deg, var(--brown-900) 0%, var(--brown-800) 40%, var(--brown-700) 100%);
            color:#f9f3ed; position: fixed; top:0; right:0; bottom:0; z-index:60;
            display:flex; flex-direction:column; box-shadow:-6px 0 22px -8px rgba(0,0,0,.45);
            backdrop-filter:blur(6px); transition:transform .45s cubic-bezier(.68,-0.4,.32,1.2), opacity .35s;
        }
        .sidebar-header { padding:1.4rem 1.4rem 1rem; border-bottom:1px solid rgba(255,255,255,.08); }
        .sidebar.closed { transform:translateX(110%); opacity:0; pointer-events:none; }
        .nav-group-title { font-size:.65rem; letter-spacing:.08em; opacity:.75; margin:.75rem 1.25rem .4rem; font-weight:800; }
        .nav-item { display:flex; align-items:center; gap:.9rem; padding:.75rem 1.1rem; margin:.25rem .6rem; font-size:.9rem; border-radius:10px; position:relative; font-weight:600; color:#f2e8df; transition:background .25s, transform .25s, color .25s; }
        .nav-item .count-badge { margin-right:auto; background:rgba(255,255,255,.15); padding:.15rem .6rem; font-size:.65rem; border-radius:1rem; font-weight:700; }
        .nav-item i { font-size:.95rem; width:22px; text-align:center; opacity:.9; }
        .nav-item:hover { background:rgba(201,162,39,.15); transform:translateX(-4px); color:#fff; }
        .nav-item.active { background:linear-gradient(115deg,var(--gold-500), var(--gold-300)); color:#2f2116; font-weight:800; box-shadow:0 6px 14px -6px rgba(201,162,39,.5); }

        .user-avatar { width:46px; height:46px; border-radius:50%; border:2px solid var(--gold-400); object-fit:cover; box-shadow:0 0 0 3px rgba(0,0,0,.25); }

        .main-wrapper { padding-right:260px; transition:padding-right .45s; }
        .sidebar.closed + .main-wrapper { padding-right:0; }

        .app-header { position:sticky; top:0; backdrop-filter:blur(10px); z-index:50; background:rgba(255,255,255,.78); border-bottom:1px solid var(--border); transition:background .35s, border-color .35s; }
        body.dark .app-header { background:rgba(32,26,22,.72); border-color:var(--border-dark); }

        .btn { display:inline-flex; align-items:center; gap:.45rem; padding:.65rem 1.1rem; border-radius:10px; font-size:.8rem; font-weight:700; cursor:pointer; transition:.25s; position:relative; overflow:hidden; }
        .btn-outline { background:transparent; color:var(--brown-700); border:1px solid var(--brown-300); }
        body.dark .btn-outline { color:var(--gold-300); border-color:var(--brown-500); }
        .btn-outline:hover { background:var(--brown-100); }
        body.dark .btn-outline:hover { background:var(--brown-700); }
        .btn-primary { background:linear-gradient(125deg,var(--brown-700),var(--brown-500)); color:#fff; box-shadow:0 4px 12px -4px rgba(92,61,46,.55); }
        .btn-primary:hover { background:linear-gradient(130deg,var(--brown-600),var(--brown-400)); transform:translateY(-2px); }
        .btn-accent { background: linear-gradient(125deg, var(--gold-500), var(--gold-300)); color: #2e1e16; border: 1px solid rgba(0,0,0,.06); box-shadow: 0 8px 18px -10px rgba(201,162,39,.7); }
        .btn-accent:hover { filter: brightness(1.02); transform: translateY(-2px); box-shadow: 0 12px 22px -10px rgba(201,162,39,.75); }

        .card { background:var(--bg-card); border:1px solid var(--border); border-radius:18px; padding:1.25rem 1.35rem; box-shadow:0 4px 16px -6px rgba(0,0,0,.12); }
        body.dark .card { background:linear-gradient(160deg,var(--bg-card-dark),var(--bg-dark-alt)); border-color:var(--border-dark); box-shadow:0 4px 18px -4px rgba(0,0,0,.5); }

        .label { display:block; font-size:.85rem; font-weight:700; color:var(--text-soft); margin-bottom:.35rem; text-align:right; }
        body.dark .label { color:var(--text-dark-soft); }
        .form-input, .form-textarea {
            width:100%; padding:.75rem 1rem; border-radius:12px; font-size:.9rem; border:1px solid var(--border); background-color:var(--bg-soft); color:var(--text); outline:none; transition:all .3s;
        }
        .form-input:focus, .form-textarea:focus { border-color: var(--gold-400); box-shadow: 0 0 0 3px rgba(201, 162, 39, 0.25); background:var(--bg-card); }
        body.dark .form-input, body.dark .form-textarea { background-color: var(--bg-card-dark); border-color: var(--border-dark); color: var(--text-dark); }
        body.dark .form-input:focus, body.dark .form-textarea:focus { background-color: var(--bg-dark); }

        .avatar-wrap { position:relative; width:120px; height:120px; border-radius:50%; overflow:hidden; border:3px solid var(--gold-400); box-shadow:0 6px 20px -8px rgba(0,0,0,.35); }
        .avatar-wrap img { width:100%; height:100%; object-fit:cover; }
        .avatar-edit-btn { position:absolute; bottom:6px; left:6px; background:rgba(0,0,0,.55); color:#fff; border:none; padding:.35rem .5rem; border-radius:8px; font-size:.75rem; cursor:pointer; }
        .avatar-remove-btn { position:absolute; bottom:6px; right:6px; background:rgba(211,80,74,.85); color:#fff; border:none; padding:.35rem .5rem; border-radius:8px; font-size:.75rem; cursor:pointer; }

        .stat { display:flex; align-items:center; justify-content:space-between; padding:1rem 1.2rem; border-radius:14px; border:1px solid var(--border); background:var(--bg-card); }
        body.dark .stat { border-color:var(--border-dark); background:linear-gradient(160deg,var(--bg-card-dark),var(--bg-dark-alt)); }

        @media (max-width: 1150px) { .main-wrapper { padding-right:0; } .sidebar { transform:translateX(110%); opacity:0; } .sidebar.open { transform:translateX(0); opacity:1; pointer-events:auto; } body.sidebar-open { overflow:hidden; } }
        .toggle-btn { display:none; }
        @media (min-width: 1151px) { .toggle-btn { display:inline-flex; } .sidebar { transform: translateX(0); opacity: 1; pointer-events: auto; } .sidebar.closed { transform: translateX(110%); opacity: 0; } }
    </style>
</head>
<body>
    <!-- Sidebar -->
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
            <a href="dashboard.php" class="nav-item"><i class="fas fa-home"></i> <span>لوحة التحكم</span></a>
            <a href="cases.php" class="nav-item"><i class="fas fa-gavel"></i> <span>إدارة القضايا</span><span class="count-badge"><?php echo (int)$stats['active_cases']; ?></span></a>
            <a href="clients.php" class="nav-item"><i class="fas fa-users"></i> <span>إدارة العملاء</span><span class="count-badge"><?php echo (int)$stats['clients']; ?></span></a>
            <a href="files.php" class="nav-item"><i class="fas fa-file-contract"></i> <span>المستندات</span><span class="count-badge"><?php echo (int)$stats['files']; ?></span></a>
            <a href="appointments.php" class="nav-item"><i class="fas fa-calendar-day"></i> <span>المواعيد</span></a>
            <a href="financials.php" class="nav-item"><i class="fas fa-coins"></i> <span>المالية</span></a>

            <p class="nav-group-title mt-5">أخرى</p>
            <a href="assistant.php" class="nav-item"><i class="fas fa-robot"></i> <span>المساعد الذكي</span></a>
            <a href="profile.php" class="nav-item active" aria-current="page"><i class="fas fa-user"></i> <span>الملف الشخصي</span></a>
        </nav>

        <div class="user-panel px-4 py-3 border-t border-white/10">
            <div class="flex items-center gap-3">
                <img src="<?php echo h($avatar_url); ?>" alt="صورة المستخدم" class="user-avatar"
                     onerror="this.onerror=null;this.src='<?php echo h($unknown_img); ?>';" />
                <div class="flex-1">
                    <p class="text-sm font-bold"><?php echo h($user_name); ?></p>
                    <p class="text-xs opacity-70"><?php echo h($user_role); ?></p>
                </div>
                <a href="profile.php" title="ملفي" class="text-xs px-2 py-1 rounded bg-black/20 hover:bg-black/30 transition">
                    <i class="fas fa-user-cog"></i>
                </a>
                <button title="تسجيل خروج" onclick="confirmLogout()" class="text-xs px-2 py-1 rounded bg-black/20 hover:bg-black/30 transition">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </div>
        </div>
    </aside>

    <!-- Main -->
    <div class="main-wrapper" id="main-wrapper">
        <header class="app-header">
            <div class="flex items-center justify-between px-5 sm:px-8 py-4 gap-4 flex-wrap">
                <div class="flex items-center gap-4">
                    <button id="toggleSidebar" class="toggle-btn btn btn-outline !px-3 !py-2"
                            aria-label="فتح/إغلاق القائمة" aria-expanded="false" aria-controls="sidebar">
                        <i class="fas fa-bars text-lg"></i>
                    </button>
                    <div>
                        <h2 class="text-xl md:text-2xl font-extrabold"
                            style="background:linear-gradient(120deg,var(--brown-700),var(--gold-500)); -webkit-background-clip:text; color:transparent;">
                            الملف الشخصي
                        </h2>
                        <p class="text-xs md:text-sm text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">عرض وتعديل بيانات حسابك.</p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <button class="btn btn-accent !py-2 !px-3" onclick="previewProfile()"><i class="fas fa-eye ml-2"></i> معاينة عامة</button>
                </div>
            </div>
        </header>

        <main class="p-5 sm:p-8 space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left column: Profile card + stats -->
                <div class="space-y-6">
                    <div class="card">
                        <div class="flex items-center gap-4">
                            <div class="avatar-wrap">
                                <img id="avatarImg" src="<?php echo h($avatar_url); ?>" alt="Avatar"
                                     onerror="this.onerror=null;this.src='<?php echo h($unknown_img); ?>';">
                                <button class="avatar-edit-btn" onclick="document.getElementById('avatarFile').click()"><i class="fas fa-camera"></i></button>
                                <button class="avatar-remove-btn" onclick="removeAvatar()"><i class="fas fa-times"></i></button>
                            </div>
                            <div>
                                <h3 class="text-xl font-extrabold" id="displayName"><?php echo v($profile,'name', $user_name); ?></h3>
                                <p class="text-sm text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]"><?php echo h($user_role ?: ''); ?></p>
                                <div class="mt-2 text-yellow-500">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="far fa-star"></i>
                                </div>
                            </div>
                        </div>
                        <input type="file" id="avatarFile" accept="image/png,image/jpeg,image/webp" class="hidden" onchange="uploadAvatar(this)">
                        <p class="mt-4 text-sm leading-6"><?php echo nl2br(v($profile,'bio','لم تقم بإضافة نبذة حتى الآن.')); ?></p>
                        <div class="flex flex-wrap gap-2 mt-3">
                            <?php
                                $skills = array_filter(array_map('trim', explode(',', $profile['skills'] ?? '')));
                                if (empty($skills)) {
                                    echo '<span class="text-xs text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">لا مهارات مُدرجة.</span>';
                                } else {
                                    foreach ($skills as $s) {
                                        echo '<span class="px-2 py-1 text-xs rounded-full border" style="border-color:var(--border); background:var(--bg-soft);">'.h($s).'</span>';
                                    }
                                }
                            ?>
                        </div>
                        <div class="mt-4 grid grid-cols-2 gap-2 text-sm">
                            <a target="_blank" href="<?php echo v($profile,'website'); ?>" class="text-[var(--brown-700)] dark:text-[var(--gold-300)] hover:underline"><i class="fas fa-globe ml-2"></i>الموقع</a>
                            <a target="_blank" href="<?php echo v($profile,'twitter'); ?>" class="text-sky-600 hover:underline"><i class="fab fa-twitter ml-2"></i>Twitter/X</a>
                            <a target="_blank" href="<?php echo v($profile,'linkedin'); ?>" class="text-sky-700 hover:underline"><i class="fab fa-linkedin ml-2"></i>LinkedIn</a>
                            <a target="_blank" href="<?php echo v($profile,'github'); ?>" class="text-gray-800 hover:underline"><i class="fab fa-github ml-2"></i>GitHub</a>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div class="stat">
                            <div>
                                <div class="text-xs opacity-70">القضايا</div>
                                <div class="text-lg font-extrabold mt-1"><?php echo (int)$stats['active_cases']; ?></div>
                            </div>
                            <i class="fas fa-gavel text-brown-600 text-xl"></i>
                        </div>
                        <div class="stat">
                            <div>
                                <div class="text-xs opacity-70">العملاء</div>
                                <div class="text-lg font-extrabold mt-1"><?php echo (int)$stats['clients']; ?></div>
                            </div>
                            <i class="fas fa-users text-brown-600 text-xl"></i>
                        </div>
                        <div class="stat">
                            <div>
                                <div class="text-xs opacity-70">الملفات</div>
                                <div class="text-lg font-extrabold mt-1"><?php echo (int)$stats['files']; ?></div>
                            </div>
                            <i class="fas fa-file-contract text-brown-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Right column: forms -->
                <div class="lg:col-span-2 space-y-6">
                    <div class="card">
                        <h3 class="text-lg font-extrabold mb-4">البيانات الأساسية</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="label">الاسم</label>
                                <input id="name" class="form-input" type="text" value="<?php echo v($profile,'name',$user_name); ?>">
                            </div>
                            <div>
                                <label class="label">البريد الإلكتروني</label>
                                <input id="email" class="form-input" type="email" value="<?php echo v($profile,'email'); ?>">
                            </div>
                            <div>
                                <label class="label">رقم الجوال</label>
                                <input id="phone" class="form-input" type="text" value="<?php echo v($profile,'phone'); ?>">
                            </div>
                            <div class="md:col-span-2">
                                <label class="label">نبذة تعريفية</label>
                                <textarea id="bio" class="form-textarea" rows="4" placeholder="اكتب نبذة عنك..."><?php echo h($profile['bio'] ?? ''); ?></textarea>
                            </div>
                        </div>
                        <div class="mt-4 flex items-center gap-3">
                            <button class="btn btn-primary" onclick="saveProfile()"><i class="fas fa-save ml-2"></i> حفظ التعديلات</button>
                            <button class="btn btn-outline" onclick="changePassword()"><i class="fas fa-key ml-2"></i> تغيير كلمة المرور</button>
                        </div>
                    </div>

                    <div class="card">
                        <h3 class="text-lg font-extrabold mb-4">المهارات والروابط</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="md:col-span-2">
                                <label class="label">المهارات (افصل بينها بفاصلة ,)</label>
                                <input id="skills" class="form-input" type="text" value="<?php echo v($profile,'skills'); ?>" placeholder="تحرير مستندات, مرافعات, صياغة عقود">
                            </div>
                            <div>
                                <label class="label">الموقع</label>
                                <input id="website" class="form-input" type="url" value="<?php echo v($profile,'website'); ?>" placeholder="https://example.com">
                            </div>
                            <div>
                                <label class="label">Twitter/X</label>
                                <input id="twitter" class="form-input" type="url" value="<?php echo v($profile,'twitter'); ?>" placeholder="https://twitter.com/username">
                            </div>
                            <div>
                                <label class="label">LinkedIn</label>
                                <input id="linkedin" class="form-input" type="url" value="<?php echo v($profile,'linkedin'); ?>" placeholder="https://www.linkedin.com/in/username">
                            </div>
                            <div>
                                <label class="label">GitHub</label>
                                <input id="github" class="form-input" type="url" value="<?php echo v($profile,'github'); ?>" placeholder="https://github.com/username">
                            </div>
                        </div>
                        <div class="mt-4">
                            <button class="btn btn-primary" onclick="saveProfile()"><i class="fas fa-save ml-2"></i> حفظ</button>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <footer class="px-6 py-8 text-center text-xs text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </footer>
    </div>

    <script>
        // Globals for JS
        const unknownImg = <?php echo json_encode($unknown_img, JSON_UNESCAPED_UNICODE); ?>;
        const initialProfile = <?php
            echo json_encode([
                'name' => $profile['name'] ?? '',
                'email' => $profile['email'] ?? '',
                'phone' => $profile['phone'] ?? '',
                'bio' => $profile['bio'] ?? '',
                'skills' => $profile['skills'] ?? '',
                'website' => $profile['website'] ?? '',
                'twitter' => $profile['twitter'] ?? '',
                'linkedin' => $profile['linkedin'] ?? '',
                'github' => $profile['github'] ?? '',
            ], JSON_UNESCAPED_UNICODE);
        ?>;

        // Theme
        const body = document.body;
        const themeToggle = document.getElementById('themeToggle');
        if (localStorage.getItem('law-theme') === 'dark') { body.classList.add('dark'); if (themeToggle) themeToggle.checked = true; }
        themeToggle?.addEventListener('change', () => {
            if (themeToggle.checked) { body.classList.add('dark'); localStorage.setItem('law-theme','dark'); }
            else { body.classList.remove('dark'); localStorage.setItem('law-theme','light'); }
        });

        // Sidebar toggle
        const sidebar = document.getElementById('sidebar');
        const toggleBtn = document.getElementById('toggleSidebar');
        toggleBtn && (toggleBtn.style.display = 'inline-flex');
        function openSidebar(){ sidebar.classList.add('open'); sidebar.classList.remove('closed'); toggleBtn.setAttribute('aria-expanded','true'); body.classList.add('sidebar-open'); }
        function closeSidebar(){ sidebar.classList.remove('open'); sidebar.classList.add('closed'); toggleBtn.setAttribute('aria-expanded','false'); body.classList.remove('sidebar-open'); }
        toggleBtn?.addEventListener('click', ()=>{ const isOpen = sidebar.classList.contains('open'); isOpen ? closeSidebar() : openSidebar(); });
        document.addEventListener('click', (e) => { if (window.innerWidth <= 1150) { if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) { if (sidebar.classList.contains('open')) closeSidebar(); } }});
        document.addEventListener('keyup',(e)=>{ if(e.key==='Escape' && sidebar.classList.contains('open')) closeSidebar(); });
        document.getElementById('year').textContent = new Date().getFullYear();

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
                color: document.body.classList.contains('dark') ? '#f4e6د7' : '#2e1e16'
            }).then((result) => { if (result.isConfirmed) window.location.href = 'logout.php'; });
        }

        function notifySuccess(msg){ Swal.fire({ icon:'success', title:'تم!', text: msg, confirmButtonText:'حسناً', confirmButtonColor:'#c9a227' }); }
        function notifyError(msg){ Swal.fire({ icon:'error', title:'خطأ', text: msg, confirmButtonText:'حسناً', confirmButtonColor:'#d3504a' }); }

        // Build diff payload for partial update
        function buildProfilePayload() {
            const curr = {
                name: document.getElementById('name').value.trim(),
                email: document.getElementById('email').value.trim(),
                phone: document.getElementById('phone').value.trim(),
                bio: document.getElementById('bio').value.trim(),
                skills: document.getElementById('skills').value.trim(),
                website: document.getElementById('website').value.trim(),
                twitter: document.getElementById('twitter').value.trim(),
                linkedin: document.getElementById('linkedin').value.trim(),
                github: document.getElementById('github').value.trim(),
            };
            const payload = { action: 'update_profile' };
            let changed = 0;
            Object.keys(curr).forEach(k => {
                if (curr[k] !== (initialProfile[k] ?? '')) {
                    payload[k] = curr[k];
                    changed++;
                }
            });
            return { payload, changed, curr };
        }

        async function saveProfile(){
            const { payload, changed, curr } = buildProfilePayload();
            if (changed === 0) { notifySuccess('لا توجد تغييرات لحفظها.'); return; }
            try {
                const res = await fetch('includes/profile_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (data.success) {
                    notifySuccess(data.message || 'تم حفظ التعديلات.');
                    // Update snapshot + display name if changed
                    Object.assign(initialProfile, curr);
                    if (typeof data.name === 'string') {
                        document.getElementById('displayName').textContent = data.name || initialProfile.name || '';
                    }
                } else notifyError(data.message || 'تعذر حفظ التعديلات.');
            } catch { notifyError('تعذر الاتصال بالخادم.'); }
        }

        async function changePassword(){
            const { value: formValues } = await Swal.fire({
                title: 'تغيير كلمة المرور',
                html:
                    `<div class="text-right space-y-3">
                        <input id="sw-cur" class="swal2-input" type="password" placeholder="كلمة المرور الحالية">
                        <input id="sw-new" class="swal2-input" type="password" placeholder="كلمة المرور الجديدة">
                        <input id="sw-new2" class="swal2-input" type="password" placeholder="تأكيد كلمة المرور الجديدة">
                    </div>`,
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: 'تحديث',
                cancelButtonText: 'إلغاء',
                preConfirm: () => {
                    const cur = document.getElementById('sw-cur').value;
                    const n1  = document.getElementById('sw-new').value;
                    const n2  = document.getElementById('sw-new2').value;
                    if (!cur || !n1 || !n2) { Swal.showValidationMessage('أكمل جميع الحقول.'); return false; }
                    if (n1 !== n2) { Swal.showValidationMessage('تأكيد كلمة المرور غير متطابق.'); return false; }
                    if (n1.length < 6) { Swal.showValidationMessage('كلمة المرور الجديدة قصيرة جداً.'); return false; }
                    return { cur, n1 };
                }
            });
            if (!formValues) return;
            try {
                const res = await fetch('includes/profile_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action:'update_password', current_password:formValues.cur, new_password:formValues.n1 })
                });
                const data = await res.json();
                if (data.success) notifySuccess(data.message || 'تم تحديث كلمة المرور.');
                else notifyError(data.message || 'تعذر تحديث كلمة المرور.');
            } catch { notifyError('تعذر الاتصال بالخادم.'); }
        }

        async function uploadAvatar(input){
            const file = input.files?.[0];
            if (!file) return;
            if (!['image/png','image/jpeg','image/webp'].includes(file.type)) { notifyError('صيغة الصورة غير مدعومة.'); input.value=''; return; }
            if (file.size > 2*1024*1024) { notifyError('الحد الأقصى للصورة 2MB.'); input.value=''; return; }
            const fd = new FormData();
            fd.append('action', 'upload_avatar');
            fd.append('avatar', file);
            try {
                const res = await fetch('includes/profile_actions.php', { method:'POST', body: fd });
                const data = await res.json();
                if (data.success && data.url) {
                    const img = document.getElementById('avatarImg');
                    img.src = data.url; // يأتي مع ?t= لكسر الكاش
                    notifySuccess('تم تحديث الصورة.');
                } else notifyError(data.message || 'تعذر رفع الصورة.');
            } catch { notifyError('تعذر الاتصال بالخادم.'); }
            input.value='';
        }

        async function removeAvatar(){
            try {
                const ask = await Swal.fire({ title:'حذف الصورة؟', text:'سيتم إزالة الصورة الحالية.', icon:'warning', showCancelButton:true,
                                              confirmButtonText:'نعم، حذف', cancelButtonText:'إلغاء', confirmButtonColor:'#d3504a', cancelButtonColor:'#c9a227', reverseButtons:true });
                if (!ask.isConfirmed) return;
                const res = await fetch('includes/profile_actions.php', {
                    method:'POST',
                    headers: { 'Content-Type':'application/json' },
                    body: JSON.stringify({ action:'remove_avatar' })
                });
                const data = await res.json();
                if (data.success) {
                    const img = document.getElementById('avatarImg');
                    img.src = unknownImg;
                    notifySuccess('تم حذف الصورة.');
                } else notifyError(data.message || 'تعذر حذف الصورة.');
            } catch { notifyError('تعذر الاتصال بالخادم.'); }
        }

        function previewProfile(){
            Swal.fire({
                title: 'معاينة عامة',
                html: `<div class="text-right text-sm">سيتم إضافة صفحة عامة قابلة للمشاركة لاحقاً. حالياً هذه معاينة بطاقة البروفايل.</div>`,
                confirmButtonText: 'حسناً',
                confirmButtonColor: '#c9a227'
            });
        }
    </script>
</body>
</html>