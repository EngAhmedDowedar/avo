<?php
session_start();
require_once 'includes/db.php';

header('Content-Type: application/json; charset=UTF-8');

$response = [
    'success' => false,
    'message' => 'حدث خطأ غير معروف.'
];

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    $response['message'] = 'غير مصرح لك بالوصول.';
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit();
}

/**
 * فحص وجود عمود في جدول (مع كاش داخلي)
 */
function columnExists(PDO $pdo, string $table, string $column): bool {
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) return $cache[$key];

    try {
        $sql = "SELECT 1
                  FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND COLUMN_NAME = ?
                 LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$table, $column]);
        $cache[$key] = (bool)$stmt->fetchColumn();
        return $cache[$key];
    } catch (PDOException $e) {
        // لو فشل الاستعلام نرجّع false ونكمل بفولباك
        $cache[$key] = false;
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    switch ($action) {
        case 'add_case':
            if (isset($_POST['case_number'], $_POST['title'], $_POST['client_id'], $_POST['status'])) {
                $case_number = trim($_POST['case_number']);
                $title = trim($_POST['title']);
                $client_id = (int)$_POST['client_id'];
                $status = trim($_POST['status']);
                $description = trim($_POST['description'] ?? '');

                if ($case_number === '' || $title === '' || $client_id <= 0 || $status === '') {
                    $response['message'] = 'الرجاء تعبئة جميع الحقول المطلوبة.';
                } else {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO cases (case_number, title, description, client_id, status) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$case_number, $title, $description, $client_id, $status]);
                        $response['success'] = true;
                        $response['message'] = 'تمت إضافة القضية بنجاح.';
                    } catch (PDOException $e) {
                        if ($e->getCode() == 23000) {
                            $response['message'] = 'رقم القضية هذا موجود بالفعل.';
                        } else {
                            http_response_code(500);
                            $response['message'] = 'حدث خطأ في قاعدة البيانات.';
                        }
                    }
                }
            } else {
                $response['message'] = 'بيانات غير مكتملة لإضافة القضية.';
            }
            break;

        case 'edit_case':
            if (isset($_POST['case_id'], $_POST['case_number'], $_POST['title'], $_POST['client_id'], $_POST['status'])) {
                $case_id = (int)$_POST['case_id'];
                $case_number = trim($_POST['case_number']);
                $title = trim($_POST['title']);
                $client_id = (int)$_POST['client_id'];
                $status = trim($_POST['status']);
                $description = trim($_POST['description'] ?? '');

                if ($case_number === '' || $title === '' || $client_id <= 0 || $status === '') {
                    $response['message'] = 'الرجاء تعبئة جميع الحقول المطلوبة.';
                } else {
                    try {
                        $stmt = $pdo->prepare("UPDATE cases SET case_number = ?, title = ?, description = ?, client_id = ?, status = ? WHERE case_id = ?");
                        $stmt->execute([$case_number, $title, $description, $client_id, $status, $case_id]);
                        $response['success'] = true;
                        $response['message'] = 'تم تعديل القضية بنجاح.';
                    } catch (PDOException $e) {
                        if ($e->getCode() == 23000) {
                            $response['message'] = 'رقم القضية هذا موجود بالفعل.';
                        } else {
                            http_response_code(500);
                            $response['message'] = 'حدث خطأ في قاعدة البيانات أثناء التعديل.';
                        }
                    }
                }
            } else {
                $response['message'] = 'بيانات غير مكتملة لتعديل القضية.';
            }
            break;

        case 'delete_case':
            if (isset($_POST['case_id'])) {
                $case_id = (int)$_POST['case_id'];
                try {
                    $stmt = $pdo->prepare("DELETE FROM cases WHERE case_id = ?");
                    $stmt->execute([$case_id]);
                    $response['success'] = true;
                    $response['message'] = 'تم حذف القضية بنجاح.';
                } catch (PDOException $e) {
                    http_response_code(500);
                    $response['message'] = 'حدث خطأ في قاعدة البيانات أثناء الحذف.';
                }
            } else {
                $response['message'] = 'معرف القضية غير موجود.';
            }
            break;

        case 'get_sessions':
            if (isset($_POST['case_id'])) {
                $case_id = (int)$_POST['case_id'];
                try {
                    // نضمن رجوع session_time من العمود أو من session_date
                    $stmt = $pdo->prepare("
                        SELECT
                            session_id,
                            case_id,
                            session_date,
                            COALESCE(session_time, TIME(session_date)) AS session_time,
                            description,
                            session_type,
                            court_name
                        FROM sessions
                        WHERE case_id = ?
                        ORDER BY session_date DESC
                    ");
                    $stmt->execute([$case_id]);
                    $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    if ($sessions) {
                        $response['success'] = true;
                        $response['sessions'] = $sessions;
                        $response['message'] = 'تم جلب الجلسات بنجاح.';
                    } else {
                        $response['message'] = 'لا توجد جلسات مسجلة لهذه القضية.';
                    }
                } catch (PDOException $e) {
                    http_response_code(500);
                    $response['message'] = 'حدث خطأ في قاعدة البيانات أثناء جلب الجلسات.';
                }
            } else {
                $response['message'] = 'معرف القضية غير موجود.';
            }
            break;

        case 'add_session':
            // مطلوب session_time + دمجه في session_date وتعبئة العمود session_time إن وُجد
            if (isset($_POST['case_id'], $_POST['session_date'], $_POST['description'], $_POST['session_time'])) {
                $case_id      = (int)$_POST['case_id'];
                $session_date = trim($_POST['session_date']);
                $session_time = trim($_POST['session_time']);
                $description  = trim($_POST['description']);

                if ($case_id <= 0 || $session_date === '' || $session_time === '' || $description === '') {
                    $response['message'] = 'الرجاء تعبئة جميع الحقول المطلوبة.';
                    echo json_encode($response, JSON_UNESCAPED_UNICODE);
                    exit;
                }

                // توحيد الوقت HH:MM:SS
                $ts_time = strtotime($session_time);
                if ($ts_time === false) {
                    $response['message'] = 'تنسيق الوقت غير صالح.';
                    echo json_encode($response, JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $session_time_std = date('H:i:s', $ts_time);

                // دمج التاريخ والوقت في DATETIME
                $ts_dt = strtotime($session_date . ' ' . $session_time_std);
                if ($ts_dt === false) {
                    $response['message'] = 'تنسيق التاريخ/الوقت غير صالح.';
                    echo json_encode($response, JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $session_datetime = date('Y-m-d H:i:s', $ts_dt);

                try {
                    $hasTimeCol = columnExists($pdo, 'sessions', 'session_time');
                    if ($hasTimeCol) {
                        $sql = "INSERT INTO sessions (case_id, session_date, session_time, description)
                                VALUES (?, ?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$case_id, $session_datetime, $session_time_std, $description]);
                    } else {
                        $sql = "INSERT INTO sessions (case_id, session_date, description)
                                VALUES (?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$case_id, $session_datetime, $description]);
                    }

                    $response['success'] = true;
                    $response['message'] = 'تمت إضافة الجلسة بنجاح.';
                    // Debug اختياري
                    $response['debug'] = [
                        'received_session_time' => $session_time,
                        'stored_session_time_std' => $session_time_std,
                        'stored_session_datetime' => $session_datetime,
                        'has_session_time_column' => $hasTimeCol
                    ];
                } catch (PDOException $e) {
                    http_response_code(500);
                    $response['message'] = 'حدث خطأ في قاعدة البيانات أثناء إضافة الجلسة: ' . $e->getMessage();
                }
            } else {
                $response['message'] = 'بيانات غير مكتملة لإضافة الجلسة.';
            }
            break;

        case 'delete_session':
            if (isset($_POST['session_id'])) {
                $session_id = (int)$_POST['session_id'];
                try {
                    $stmt = $pdo->prepare("DELETE FROM sessions WHERE session_id = ?");
                    $stmt->execute([$session_id]);
                    $response['success'] = true;
                    $response['message'] = 'تم حذف الجلسة بنجاح.';
                } catch (PDOException $e) {
                    http_response_code(500);
                    $response['message'] = 'حدث خطأ في قاعدة البيانات أثناء حذف الجلسة: ' . $e->getMessage();
                }
            } else {
                $response['message'] = 'معرف الجلسة غير موجود.';
            }
            break;

        case 'get_session_details':
            if (isset($_POST['session_id'])) {
                $session_id = (int)$_POST['session_id'];
                try {
                    $stmt = $pdo->prepare("
                        SELECT
                            session_id,
                            case_id,
                            session_date,
                            COALESCE(session_time, TIME(session_date)) AS session_time,
                            description,
                            session_type,
                            court_name
                        FROM sessions
                        WHERE session_id = ?
                        LIMIT 1
                    ");
                    $stmt->execute([$session_id]);
                    $session = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($session) {
                        $response['success'] = true;
                        $response['session'] = $session;
                        $response['message'] = 'تم جلب تفاصيل الجلسة بنجاح.';
                    } else {
                        $response['message'] = 'لم يتم العثور على الجلسة.';
                    }
                } catch (PDOException $e) {
                    http_response_code(500);
                    $response['message'] = 'حدث خطأ في قاعدة البيانات أثناء جلب تفاصيل الجلسة: ' . $e->getMessage();
                }
            } else {
                $response['message'] = 'معرف الجلسة غير موجود.';
            }
            break;

        case 'add_file':
            if (isset($_FILES['file'])) {
                $user_id = (int)$_SESSION['user_id'];
                $case_id = isset($_POST['case_id']) ? (int)$_POST['case_id'] : null;

                $upload_dir = 'uploads/files/';
                if (!is_dir($upload_dir)) {
                    @mkdir($upload_dir, 0777, true);
                }

                $file_name = basename($_FILES['file']['name']);
                $file_path = $upload_dir . uniqid('', true) . '_' . $file_name;
                $file_tmp_name = $_FILES['file']['tmp_name'];

                if (move_uploaded_file($file_tmp_name, $file_path)) {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO files (case_id, user_id, file_name, file_path) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$case_id, $user_id, $file_name, $file_path]);
                        $response['success'] = true;
                        $response['message'] = 'تم رفع الملف بنجاح.';
                    } catch (PDOException $e) {
                        if (file_exists($file_path)) {
                            @unlink($file_path);
                        }
                        http_response_code(500);
                        $response['message'] = 'خطأ في قاعدة البيانات أثناء إضافة الملف: ' . $e->getMessage();
                    }
                } else {
                    http_response_code(400);
                    $response['message'] = 'فشل نقل الملف المرفوع.';
                }
            } else {
                $response['message'] = 'الرجاء اختيار ملف لرفعه.';
            }
            break;

        case 'add_appointment':
            // مدخلات: case_id, session_date, session_time, description, session_type?, court_name?
            if (isset($_POST['case_id'], $_POST['session_date'], $_POST['description'], $_POST['session_time'])) {
                $case_id      = (int)$_POST['case_id'];
                $session_date = trim($_POST['session_date']);
                $session_time = trim($_POST['session_time']);
                $description  = trim($_POST['description']);
                $session_type = trim($_POST['session_type'] ?? '');
                $court_name   = trim($_POST['court_name'] ?? '');

                if ($case_id <= 0 || $session_date === '' || $session_time === '' || $description === '') {
                    $response['message'] = 'الرجاء تعبئة جميع الحقول المطلوبة.';
                    echo json_encode($response, JSON_UNESCAPED_UNICODE);
                    exit;
                }

                // توحيد الوقت HH:MM:SS
                $ts_time = strtotime($session_time);
                if ($ts_time === false) {
                    $response['message'] = 'تنسيق الوقت غير صالح.';
                    echo json_encode($response, JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $session_time_std = date('H:i:s', $ts_time);

                // دمج التاريخ والوقت في session_date (DATETIME)
                $ts = strtotime($session_date . ' ' . $session_time_std);
                if ($ts === false) {
                    $response['message'] = 'تنسيق التاريخ/الوقت غير صالح.';
                    echo json_encode($response, JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $session_datetime = date('Y-m-d H:i:s', $ts);

                try {
                    $hasTimeCol   = columnExists($pdo, 'sessions', 'session_time');
                    $hasTypeCol   = columnExists($pdo, 'sessions', 'session_type');
                    $hasCourtCol  = columnExists($pdo, 'sessions', 'court_name');

                    if ($hasTimeCol && $hasTypeCol && $hasCourtCol) {
                        $sql = "INSERT INTO sessions (case_id, session_date, session_time, description, session_type, court_name)
                                VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$case_id, $session_datetime, $session_time_std, $description,
                                        $session_type !== '' ? $session_type : null,
                                        $court_name !== '' ? $court_name : null]);
                    } elseif ($hasTimeCol) {
                        $sql = "INSERT INTO sessions (case_id, session_date, session_time, description)
                                VALUES (?, ?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$case_id, $session_datetime, $session_time_std, $description]);
                    } else {
                        $sql = "INSERT INTO sessions (case_id, session_date, description)
                                VALUES (?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$case_id, $session_datetime, $description]);
                    }

                    $response['success'] = true;
                    $response['message'] = 'تمت إضافة الموعد بنجاح.';
                    // Debug اختياري
                    $response['debug'] = [
                        'received_session_time' => $session_time,
                        'stored_session_time_std' => $session_time_std,
                        'stored_session_datetime' => $session_datetime,
                        'has_columns' => [
                            'session_time' => $hasTimeCol,
                            'session_type' => $hasTypeCol,
                            'court_name'   => $hasCourtCol,
                        ],
                    ];
                } catch (PDOException $e) {
                    http_response_code(500);
                    $response['message'] = 'حدث خطأ في قاعدة البيانات: ' . $e->getMessage();
                }
            } else {
                $response['message'] = 'بيانات غير مكتملة لإضافة الموعد.';
            }
            break;

        /* ====== المالية: إضافة/تعديل/حذف معاملة ====== */
        case 'add_transaction':
            // required: amount, type, payment_method
            $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
            $type   = trim($_POST['type'] ?? '');
            $method = trim($_POST['payment_method'] ?? '');
            $client_id = isset($_POST['client_id']) && $_POST['client_id'] !== '' ? (int)$_POST['client_id'] : null;
            $case_id   = isset($_POST['case_id']) && $_POST['case_id'] !== '' ? (int)$_POST['case_id'] : null;
            $notes  = trim($_POST['notes'] ?? '');

            if ($amount <= 0 || ($type !== 'income' && $type !== 'expense') || $method === '') {
                $response['message'] = 'بيانات المعاملة غير مكتملة أو غير صحيحة.';
                break;
            }
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO transactions (client_id, case_id, amount, type, payment_method, notes)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $client_id,
                    $case_id,
                    $amount,
                    $type,
                    $method,
                    $notes !== '' ? $notes : null
                ]);
                $response['success'] = true;
                $response['message'] = 'تمت إضافة المعاملة بنجاح.';
            } catch (PDOException $e) {
                http_response_code(500);
                $response['message'] = 'خطأ في قاعدة البيانات أثناء إضافة المعاملة.';
            }
            break;

        case 'edit_transaction':
            $tx_id = isset($_POST['transaction_id']) ? (int)$_POST['transaction_id'] : 0;
            $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
            $type   = trim($_POST['type'] ?? '');
            $method = trim($_POST['payment_method'] ?? '');
            $client_id = isset($_POST['client_id']) && $_POST['client_id'] !== '' ? (int)$_POST['client_id'] : null;
            $case_id   = isset($_POST['case_id']) && $_POST['case_id'] !== '' ? (int)$_POST['case_id'] : null;
            $notes  = trim($_POST['notes'] ?? '');

            if ($tx_id <= 0 || $amount <= 0 || ($type !== 'income' && $type !== 'expense') || $method === '') {
                $response['message'] = 'بيانات غير صحيحة لتعديل المعاملة.';
                break;
            }
            try {
                $stmt = $pdo->prepare("
                    UPDATE transactions
                       SET client_id = ?, case_id = ?, amount = ?, type = ?, payment_method = ?, notes = ?
                     WHERE transaction_id = ?
                ");
                $stmt->execute([
                    $client_id,
                    $case_id,
                    $amount,
                    $type,
                    $method,
                    $notes !== '' ? $notes : null,
                    $tx_id
                ]);
                $response['success'] = true;
                $response['message'] = 'تم تحديث المعاملة بنجاح.';
            } catch (PDOException $e) {
                http_response_code(500);
                $response['message'] = 'خطأ في قاعدة البيانات أثناء تحديث المعاملة.';
            }
            break;

        case 'delete_transaction':
            $tx_id = isset($_POST['transaction_id']) ? (int)$_POST['transaction_id'] : 0;
            if ($tx_id <= 0) {
                $response['message'] = 'معرف المعاملة غير صالح.';
                break;
            }
            try {
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE transaction_id = ?");
                $stmt->execute([$tx_id]);
                $response['success'] = true;
                $response['message'] = 'تم حذف المعاملة بنجاح.';
            } catch (PDOException $e) {
                http_response_code(500);
                $response['message'] = 'خطأ في قاعدة البيانات أثناء حذف المعاملة.';
            }
            break;
        /* ====== نهاية المالية ====== */

        /* ====== الفواتير: إضافة/تعديل/حذف فاتورة ====== */
        case 'add_invoice':
            $invoice_number = trim($_POST['invoice_number'] ?? '');
            $client_id      = isset($_POST['client_id']) && $_POST['client_id'] !== '' ? (int)$_POST['client_id'] : null;
            $case_id        = isset($_POST['case_id']) && $_POST['case_id'] !== '' ? (int)$_POST['case_id'] : null;
            $amount         = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
            $issue_date     = trim($_POST['issue_date'] ?? '');
            $due_date       = trim($_POST['due_date'] ?? '');
            $status         = trim($_POST['status'] ?? 'مسودة');
            $notes          = trim($_POST['notes'] ?? '');
            $created_by     = (int)$_SESSION['user_id'];

            if ($invoice_number === '' || $client_id === null || $amount <= 0 || $issue_date === '' || $due_date === '') {
                $response['message'] = 'الرجاء تعبئة جميع الحقول المطلوبة بشكل صحيح.';
                break;
            }

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO invoices (invoice_number, client_id, case_id, amount, issue_date, due_date, status, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$invoice_number, $client_id, $case_id, $amount, $issue_date, $due_date, $status, $notes, $created_by]);
                $response['success'] = true;
                $response['message'] = 'تمت إضافة الفاتورة بنجاح.';
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $response['message'] = 'رقم الفاتورة هذا موجود بالفعل.';
                } else {
                    http_response_code(500);
                    $response['message'] = 'خطأ في قاعدة البيانات أثناء إضافة الفاتورة.';
                }
            }
            break;

        case 'edit_invoice':
            $invoice_id     = isset($_POST['invoice_id']) ? (int)$_POST['invoice_id'] : 0;
            $invoice_number = trim($_POST['invoice_number'] ?? '');
            $client_id      = isset($_POST['client_id']) && $_POST['client_id'] !== '' ? (int)$_POST['client_id'] : null;
            $case_id        = isset($_POST['case_id']) && $_POST['case_id'] !== '' ? (int)$_POST['case_id'] : null;
            $amount         = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
            $issue_date     = trim($_POST['issue_date'] ?? '');
            $due_date       = trim($_POST['due_date'] ?? '');
            $status         = trim($_POST['status'] ?? 'مسودة');
            $notes          = trim($_POST['notes'] ?? '');

            if ($invoice_id <= 0 || $invoice_number === '' || $client_id === null || $amount <= 0 || $issue_date === '' || $due_date === '') {
                $response['message'] = 'بيانات غير صحيحة لتعديل الفاتورة.';
                break;
            }
            try {
                $stmt = $pdo->prepare("
                    UPDATE invoices
                       SET invoice_number = ?, client_id = ?, case_id = ?, amount = ?, issue_date = ?, due_date = ?, status = ?, notes = ?
                     WHERE id = ?
                ");
                $stmt->execute([$invoice_number, $client_id, $case_id, $amount, $issue_date, $due_date, $status, $notes, $invoice_id]);
                $response['success'] = true;
                $response['message'] = 'تم تحديث الفاتورة بنجاح.';
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $response['message'] = 'رقم الفاتورة هذا موجود بالفعل.';
                } else {
                    http_response_code(500);
                    $response['message'] = 'خطأ في قاعدة البيانات أثناء تحديث الفاتورة.';
                }
            }
            break;

        case 'delete_invoice':
            $invoice_id = isset($_POST['invoice_id']) ? (int)$_POST['invoice_id'] : 0;
            if ($invoice_id <= 0) {
                $response['message'] = 'معرف الفاتورة غير صالح.';
                break;
            }
            try {
                $stmt = $pdo->prepare("DELETE FROM invoices WHERE id = ?");
                $stmt->execute([$invoice_id]);
                $response['success'] = true;
                $response['message'] = 'تم حذف الفاتورة بنجاح.';
            } catch (PDOException $e) {
                http_response_code(500);
                $response['message'] = 'خطأ في قاعدة البيانات أثناء حذف الفاتورة.';
            }
            break;

        case 'get_invoice_details':
            $invoice_id = isset($_POST['invoice_id']) ? (int)$_POST['invoice_id'] : 0;
            if ($invoice_id <= 0) {
                $response['message'] = 'معرف الفاتورة غير موجود.';
                break;
            }
            try {
                $stmt = $pdo->prepare("
                    SELECT i.*, c.name AS client_name, ca.case_number
                    FROM invoices i
                    LEFT JOIN clients c ON i.client_id = c.client_id
                    LEFT JOIN cases ca ON i.case_id = ca.case_id
                    WHERE i.id = ?
                    LIMIT 1
                ");
                $stmt->execute([$invoice_id]);
                $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($invoice) {
                    $response['success'] = true;
                    $response['invoice'] = $invoice;
                    $response['message'] = 'تم جلب تفاصيل الفاتورة بنجاح.';
                } else {
                    $response['message'] = 'لم يتم العثور على الفاتورة.';
                }
            } catch (PDOException $e) {
                http_response_code(500);
                $response['message'] = 'خطأ في قاعدة البيانات أثناء جلب تفاصيل الفاتورة.';
            }
            break;

        default:
            http_response_code(400);
            $response['message'] = 'إجراء غير صالح.';
            break;
    }
} else {
    http_response_code(400);
    $response['message'] = 'طريقة الطلب غير صالحة أو الإجراء مفقود.';
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit();