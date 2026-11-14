<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('student');

$conn = db_connect();
$stmt = $conn->prepare("SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON b.room_id = r.room_id WHERE b.user_id = ? ORDER BY b.created_at DESC");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();
$includeQrCodeLibrary = true;

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-calendar-check"></i> <?= h(t('booking_history')) ?></h2>
    <a href="rooms.php" class="btn btn-primary"><i class="fas fa-plus"></i> <?= h(t('new_booking')) ?></a>
</div>

<?php if(isset($_GET['success'])): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
<?php endif; ?>
<?php if(isset($_GET['error'])): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($_GET['error']); ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="table-primary">
                    <tr>
                        <th><?= h(t('booking_id')) ?></th>
                        <th><?= h(t('rooms')) ?></th>
                        <th><?= h(t('date')) ?></th>
                        <th><?= h(t('time')) ?></th>
                        <th><?= h(t('duration')) ?></th>
                        <th><?= h(t('amount')) ?></th>
                        <th><?= h(t('booking_status')) ?></th>
                        <th><?= h(t('payment_status')) ?></th>
                        <th><?= h(t('actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($result->num_rows > 0): ?>
                        <?php while($booking = $result->fetch_assoc()): ?>
                            <?php $qrToken = ensure_booking_qr_token($conn, $booking); ?>
                            <tr>
                                <td>#<?php echo h($booking['booking_id']); ?></td>
                                <td><?php echo htmlspecialchars($booking['room_name']); ?></td>
                                <td><?php echo h($booking['booking_date']); ?></td>
                                <td><?php echo h($booking['start_time']); ?> - <?php echo h($booking['end_time']); ?></td>
                                <td><?php echo h($booking['duration_hours']); ?> <?= h(t('hours')) ?></td>
                                <td><?php echo h($booking['total_amount']); ?> <?= h(t('currency')) ?></td>
                                <td>
                                    <span class="badge bg-<?= $booking['status'] === 'confirmed' ? 'success' : ($booking['status'] === 'pending' ? 'warning' : ($booking['status'] === 'cancelled' ? 'danger' : 'info')) ?>">
                                        <?= h(t($booking['status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $booking['payment_status'] == 'paid' ? 'success' : ($booking['payment_status'] == 'pending' ? 'warning' : 'danger'); ?>">
                                        <?php echo h(t($booking['payment_status'] === 'pending' ? 'unpaid' : $booking['payment_status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($qrToken !== null): ?>
                                        <details class="mb-2">
                                            <summary><?= h(t('qr_attendance')) ?></summary>
                                            <div class="d-inline-block p-2 mt-2 bg-white border rounded" data-qr-code data-qr-token="<?= h($qrToken) ?>"></div>
                                        </details>
                                    <?php elseif (in_array($booking['status'], ['confirmed', 'checked_in'], true)): ?>
                                        <span class="badge text-bg-warning mb-2">
                                            <?= h(database_column_exists($conn, 'bookings', 'qr_code_hash') ? t('qr_secret_missing') : t('phase4_migration_required')) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if($booking['status'] == 'pending' && $booking['payment_status'] == 'pending'): ?>
                                        <a href="payment.php?booking_id=<?php echo h($booking['booking_id']); ?>" class="btn btn-sm btn-warning">
                                            <i class="fas fa-credit-card"></i> <?= h(t('pay')) ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if($booking['status'] == 'confirmed' && strtotime($booking['booking_date']) >= strtotime(date('Y-m-d'))): ?>
                                        <form method="POST" action="cancel_booking.php" class="d-inline" data-confirm="هل أنت متأكد من إلغاء الحجز؟ / Are you sure you want to cancel this booking?">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo h($booking['booking_id']); ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">
                                                <i class="fas fa-times"></i> <?= h(t('cancel')) ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center"><?= h(t('no_bookings')) ?></td>
                        </tr>
                    <?php endif; ?>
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
