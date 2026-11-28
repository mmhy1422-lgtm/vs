<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole(['staff', 'manager']);

$conn = db_connect();
$stmt = $conn->prepare("SELECT b.*, r.room_name, u.full_name, u.email FROM bookings b JOIN rooms r ON b.room_id = r.room_id JOIN users u ON b.user_id = u.user_id ORDER BY b.created_at DESC");
$stmt->execute();
$result = $stmt->get_result();

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-list"></i> <?= h(t('manage_bookings')) ?></h2>
    <a class="btn btn-primary" href="checkin.php"><i class="fas fa-qrcode"></i> <?= h(t('scan_qr')) ?></a>
</div>

<?php if(isset($_GET['success'])): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
<?php endif; ?>
<?php if(isset($_GET['error'])): ?>
    <div class="alert alert-danger"><?php echo h($_GET['error']); ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped">
                <thead class="table-primary">
                    <tr>
                        <th><?= h(t('booking_id')) ?></th>
                        <th><?= h(t('student')) ?></th>
                        <th><?= h(t('room')) ?></th>
                        <th><?= h(t('date')) ?></th>
                        <th><?= h(t('time')) ?></th>
                        <th><?= h(t('amount')) ?></th>
                        <th><?= h(t('booking_status')) ?></th>
                        <th><?= h(t('payment_status')) ?></th>
                        <th><?= h(t('actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($booking = $result->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo h($booking['booking_id']); ?></td>
                            <td>
                                <?php echo htmlspecialchars($booking['full_name']); ?><br>
                                <small><?php echo htmlspecialchars($booking['email']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($booking['room_name']); ?></td>
                            <td><?php echo h($booking['booking_date']); ?></td>
                            <td><?php echo h($booking['start_time']); ?> - <?php echo h($booking['end_time']); ?></td>
                            <td><?php echo h($booking['total_amount']); ?> <?= h(t('currency')) ?></td>
                            <td>
                                <span class="badge bg-<?php 
                                    echo $booking['status'] == 'confirmed' ? 'success' : 
                                         ($booking['status'] == 'pending' ? 'warning' : 
                                         ($booking['status'] == 'cancelled' ? 'danger' : 'info')); 
                                ?>">
                                    <?php echo h(t($booking['status'])); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $booking['payment_status'] == 'paid' ? 'success' : ($booking['payment_status'] == 'pending' ? 'warning' : 'danger'); ?>">
                                    <?php echo h($booking['payment_status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if($booking['status'] == 'pending'): ?>
                                    <form method="POST" action="update_booking.php" class="d-inline" data-confirm="<?= h(t('confirm_booking_prompt')) ?>">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo h($booking['booking_id']); ?>">
                                        <input type="hidden" name="action" value="confirm">
                                        <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-check"></i> <?= h(t('confirmed')) ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if($booking['status'] != 'cancelled' && $booking['status'] != 'completed' && $booking['status'] != 'checked_in'): ?>
                                    <form method="POST" action="update_booking.php" class="d-inline" data-confirm="<?= h(t('cancel_booking_prompt')) ?>">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo h($booking['booking_id']); ?>">
                                        <input type="hidden" name="action" value="cancel">
                                        <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-times"></i> <?= h(t('cancel')) ?></button>
                                    </form>
                                <?php endif; ?>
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
