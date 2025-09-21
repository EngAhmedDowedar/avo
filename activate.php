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
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND is_verified = FALSE");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $verification_code = rand(100000, 999999);
        $stmt_update = $pdo->prepare("UPDATE users SET verification_code = ? WHERE user_id = ?");
        $stmt_update->execute([$verification_code, $user['user_id']]);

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
            $mail->Subject = 'رمز تفعيل حسابك - نظام الأفوكاتو';
            $mail->Body    = '
                <div style="direction: rtl; text-align: right; font-family: Almarai, sans-serif;">
                    <h2>مرحباً ' . htmlspecialchars($user['name']) . ',</h2>
                    <p>شكراً لتسجيلك في نظام الأفوكاتو المحترف. يرجى استخدام رمز التحقق المكون من 6 أرقام لتأكيد حسابك:</p>
                    <h3 style="background-color: #f3ece6; padding: 10px; border-radius: 8px; color: #704b38; font-size: 24px; text-align: center;">' . htmlspecialchars($verification_code) . '</h3>
                    <p>أدخل هذا الرمز في صفحة التأكيد لإنهاء عملية التسجيل.</p>
                </div>';
                
            $mail->send();
            
            $_SESSION['status_message'] = "تم إرسال رمز تحقق جديد إلى بريدك الإلكتروني. يرجى التحقق من صندوق الوارد.";
            header("Location: verify.php");
            exit();
            
        } catch (Exception $e) {
            $message = "فشل في إرسال رسالة التحقق. يرجى المحاولة مرة أخرى لاحقاً.";
            $is_error = true;
        }

    } else {
        $message = "لا يوجد حساب غير مفعل بهذا البريد الإلكتروني.";
        $is_error = true;
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="UTF-8" />
    <title>تفعيل الحساب - نظام الأفوكاتو</title>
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
    <div class="form-container w-full max-w-md p-8 rounded-2xl text-center">
        <div class="flex flex-col items-center justify-center mb-6">
            <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-3"
                 style="background:linear-gradient(145deg,#c9a227,#e6c875); box-shadow:0 6px 18px -6px rgba(201,162,39,.55);">
                <i class="fas fa-envelope text-[#3a271d] text-3xl"></i>
            </div>
            <h1 class="text-3xl font-extrabold text-[#2e1e16]">تفعيل الحساب</h1>
            <p class="text-sm text-center text-[#6d5648] mt-2">
                أدخل بريدك الإلكتروني لإعادة إرسال رمز التفعيل.
            </p>
        </div>

        <form action="activate.php" method="POST" class="space-y-6">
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
                إرسال رمز التفعيل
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