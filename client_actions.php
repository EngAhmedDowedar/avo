<?php
session_start();
require_once 'includes/db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'add_client':
        // Add client logic
        try {
            $name = $_POST['name'] ?? '';
            $email = $_POST['email'] ?? '';
            $phone = $_POST['phone'] ?? '';
            $company_name = $_POST['company_name'] ?? '';
            
            if (empty($name) || empty($email) || empty($phone)) {
                echo json_encode(['success' => false, 'message' => 'الاسم، البريد الإلكتروني، ورقم الهاتف مطلوبة.']);
                exit();
            }

            $stmt = $pdo->prepare("INSERT INTO clients (name, email, phone, company_name) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $email, $phone, $company_name]);
            echo json_encode(['success' => true, 'message' => 'تم إضافة العميل بنجاح.']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()]);
        }
        break;

    case 'edit_client':
        // Edit client logic
        try {
            $client_id = $_POST['client_id'] ?? '';
            $name = $_POST['name'] ?? '';
            $email = $_POST['email'] ?? '';
            $phone = $_POST['phone'] ?? '';
            $company_name = $_POST['company_name'] ?? '';

            if (empty($client_id) || empty($name) || empty($email) || empty($phone)) {
                echo json_encode(['success' => false, 'message' => 'جميع البيانات مطلوبة.']);
                exit();
            }

            $stmt = $pdo->prepare("UPDATE clients SET name = ?, email = ?, phone = ?, company_name = ? WHERE client_id = ?");
            $stmt->execute([$name, $email, $phone, $company_name, $client_id]);
            echo json_encode(['success' => true, 'message' => 'تم تحديث بيانات العميل بنجاح.']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()]);
        }
        break;

    case 'delete_client':
        // Delete client and related cases logic (Cascade Delete)
        try {
            $client_id = $_POST['client_id'] ?? '';
            if (empty($client_id)) {
                echo json_encode(['success' => false, 'message' => 'معرّف العميل مفقود.']);
                exit();
            }

            // Begin a transaction to ensure data integrity
            $pdo->beginTransaction();

            // 1. Delete related cases
            $stmt_delete_cases = $pdo->prepare("DELETE FROM cases WHERE client_id = ?");
            $stmt_delete_cases->execute([$client_id]);

            // 2. Delete the client
            $stmt_delete_client = $pdo->prepare("DELETE FROM clients WHERE client_id = ?");
            $stmt_delete_client->execute([$client_id]);

            $pdo->commit();

            echo json_encode(['success' => true, 'message' => 'تم حذف العميل وجميع قضاياه بنجاح.']);
        } catch (PDOException $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()]);
        }
        break;

    case 'view_client':
        // View client details logic
        try {
            $client_id = $_POST['client_id'] ?? '';
            if (empty($client_id)) {
                echo json_encode(['success' => false, 'message' => 'معرّف العميل مفقود.']);
                exit();
            }

            // Fetch client data
            $stmt_client = $pdo->prepare("SELECT * FROM clients WHERE client_id = ?");
            $stmt_client->execute([$client_id]);
            $client_data = $stmt_client->fetch(PDO::FETCH_ASSOC);

            // Fetch related cases
            $stmt_cases = $pdo->prepare("SELECT * FROM cases WHERE client_id = ? ORDER BY created_at DESC");
            $stmt_cases->execute([$client_id]);
            $cases_data = $stmt_cases->fetchAll(PDO::FETCH_ASSOC);

            if ($client_data) {
                echo json_encode(['success' => true, 'client' => $client_data, 'cases' => $cases_data]);
            } else {
                echo json_encode(['success' => false, 'message' => 'العميل غير موجود.']);
            }
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()]);
        }
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action.']);
        break;
}