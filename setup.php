<?php
require_once 'config/database.php';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعداد قاعدة البيانات - Database Setup</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-success text-white text-center">
                        <h3>إعداد قاعدة البيانات / Database Setup</h3>
                    </div>
                    <div class="card-body text-center">
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i> تم إعداد قاعدة البيانات بنجاح!
                        </div>
                        <p>تم إنشاء قاعدة البيانات والجداول والبيانات الأولية. تُنشأ حسابات المدير والموظف فقط عند ضبط بياناتهما في بيئة الخادم.</p>
                        <p>Database, tables and initial data are ready. Manager and staff accounts are created only when their credentials are configured in the server environment.</p>
                        <a href="index.php" class="btn btn-primary">الذهاب للصفحة الرئيسية / Go to Home</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
