<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: bookings.php');
    exit();
}

require_csrf_token();
$booking_id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
$booking_id = $booking_id === false ? 0 : $booking_id;
$conn = db_connect();
$stmt = $conn->prepare("SELECT * FROM bookings WHERE booking_id = ? AND user_id = ? AND status = 'confirmed'");
$stmt->bind_param("ii", $booking_id, $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();
$booking = $result->fetch_assoc();

if (!$booking) {
    header('Location: bookings.php?error=Cannot cancel this booking');
    exit();
}

if (strtotime($booking['booking_date']) < strtotime(date('Y-m-d'))) {
    header('Location: bookings.php?error=Cannot cancel past bookings');
    exit();
}

$conn->begin_transaction();
try {
    $stmt2 = $conn->prepare("UPDATE bookings SET status = 'cancelled' WHERE booking_id = ? AND user_id = ? AND status = 'confirmed'");
    $stmt2->bind_param("ii", $booking_id, $_SESSION['user_id']);
    $stmt2->execute();

    if ($stmt2->affected_rows !== 1) {
        $conn->rollback();
        header('Location: bookings.php?error=' . rawurlencode('Booking could not be cancelled'));
        exit();
    }

    audit_log($conn, 'booking.cancelled', 'booking', $booking_id, [
        'source' => 'student',
        'room_id' => (int) $booking['room_id'],
        'booking_date' => $booking['booking_date'],
    ]);
    notify_waitlist_for_booking(
        $conn,
        $booking_id,
        (int) $booking['room_id'],
        $booking['booking_date'],
        $booking['start_time'],
        $booking['end_time']
    );
    $conn->commit();
    header('Location: bookings.php?success=' . rawurlencode('Booking cancelled successfully / تم إلغاء الحجز بنجاح'));
} catch (Throwable $exception) {
    $conn->rollback();
    error_log('Student booking cancellation failed: ' . $exception->getMessage());
    header('Location: bookings.php?error=' . rawurlencode('Error cancelling booking / حدث خطأ'));
}
$stmt->close();
$stmt2->close();
$conn->close();
exit();
?>
