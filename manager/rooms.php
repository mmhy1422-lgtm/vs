<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('manager');

$conn = db_connect();
$stmt = $conn->prepare("SELECT * FROM rooms ORDER BY room_id");
$stmt->execute();
$result_rooms = $stmt->get_result();

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-door-open"></i> الغرف / Rooms Management</h2>
</div>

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
                    <?php while($room = $result_rooms->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo h($room['room_id']); ?></td>
                            <td><?php echo htmlspecialchars($room['room_name']); ?></td>
                            <td><?php echo h($room['capacity']); ?></td>
                            <td><?php echo htmlspecialchars($room['location']); ?></td>
                            <td><?php echo h($room['price_per_hour']); ?> جنيه</td>
                            <td>
                                <span class="badge bg-<?php echo $room['status'] == 'available' ? 'success' : 'warning'; ?>">
                                    <?php echo h($room['status']); ?>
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
                                <a href="../staff/edit_room.php?id=<?= h($room['room_id']) ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i> تحديث / Edit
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
