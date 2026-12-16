# الأسبوع 2: التعليقات والمرفقات (شرح الخطوات)

ملف تعلّم شخصي: كل خطوة، الملف اللي اتعدّل فيها، وليه اتعملت كده.

## 1. جدول التعليقات و`is_internal`
- `database/migrations/2026_12_12_180100_create_ticket_comments_table.php`
- `is_internal` عمود boolean. الملاحظة الداخلية زي "ملاحظة الأدمن على الأوردر" في متجر: الموظفين بس يشوفوها، والعميل لأ.
- الـ index على `(ticket_id, is_internal, created_at)` لأن الاستعلام الوحيد المهم: "تعليقات تذكرة واحدة، بالترتيب".
- الفلترة في `TicketComment::scopeVisibleTo()`: العميل `where is_internal = false`، والموظف يشوف الكل. الفلترة في الـ query نفسه فالـ total والـ pagination مش بيسرّبوا عدد الملاحظات الداخلية.

## 2. الصلاحيات
- `TicketPolicy::comment()`: الكتابة أضيق من القراءة. الـ agent يقدر يقرأ تذكرة مش متعيّنة، بس لازم يعمل claim قبل ما يكتب. والتذكرة المقفولة نهائية.
- `AttachmentPolicy::view()`: اللي يشوف التذكرة يفتح مرفقاتها، إلا مرفقات الملاحظة الداخلية.
- `StoreCommentRequest::authorize()` بيشيك قبل الـ validation، فالممنوع ياخد 403 مش 422.
- العميل اللي يبعت `is_internal: true` ياخد 422 (قاعدة `declined`). رفض صريح أحسن من تجاهل صامت.

## 3. الـ Disks والـ Drivers (S3)
- `config/filesystems.php`: الـ **disk** اسم + إعدادات، والـ **driver** (`local` / `s3`) هو الكود اللي بيتكلم مع التخزين. الكود بتاعك بيقول `Storage::disk('attachments')` ومش فارق إنه S3 ولا local.
- `attachments`: driver s3 على SeaweedFS، و`visibility => private`: مفيش رابط عام.
- `attachments_signer`: نفس الـ bucket بس بالـ endpoint اللي المتصفح يوصله (`localhost:8333`). التوقيع حساب محلي مش طلب شبكة، والـ host جزء من التوقيع، فلازم يتوقّع بالـ host اللي المتصفح هيستخدمه.

## 4. Temporary URLs
- `app/Attachments/AttachmentUrlSigner.php`: بيعمل رابط صالح 5 دقايق (`config/attachments.php`).
- الرابط نفسه مفيهوش login، فالأمان كله في إن الـ API ميصدرش رابط إلا بعد `Gate::authorize`. عشان كده المدة قصيرة وفيه `GET /api/attachments/{id}` بيطلّع روابط جديدة.
- بنبعت `Content-Disposition` علشان الملف ينزل باسمه الأصلي (حتى العربي) لأن الاسم المخزّن UUID.

## 5. Spatie Medialibrary
- `app/Models/Concerns/HasAttachments.php`: collection اسمها `attachments` على الـ disk الخاص، وconversion اسمه `thumb` (320x320 crop).
- `app/Models/Attachment.php`: موديل الـ media بتاعنا (`media_model` في `config/media-library.php`).
- `app/Attachments/TicketPathGenerator.php`: المسار `tickets/{ticket_id}/{uuid}/...`. الـ ticket_id متخزّن في `custom_properties` وقت الرفع علشان نتجنب query لكل ملف (ده N+1 مخفي).
- `app/Services/AttachmentUploader.php`: اسم عشوائي للملف، والامتداد من محتواه، والاسم الأصلي في custom property.

## 6. Intervention Image والمقارنة
- `app/Attachments/Thumbnailer.php` (interface) + `SpatieImageThumbnailer` + `InterventionThumbnailer`: نفس المهمة بمكتبتين.
- `php artisan attachments:compare`. التفاصيل في الـ README.

## 7. الـ Validation
- `app/Http/Requests/Api/Concerns/ValidatesAttachments.php`: `File::types([...])->max(...)` بيفحص الامتداد ونوع المحتوى الحقيقي.
- فيه فحص header للصورة علشان الصورة التالفة تاخد 422 من بدري. ولو عدّت، `AttachmentUploader` بيمسح الملف اليتيم ويرجّع 422.

## 8. اكتشاف N+1
- `TicketCommentController::index` بيعمل `with(['author', 'media'])`.
- `AppServiceProvider`: `Model::preventLazyLoading()` برا الـ production، فأي lazy load بيرمي exception.
- `TicketCommentApiTest`: بيقارن عدد الـ queries مع 2 تعليق و10 تعليقات. لازم يتساووا.
- Debugbar وTelescope: أوامر التنصيب في الـ README.

## 9. الاختبارات (`Storage::fake`)
- `tests/Pest.php`: `Storage::fake()` تلقائي لكل Feature test.
- `TicketCommentApiTest`، `TicketAttachmentApiTest` (رفع + thumbnail + الحجم والنوع + صلاحيات)، `AttachmentUrlSignerTest`، `ThumbnailerTest`.
- نقطة مهمة: `UploadedFile::fake()` بيحدد النوع من الاسم، فلاختبار فحص المحتوى استخدمت ملف حقيقي (`realUpload()`).

## تعريف الإنجاز
- مرفق بنسخة مصغّرة: `it stores an uploaded image privately under its ticket and makes a thumbnail`
- عميل مش بيفتح مرفق تذكرة غيره: `gives the ticket owner a temporary link, and another customer a 403`
- `Storage::fake`: متفعّل في `tests/Pest.php`
