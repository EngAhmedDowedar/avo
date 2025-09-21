<?php
session_start();
require_once 'includes/db.php';

// If user is already logged in, redirect to dashboard based on role
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['user_role'] === 'admin') {
        header("Location: admin/dashboard.php");
    } elseif ($_SESSION['user_role'] === 'client') {
        header("Location: client/dashboard.php");
    } else {
        header("Location: dashboard.php");
    }
    exit();
}

$error_message = '';
$unverified_email = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT user_id, name, email, password_hash, role, is_verified FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password_hash'])) {
        if (!$user['is_verified']) {
            $error_message = "يرجى تفعيل حسابك أولاً عن طريق البريد الإلكتروني. <br><br> هل تود إعادة إرسال رمز التفعيل؟";
            $unverified_email = $email; // Store the email to pass it to the next page
        } else {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];

            // Fetch and set client_id for client users
            if ($user['role'] === 'client') {
                $stmt_client = $pdo->prepare("SELECT client_id FROM clients WHERE user_id = ? LIMIT 1");
                $stmt_client->execute([$user['user_id']]);
                $_SESSION['client_id'] = $stmt_client->fetchColumn();
            }

            // Redirect based on user role
            if ($user['role'] === 'admin') {
                header("Location: admin/dashboard.php");
            } elseif ($user['role'] === 'client') {
                header("Location: client/dashboard.php");
            } else {
                header("Location: dashboard.php");
            }
            exit();
        }
    } else {
        $error_message = "البريد الإلكتروني أو كلمة المرور غير صحيحة.";
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>تسجيل الدخول - نظام الأفوكاتو</title>
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <style>
        body { font-family: 'Almarai', sans-serif; background: linear-gradient(135deg, #f9f6f2 0%, #f3ece6 100%); }
        .form-container { background-color: white; border: 1px solid #eadfd6; box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.1); }
        .form-input { border: 1px solid #eadfd6; background-color: #f8f2ec; padding-left: 3rem; }
        .form-input:focus { border-color: #c9a227; box-shadow: 0 0 0 3px rgba(201, 162, 39, 0.25); }
        .password-container { position: relative; display: flex; flex-direction: column; }
        .password-wrapper { position: relative; display: flex; align-items: center; }
        .toggle-password { position: absolute; left: 1rem; cursor: pointer; color: #b2947c; transition: color 0.3s; }
        .toggle-password:hover { color: #704b38; }
    </style>
</head>
<body class="h-full flex items-center justify-center p-4">
    <div class="form-container w-full max-w-md p-8 rounded-2xl">
        <div class="flex flex-col items-center justify-center mb-6">
            <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-3"
                 style="background:linear-gradient(145deg,#c9a227,#e6c875); box-shadow:0 6px 18px -6px rgba(201,162,39,.55);">
                <i class="fas fa-scale-balanced text-[#3a271d] text-3xl"></i>
            </div>
            <h1 class="text-3xl font-extrabold text-[#2e1e16]">تسجيل الدخول</h1>
            <p class="text-sm text-center text-[#6d5648] mt-2">
                ادخل بياناتك للوصول إلى لوحة التحكم
            </p>
        </div>

        <form action="login.php" method="POST" class="space-y-6">
            <div>
                <label for="email" class="block text-sm font-medium text-[#4a3124] mb-2">
                    البريد الإلكتروني
                </label>
                <input type="email" id="email" name="email"
                       class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                       placeholder="example@avocato.com" required>
            </div>
            <div class="password-container">
                <label for="password" class="block text-sm font-medium text-[#4a3124] mb-2">
                    كلمة المرور
                </label>
                <div class="password-wrapper">
                    <input type="password" id="password" name="password"
                           class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                           placeholder="••••••••" required>
                    <i class="fas fa-eye toggle-password" id="togglePassword" title="عرض كلمة المرور"></i>
                </div>
            </div>
            <button type="submit"
                    class="w-full text-white bg-gradient-to-br from-[#704b38] to-[#896047] py-3 rounded-xl font-bold transition hover:from-[#5c3d2e] hover:to-[#896047] focus:outline-none focus:ring-4 focus:ring-[#c69676]/50">
                تسجيل الدخول
            </button>
        </form>
        
        <p class="text-center text-xs text-[#6d5648] mt-6">
            ليس لديك حساب؟
            <a href="register.php" class="font-bold text-[#704b38] hover:text-[#5c3d2e] transition-colors">
                سجل الآن
            </a>
            <span class="mx-2">|</span>
            <a href="activate.php" class="font-bold text-[#704b38] hover:text-[#5c3d2e] transition-colors">
                تفعيل الحساب
            </a>
            <span class="mx-2">|</span>
            <a href="forgot_password.php" class="font-bold text-[#704b38] hover:text-[#5c3d2e] transition-colors">
                نسيت كلمة المرور؟
            </a>
        </p>

        <p class="text-center text-xs text-[#6d5648] mt-2">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </p>
    </div>

    <script>
        document.getElementById('year').textContent = new Date().getFullYear();
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');

        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });

        <?php if (!empty($error_message)): ?>
            Swal.fire({
                title: 'خطأ في تسجيل الدخول',
                html: '<?php echo htmlspecialchars($error_message); ?>',
                icon: 'error',
                confirmButtonText: 'حسناً',
                showCancelButton: <?php echo !empty($unverified_email) ? 'true' : 'false'; ?>,
                cancelButtonText: 'إعادة إرسال الرمز',
                confirmButtonColor: '#c9a227',
                cancelButtonColor: '#704b38',
                background: '#fff',
                color: '#2e1e16'
            }).then((result) => {
                if (result.dismiss === Swal.DismissReason.cancel) {
                    window.location.href = `verify.php?resend=1&email=<?php echo urlencode($unverified_email); ?>`;
                }
            });
        <?php endif; ?>
    </script>
</body>
</html>