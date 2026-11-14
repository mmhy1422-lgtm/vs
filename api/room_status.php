<?php
require_once '../includes/functions.php';
require_once '../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function respond_json($statusCode, $payload) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
}

$expectedToken = getenv('ROOM_STATUS_API_TOKEN');
if (!is_string($expectedToken) || strlen($expectedToken) < 32) {
    respond_json(503, ['error' => 'Room status API is not configured.']);
}

$providedToken = $_SERVER['HTTP_X_API_TOKEN'] ?? '';
if (!is_string($providedToken) || $providedToken === '') {
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (is_string($authorization) && preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
        $providedToken = $matches[1];
    }
}
if (!is_string($providedToken) || !hash_equals($expectedToken, $providedToken)) {
    respond_json(401, ['error' => 'Unauthorized.']);
}

$roomId = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT);
if ($roomId === false || $roomId === null || $roomId < 1) {
    respond_json(400, ['error' => 'A valid room_id is required.']);
}

$connection = db_connect();
$roomStmt = $connection->prepare('SELECT room_id, room_name, status FROM rooms WHERE room_id = ?');
$roomStmt->bind_param('i', $roomId);
$roomStmt->execute();
$room = $roomStmt->get_result()->fetch_assoc();
$roomStmt->close();

if (!$room) {
    $connection->close();
    respond_json(404, ['error' => 'Room not found.']);
}

$bookingStmt = $connection->prepare(
    "SELECT u.full_name,
            GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), TIMESTAMP(b.booking_date, b.end_time))) AS remaining_seconds
     FROM bookings b
     JOIN users u ON u.user_id = b.user_id
     WHERE b.room_id = ?
       AND b.booking_date = CURDATE()
       AND b.start_time <= CURTIME()
       AND b.end_time > CURTIME()
       AND b.status IN ('confirmed', 'checked_in')
     ORDER BY b.start_time
     LIMIT 1"
);
$bookingStmt->bind_param('i', $roomId);
$bookingStmt->execute();
$session = $bookingStmt->get_result()->fetch_assoc();
$bookingStmt->close();
$connection->close();

$available = $room['status'] === 'available' && !$session;
$availability = $room['status'] !== 'available'
    ? $room['status']
    : ($session ? 'occupied' : 'available');

respond_json(200, [
    'room_id' => (int) $room['room_id'],
    'room_name' => $room['room_name'],
    'availability' => $availability,
    'is_available' => $available,
    'current_session' => $session ? [
        'user_name' => $session['full_name'],
        'remaining_seconds' => (int) $session['remaining_seconds'],
    ] : null,
    'generated_at' => gmdate('c'),
]);
