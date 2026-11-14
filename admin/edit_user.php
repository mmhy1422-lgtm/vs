<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('administrator');

$userId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$userId = $userId === false || $userId < 1 ? 0 : $userId;
$conn = db_connect();
$userStmt = $conn->prepare("SELECT user_id, full_name, email, role FROM users WHERE user_id = ?");
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();

if (!$user) {
    $userStmt->close();
    $conn->close();
    header('Location: users.php?error=' . rawurlencode('User not found'));
    exit();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    $newRole = $_POST['role'] ?? '';
    $allowedRoles = ['student', 'staff', 'manager', 'administrator'];

    if (!is_string($newRole) || !in_array($newRole, $allowedRoles, true)) {
        $error = 'الدور المختار غير صالح / Invalid role';
    } elseif ($userId === (int) $_SESSION['user_id'] && $newRole !== 'administrator') {
        $error = 'لا يمكن إزالة صلاحية مسؤول النظام من حسابك الحالي / You cannot remove administrator access from your own account';
    } else {
        $conn->begin_transaction();
        try {
            $lockStmt = $conn->prepare("SELECT role FROM users WHERE user_id = ? FOR UPDATE");
            $lockStmt->bind_param('i', $userId);
            $lockStmt->execute();
            $lockedUser = $lockStmt->get_result()->fetch_assoc();
            if (!$lockedUser) {
                throw new RuntimeException('User disappeared while updating role.');
            }

            if ($lockedUser['role'] !== $newRole) {
                $updateStmt = $conn->prepare("UPDATE users SET role = ? WHERE user_id = ?");
                $updateStmt->bind_param('si', $newRole, $userId);
                $updateStmt->execute();
                audit_log($conn, 'user.role_changed', 'user', $userId, [
                    'before_role' => $lockedUser['role'],
                    'after_role' => $newRole,
                ]);
                $updateStmt->close();
            }

            $conn->commit();
            $lockStmt->close();
            $userStmt->close();
            $conn->close();
            header('Location: users.php?success=' . rawurlencode('User role updated / تم تحديث صلاحية المستخدم'));
            exit();
        } catch (Throwable $exception) {
            $conn->rollback();
            error_log('Administrator user role update failed: ' . $exception->getMessage());
            $error = 'تعذر تحديث صلاحية المستخدم / Could not update user role';
        }
    }
}

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-user-shield"></i> تعديل الصلاحية / Edit User Role</h2>
    <a href="users.php" class="btn btn-outline-secondary">العودة / Back</a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-7">
        <section class="card">
            <div class="card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= h($error) ?></div>
                <?php endif; ?>
                <p><strong><?= h($user['full_name']) ?></strong><br><span class="text-muted"><?= h($user['email']) ?></span></p>
                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <label class="form-label" for="userRole">الدور / Role</label>
                    <select class="form-select mb-3" id="userRole" name="role" required>
                        <?php foreach (['student' => 'طالب / Student', 'staff' => 'موظف / Staff', 'manager' => 'مدير / Manager', 'administrator' => 'مسؤول النظام / Administrator'] as $role => $label): ?>
                            <option value="<?= h($role) ?>" <?= $user['role'] === $role ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary" type="submit">
                        <i class="fas fa-save"></i> حفظ الصلاحية / Save role
                    </button>
                </form>
            </div>
        </section>
    </div>
</div>

<?php
$userStmt->close();
$conn->close();
include '../includes/footer.php';
?>
