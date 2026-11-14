<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';
requireRole('administrator');

$conn = db_connect();
$stmt = $conn->prepare("SELECT * FROM users ORDER BY role, created_at DESC");
$stmt->execute();
$result = $stmt->get_result();

include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-users"></i> إدارة المستخدمين والصلاحيات / Manage Users & Permissions</h2>
    <a href="add_user.php" class="btn btn-success"><i class="fas fa-user-plus"></i> إضافة مستخدم / Add User</a>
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
                        <th>الاسم / Name</th>
                        <th>البريد / Email</th>
                        <th>الهاتف / Phone</th>
                        <th>الدور / Role</th>
                        <th>الحالة / Status</th>
                        <th>تاريخ التسجيل / Created</th>
                        <th>الإجراءات / Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($user = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo h($user['user_id']); ?></td>
                            <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td><?php echo htmlspecialchars($user['phone']); ?></td>
                            <td>
                                <span class="badge bg-<?php 
                                    echo $user['role'] == 'administrator' ? 'danger' : 
                                         ($user['role'] == 'manager' ? 'warning' : 
                                         ($user['role'] == 'staff' ? 'info' : 'primary')); 
                                ?>">
                                    <?php echo ucfirst($user['role']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $user['status'] == 'active' ? 'success' : 'secondary'; ?>">
                                    <?php echo h($user['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('Y-m-d', strtotime($user['created_at'])); ?></td>
                            <td>
                                <a href="edit_user.php?id=<?php echo h($user['user_id']); ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i> تعديل / Edit
                                </a>
                                <?php if($user['user_id'] != $_SESSION['user_id']): ?>
                                    <form method="POST" action="toggle_user.php" class="d-inline" data-confirm="هل تريد تغيير حالة هذا الحساب؟ / Change this account's status?">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo h($user['user_id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-<?php echo $user['status'] == 'active' ? 'warning' : 'success'; ?>">
                                        <i class="fas fa-power-off"></i> <?php echo $user['status'] == 'active' ? 'تعطيل / Disable' : 'تفعيل / Enable'; ?>
                                        </button>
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
