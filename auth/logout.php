<?php
session_start();
require_once '../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit();
}

require_csrf_token();
$_SESSION = [];
session_destroy();
header('Location: ../index.php');
exit();
?>
