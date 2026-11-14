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
$bookingId = filter_var($_POST['booking_id'] ?? 0, FILTER_VALIDATE_INT);
$bookingId = $bookingId === false || $bookingId < 1 ? 0 : $bookingId;
$userId = (int) $_SESSION['user_id'];
$conn = db_connect();
$databaseClock = $conn->query('SELECT CURDATE() AS db_today, CURTIME() AS db_time')->fetch_assoc();
$today = $databaseClock['db_today'];
$currentTime = $databaseClock['db_time'];
$resultCode = 'closed';

if ($bookingId > 0) {
    $conn->begin_transaction();

    try {
        $bookingStmt = $conn->prepare(
            "SELECT b.user_id, b.booking_date, b.end_time, b.status,
                    b.is_public, b.max_buddies, r.capacity
             FROM bookings b
             JOIN rooms r ON r.room_id = b.room_id
             WHERE b.booking_id = ?
             FOR UPDATE"
        );
        $bookingStmt->bind_param('i', $bookingId);
        $bookingStmt->execute();
        $booking = $bookingStmt->get_result()->fetch_assoc();

        if (
            $booking &&
            (int) $booking['user_id'] !== $userId &&
            (int) $booking['is_public'] === 1 &&
            $booking['status'] === 'confirmed' &&
            ($booking['booking_date'] > $today ||
                ($booking['booking_date'] === $today && $booking['end_time'] > $currentTime))
        ) {
            $participantStmt = $conn->prepare(
                "SELECT COUNT(*) AS participant_count
                 FROM booking_participants
                 WHERE booking_id = ?"
            );
            $participantStmt->bind_param('i', $bookingId);
            $participantStmt->execute();
            $participantCount = (int) $participantStmt->get_result()->fetch_assoc()['participant_count'];
            $participantStmt->close();

            $participantLimit = min((int) $booking['max_buddies'], (int) $booking['capacity'] - 1);
            if ($participantCount >= $participantLimit) {
                $resultCode = 'full';
            } else {
                $joinStmt = $conn->prepare(
                    "INSERT INTO booking_participants (booking_id, user_id)
                     VALUES (?, ?)"
                );
                $joinStmt->bind_param('ii', $bookingId, $userId);
                $joinStmt->execute();
                $joinStmt->close();
                audit_log($conn, 'study_session.joined', 'booking', $bookingId);
                create_notification(
                    $conn,
                    (int) $booking['user_id'],
                    'study_buddy_joined',
                    'A student joined your study session',
                    'A student joined your public study session.',
                    'booking',
                    $bookingId
                );
                $resultCode = 'joined';
            }
        } elseif ($booking && (int) $booking['user_id'] === $userId) {
            $resultCode = 'owner';
        }

        $bookingStmt->close();
        if ($resultCode === 'joined') {
            $conn->commit();
        } else {
            $conn->rollback();
        }
    } catch (mysqli_sql_exception $exception) {
        $conn->rollback();
        if ((int) $exception->getCode() === 1062) {
            $resultCode = 'exists';
        } else {
            error_log('Study session join failed: ' . $exception->getMessage());
            $resultCode = 'error';
        }
    }
}

$conn->close();
header('Location: rooms.php?study_buddy=' . rawurlencode($resultCode));
exit();
