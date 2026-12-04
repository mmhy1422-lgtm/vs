<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database configuration
require_once __DIR__ . '/../config/database.php';

if (isset($_GET['lang']) && is_string($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
    $_SESSION['lang_selected_by_user'] = true;
    if (isset($_SESSION['user_id'])) {
        $_SESSION['pending_language_pref'] = $_GET['lang'];
    }
}

if (!isset($_SESSION['lang']) || !in_array($_SESSION['lang'], ['ar', 'en'], true)) {
    $_SESSION['lang'] = 'ar';
}

$GLOBALS['translations'] = require __DIR__ . '/lang/' . $_SESSION['lang'] . '.php';

function t($key) {
    return $GLOBALS['translations'][$key] ?? $key;
}

function db_connect() {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $connection->set_charset('utf8mb4');

    if (isset($_SESSION['pending_language_pref'], $_SESSION['user_id'])) {
        $columnCheck = $connection->query(
            "SELECT COUNT(*) AS column_count
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'users'
               AND COLUMN_NAME = 'language_pref'"
        );
        $hasLanguagePreference = (int) $columnCheck->fetch_assoc()['column_count'] > 0;
        $columnCheck->close();

        if ($hasLanguagePreference) {
            $language = $_SESSION['pending_language_pref'];
            $userId = (int) $_SESSION['user_id'];
            $languageStmt = $connection->prepare('UPDATE users SET language_pref = ? WHERE user_id = ?');
            $languageStmt->bind_param('si', $language, $userId);
            $languageStmt->execute();
            $languageStmt->close();
        } else {
            error_log('Language preference was not saved because the Phase 4 migration is not applied.');
        }
        unset($_SESSION['pending_language_pref']);
    }

    return $connection;
}

function booking_qr_token($booking) {
    $secret = getenv('BOOKING_QR_SECRET');
    if (!is_string($secret) || strlen($secret) < 32) {
        return null;
    }

    $bookingId = (int) $booking['booking_id'];
    $payload = implode('|', [
        $bookingId,
        (int) $booking['user_id'],
        $booking['booking_date'],
        $booking['start_time'],
        $booking['end_time'],
    ]);
    $signature = hash_hmac('sha256', $payload, $secret);

    return 'SRB1.' . $bookingId . '.' . $signature;
}

function database_column_exists($connection, $table, $column) {
    static $columnCache = [];
    $cacheKey = $table . '.' . $column;
    if (array_key_exists($cacheKey, $columnCache)) {
        return $columnCache[$cacheKey];
    }

    $stmt = $connection->prepare(
        'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
         LIMIT 1'
    );
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $exists = (bool) $stmt->get_result()->fetch_row();
    $stmt->close();
    $columnCache[$cacheKey] = $exists;

    return $exists;
}

function phase4_attendance_schema_ready($connection) {
    if (
        !database_column_exists($connection, 'bookings', 'qr_code_hash') ||
        !database_column_exists($connection, 'bookings', 'checked_in_at') ||
        !database_column_exists($connection, 'bookings', 'checked_out_at')
    ) {
        return false;
    }

    $stmt = $connection->prepare(
        "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'bookings'
           AND COLUMN_NAME = 'status'
         LIMIT 1"
    );
    $stmt->execute();
    $column = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $column && strpos($column['COLUMN_TYPE'], "'checked_in'") !== false;
}

function ensure_booking_qr_token($connection, $booking) {
    if (!in_array($booking['status'] ?? '', ['confirmed', 'checked_in'], true)) {
        return null;
    }

    if (!database_column_exists($connection, 'bookings', 'qr_code_hash')) {
        return null;
    }

    $token = booking_qr_token($booking);
    if ($token === null) {
        return null;
    }

    $tokenHash = hash('sha256', $token);
    if (!isset($booking['qr_code_hash']) || !is_string($booking['qr_code_hash']) ||
        !hash_equals($booking['qr_code_hash'], $tokenHash)) {
        $bookingId = (int) $booking['booking_id'];
        $stmt = $connection->prepare('UPDATE bookings SET qr_code_hash = ? WHERE booking_id = ?');
        $stmt->bind_param('si', $tokenHash, $bookingId);
        $stmt->execute();
        $stmt->close();
    }

    return $token;
}

// Include functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getUserRole() {
    return $_SESSION['role'] ?? null;
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ../auth/login.php');
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!is_array($roles)) {
        $roles = array($roles);
    }
    if (!in_array(getUserRole(), $roles)) {
        header('Location: ../index.php?error=unauthorized');
        exit();
    }
}

function sanitize($data) {
    return is_scalar($data) ? trim(stripslashes((string) $data)) : '';
}

