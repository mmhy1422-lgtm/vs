<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$conn = db_connect();
header('Content-Type: application/json; charset=utf-8');
$databaseClock = $conn->query('SELECT CURDATE() AS db_today, CURTIME() AS db_time')->fetch_assoc();
$today = $databaseClock['db_today'];
$currentTime = $databaseClock['db_time'];

$roomId = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT);
$dateValue = $_GET['date'] ?? '';
$bookingDate = is_string($dateValue) ? $dateValue : '';
$duration = filter_var($_GET['duration'] ?? null, FILTER_VALIDATE_INT);
$parsedDate = DateTime::createFromFormat('!Y-m-d', $bookingDate);

if (
    $roomId === false || $roomId < 1 ||
    $duration === false || $duration < 1 || $duration > 4 ||
    !$parsedDate || $parsedDate->format('Y-m-d') !== $bookingDate ||
    $bookingDate < $today
) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid room, date, or duration.'], JSON_UNESCAPED_UNICODE);
    exit();
}

$roomStmt = $conn->prepare("SELECT room_id FROM rooms WHERE room_id = ? AND status = 'available'");
$roomStmt->bind_param('i', $roomId);
$roomStmt->execute();
$roomResult = $roomStmt->get_result();

if (!$roomResult->fetch_assoc()) {
    http_response_code(404);
    echo json_encode(['error' => 'Room is not available.'], JSON_UNESCAPED_UNICODE);
    $roomStmt->close();
    $conn->close();
    exit();
}
$roomStmt->close();

$busyStmt = $conn->prepare(
    "SELECT start_time, end_time
     FROM bookings
     WHERE room_id = ?
       AND booking_date = ?
       AND status IN ('pending', 'confirmed', 'checked_in')"
);
$busyStmt->bind_param('is', $roomId, $bookingDate);
$busyStmt->execute();
$busyResult = $busyStmt->get_result();
$busyIntervals = [];

while ($booking = $busyResult->fetch_assoc()) {
    $busyIntervals[] = [
        'start' => (int) substr($booking['start_time'], 0, 2) * 60 + (int) substr($booking['start_time'], 3, 2),
        'end' => (int) substr($booking['end_time'], 0, 2) * 60 + (int) substr($booking['end_time'], 3, 2),
    ];
}

$slots = [];
$durationMinutes = $duration * 60;
$isToday = $bookingDate === $today;
$nowMinutes = (int) substr($currentTime, 0, 2) * 60 + (int) substr($currentTime, 3, 2);

for ($start = 8 * 60; $start + $durationMinutes <= 22 * 60; $start += 30) {
    $end = $start + $durationMinutes;
    if ($isToday && $start <= $nowMinutes) {
        continue;
    }

    $available = true;
    foreach ($busyIntervals as $interval) {
        if ($interval['start'] < $end && $interval['end'] > $start) {
            $available = false;
            break;
        }
    }

    $slots[] = [
        'start' => sprintf('%02d:%02d', intdiv($start, 60), $start % 60),
        'end' => sprintf('%02d:%02d', intdiv($end, 60), $end % 60),
        'available' => $available,
    ];
}

$availableCount = count(array_filter($slots, static function ($slot) {
    return $slot['available'];
}));

echo json_encode(['slots' => $slots, 'available_count' => $availableCount], JSON_UNESCAPED_UNICODE);

$busyStmt->close();
$conn->close();
