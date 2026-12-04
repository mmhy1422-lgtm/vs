<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$conn = db_connect();
header('Content-Type: application/json; charset=utf-8');

$searchValue = $_GET['q'] ?? '';
$search = is_string($searchValue) ? trim($searchValue) : '';
$search = mb_substr($search, 0, 100, 'UTF-8');
$minimumCapacity = filter_var($_GET['capacity'] ?? 0, FILTER_VALIDATE_INT);
$maximumPrice = filter_var($_GET['max_price'] ?? 1000000, FILTER_VALIDATE_FLOAT);
$branchId = filter_var($_GET['branch_id'] ?? 0, FILTER_VALIDATE_INT);

if ($minimumCapacity === false || $minimumCapacity < 0 || $maximumPrice === false || $maximumPrice < 0 || $branchId === false || $branchId < 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid room filters.'], JSON_UNESCAPED_UNICODE);
    exit();
}

$searchPattern = '%' . $search . '%';
$stmt = $conn->prepare(
    "SELECT r.room_id, r.room_name, r.capacity, r.location, r.description, r.facilities, r.price_per_hour, r.image,
            b.branch_name
     FROM rooms r
     JOIN branches b ON b.branch_id = r.branch_id
     WHERE r.status = 'available'
       AND b.status = 'active'
       AND (? = '' OR r.room_name LIKE ? OR r.location LIKE ? OR r.description LIKE ? OR r.facilities LIKE ?)
       AND r.capacity >= ?
       AND r.price_per_hour <= ?
       AND (? = 0 OR r.branch_id = ?)
     ORDER BY r.room_id
     LIMIT 100"
);
$stmt->bind_param(
    'sssssidii',
    $search,
    $searchPattern,
    $searchPattern,
    $searchPattern,
    $searchPattern,
    $minimumCapacity,
    $maximumPrice,
    $branchId,
    $branchId
);
$stmt->execute();
$result = $stmt->get_result();
$rooms = $result->fetch_all(MYSQLI_ASSOC);
foreach ($rooms as &$room) {
    $room['image_url'] = room_image_url($room['image'] ?? '', default_room_image_url($room['room_id']));
}
unset($room);

echo json_encode(['rooms' => $rooms], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

$stmt->close();
$conn->close();
