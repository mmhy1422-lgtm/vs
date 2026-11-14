<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$room_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$conn = db_connect();
$stmt = $conn->prepare("SELECT * FROM rooms WHERE room_id = ?");
$stmt->bind_param("i", $room_id);
$stmt->execute();
$result = $stmt->get_result();
$room = $result->fetch_assoc();

if (!$room) {
    header('Location: rooms.php?error=Room not found');
    exit();
}

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-door-open"></i> تفاصيل الغرفة / Room Details</h2>
    <a href="rooms.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> العودة / Back</a>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0"><?php echo htmlspecialchars($room['room_name']); ?></h4>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <p><i class="fas fa-users"></i> <strong>السعة / Capacity:</strong> <?php echo h($room['capacity']); ?> أشخاص</p>
                        <p><i class="fas fa-map-marker-alt"></i> <strong>الموقع / Location:</strong> <?php echo htmlspecialchars($room['location']); ?></p>
                        <p><i class="fas fa-money-bill-wave"></i> <strong>السعر / Price:</strong> <?php echo h($room['price_per_hour']); ?> جنيه/ساعة</p>
                    </div>
                    <div class="col-md-6">
                        <p><i class="fas fa-check-circle"></i> <strong>الحالة / Status:</strong> 
                            <span class="badge bg-<?php echo $room['status'] == 'available' ? 'success' : 'danger'; ?>">
                                <?php echo $room['status'] == 'available' ? 'متاح / Available' : 'غير متاح / Unavailable'; ?>
                            </span>
                        </p>
                    </div>
                </div>
                <hr>
                <h5><i class="fas fa-info-circle"></i> الوصف / Description</h5>
                <p><?php echo nl2br(htmlspecialchars($room['description'])); ?></p>
                <hr>
                <h5><i class="fas fa-cogs"></i> المرافق / Facilities</h5>
                <p><?php echo nl2br(htmlspecialchars($room['facilities'])); ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="fas fa-calendar-plus"></i> احجز الآن / Book Now</h5>
            </div>
            <div class="card-body text-center">
                <?php if($room['status'] == 'available'): ?>
                    <p>جاهز للحجز / Ready to book</p>
                    <a href="reserve.php?id=<?php echo h($room['room_id']); ?>" class="btn btn-success w-100">
                        <i class="fas fa-calendar-check"></i> حجز الغرفة / Reserve Room
                    </a>
                <?php else: ?>
                    <p class="text-danger">هذه الغرفة غير متاحة حالياً / This room is currently unavailable</p>
                    <button class="btn btn-secondary w-100" disabled>غير متاح / Unavailable</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php 
$stmt->close();
$conn->close();
include '../includes/footer.php'; 
?>
