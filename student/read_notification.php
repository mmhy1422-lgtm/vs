<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

require_csrf_token();
$notificationId = filter_var($_POST['notification_id'] ?? 0, FILTER_VALIDATE_INT);
$notificationId = $notificationId === false || $notificationId < 1 ? 0 : $notificationId;
$userId = (int) $_SESSION['user_id'];
$conn = db_connect();

if ($notificationId > 0) {
    $stmt = $conn->prepare(
        "UPDATE notifications
         SET is_read = 1, read_at = NOW()
         WHERE notification_id = ? AND user_id = ? AND is_read = 0"
    );
    $stmt->bind_param('ii', $notificationId, $userId);
    $stmt->execute();
    $stmt->close();
}

$conn->close();
header('Location: rooms.php');
exit();
