# Study Room Booking System - نظام حجز غرف المذاكرة

## نظرة عامة / Overview
نظام حجز غرف المذاكرة هو تطبيق ويب مطور بـ PHP و MySQL لادارة حجز غرف المذاكرة مع نظام صلاحيات متعدد الأدوار.

A web-based Study Room Booking System developed with PHP and MySQL for managing study room reservations with role-based access control.

## المميزات / Features

### للطالب / Student
- البحث عن الغرف المتاحة / Search available rooms
- عرض تفاصيل الغرفة / View room details
- حجز غرفة / Reserve a room
- الدفع أونلاين (محاكاة) / Online payment (simulated)
- عرض سجل الحجوزات / View booking history
- إلغاء الحجز / Cancel reservation

### للموظف / Staff
- تحديث بيانات الغرف / Update room information
- إدارة الحجوزات (تأكيد أو إلغاء) ومسح QR لتسجيل الحضور والانصراف / Manage bookings (confirm or cancel) and scan QR for check-in/check-out

### للمدير / Manager
- إضافة غرف مذاكرة جديدة وربطها بفرع، وإدارة بيانات الغرف والصور / Add study rooms, assign them to a branch, and manage room details and photos
- عرض جميع الغرف والحجوزات / View all rooms and bookings
- تقارير الاستخدام والإيرادات / Usage reports and revenue

## متطلبات التشغيل / Requirements
- XAMPP/WAMP/LAMP (PHP 7.4+ , MySQL 5.7+)
- Web Browser

## طريقة التشغيل / Installation

1. انسخ المشروع إلى `C:\xampp\htdocs\vs` (أو إلى مجلد الويب المقابل في WAMP/Linux).
2. عند اختلاف إعدادات MySQL عن XAMPP الافتراضية، حدّث `DB_HOST` و`DB_USER` و`DB_PASS` في `config/database.php`. شغّل Apache وMySQL من لوحة XAMPP.
3. قبل فتح صفحة الإعداد، اضبط بيانات حسابي المدير والموظف في بيئة Apache، ولا تحفظ كلمات المرور في ملفات المشروع. مثال في إعداد Apache المحلي:
   ```apache
   SetEnv STUDYROOM_MANAGER_EMAIL "manager@example.com"
   SetEnv STUDYROOM_MANAGER_PASSWORD "replace-with-a-long-random-password"
   SetEnv STUDYROOM_STAFF_EMAIL "staff@example.com"
   SetEnv STUDYROOM_STAFF_PASSWORD "replace-with-a-different-long-random-password"
   ```
   استخدم كلمات مرور عشوائية بطول 12 حرفاً على الأقل. إذا لم تُضبط هذه المتغيرات، لن تُنشأ حسابات المدير والموظف تلقائياً.
4. شغّل Apache بعد ضبط المتغيرات، ثم افتح `http://localhost/vs/setup.php` مرة واحدة لإنشاء قاعدة `study_room_booking` والجداول الأساسية والبيانات التجريبية. سجّل الدخول ببيانات الحسابات التي أعددتها، وأنشئ حساب الطالب من صفحة التسجيل.
5. خذ نسخة احتياطية من قاعدة البيانات، ثم افتح phpMyAdmin واختر `study_room_booking`. نفّذ ملفات الترحيل التالية **مرة واحدة فقط وبالترتيب**:
   1. `migrations/phase2_advanced_features.sql`
   2. `migrations/phase2_study_buddies.sql`
   3. `migrations/phase3_communication_analytics.sql`
   4. `migrations/phase4_final_features.sql`
6. أنشئ قيمتين سريتين عشوائيتين (مثلاً عبر `php -r "echo bin2hex(random_bytes(32));"`) واضبطهما في بيئة Apache قبل إعادة تشغيله:
   - `BOOKING_QR_SECRET`: مفتاح توقيع رموز حضور الحجوزات.
   - `ROOM_STATUS_API_TOKEN`: مفتاح وصول API حالة الغرف.

   على XAMPP يمكن تعريفهما في إعداد Apache باستخدام `SetEnv BOOKING_QR_SECRET "..."` و`SetEnv ROOM_STATUS_API_TOKEN "..."`، ثم إعادة تشغيل Apache. لا تحفظ المفاتيح في ملفات المشروع أو المستودع. يجب أن يكون طول كل قيمة 32 حرفاً على الأقل.
7. افتح `http://localhost/vs/`.

### إعداد واستخدام ميزات Phase 4

- يظهر رمز QR للحجز المؤكد في صفحة التأكيد وسجل حجوزات الطالب. الموظف يمسحه من `staff/checkin.php`؛ المسح الأول يسجل الحضور والمسح الثاني يسجل الانصراف ويكمل الحجز. يتطلب تشغيل الماسح إذن الكاميرا واتصالاً لتحميل مكتبة `html5-qrcode` من CDN؛ كما يمكن إدخال الرمز يدوياً.
- التبديل بين العربية والإنجليزية متاح من الشريط العلوي، ويُحفظ في الجلسة وفي `users.language_pref` بعد تسجيل الدخول.
- واجهة حالة الغرف: `GET /vs/api/room_status.php?room_id=1`. أرسل الترويسة `X-API-Token: <ROOM_STATUS_API_TOKEN>` أو `Authorization: Bearer <ROOM_STATUS_API_TOKEN>`. تعيد الواجهة `availability` و`current_session.user_name` و`current_session.remaining_seconds`. لا تضع المفتاح في شفرة متصفح عامة.

