<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole(['staff', 'manager']);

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

$roomImagePreview = room_image_url($room['image'] ?? '', default_room_image_url($room_id));

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_csrf_token();
    $status = sanitize($_POST['status']);
    $description = sanitize($_POST['description']);
    $facilities = sanitize($_POST['facilities']);
    $image = (string) ($room['image'] ?? '');
    $oldImage = $image;

    if (!in_array($status, ['available', 'maintenance', 'unavailable'], true)) {
        $error = 'حالة الغرفة غير صحيحة / Invalid room status';
    } else {
        if (isset($_FILES['room_image']) && is_array($_FILES['room_image']) && $_FILES['room_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = $_FILES['room_image'];
            if ($upload['error'] !== UPLOAD_ERR_OK) {
                $error = 'تعذر رفع الصورة، يرجى المحاولة مرة أخرى / Image upload failed.';
            } elseif (!is_uploaded_file($upload['tmp_name'])) {
                $error = 'ملف الصورة غير صالح / Invalid image file.';
            } elseif ($upload['size'] > 5 * 1024 * 1024) {
                $error = 'حجم الصورة يجب ألا يتجاوز 5 ميجابايت / Image size must not exceed 5 MB.';
            } else {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $upload['tmp_name']);
                finfo_close($finfo);
                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                ];
                if (!isset($allowedTypes[$mimeType])) {
                    $error = 'صيغة الصورة غير مدعومة. استخدم JPG أو PNG أو WebP أو GIF.';
                } else {
                    $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'rooms';
                    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                        $error = 'تعذر إنشاء مجلد رفع الصور / Could not create upload folder.';
                    } else {
                        $fileName = 'room-' . $room_id . '-' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
                        $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                        if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                            $error = 'تعذر حفظ الصورة على الخادم / Could not save uploaded image.';
                        } else {
                            $image = 'assets/uploads/rooms/' . $fileName;
                        }
                    }
                }
            }
        }
    }

    if (!isset($error)) {
        $conn->begin_transaction();
        try {
            $stmt2 = $conn->prepare("UPDATE rooms SET status = ?, description = ?, facilities = ?, image = ? WHERE room_id = ?");
            $stmt2->bind_param("ssssi", $status, $description, $facilities, $image, $room_id);
            $stmt2->execute();
            if ($stmt2->affected_rows > 0) {
                audit_log($conn, 'room.updated', 'room', $room_id, [
                    'before' => [
                        'status' => $room['status'],
                        'description' => $room['description'],
                        'facilities' => $room['facilities'],
                        'image' => $room['image'] ?? '',
                    ],
                    'after' => [
                        'status' => $status,
                        'description' => $description,
                        'facilities' => $facilities,
                        'image' => $image,
                    ],
                ]);
            }
            $conn->commit();
            if ($image !== $oldImage && substr($oldImage, 0, 21) === 'assets/uploads/rooms/') {
                $oldFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldImage);
                if (is_file($oldFile)) {
                    unlink($oldFile);
                }
            }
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
                <form method="POST" action="" enctype="multipart/form-data">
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
                    <div class="mb-3">
                        <label for="room_image" class="form-label">صورة الغرفة من الجهاز / Room image from your device</label>
                        <div class="mb-2">
                            <img src="<?= h($roomImagePreview) ?>" alt="<?= h($room['room_name']) ?>" style="width:100%;max-height:220px;object-fit:cover;border-radius:14px;">
                        </div>
                        <input type="file" class="form-control" id="room_image" name="room_image" accept="image/jpeg,image/png,image/webp,image/gif">
                        <div class="form-text">اختر صورة غرفة مذاكرة حقيقية بصيغة JPG أو PNG أو WebP أو GIF بحد أقصى 5 ميجابايت. الصورة تظهر في الإدارة والطالب والصفحة الرئيسية.</div>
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
