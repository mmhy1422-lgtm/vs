<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('staff');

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

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_csrf_token();
    $status = sanitize($_POST['status']);
    $description = sanitize($_POST['description']);
    $facilities = sanitize($_POST['facilities']);

    if (!in_array($status, ['available', 'maintenance', 'unavailable'], true)) {
        $error = 'حالة الغرفة غير صحيحة / Invalid room status';
    } else {
        $conn->begin_transaction();
        try {
            $stmt2 = $conn->prepare("UPDATE rooms SET status = ?, description = ?, facilities = ? WHERE room_id = ?");
            $stmt2->bind_param("sssi", $status, $description, $facilities, $room_id);
            $stmt2->execute();
            if ($stmt2->affected_rows > 0) {
                audit_log($conn, 'room.updated', 'room', $room_id, [
                    'before' => [
                        'status' => $room['status'],
                        'description' => $room['description'],
                        'facilities' => $room['facilities'],
                    ],
                    'after' => [
                        'status' => $status,
                        'description' => $description,
                        'facilities' => $facilities,
                    ],
                ]);
            }
            $conn->commit();
            $stmt2->close();
            header('Location: rooms.php?success=' . rawurlencode('Room updated successfully / تم تحديث الغرفة بنجاح'));
            exit();
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            error_log('Room update failed: ' . $exception->getMessage());
            $error = 'تعذر تحديث الغرفة الآن / Could not update room right now';
        }
    }
}

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-edit"></i> تحديث الغرفة / Update Room</h2>
    <a href="rooms.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> العودة / Back</a>
</div>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><?php echo htmlspecialchars($room['room_name']); ?></h5>
            </div>
            <div class="card-body">
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger"><?= h($error) ?></div>
                <?php endif; ?>
                <form method="POST" action="">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="status" class="form-label">الحالة / Status</label>
                        <select class="form-control" id="status" name="status" required>
                            <option value="available" <?php echo $room['status'] == 'available' ? 'selected' : ''; ?>>متاح / Available</option>
                            <option value="maintenance" <?php echo $room['status'] == 'maintenance' ? 'selected' : ''; ?>>صيانة / Maintenance</option>
                            <option value="unavailable" <?php echo $room['status'] == 'unavailable' ? 'selected' : ''; ?>>غير متاح / Unavailable</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">الوصف / Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($room['description']); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="facilities" class="form-label">المرافق / Facilities</label>
                        <textarea class="form-control" id="facilities" name="facilities" rows="3"><?php echo htmlspecialchars($room['facilities']); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ التغييرات / Save Changes
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php 
$stmt->close();
$conn->close();
include '../includes/footer.php'; 
?>
