<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('administrator');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

require_csrf_token();
$userId = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
$userId = $userId === false || $userId < 1 ? 0 : $userId;
$actorId = (int) $_SESSION['user_id'];
$conn = db_connect();

if ($userId === 0 || $userId === $actorId) {
    $conn->close();
    header('Location: users.php?error=' . rawurlencode('Invalid account status change'));
    exit();
}

$conn->begin_transaction();
try {
    $userStmt = $conn->prepare("SELECT status FROM users WHERE user_id = ? FOR UPDATE");
    $userStmt->bind_param('i', $userId);
    $userStmt->execute();
    $user = $userStmt->get_result()->fetch_assoc();

    if (!$user) {
        $conn->rollback();
        $userStmt->close();
        $conn->close();
        header('Location: users.php?error=' . rawurlencode('User not found'));
        exit();
    }

    $newStatus = $user['status'] === 'active' ? 'inactive' : 'active';
    $updateStmt = $conn->prepare("UPDATE users SET status = ? WHERE user_id = ?");
    $updateStmt->bind_param('si', $newStatus, $userId);
    $updateStmt->execute();
    audit_log($conn, 'user.status_changed', 'user', $userId, [
        'before_status' => $user['status'],
        'after_status' => $newStatus,
    ]);
    $conn->commit();
    $userStmt->close();
    $updateStmt->close();
    $conn->close();
    header('Location: users.php?success=' . rawurlencode('User status updated / تم تحديث حالة المستخدم'));
    exit();
} catch (mysqli_sql_exception $exception) {
    $conn->rollback();
    error_log('Administrator user status change failed: ' . $exception->getMessage());
    $conn->close();
    header('Location: users.php?error=' . rawurlencode('Could not update user status'));
    exit();
}
