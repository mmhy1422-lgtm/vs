<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_csrf_token();
    $email = sanitize($_POST['email']);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    
    if (empty($email) || empty($password)) {
        $error = t('login_required_fields');
    } else {
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT user_id, full_name, email, password, role, status FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            if ($user['status'] == 'inactive') {
                $error = t('account_disabled');
            } elseif (password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];
                if (!isset($_SESSION['lang_selected_by_user'])) {
                    $languageColumn = $conn->query(
                        "SELECT COUNT(*) AS column_count
                         FROM INFORMATION_SCHEMA.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE()
                           AND TABLE_NAME = 'users'
                           AND COLUMN_NAME = 'language_pref'"
                    );
                    $hasLanguagePreference = (int) $languageColumn->fetch_assoc()['column_count'] > 0;
                    $languageColumn->close();
                    if ($hasLanguagePreference) {
                        $languageStmt = $conn->prepare('SELECT language_pref FROM users WHERE user_id = ?');
                        $userId = (int) $user['user_id'];
                        $languageStmt->bind_param('i', $userId);
                        $languageStmt->execute();
                        $languagePreference = $languageStmt->get_result()->fetch_assoc()['language_pref'] ?? 'ar';
                        $languageStmt->close();
                        $_SESSION['lang'] = in_array($languagePreference, ['ar', 'en'], true) ? $languagePreference : 'ar';
                    }
                } else {
                    $_SESSION['pending_language_pref'] = $_SESSION['lang'];
                }
                
                // Redirect based on role
                if ($user['role'] == 'student') {
                    header('Location: ../student/dashboard.php');
                } elseif ($user['role'] == 'staff') {
                    header('Location: ../staff/bookings.php');
                } elseif ($user['role'] == 'manager') {
                    header('Location: ../manager/reports.php');
                } elseif ($user['role'] == 'administrator') {
                    header('Location: ../admin/users.php');
                }
                exit();
            } else {
                $error = t('incorrect_password');
            }
        } else {
            $error = t('email_not_found');
        }
        $stmt->close();
        $conn->close();
    }
}

include '../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0"><i class="fas fa-sign-in-alt"></i> <?= h(t('login_title')) ?></h4>
            </div>
            <div class="card-body">
                <?php if($error): ?>
                    <div class="alert alert-danger"><?php echo h($error); ?></div>
                <?php endif; ?>
                <form method="POST" action="">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="email" class="form-label"><?= h(t('email')) ?></label>
                        <input type="email" class="form-control" id="email" name="email" required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label"><?= h(t('password')) ?></label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-sign-in-alt"></i> <?= h(t('login_title')) ?>
                    </button>
                </form>
                <div class="text-center mt-3">
                    <p><?= h(t('register_prompt')) ?> <a href="register.php"><?= h(t('register_now')) ?></a></p>
                </div>
            </div>
        </div>
        <div class="card mt-3">
            <div class="card-body">
                <h6 class="card-title"><?= h(t('demo_accounts')) ?>:</h6>
                <small>
                    <strong><?= h(t('admin')) ?>:</strong> admin@studyroom.com / admin123<br>
                    <strong><?= h(t('manager')) ?>:</strong> manager@studyroom.com / manager123<br>
                    <strong><?= h(t('staff')) ?>:</strong> staff@studyroom.com / staff123
                </small>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
