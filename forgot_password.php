<?php
session_start();
require_once 'includes/db.php';
require_once 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

$message = '';
$is_error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        if (!$user['is_verified']) {
            $message = "حسابك غير مفعل. يرجى تفعيله أولاً.";
            $is_error = true;
        } else {
            $token = bin2hex(random_bytes(16));
            $stmt_insert = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)");
            $stmt_insert->execute([$email, $token]);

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

                $mail->setFrom('your_email@gmail.com', 'نظام الأفوكاتو');
                $mail->addAddress($email, $user['name']);

                $mail->isHTML(true);
                $mail->Subject = 'طلب استعادة كلمة المرور';
                $mail->Body    = '
                    <div style="direction: rtl; text-align: right; font-family: Almarai, sans-serif;">
                        <h2>مرحباً ' . htmlspecialchars($user['name']) . ',</h2>
                        <p>لقد طلبنا استعادة كلمة المرور لحسابك. لتغيير كلمة المرور، اضغط على الرابط التالي:</p>
                        <a href="http://localhost/avocato_professional/reset_password.php?token=' . urlencode($token) . '"
                            style="display: inline-block; padding: 10px 20px; background-color: #c9a227; color: #fff; text-decoration: none; border-radius: 8px;">
                            إعادة تعيين كلمة المرور
                        </a>
                        <p>الرابط صالح لمدة ساعة واحدة فقط.</p>
                    </div>';
                $mail->send();
                $message = "تم إرسال رابط استعادة كلمة المرور إلى بريدك الإلكتروني.";
            } catch (Exception $e) {
                $message = "فشل في إرسال رسالة استعادة كلمة المرور. يرجى المحاولة مرة أخرى لاحقاً.";
                $is_error = true;
            }
        }
    } else {
        $message = "البريد الإلكتروني غير مسجل في النظام.";
        $is_error = true;
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>نسيت كلمة المرور - نظام الأفوكاتو</title>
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
        .form-input { border: 1px solid #eadfd6; background-color: #f8f2ec; }
        .form-input:focus { border-color: #c9a227; box-shadow: 0 0 0 3px rgba(201, 162, 39, 0.25); }
    </style>
</head>
<body class="h-full flex items-center justify-center p-4">
    <div class="form-container w-full max-w-md p-8 rounded-2xl">
        <div class="flex flex-col items-center justify-center mb-6">
            <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-3"
                 style="background:linear-gradient(145deg,#c9a227,#e6c875); box-shadow:0 6px 18px -6px rgba(201,162,39,.55);">
                <i class="fas fa-lock text-[#3a271d] text-3xl"></i>
            </div>
            <h1 class="text-3xl font-extrabold text-[#2e1e16]">نسيت كلمة المرور</h1>
            <p class="text-sm text-center text-[#6d5648] mt-2">
                أدخل بريدك الإلكتروني لإعادة تعيين كلمة المرور
            </p>
        </div>

        <form action="forgot_password.php" method="POST" class="space-y-6">
            <div>
                <label for="email" class="block text-sm font-medium text-[#4a3124] text-right mb-2">
                    البريد الإلكتروني
                </label>
                <input type="email" id="email" name="email"
                       class="form-input w-full px-4 py-2 rounded-xl focus:outline-none transition"
                       placeholder="example@avocato.com" required>
            </div>
            <button type="submit"
                    class="w-full text-white bg-gradient-to-br from-[#704b38] to-[#896047] py-3 rounded-xl font-bold transition hover:from-[#5c3d2e] hover:to-[#896047] focus:outline-none focus:ring-4 focus:ring-[#c69676]/50">
                إرسال رابط استعادة
            </button>
        </form>
        
        <p class="text-center text-xs text-[#6d5648] mt-6">
            <a href="login.php" class="font-bold text-[#704b38] hover:text-[#5c3d2e] transition-colors">
                العودة لتسجيل الدخول
            </a>
        </p>

        <p class="text-center text-xs text-[#6d5648] mt-2">
            © <span id="year"></span> نظام الأفوكاتو - جميع الحقوق محفوظة
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.getElementById('year').textContent = new Date().getFullYear();
        <?php if (!empty($message)): ?>
            Swal.fire({
                title: '<?php echo $is_error ? "خطأ" : "نجاح"; ?>',
                text: '<?php echo htmlspecialchars($message); ?>',
                icon: '<?php echo $is_error ? "error" : "success"; ?>',
                confirmButtonText: 'حسناً',
                confirmButtonColor: '<?php echo $is_error ? "#d3504a" : "#c9a227"; ?>',
                background: '#fff',
                color: '#2e1e16'
            });
        <?php endif; ?>
    </script>
</body>
</html>