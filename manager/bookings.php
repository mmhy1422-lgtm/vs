<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('manager');

$conn = db_connect();
$stmt = $conn->prepare("SELECT b.*, r.room_name, u.full_name FROM bookings b JOIN rooms r ON b.room_id = r.room_id JOIN users u ON b.user_id = u.user_id ORDER BY b.created_at DESC");
$stmt->execute();
$result = $stmt->get_result();

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-list"></i> جميع الحجوزات / All Bookings</h2>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped">
                <thead class="table-primary">
                    <tr>
                        <th>ID</th>
                        <th>الطالب / Student</th>
                        <th>الغرفة / Room</th>
                        <th>التاريخ / Date</th>
                        <th>الوقت / Time</th>
                        <th>المدة / Duration</th>
                        <th>المبلغ / Amount</th>
                        <th>الحالة / Status</th>
                        <th>الدفع / Payment</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($booking = $result->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo h($booking['booking_id']); ?></td>
                            <td>
                                <?php echo h($booking['full_name']); ?>
                                <?php if (strpos((string) ($booking['purpose'] ?? ''), 'DEMO DASHBOARD -') === 0): ?>
                                    <span class="badge bg-secondary">DEMO</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($booking['room_name']); ?></td>
                            <td><?php echo h($booking['booking_date']); ?></td>
                            <td><?php echo h($booking['start_time']); ?> - <?php echo h($booking['end_time']); ?></td>
                            <td><?php echo h($booking['duration_hours']); ?> ساعة</td>
                            <td><?php echo h($booking['total_amount']); ?> جنيه</td>
                            <td><span class="badge bg-secondary"><?php echo h($booking['status']); ?></span></td>
                            <td><span class="badge bg-info"><?php echo h($booking['payment_status']); ?></span></td>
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
