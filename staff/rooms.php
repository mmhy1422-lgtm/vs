<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole(['staff', 'manager']);

$conn = db_connect();
$stmt = $conn->prepare("SELECT * FROM rooms ORDER BY room_id");
$stmt->execute();
$result = $stmt->get_result();

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-door-open"></i> إدارة الغرف / Manage Rooms</h2>
</div>

<?php if(isset($_GET['success'])): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped">
                <thead class="table-primary">
                    <tr>
                        <th>ID</th>
                        <th>اسم الغرفة / Room Name</th>
                        <th>السعة / Capacity</th>
                        <th>الموقع / Location</th>
                        <th>السعر / Price</th>
                        <th>الحالة / Status</th>
                        <th>الصورة / Image</th>
                        <th>الإجراءات / Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($room = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo h($room['room_id']); ?></td>
                            <td><?php echo htmlspecialchars($room['room_name']); ?></td>
                            <td><?php echo h($room['capacity']); ?></td>
                            <td><?php echo htmlspecialchars($room['location']); ?></td>
                            <td><?php echo h($room['price_per_hour']); ?> جنيه</td>
                            <td>
                                <span class="badge bg-<?php echo $room['status'] == 'available' ? 'success' : ($room['status'] == 'maintenance' ? 'warning' : 'danger'); ?>">
                                    <?php echo $room['status'] == 'available' ? 'متاح / Available' : ($room['status'] == 'maintenance' ? 'صيانة / Maintenance' : 'غير متاح / Unavailable'); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($room['image'])): ?>
                                    <img src="<?= h(room_image_url($room['image'])) ?>" alt="<?= h($room['room_name']) ?>" style="width:72px;height:52px;object-fit:cover;border-radius:8px;">
                                <?php else: ?>
                                    <span class="text-muted">لا توجد صورة</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="edit_room.php?id=<?php echo h($room['room_id']); ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i> تحديث / Update
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php 
$stmt->close();
$conn->close();
include '../includes/footer.php'; 
?>
