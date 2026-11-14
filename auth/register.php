<?php
session_start();
require_once '../includes/functions.php';
require_once '../config/database.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_csrf_token();
    $full_name = sanitize($_POST['full_name']);
    $email = sanitize($_POST['email']);
    $phone = sanitize($_POST['phone']);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm_password = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    
    if (empty($full_name) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = t('registration_required_fields');
    } elseif ($password !== $confirm_password) {
        $error = t('password_mismatch');
    } elseif (strlen($password) < 6) {
        $error = t('password_minimum');
    } else {
        $conn = db_connect();
        
        // Check if email exists
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $error = t('email_exists');
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (full_name, email, password, phone, role) VALUES (?, ?, ?, ?, 'student')");
            $stmt->bind_param("ssss", $full_name, $email, $hashed_password, $phone);
            
            if ($stmt->execute()) {
                $success = t('registration_success');
            } else {
                $error = t('error');
            }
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
            <div class="card-header bg-success text-white">
                <h4 class="mb-0"><i class="fas fa-user-plus"></i> <?= h(t('registration_title')) ?></h4>
            </div>
            <div class="card-body">
                <?php if($error): ?>
                    <div class="alert alert-danger"><?php echo h($error); ?></div>
                <?php endif; ?>
                <?php if($success): ?>
                    <div class="alert alert-success"><?php echo h($success); ?></div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="full_name" class="form-label"><?= h(t('full_name')) ?> *</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label"><?= h(t('email')) ?> *</label>
                        <input type="email" class="form-control" id="email" name="email" required>
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label"><?= h(t('phone')) ?></label>
                        <input type="text" class="form-control" id="phone" name="phone">
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label"><?= h(t('password')) ?> *</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                        <small class="form-text text-muted"><?= h(t('password_minimum')) ?></small>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label"><?= h(t('confirm_password')) ?> *</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                    </div>
                    <button type="submit" class="btn btn-success w-100">
                        <i class="fas fa-user-plus"></i> <?= h(t('register')) ?>
                    </button>
                </form>
                <div class="text-center mt-3">
                    <p><?= h(t('already_registered')) ?> <a href="login.php"><?= h(t('login_title')) ?></a></p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