تُنشأ حسابات المدير والموظف فقط عند ضبط بياناتهما في بيئة Apache قبل التهيئة. يُنشأ حساب الطالب من صفحة التسجيل.

## هيكل الملفات / File Structure

```
study-room-booking/
├── api/             # واجهات JSON للأجهزة والشاشات
├── admin/           # إدارة المستخدمين للحسابات والمدير
├── assets/          # CSS, JS, Images
├── auth/            # تسجيل الدخول والتسجيل
├── config/          # إعدادات قاعدة البيانات
├── includes/        # ملفات مشتركة
│   └── lang/        # قواميس العربية والإنجليزية
├── migrations/      # تحديثات قاعدة البيانات للمراحل
├── manager/         # المدير
├── staff/           # الموظف
├── student/         # الطالب
└── index.php        # الصفحة الرئيسية
```

## ملاحظات / Notes
- نظام الدفع محاكاة فقط لأغراض تعليمية
- شحن المحفظة في `student/wallet.php` تجريبي ولا يحصّل أموالاً حقيقية. خذ نسخة احتياطية قبل الترحيل، ولا تعِد تشغيل ترحيل Phase 2 على قاعدة سبق تحديثها.
- تم تصميم النظام ليتوافق مع Use Case Diagram المطلوب
- الواجهة تدعم اللغتين العربية والإنجليزية
- صفحة غرف الطالب تدعم البحث والفلترة الحية عبر AJAX.
- مسار الحجز يستخدم خطوات واضحة وفترات زمنية متاحة، ويعيد التحقق من تعارض المواعيد على الخادم قبل حفظ الحجز.
- يمكن للطالب نشر جلسة عامة بعد تأكيد الحجز؛ الانضمام مقيد بعدد المشاركين المحدد وبسعة الغرفة. تحفظ قائمة الانتظار طلبات الفترات المشغولة وترسل إشعاراً داخل النظام عند إلغاء الحجز المتعارض.
- تستخدم رموز QR توقيع HMAC، ولا يُخزّن الرمز الخام في قاعدة البيانات. ترحيل Phase 4 مطلوب قبل عرض الرموز أو تشغيل الحضور.
- يسجل الموظف الحضور خلال نافذة تبدأ قبل الحجز بـ30 دقيقة وتنتهي عند نهاية الجلسة؛ إعادة مسح الرمز تسجل الانصراف.
- نقطة API العامة محمية برمز خادمي؛ عند غياب الإعداد تعيد `503` ولا تعرض بيانات الغرف.
- يظهر مؤقت الجلسة للطالب خلال حجز مؤكد جارٍ في اليوم الحالي.
- يسجل النظام تغييرات الغرف والحجوزات وحالة المستخدمين وأدوارهم في `audit_logs`، ويخزن إشعارات تأكيد الحجز وتوفر فترات قائمة الانتظار في `notifications`.
- تعرض تقارير المدير نسب إشغال حسب الساعة ويوم الأسبوع خلال آخر 30 يوماً. تعتمد الرسوم على Chart.js وSweetAlert2 عبر CDN.
- نماذج POST محمية برمز CSRF، واستعلامات بيانات التطبيق تستخدم MySQLi prepared statements.

## مسارات الاستخدام الحالية / Existing User Flows

- **زائر / Guest:** الصفحة الرئيسية → تسجيل الدخول أو إنشاء حساب.
- **طالب / Student:** تسجيل الدخول → اختيار الفرع والبحث في الغرف → تفاصيل الغرفة → حجز التاريخ والوقت والغرض → الدفع المحاكى أو المحفظة → تأكيد الحجز. ويمكن للطالب شحن رصيد تجريبي ومراجعة المعاملات أو إلغاء حجز مؤكد من صفحة حجوزاتي.
- **موظف / Staff:** إدارة الغرف والحجوزات، وتحديث بيانات الغرف أو حالة الحجوزات، ومسح QR للحضور والانصراف.
- **مدير / Manager:** إضافة الغرف من إدارة الغرف، ومراجعة التغييرات نفسها التي تظهر للموظفين والطلاب، وإدارة المستخدمين والحجوزات والتقارير ومسح QR. لا تظهر الغرفة للطلاب للحجز إلا إذا كانت متاحة وكان فرعها نشطًا.
- صور الغرف الافتراضية وصور الغرف التجريبية هي صور فوتوغرافية لمساحات اجتماعات ومذاكرة. يستطيع المدير رفع صورة خاصة لكل غرفة عند إضافتها، ويستطيع الموظف أو المدير تحديثها لاحقًا.

تدفق الحجز الحالي موجود في `student/rooms.php` و`student/room_details.php` و`student/reserve.php` و`student/payment.php` و`student/booking_confirmation.php`. شغّل كل ترحيل مرة واحدة فقط وبالترتيب بعد تهيئة قاعدة البيانات؛ كل مرحلة تعتمد على الجداول التي أنشأتها المراحل السابقة.