function h($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function room_image_url($image, $fallback = '') {
    $image = is_string($image) ? trim($image) : '';
    if ($image === '') {
        return $fallback;
    }
    if (preg_match('#^(https?:)?//#i', $image) || substr($image, 0, 1) === '/') {
        return $image;
    }
    if (substr($image, 0, 7) === 'assets/') {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $appBasePath = str_replace('\\', '/', dirname($scriptName));
        if (in_array(basename($appBasePath), ['admin', 'auth', 'manager', 'staff', 'student'], true)) {
            $appBasePath = dirname($appBasePath);
        }
        $appBasePath = rtrim($appBasePath, '/');
        $localImagePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $image);
        $modifiedAt = is_file($localImagePath) ? filemtime($localImagePath) : false;
        $cacheVersion = $modifiedAt === false ? '' : '?v=' . $modifiedAt;

        return ($appBasePath === '' ? '' : $appBasePath) . '/' . $image . $cacheVersion;
    }
    return $image;
}

function default_room_image_url($roomId) {
    $images = [
        'assets/uploads/rooms/study-room-default-1.jpg',
        'assets/uploads/rooms/study-room-default-2.jpg',
    ];
    $imageIndex = ((int) $roomId % count($images) + count($images)) % count($images);

    return room_image_url($images[$imageIndex]);
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function require_csrf_token() {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (!is_string($submittedToken) || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
        http_response_code(400);
        exit('Invalid or expired form token. Reload the page and try again.');
    }
}

function audit_log($connection, $action, $entityType, $entityId = null, $details = []) {
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $actorRole = (string) ($_SESSION['role'] ?? 'system');
    $encodedDetails = $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($encodedDetails === false) {
        throw new RuntimeException('Could not encode audit log details.');
    }

    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $connection->prepare(
        "INSERT INTO audit_logs (actor_user_id, actor_role, action, entity_type, entity_id, details, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('isssiss', $actorId, $actorRole, $action, $entityType, $entityId, $encodedDetails, $ipAddress);
    $stmt->execute();
    $stmt->close();
}

function create_notification($connection, $userId, $type, $title, $message, $relatedType = null, $relatedId = null) {
    $stmt = $connection->prepare(
        "INSERT INTO notifications (user_id, notification_type, title, message, related_type, related_id)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('issssi', $userId, $type, $title, $message, $relatedType, $relatedId);
    $stmt->execute();
    $stmt->close();
}

function notify_waitlist_for_booking($connection, $bookingId, $roomId, $bookingDate, $startTime, $endTime) {
    $roomStmt = $connection->prepare("SELECT room_name FROM rooms WHERE room_id = ?");
    $roomStmt->bind_param('i', $roomId);
    $roomStmt->execute();
    $roomName = $roomStmt->get_result()->fetch_assoc()['room_name'] ?? 'the room';
    $roomStmt->close();

    $waitlistStmt = $connection->prepare(
        "SELECT waitlist_id, user_id
         FROM waitlist
         WHERE room_id = ? AND booking_date = ?
           AND status = 'waiting'
           AND start_time < ? AND end_time > ?
         ORDER BY created_at, waitlist_id
         FOR UPDATE"
    );
    $waitlistStmt->bind_param('isss', $roomId, $bookingDate, $endTime, $startTime);
    $waitlistStmt->execute();
    $waitlistEntries = $waitlistStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $waitlistStmt->close();

    $updateStmt = $connection->prepare(
        "UPDATE waitlist SET status = 'notified', notified_at = NOW()
         WHERE waitlist_id = ? AND status = 'waiting'"
    );

    foreach ($waitlistEntries as $entry) {
        $waitlistId = (int) $entry['waitlist_id'];
        $userId = (int) $entry['user_id'];
        $updateStmt->bind_param('i', $waitlistId);
        $updateStmt->execute();
        if ($updateStmt->affected_rows === 1) {
            create_notification(
                $connection,
                $userId,
                'waitlist_available',
                'A waitlisted room slot is available',
                'A slot for ' . $roomName . ' on ' . $bookingDate . ' (' . substr($startTime, 0, 5) . '–' . substr($endTime, 0, 5) . ') is now available. Open rooms to book it.',
                'booking',
                $bookingId
            );
        }
    }

    $updateStmt->close();
}

function formatDate($date) {
    return date('Y-m-d', strtotime($date));
}

function formatTime($time) {
    return date('H:i', strtotime($time));
}

function formatDateTime($datetime) {
    return date('Y-m-d H:i', strtotime($datetime));
}

if (isset($_GET['lang'], $_SESSION['pending_language_pref'], $_SESSION['user_id'])) {
    $languageConnection = db_connect();
    $languageConnection->close();
}
?>
