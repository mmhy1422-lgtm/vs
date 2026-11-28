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

<div class="d-flex justify-content-between align-items-center mb-4 reveal-on-scroll">
    <div>
        <p class="dashboard-eyebrow mb-1">Study room</p>
        <h2 class="mb-0"><i class="fas fa-door-open"></i> <?= h($room['room_name']) ?></h2>
    </div>
    <a href="rooms.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-right"></i> العودة / Back</a>
</div>

<?php
$fallbackGallery = [
    'https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=1200&q=88',
    'https://images.unsplash.com/photo-1497366811353-6870744d04b2?auto=format&fit=crop&w=900&q=86',
    'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=900&q=86',
];
$mainImage = h(room_image_url($room['image'] ?? '', $fallbackGallery[0]));
$galleryId = (int) $room['room_id'];
?>

<div class="room-detail-hero reveal-on-scroll">
    <div class="row g-0">
        <div class="col-lg-8">
            <div class="room-gallery-main">
                <img src="<?= $mainImage ?>" alt="<?= h($room['room_name']) ?>">
            </div>
        </div>
        <div class="col-lg-4 d-none d-lg-grid">
            <div class="room-gallery-grid">
                <img src="<?= !empty($room['image']) ? $mainImage : h($fallbackGallery[$galleryId % 3]) ?>" alt="<?= h($room['room_name']) ?> view 2" loading="lazy">
                <img src="<?= !empty($room['image']) ? $mainImage : h($fallbackGallery[($galleryId + 1) % 3]) ?>" alt="<?= h($room['room_name']) ?> view 3" loading="lazy">
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1 reveal-on-scroll">
    <div class="col-lg-8">
        <div class="card room-detail-info-card h-100">
            <div class="card-body p-4">
                <div class="room-detail-info">
                    <div class="room-detail-stat"><i class="fas fa-users"></i><span>Capacity</span><strong><?= h($room['capacity']) ?> people</strong></div>
                    <div class="room-detail-stat"><i class="fas fa-map-marker-alt"></i><span>Location</span><strong><?= h($room['location']) ?></strong></div>
                    <div class="room-detail-stat"><i class="fas fa-money-bill-wave"></i><span>Price</span><strong><?= h($room['price_per_hour']) ?> EGP/hour</strong></div>
                </div>
                <hr>
                <h5><i class="fas fa-info-circle"></i> الوصف / Description</h5>
                <p class="text-muted"><?= nl2br(h($room['description'])) ?></p>
                <hr>
                <h5><i class="fas fa-cogs"></i> المرافق / Facilities</h5>
                <p class="text-muted mb-0"><?= nl2br(h($room['facilities'])) ?></p>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-body p-4 text-center">
                <span class="d-inline-grid mx-auto mb-3" style="width:54px;height:54px;place-items:center;border-radius:16px;background:var(--success-soft);color:var(--success)">
                    <i class="fas fa-calendar-check fa-lg"></i>
                </span>
                <h5>احجز الآن / Book Now</h5>
                <?php if ($room['status'] == 'available'): ?>
                    <p class="text-muted">جاهز للحجز / Ready to book</p>
                    <a href="reserve.php?id=<?= h($room['room_id']) ?>" class="btn btn-primary w-100">
                        <i class="fas fa-calendar-plus"></i> حجز الغرفة / Reserve Room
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
