<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'study_room_booking');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Create database if not exists
$sql = "CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
if ($conn->query($sql) === TRUE) {
    // Select database
    $conn->select_db(DB_NAME);
    $conn->set_charset('utf8mb4');
} else {
    die("Error creating database: " . $conn->error);
}

// Create tables
// Users table
$sql_users = "CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    role ENUM('student', 'staff', 'manager') NOT NULL DEFAULT 'student',
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// Rooms table
$sql_rooms = "CREATE TABLE IF NOT EXISTS rooms (
    room_id INT AUTO_INCREMENT PRIMARY KEY,
    room_name VARCHAR(50) NOT NULL,
    capacity INT NOT NULL,
    location VARCHAR(100),
    description TEXT,
    facilities TEXT,
    price_per_hour DECIMAL(10,2) DEFAULT 0.00,
    status ENUM('available', 'maintenance', 'unavailable') DEFAULT 'available',
    image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// Bookings table
$sql_bookings = "CREATE TABLE IF NOT EXISTS bookings (
    booking_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    room_id INT NOT NULL,
    booking_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    duration_hours DECIMAL(4,2) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    purpose VARCHAR(255),
    status ENUM('pending', 'confirmed', 'cancelled', 'completed') DEFAULT 'pending',
    payment_status ENUM('pending', 'paid', 'refunded', 'failed') DEFAULT 'pending',
    payment_method VARCHAR(50),
    transaction_id VARCHAR(100),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES rooms(room_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// Payments table
$sql_payments = "CREATE TABLE IF NOT EXISTS payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method ENUM('cash', 'card', 'online') DEFAULT 'online',
    transaction_id VARCHAR(100) UNIQUE,
    payment_status ENUM('pending', 'success', 'failed', 'refunded') DEFAULT 'pending',
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

// Execute table creation
$conn->query($sql_users);
$conn->query($sql_rooms);
$conn->query($sql_bookings);
$conn->query($sql_payments);

// Keep roles aligned with the three active roles (student, staff, manager).
$conn->query("UPDATE users SET role = 'manager' WHERE role = 'administrator'");
$conn->query("ALTER TABLE users MODIFY role ENUM('student', 'staff', 'manager') NOT NULL DEFAULT 'student'");

// Seed role accounts only when credentials are provided through the environment.
$defaultUsers = [
    ['Study Room Manager', getenv('STUDYROOM_MANAGER_EMAIL'), getenv('STUDYROOM_MANAGER_PASSWORD'), 'manager'],
    ['Room Staff', getenv('STUDYROOM_STAFF_EMAIL'), getenv('STUDYROOM_STAFF_PASSWORD'), 'staff'],
];
$findUser = $conn->prepare("SELECT user_id FROM users WHERE role = ? LIMIT 1");
$insertUser = $conn->prepare("INSERT INTO users (full_name, email, password, role, status) VALUES (?, ?, ?, ?, 'active')");

foreach ($defaultUsers as [$fullName, $email, $plainPassword, $role]) {
    $email = trim((string) $email);
    $plainPassword = (string) $plainPassword;
    if ($email === '' && $plainPassword === '') {
        continue;
    }
    if ($email === '' || $plainPassword === '') {
        throw new RuntimeException('Both email and password environment variables are required for each seeded role account.');
    }
    if (strlen($plainPassword) < 12) {
        throw new RuntimeException('Seeded role account passwords must be at least 12 characters long.');
    }

    $findUser->bind_param('s', $role);
    $findUser->execute();

    if ($findUser->get_result()->num_rows === 0) {
        $hashedPassword = password_hash($plainPassword, PASSWORD_DEFAULT);
        $insertUser->bind_param('ssss', $fullName, $email, $hashedPassword, $role);
        $insertUser->execute();
    }
}

$findUser->close();
$insertUser->close();

$checkRooms = $conn->prepare("SELECT room_id FROM rooms LIMIT 1");
$checkRooms->execute();
$hasRooms = $checkRooms->get_result()->num_rows > 0;
$checkRooms->close();

if (!$hasRooms) {
    $sampleRooms = [
        ['Room A101', 6, 'First Floor', 'Small study room for group discussions', 'Whiteboard, Projector, AC', 25.00],
        ['Room A102', 8, 'First Floor', 'Medium study room with modern facilities', 'Whiteboard, Projector, AC, Smart TV', 35.00],
        ['Room B201', 4, 'Second Floor', 'Private study room for small groups', 'Whiteboard, AC', 20.00],
        ['Room B202', 10, 'Second Floor', 'Large study room for workshops', 'Whiteboard, Projector, AC, Smart TV, Sound System', 50.00],
        ['Room C301', 4, 'Third Floor', 'Quiet study room for small groups', 'Whiteboard, AC, Power outlets', 30.00],
        ['Room C302', 6, 'Third Floor', 'Study room with a large shared table', 'Whiteboard, Projector, AC, Smart TV', 40.00],
    ];
    $insertRoom = $conn->prepare(
        "INSERT INTO rooms (room_name, capacity, location, description, facilities, price_per_hour, status)
         VALUES (?, ?, ?, ?, ?, ?, 'available')"
    );

    foreach ($sampleRooms as [$roomName, $capacity, $location, $description, $facilities, $price]) {
        $insertRoom->bind_param('sisssd', $roomName, $capacity, $location, $description, $facilities, $price);
        $insertRoom->execute();
    }

    $insertRoom->close();
}

$conn->close();
?>
