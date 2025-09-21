<?php
session_start();
require_once 'includes/db.php';

$message = '';
$is_error = false;
$token_is_valid = false;
$token = '';

if (isset($_GET['token'])) {
    $token = trim($_GET['token']);
    $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW()");
    $stmt->execute([$token]);
    $reset_record = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($reset_record) {
        $token_is_valid = true;
    } else {
        $message = "رمز استعادة كلمة المرور غير صالح أو انتهت صلاحيته.";
        $is_error = true;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token']) && isset($_POST['password'])) {
    $token = trim($_POST['token']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW()");
    $stmt->execute([$token]);
    $reset_record = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($reset_record) {
        if ($password !== $confirm_password) {
            $message = "كلمة المرور وتأكيدها غير متطابقتين.";
            $is_error = true;
            $token_is_valid = true;
        } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z\d\s]).{8,}$/', $password)) {
            $message = "كلمة المرور يجب أن تتكون من 8 أحرف على الأقل وتحتوي على حرف كبير، حرف صغير، رقم، ورمز.";
            $is_error = true;
            $token_is_valid = true;
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt_update_user = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
            $stmt_update_user->execute([$hashed_password, $reset_record['email']]);

            $stmt_delete_token = $pdo->prepare("DELETE FROM password_resets WHERE token = ?");
            $stmt_delete_token->execute([$token]);
            
            $message = "تم تغيير كلمة المرور بنجاح. يمكنك الآن تسجيل الدخول بكلمة المرور الجديدة.";
        }
    } else {
        $message = "رمز استعادة كلمة المرور غير صالح أو انتهت صلاحيته.";
        $is_error = true;
    }
} else {
    $message = "يرجى استخدام الرابط الكامل الذي وصلك عبر البريد الإلكتروني.";
    $is_error = true;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>استعادة كلمة المرور - نظام الأفوكاتو</title>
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
        .form-input.border-error { border-color: #d3504a; }
        .password-container { position: relative; display: flex; flex-direction: column; }
        .password-wrapper { position: relative; display: flex; align-items: center; }
        .toggle-password { position: absolute; left: 1rem; cursor: pointer; color: #b2947c; transition: color 0.3s; }
        .toggle-password:hover { color: #704b38; }
        .password-strength-bar { height: 6px; background-color: #e2c4ab; border-radius: 9999px; overflow: hidden; margin-top: 0.5rem; }
        .password-strength-progress { height: 100%; width: 0; transition: width 0.3s ease-in-out, background-color 0.3s ease-in-out; }
        .strength-weak { background-color: #d3504a; }
        .strength-medium { background-color: #d1a540; }
        .strength-strong { background-color: #3fa872; }
    </style>
</head>
<body class="h-full flex items-center justify-center p-4">
    <div class="form-container w-full max-w-md p-8 rounded-2xl">
        <div class="flex flex-col items-center justify-center mb-6">
            <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-3"
                 style="background:linear-gradient(145deg,#c9a227,#e6c875); box-shadow:0 6px 18px -6px rgba(201,162,39,.55);">
                <i class="fas fa-lock-open text-[#3a271d] text-3xl"></i>
            </div>
            <h1 class="text-3xl font-extrabold text-[#2e1e16]">استعادة كلمة المرور</h1>
        </div>

        <?php if ($token_is_valid): ?>
        <form action="reset_password.php" method="POST" class="space-y-6">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
            <div class="password-container">
                <label for="password" class="block text-sm font-medium text-[#4a3124] mb-2">
                    كلمة المرور الجديدة
                </label>
                <div class="password-wrapper">
                    <input type="password" id="password" name="password"
                           class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                           placeholder="••••••••" required>
                    <i class="fas fa-eye toggle-password" data-target="password" title="عرض كلمة المرور"></i>
                </div>
                <div class="password-strength-bar">
                    <div id="strength-progress" class="password-strength-progress"></div>
                </div>
                <span id="strength-text" class="text-xs font-medium mt-1"></span>
            </div>
            <div class="password-container">
                <label for="confirm_password" class="block text-sm font-medium text-[#4a3124] mb-2">
                    تأكيد كلمة المرور
                </label>
                <div class="password-wrapper">
                    <input type="password" id="confirm_password" name="confirm_password"
                           class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                           placeholder="••••••••" required>
                    <i class="fas fa-eye toggle-password" data-target="confirm_password" title="عرض كلمة المرور"></i>
                </div>
                <p id="password-match-error" class="text-xs font-medium text-[#d3504a] mt-1 hidden">كلمة المرور غير متطابقة</p>
            </div>
            <button type="submit"
                    class="w-full text-white bg-gradient-to-br from-[#704b38] to-[#896047] py-3 rounded-xl font-bold transition hover:from-[#5c3d2e] hover:to-[#896047] focus:outline-none focus:ring-4 focus:ring-[#c69676]/50">
                تغيير كلمة المرور
            </button>
        </form>
        <?php endif; ?>

        <p class="text-center text-xs text-[#6d5648] mt-6">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.getElementById('year').textContent = new Date().getFullYear();
        const togglePassword = document.querySelectorAll('.toggle-password');
        togglePassword.forEach(icon => {
            icon.addEventListener('click', function() {
                const targetInput = document.getElementById(this.dataset.target);
                const type = targetInput.getAttribute('type') === 'password' ? 'text' : 'password';
                targetInput.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            });
        });

        // Password Strength Indicator
        const passwordInput = document.getElementById('password');
        const strengthProgress = document.getElementById('strength-progress');
        const strengthText = document.getElementById('strength-text');

        function checkPasswordStrength(password) {
            let strength = 0;
            const checks = [
                /.{8,}/, // Length
                /[a-z]/, // Lowercase
                /[A-Z]/, // Uppercase
                /\d/,    // Number
                /[^a-zA-Z\d\s]/ // Symbol
            ];
            checks.forEach(regex => {
                if (regex.test(password)) {
                    strength += 20;
                }
            });
            return strength;
        }

        if (passwordInput) {
            passwordInput.addEventListener('input', function() {
                const strength = checkPasswordStrength(this.value);
                strengthProgress.style.width = strength + '%';
                if (strength < 40) {
                    strengthProgress.className = 'password-strength-progress strength-weak';
                    strengthText.textContent = 'ضعيفة';
                    strengthText.style.color = '#d3504a';
                } else if (strength < 80) {
                    strengthProgress.className = 'password-strength-progress strength-medium';
                    strengthText.textContent = 'متوسطة';
                    strengthText.style.color = '#d1a540';
                } else {
                    strengthProgress.className = 'password-strength-progress strength-strong';
                    strengthText.textContent = 'قوية';
                    strengthText.style.color = '#3fa872';
                }
                if (this.value === '') {
                    strengthProgress.style.width = '0';
                    strengthText.textContent = '';
                }
            });
        }
        
        // Live Password Match Validation
        const confirmPasswordInput = document.getElementById('confirm_password');
        const passwordMatchError = document.getElementById('password-match-error');

        if (confirmPasswordInput && passwordInput) {
            confirmPasswordInput.addEventListener('input', function() {
                if (this.value === passwordInput.value) {
                    this.classList.remove('border-error');
                    passwordMatchError.classList.add('hidden');
                } else {
                    this.classList.add('border-error');
                    passwordMatchError.classList.remove('hidden');
                }
            });
            passwordInput.addEventListener('input', function() {
                if (confirmPasswordInput.value !== '' && confirmPasswordInput.value !== this.value) {
                    confirmPasswordInput.classList.add('border-error');
                    passwordMatchError.classList.remove('hidden');
                } else {
                    confirmPasswordInput.classList.remove('border-error');
                    passwordMatchError.classList.add('hidden');
                }
            });
        }

        const message = "<?php echo isset($message) ? htmlspecialchars($message) : ''; ?>";
        const isError = <?php echo json_encode($is_error); ?>;
        
        if (message !== '') {
            Swal.fire({
                title: isError ? 'خطأ' : 'نجاح',
                text: message,
                icon: isError ? 'error' : 'success',
                confirmButtonText: 'حسناً',
                confirmButtonColor: isError ? '#d3504a' : '#c9a227',
                background: '#fff',
                color: '#2e1e16'
            }).then((result) => {
                if (!isError && result.isConfirmed) {
                    window.location.href = 'login.php';
                }
            });
        }
    </script>
</body>
</html>