<?php
session_start();

require_once 'includes/db.php';
require_once 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($name) || empty($email) || empty($password) || empty($confirm_password)) {
        $error_message = "جميع الحقول مطلوبة.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "صيغة البريد الإلكتروني غير صحيحة.";
    } elseif ($password !== $confirm_password) {
        $error_message = "كلمة المرور وتأكيدها غير متطابقتين.";
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z\d\s]).{8,}$/', $password)) {
        $error_message = "كلمة المرور يجب أن تتكون من 8 أحرف على الأقل وتحتوي على حرف كبير، حرف صغير، رقم، ورمز.";
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $error_message = "هذا البريد الإلكتروني مستخدم بالفعل.";
        } else {
            $verification_code = rand(100000, 999999);
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'lawyer';
            
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, verification_code) VALUES (?, ?, ?, ?, ?)");
            
            if ($stmt->execute([$name, $email, $hashed_password, $role, $verification_code])) {
                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'dowedartech@gmail.com';
                    $mail->Password   = 'znko mhef dleo ivoo';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                    $mail->Port       = 465;
                    $mail->CharSet    = 'UTF-8';

                    $mail->setFrom('dowedartech@gmail.com', 'نظام الأفوكاتو');
                    $mail->addAddress($email, $name);
                    
                    $mail->isHTML(true);
                    $mail->Subject = 'رمز تفعيل حسابك - نظام الأفوكاتو';
                    $mail->Body    = '
                        <div style="direction: rtl; text-align: right; font-family: Almarai, sans-serif;">
                            <h2>مرحباً ' . htmlspecialchars($name) . ',</h2>
                            <p>شكراً لتسجيلك في نظام الأفوكاتو المحترف. يرجى استخدام رمز التحقق المكون من 6 أرقام لتأكيد حسابك:</p>
                            <h3 style="background-color: #f3ece6; padding: 10px; border-radius: 8px; color: #704b38; font-size: 24px; text-align: center;">' . htmlspecialchars($verification_code) . '</h3>
                            <p>أدخل هذا الرمز في صفحة التأكيد لإنهاء عملية التسجيل.</p>
                        </div>';
                        
                    $mail->send();
                    
                    $_SESSION['status_message'] = "تم إرسال رمز تحقق إلى بريدك الإلكتروني. يرجى التحقق من صندوق الوارد.";
                    header("Location: verify.php");
                    exit();
                    
                } catch (Exception $e) {
                    $error_message = "فشل في إرسال رسالة التحقق. يرجى المحاولة مرة أخرى لاحقاً.";
                }
            } else {
                $error_message = "حدث خطأ أثناء التسجيل. يرجى المحاولة مرة أخرى.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>تسجيل حساب جديد - نظام الأفوكاتو</title>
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
        .password-wrapper { position: relative; display: flex; flex-direction: column; }
        .password-input-wrapper { position: relative; display: flex; align-items: center; }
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
                <i class="fas fa-scale-balanced text-[#3a271d] text-3xl"></i>
            </div>
            <h1 class="text-3xl font-extrabold text-[#2e1e16]">إنشاء حساب جديد</h1>
            <p class="text-sm text-center text-[#6d5648] mt-2">
                سجل الآن وابدأ في إدارة مكتبك القانوني
            </p>
        </div>

        <form action="register.php" method="POST" class="space-y-6">
            <div>
                <label for="name" class="block text-sm font-medium text-[#4a3124] mb-2">
                    الاسم الكامل
                </label>
                <input type="text" id="name" name="name"
                       class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                       placeholder="مثال: أحمد المحامي" required>
            </div>
            <div>
                <label for="email" class="block text-sm font-medium text-[#4a3124] mb-2">
                    البريد الإلكتروني
                </label>
                <input type="email" id="email" name="email"
                       class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                       placeholder="example@avocato.com" required>
            </div>
            <div class="password-wrapper">
                <label for="password" class="block text-sm font-medium text-[#4a3124] mb-2">
                    كلمة المرور
                </label>
                <div class="password-input-wrapper">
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
            <div class="password-wrapper">
                <label for="confirm_password" class="block text-sm font-medium text-[#4a3124] mb-2">
                    تأكيد كلمة المرور
                </label>
                <div class="password-input-wrapper">
                    <input type="password" id="confirm_password" name="confirm_password"
                           class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                           placeholder="••••••••" required>
                    <i class="fas fa-eye toggle-password" data-target="confirm_password" title="عرض كلمة المرور"></i>
                </div>
                <p id="password-match-error" class="text-xs font-medium text-[#d3504a] mt-1 hidden">كلمة المرور غير متطابقة</p>
            </div>
            <button type="submit"
                    class="w-full text-white bg-gradient-to-br from-[#704b38] to-[#896047] py-3 rounded-xl font-bold transition hover:from-[#5c3d2e] hover:to-[#704b38] focus:outline-none focus:ring-4 focus:ring-[#c69676]/50">
                تسجيل
            </button>
        </form>
        
        <p class="text-center text-xs text-[#6d5648] mt-6">
            هل لديك حساب بالفعل؟
            <a href="login.php" class="font-bold text-[#704b38] hover:text-[#5c3d2e] transition-colors">
                سجل الدخول الآن
            </a>
        </p>

        <p class="text-center text-xs text-[#6d5648] mt-2">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.getElementById('year').textContent = new Date().getFullYear();
        document.querySelectorAll('.toggle-password').forEach(icon => {
            icon.addEventListener('click', function() {
                const targetInput = document.getElementById(this.dataset.target);
                const type = targetInput.getAttribute('type') === 'password' ? 'text' : 'password';
                targetInput.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            });
        });
        const passwordInput = document.getElementById('password');
        const strengthProgress = document.getElementById('strength-progress');
        const strengthText = document.getElementById('strength-text');
        function checkPasswordStrength(password) {
            let strength = 0;
            const checks = [/.{8,}/, /[a-z]/, /[A-Z]/, /\d/, /[^a-zA-Z\d\s]/];
            checks.forEach(regex => {
                if (regex.test(password)) {
                    strength += 20;
                }
            });
            return strength;
        }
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
        const confirmPasswordInput = document.getElementById('confirm_password');
        const passwordMatchError = document.getElementById('password-match-error');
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
        <?php if (!empty($error_message)): ?>
            Swal.fire({
                title: 'خطأ',
                text: '<?php echo htmlspecialchars($error_message); ?>',
                icon: 'error',
                confirmButtonText: 'حسناً',
                confirmButtonColor: '#d3504a',
                background: '#fff',
                color: '#2e1e16'
            });
        <?php endif; ?>
    </script>
</body>
</html>