<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('manager');

$conn = db_connect();
$error = '';
$roomName = '';
$location = '';
$description = '';
$facilities = '';
$capacityValue = '';
$priceValue = '';
$branchValue = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();

    $roomName = sanitize($_POST['room_name'] ?? '');
    $location = sanitize($_POST['location'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $facilities = sanitize($_POST['facilities'] ?? '');
    $capacityValue = $_POST['capacity'] ?? '';
    $priceValue = $_POST['price_per_hour'] ?? '';
    $branchValue = filter_var($_POST['branch_id'] ?? null, FILTER_VALIDATE_INT);
    $capacity = filter_var($capacityValue, FILTER_VALIDATE_INT);
    $price = filter_var($priceValue, FILTER_VALIDATE_FLOAT);

    if ($roomName === '' || mb_strlen($roomName, 'UTF-8') > 50) {
        $error = 'اسم الغرفة مطلوب وبحد أقصى 50 حرفًا / Room name is required and must be 50 characters or fewer.';
    } elseif ($branchValue === false || $branchValue < 1) {
        $error = 'اختر فرعًا صحيحًا / Select a valid branch.';
    } elseif ($capacity === false || $capacity < 1 || $capacity > 1000) {
        $error = 'السعة يجب أن تكون من 1 إلى 1000 / Capacity must be between 1 and 1000.';
    } elseif ($location === '' || mb_strlen($location, 'UTF-8') > 100) {
        $error = 'الموقع مطلوب وبحد أقصى 100 حرف / Location is required and must be 100 characters or fewer.';
    } elseif ($price === false || $price < 0 || $price > 99999999.99) {
        $error = 'أدخل سعرًا صحيحًا / Enter a valid hourly price.';
    } else {
        $branchStmt = $conn->prepare("SELECT branch_id FROM branches WHERE branch_id = ? AND status = 'active'");
        $branchStmt->bind_param('i', $branchValue);
        $branchStmt->execute();
        $activeBranchExists = $branchStmt->get_result()->num_rows === 1;
        $branchStmt->close();

        if (!$activeBranchExists) {
            $error = 'الفرع المحدد غير نشط / The selected branch is not active.';
        }
    }

    $upload = $_FILES['room_image'] ?? null;
    $imageExtension = null;
    if ($error === '' && is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $temporaryPath = $upload['tmp_name'] ?? null;
        $uploadSize = $upload['size'] ?? null;
        if (
            ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            !is_string($temporaryPath) ||
            !is_uploaded_file($temporaryPath) ||
            !is_int($uploadSize)
        ) {
            $error = 'ملف الصورة غير صالح / Invalid image upload.';
        } elseif ($uploadSize > 5 * 1024 * 1024) {
            $error = 'حجم الصورة يجب ألا يتجاوز 5 ميجابايت / Image size must not exceed 5 MB.';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = $finfo ? finfo_file($finfo, $temporaryPath) : false;
            if ($finfo) {
                finfo_close($finfo);
            }
            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            if (!is_string($mimeType) || !isset($allowedTypes[$mimeType])) {
                $error = 'صيغة الصورة غير مدعومة. استخدم JPG أو PNG أو WebP أو GIF.';
            } else {
                $imageExtension = $allowedTypes[$mimeType];
            }
        }
    } elseif ($error === '' && $upload !== null && (!is_array($upload) || ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE)) {
        $error = 'بيانات الصورة غير صالحة / Invalid image data.';
    }

    if ($error === '') {
        $savedImagePath = null;
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                "INSERT INTO rooms (room_name, branch_id, capacity, location, description, facilities, price_per_hour, status, image)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'available', NULL)"
            );
            $stmt->bind_param('siisssd', $roomName, $branchValue, $capacity, $location, $description, $facilities, $price);
            $stmt->execute();
            $roomId = (int) $conn->insert_id;
            $stmt->close();

            if ($imageExtension !== null) {
                $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'rooms';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('Could not create room image upload directory.');
                }

                $fileName = 'room-' . $roomId . '-' . bin2hex(random_bytes(8)) . '.' . $imageExtension;
                $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                    throw new RuntimeException('Could not save uploaded room image.');
                }

                $savedImagePath = 'assets/uploads/rooms/' . $fileName;
                $imageStmt = $conn->prepare('UPDATE rooms SET image = ? WHERE room_id = ?');
                $imageStmt->bind_param('si', $savedImagePath, $roomId);
                $imageStmt->execute();
                $imageStmt->close();
            }

            audit_log($conn, 'room.created', 'room', $roomId, [
                'room_name' => $roomName,
                'branch_id' => $branchValue,
                'capacity' => $capacity,
                'location' => $location,
                'price_per_hour' => $price,
                'image' => $savedImagePath,
            ]);
            $conn->commit();
            header('Location: rooms.php?success=' . rawurlencode('Room added successfully / تمت إضافة الغرفة بنجاح'));
            exit();
        } catch (Exception $exception) {
            $conn->rollback();
            if ($savedImagePath !== null) {
                $savedImageFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $savedImagePath);
                if (is_file($savedImageFile)) {
                    unlink($savedImageFile);
                }
            }
            error_log('Room creation failed: ' . $exception->getMessage());
            $error = 'تعذر إضافة الغرفة الآن / Could not add the room right now.';
        }
    }
}

