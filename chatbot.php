<?php
session_start();
require_once 'includes/db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Redirect admin users to their specific dashboard
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
    header("Location: admin/dashboard.php");
    exit();
}

// Get logged-in user info from session
$user_name = $_SESSION['user_name'] ?? '';
$user_role = $_SESSION['user_role'] ?? '';

// Fetch statistics for the sidebar (counts)
$stats_sidebar = [
    'active_cases' => 0,
    'clients' => 0
];
try {
    $stmt_cases = $pdo->query("SELECT COUNT(*) FROM cases WHERE status = 'مستمرة'");
    $stats_sidebar['active_cases'] = (int)($stmt_cases->fetchColumn() ?: 0);

    $stmt_clients_count = $pdo->query("SELECT COUNT(*) FROM clients");
    $stats_sidebar['clients'] = (int)($stmt_clients_count->fetchColumn() ?: 0);
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>المساعد الذكي - نظام الأفوكاتو</title>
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
            --bg-dark:#181310; --bg-dark-alt:#201a16; --bg-card-dark:#241d18; --border-dark:#3d3027; --text-dark:#f4e6د7; --text-dark-soft:#c9b6a7;
        }
        body { font-family: 'Almarai', sans-serif; background: var(--bg-light); color: var(--text); transition: background .35s, color .35s; min-height: 100vh; }
        body.dark { background: linear-gradient(145deg,var(--bg-dark) 0%,var(--bg-dark-alt) 100%); color: var(--text-dark); }

        /* Sidebar */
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

        .card { background:var(--bg-card); border:1px solid var(--border); border-radius:18px; padding:1.25rem 1.35rem; box-shadow:0 4px 16px -6px rgba(0,0,0,.12); position:relative; overflow:hidden; transition:background .35s, border-color .35s, transform .35s, box-shadow .35s; }
        body.dark .card { background:linear-gradient(160deg,var(--bg-card-dark),var(--bg-dark-alt)); border-color:var(--border-dark); box-shadow:0 4px 18px -4px rgba(0,0,0,.5); }

        /* Chat styles */
        .chat-window { height: calc(100vh - 280px); min-height: 380px; overflow-y: auto; padding: 1rem; background: var(--bg-soft); border:1px solid var(--border); border-radius: 14px; }
        body.dark .chat-window { background: #241d18; border-color: var(--border-dark); }
        .message { max-width: 78%; margin: .5rem 0; padding: .75rem .9rem; border-radius: 12px; white-space: pre-wrap; word-break: break-word; line-height: 1.5; }
        .message.user { margin-left: auto; background: linear-gradient(125deg, var(--gold-500), var(--gold-300)); color: #2f2116; border-top-left-radius: 4px; }
        .message.assistant { margin-right: auto; background: var(--bg-card); color: var(--text); border:1px solid var(--border); border-top-right-radius: 4px; }
        body.dark .message.assistant { background: var(--bg-card-dark); color: var(--text-dark); border-color: var(--border-dark); }
        .bubble-meta { font-size: .7rem; opacity: .7; margin-top: .4rem; }
        .typing { display:inline-flex; gap:6px; padding: .6rem .8rem; background: var(--bg-card); border:1px solid var(--border); border-radius: 999px; align-items:center; }
        .dot-typing { width:8px;height:8px;background:var(--brown-500); border-radius:50%; opacity:.7; animation:blink 1.4s infinite; }
        .dot-typing:nth-child(2){ animation-delay:.2s;} .dot-typing:nth-child(3){ animation-delay:.4s;}
        @keyframes blink { 0%, 80%, 100% { opacity: .2 } 40% { opacity: .9 } }
        .quick-chip { display:inline-flex; align-items:center; gap:.4rem; padding:.45rem .7rem; background:var(--bg-card); border:1px solid var(--border); border-radius:999px; font-size:.75rem; cursor:pointer; transition:.2s; margin:.25rem; }
        .quick-chip:hover { transform: translateY(-1px); border-color: var(--gold-400); box-shadow: 0 0 0 3px rgba(201,162,39,.12); }
        body.dark .quick-chip { background: var(--bg-card-dark); border-color: var(--border-dark); color:var(--text-dark); }

        .input-wrap { display:flex; gap:.5rem; align-items:flex-end; }
        .input-wrap textarea { flex:1; min-height:48px; max-height:160px; padding:.75rem .9rem; border:1px solid var(--border); border-radius:12px; outline:none; resize:vertical; background:var(--bg-card); color:var(--text); }
        body.dark .input-wrap textarea { background:var(--bg-card-dark); color:var(--text-dark); border-color:var(--border-dark); }
        .send-btn { background: linear-gradient(125deg, var(--brown-700), var(--brown-500)); color:#fff; padding:.7rem 1rem; border-radius:12px; font-weight:800; border:none; box-shadow:0 4px 12px -4px rgba(0,0,0,.3); }
        .send-btn:hover { transform: translateY(-1px); filter: brightness(1.03); }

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
        ::-webkit-scrollbar { width:10px; height:10px; }
        ::-webkit-scrollbar-track { background:var(--bg-soft); }
        ::-webkit-scrollbar-thumb { background:linear-gradient(var(--brown-600),var(--brown-500)); border-radius:10px; border:2px solid var(--bg-soft); }
        body.dark ::-webkit-scrollbar-track { background:#241d18; }
        body.dark ::-webkit-scrollbar-thumb { background:linear-gradient(var(--brown-600),var(--brown-700)); border-color:#241d18; }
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
            <a href="dashboard.php" class="nav-item"><i class="fas fa-home"></i> <span>لوحة التحكم</span></a>
            <a href="cases.php" class="nav-item"><i class="fas fa-gavel"></i> <span>إدارة القضايا</span><span class="count-badge"><?php echo (int)$stats_sidebar['active_cases']; ?></span></a>
            <a href="clients.php" class="nav-item"><i class="fas fa-users"></i> <span>إدارة العملاء</span><span class="count-badge"><?php echo (int)$stats_sidebar['clients']; ?></span></a>
            <a href="files.php" class="nav-item"><i class="fas fa-file-contract"></i> <span>المستندات</span></a>
            <a href="appointments.php" class="nav-item"><i class="fas fa-calendar-day"></i> <span>المواعيد</span></a>
            <a href="financials.php" class="nav-item"><i class="fas fa-coins"></i> <span>المالية</span></a>

            <p class="nav-group-title mt-5">التحليلات</p>
            <a href="reports.php" class="nav-item"><i class="fas fa-chart-line"></i> <span>التقارير</span></a>
            <a href="assistant.php" class="nav-item active" aria-current="page"><i class="fas fa-robot"></i> <span>المساعد الذكي</span></a>

            <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
            <p class="nav-group-title mt-5">الإعدادات</p>
            <a href="settings.php" class="nav-item"><i class="fas fa-cog"></i> <span>الإعدادات العامة</span></a>
            <a href="users.php" class="nav-item"><i class="fas fa-users-gear"></i> <span>إدارة المستخدمين</span></a>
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
                        <h2 class="text-xl md:text-2xl font-extrabold text-gradient">المساعد الذكي</h2>
                        <p class="text-xs md:text-sm text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">تحدث مع المساعد للإجابة والمساعدة في مهام النظام.</p>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <button id="clearChatBtn" class="btn btn-outline !py-2 !px-3" title="مسح المحادثة">
                        <i class="fas fa-broom"></i> مسح
                    </button>
                </div>
            </div>
        </header>

        <main class="p-5 sm:p-8 space-y-6">
            <div id="quickChips" class="flex flex-wrap gap-2">
                <div class="quick-chip" data-text="اعرض عدد القضايا المستمرة حالياً">
                    <i class="fas fa-gavel"></i><span>عدد القضايا المستمرة</span>
                </div>
                <div class="quick-chip" data-text="كيف أحسب صافي الأرباح للشهر الحالي؟">
                    <i class="fas fa-coins"></i><span>صافي أرباح الشهر</span>
                </div>
                <div class="quick-chip" data-text="أنشئ رسالة تذكير عميل بموعد الجلسة غداً">
                    <i class="fas fa-bell"></i><span>تنبيه جلسة</span>
                </div>
                <div class="quick-chip" data-text="صِف لي خطوات إضافة معاملة مالية جديدة">
                    <i class="fas fa-file-invoice-dollar"></i><span>خطوات إضافة معاملة</span>
                </div>
            </div>

            <div id="chatWindow" class="chat-window"></div>

            <div class="input-wrap">
                <textarea id="userInput" placeholder="اكتب رسالتك هنا... (Enter للإرسال، Shift+Enter لسطر جديد)"></textarea>
                <button id="sendBtn" class="send-btn"><i class="fas fa-paper-plane ml-2"></i> إرسال</button>
            </div>
        </main>

        <footer class="px-6 py-8 text-center text-xs text-[var(--text-soft)] dark:text-[var(--text-dark-soft)]">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </footer>
    </div>

    <script>
        // Theme + Sidebar
        const body = document.body;
        const themeToggle = document.getElementById('themeToggle');
        if (themeToggle && localStorage.getItem('law-theme') === 'dark') { body.classList.add('dark'); themeToggle.checked = true; }
        themeToggle?.addEventListener('change', () => {
            if (themeToggle.checked) { body.classList.add('dark'); localStorage.setItem('law-theme','dark'); }
            else { body.classList.remove('dark'); localStorage.setItem('law-theme','light'); }
        });

        const sidebar = document.getElementById('sidebar');
        const toggleBtn = document.getElementById('toggleSidebar');
        toggleBtn.style.display = 'inline-flex';
        function openSidebar(){ sidebar.classList.add('open'); sidebar.classList.remove('closed'); toggleBtn.setAttribute('aria-expanded','true'); body.classList.add('sidebar-open'); }
        function closeSidebar(){ sidebar.classList.remove('open'); sidebar.classList.add('closed'); toggleBtn.setAttribute('aria-expanded','false'); body.classList.remove('sidebar-open'); }
        toggleBtn.addEventListener('click', ()=> { sidebar.classList.contains('open') ? closeSidebar() : openSidebar(); });
        document.addEventListener('click', (e) => { if (window.innerWidth <= 1150) { if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) { if (sidebar.classList.contains('open')) closeSidebar(); } }});
        document.addEventListener('keyup',(e)=>{ if(e.key==='Escape' && sidebar.classList.contains('open')){ closeSidebar(); }});
        document.getElementById('year').textContent = new Date().getFullYear();

        // Logout confirm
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
            }).then((result) => { if (result.isConfirmed) window.location.href = 'logout.php'; });
        }
        window.confirmLogout = confirmLogout;

        // Chatbot logic (frontend)
        const chatWindow = document.getElementById('chatWindow');
        const userInput = document.getElementById('userInput');
        const sendBtn = document.getElementById('sendBtn');
        const clearBtn = document.getElementById('clearChatBtn');

        const STORAGE_KEY = 'law-chatbot-messages';
        let messages = [];

        function saveMessages(){ sessionStorage.setItem(STORAGE_KEY, JSON.stringify(messages)); }
        function loadMessages(){
            try {
                messages = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]');
            } catch { messages = []; }
            if (messages.length === 0) {
                messages.push({ role:'assistant', content:'مرحباً! أنا المساعد الذكي لنظام الأفوكاتو. كيف أستطيع مساعدتك اليوم؟' });
            }
        }
        function renderMessages(){
            chatWindow.innerHTML = '';
            messages.forEach(m => appendBubble(m.role, m.content, false));
            chatWindow.scrollTop = chatWindow.scrollHeight;
        }
        function appendBubble(role, text, push=true){
            const wrap = document.createElement('div');
            wrap.className = `message ${role}`;
            wrap.innerText = text;
            const meta = document.createElement('div');
            meta.className = 'bubble-meta';
            const now = new Date();
            const hh = String(now.getHours()).padStart(2,'0');
            const mm = String(now.getMinutes()).padStart(2,'0');
            meta.textContent = `${role==='user'?'أنت':'المساعد'} • ${hh}:${mm}`;
            wrap.appendChild(document.createElement('div')).outerHTML = meta.outerHTML; // keep meta visually under message
            chatWindow.appendChild(wrap);
            if (push) { messages.push({ role, content: text }); saveMessages(); }
            chatWindow.scrollTop = chatWindow.scrollHeight;
        }

        let typingEl = null;
        function showTyping(){
            typingEl = document.createElement('div');
            typingEl.style.margin = '.5rem 0';
            typingEl.innerHTML = `<div class="typing"><span class="dot-typing"></span><span class="dot-typing"></span><span class="dot-typing"></span></div>`;
            chatWindow.appendChild(typingEl);
            chatWindow.scrollTop = chatWindow.scrollHeight;
        }
        function hideTyping(){
            if (typingEl && typingEl.parentNode) typingEl.parentNode.removeChild(typingEl);
            typingEl = null;
        }

        async function sendMessage(){
            const text = (userInput.value || '').trim();
            if (!text) return;
            appendBubble('user', text);
            userInput.value = '';
            showTyping();

            // Send last 12 turns to keep context small
            const recent = messages.slice(-12);

            try {
                const res = await fetch('api/gemini_chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        model: 'gemini-1.5-flash',
                        system: 'أنت مساعد قانوني وإداري لنظام مكتب محاماة عربي يسمى "الأفوكاتو". اجعل إجاباتك مختصرة وواضحة وموجهة للعمليات داخل النظام. إن لم تكن تملك بيانات كافية من النظام، اشرح الخطوات أو اطلب التوضيح.',
                        messages: recent
                    })
                });
                const data = await res.json();
                hideTyping();
                if (data.success) {
                    appendBubble('assistant', data.text);
                } else {
                    appendBubble('assistant', data.error || 'حدث خطأ أثناء جلب الرد من الذكاء الاصطناعي.');
                }
            } catch (e) {
                hideTyping();
                appendBubble('assistant', 'تعذر الاتصال بالخادم. تحقق من الشبكة أو حاول مجدداً.');
            }
        }

        // Events
        sendBtn.addEventListener('click', sendMessage);
        userInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
        });
        clearBtn.addEventListener('click', () => {
            Swal.fire({
                title: 'مسح المحادثة؟',
                text: 'سيتم مسح سجل الدردشة الحالي.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'نعم، مسح',
                cancelButtonText: 'إلغاء',
                confirmButtonColor: '#d3504a',
                cancelButtonColor: '#c9a227',
                reverseButtons: true
            }).then(r=>{
                if (r.isConfirmed) {
                    messages = [];
                    saveMessages();
                    loadMessages();
                    renderMessages();
                }
            });
        });

        // Quick chips
        document.querySelectorAll('.quick-chip').forEach(chip=>{
            chip.addEventListener('click', ()=>{
                userInput.value = chip.getAttribute('data-text') || '';
                userInput.focus();
            });
        });

        // Init
        loadMessages();
        renderMessages();
    </script>
</body>
</html>