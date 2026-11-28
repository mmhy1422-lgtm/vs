<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole(['staff', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: bookings.php');
    exit();
}

require_csrf_token();

$conn = db_connect();
$bookingId = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
$action = sanitize($_POST['action'] ?? '');
$transitions = [
    'confirm' => ['pending', 'pending', 'confirmed'],
    'cancel' => ['pending', 'confirmed', 'cancelled'],
];

if ($bookingId === false || $bookingId < 1 || !isset($transitions[$action])) {
    header('Location: bookings.php?error=' . rawurlencode('Invalid booking action'));
    exit();
}

$statusOne = $transitions[$action][0];
$statusTwo = $transitions[$action][1];
$newStatus = $transitions[$action][2];
$conn->begin_transaction();
$updated = false;
try {
    $bookingStmt = $conn->prepare(
        "SELECT user_id, room_id, booking_date, start_time, end_time, status
         FROM bookings
         WHERE booking_id = ? AND status IN (?, ?)
         FOR UPDATE"
    );
    $bookingStmt->bind_param('iss', $bookingId, $statusOne, $statusTwo);
    $bookingStmt->execute();
    $booking = $bookingStmt->get_result()->fetch_assoc();

    if ($booking) {
        $stmt = $conn->prepare("UPDATE bookings SET status = ? WHERE booking_id = ? AND status = ?");
        $stmt->bind_param('sis', $newStatus, $bookingId, $booking['status']);
        $stmt->execute();
        $updated = $stmt->affected_rows === 1;
        $stmt->close();

        if ($updated) {
            audit_log($conn, 'booking.' . $newStatus, 'booking', $bookingId, [
                'before_status' => $booking['status'],
                'after_status' => $newStatus,
            ]);

            if ($action === 'confirm') {
                create_notification(
                    $conn,
                    (int) $booking['user_id'],
                    'booking_confirmed',
                    'Booking confirmed',
                    'Your booking request has been confirmed. Open My Bookings for details.',
                    'booking',
                    $bookingId
                );
            } elseif ($action === 'cancel') {
                notify_waitlist_for_booking(
                    $conn,
                    $bookingId,
                    (int) $booking['room_id'],
                    $booking['booking_date'],
                    $booking['start_time'],
                    $booking['end_time']
                );
            }
        }
    }

    $bookingStmt->close();
    $conn->commit();
} catch (Throwable $exception) {
    $conn->rollback();
    error_log('Staff booking status update failed: ' . $exception->getMessage());
    header('Location: bookings.php?error=' . rawurlencode('Could not update booking status'));
    $conn->close();
    exit();
}

if ($updated) {
    $messages = [
        'confirm' => 'Booking confirmed / تم تأكيد الحجز',
        'cancel' => 'Booking cancelled / تم إلغاء الحجز',
    ];
    header('Location: bookings.php?success=' . rawurlencode($messages[$action]));
} else {
    header('Location: bookings.php?error=' . rawurlencode('Booking status has changed or booking was not found'));
}

$conn->close();
exit();