$branchesStmt = $conn->prepare("SELECT branch_id, branch_name, address FROM branches WHERE status = 'active' ORDER BY branch_name");
$branchesStmt->execute();
$branches = $branchesStmt->get_result();

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-plus"></i> إضافة غرفة مذاكرة / Add Study Room</h2>
    <a href="rooms.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> العودة / Back</a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert"><?= h($error) ?></div>
<?php endif; ?>

<?php if ($branches->num_rows === 0): ?>
    <div class="alert alert-warning" role="alert">لا يوجد فرع نشط لإضافة الغرفة إليه / No active branch is available for this room.</div>
<?php else: ?>
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="room_name" class="form-label">اسم الغرفة / Room name</label>
                            <input class="form-control" id="room_name" name="room_name" maxlength="50" value="<?= h($roomName) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="branch_id" class="form-label">الفرع / Branch</label>
                            <select class="form-select" id="branch_id" name="branch_id" required>
                                <option value="">اختر الفرع / Select branch</option>
                                <?php while ($branch = $branches->fetch_assoc()): ?>
                                    <option value="<?= h($branch['branch_id']) ?>" <?= (int) $branchValue === (int) $branch['branch_id'] ? 'selected' : '' ?>>
                                        <?= h($branch['branch_name']) ?><?= $branch['address'] ? ' — ' . h($branch['address']) : '' ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="capacity" class="form-label">السعة / Capacity</label>
                                <input class="form-control" type="number" id="capacity" name="capacity" min="1" max="1000" value="<?= h($capacityValue) ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="price_per_hour" class="form-label">السعر لكل ساعة / Price per hour (EGP)</label>
                                <input class="form-control" type="number" id="price_per_hour" name="price_per_hour" min="0" max="99999999.99" step="0.01" value="<?= h($priceValue) ?>" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="location" class="form-label">الموقع / Location</label>
                            <input class="form-control" id="location" name="location" maxlength="100" value="<?= h($location) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">الوصف / Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= h($description) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="facilities" class="form-label">المرافق / Facilities</label>
                            <textarea class="form-control" id="facilities" name="facilities" rows="3"><?= h($facilities) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="room_image" class="form-label">صورة غرفة حقيقية / Room photo</label>
                            <input class="form-control" type="file" id="room_image" name="room_image" accept="image/jpeg,image/png,image/webp,image/gif">
                            <div class="form-text">JPG أو PNG أو WebP أو GIF، بحد أقصى 5 ميجابايت. / Maximum 5 MB.</div>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> حفظ الغرفة / Save Room
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$branchesStmt->close();
$conn->close();
include '../includes/footer.php';
?>
