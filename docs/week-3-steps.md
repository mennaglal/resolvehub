# الأسبوع 3: Queues وNotifications وScheduling (شرح الخطوات)

مثال التشبيه: متجر إلكتروني. لما العميل يعمل أوردر، الـ request لازم يرد فورًا، وإرسال إيميل التأكيد يتعمل بعدين في الخلفية. نفس الفكرة هنا مع التذاكر.

## 1. Events و Listeners (فصل المنطق)
- `app/Events/`: `TicketCreated`, `TicketAssigned`, `CommentAdded`, `TicketStatusChanged`. الـ Event مجرد "حصل كذا" ومعاه البيانات، من غير أي منطق.
- `app/Listeners/`: `NotifyAbout...`. كل واحد يقرر **مين** ياخد إيميل. Laravel بيربطهم تلقائيًا من نوع الـ Event في `handle()` (شوفي `sail artisan event:list`).
- مين بيطلق الـ Events:
  - `TicketController@store` ← `TicketCreated`
  - `Ticket::claimBy()` و`Ticket::assignTo()` ← `TicketAssigned` (جوه الموديل، علشان أي طريق للتعيين يطلقه)
  - `Ticket::transitionTo()` ← `TicketStatusChanged` (فالـ scheduler كمان بيطلقه)
  - `TicketCommentController@store` ← `CommentAdded` **بعد** انتهاء الـ transaction، علشان تعليق اتلغى ما يبعتش إيميل.
- قواعد مهمة في الـ Listeners: الملاحظة الداخلية ما بتبعتش لحد أبدًا، والـ agent ما ياخدش إيميل عن حاجة عملها بنفسه.

## 2. Notifications (الإيميلات)
- `app/Notifications/TicketNotification.php`: الكلاس الأب. فيه الـ queue والـ retry والـ backoff والـ translations الأساسية.
- 5 إيميلات: `TicketCreated` و`TicketAssigned` و`NewReply` و`TicketStatusChanged` و`TicketReminder`.
- نفس الإيميل بيتغير نصه حسب المستلم (عميل أو موظف) من `isCustomer()`.
- **ليه كل إيميل Job لوحده؟** لو Listener واحد بعت 10 إيميلات وفشل رقم 7، إعادة المحاولة هتبعت 1 لـ 6 تاني. لكن كل مستلم Job منفصل، فالفاشل بس هو اللي بيتعاد.

## 3. Queue على Redis
- `.env`: `QUEUE_CONNECTION=redis` (كان موجود). الإيميلات على queue اسمها `notifications` (`config/tickets.php`).
- `config/queue.php`: `after_commit => true` للـ redis والـ database. يعني الـ job ما يشتغلش قبل ما الـ transaction تتأكد.
- `compose.yaml`: خدمتين جداد بنفس صورة Sail:
  - `queue`: `php artisan queue:work --queue=notifications,default`
  - `scheduler`: `php artisan schedule:work`
- الـ worker بيحفظ الكود في الذاكرة، فبعد ما تغيّري Job أو Notification: `sail artisan queue:restart`.

## 4. Retry و Backoff و failed_jobs
- `TicketNotification`: `$tries = 4` و`backoff() = [10, 60, 300]`. يعني محاولة أولى، وبعدها بـ 10 ثواني، ثم 60، ثم 300، وبعدها `failed_jobs`.
- الفكرة من الـ backoff: ما نضربش سيرفر إيميل واقع كل ثانية، نديله وقت يرجع.
- `app/Listeners/LogFailedJob.php` بيسجّل أي job فشل نهائيًا في اللوج.
- أوامر الفحص: `sail artisan queue:failed` ثم `queue:retry all` أو `queue:retry <uuid>`.

## 5. اللغة حسب `locale` المستخدم
- `User::preferredLocale()` (والـ `User` بقى `implements HasLocalePreference`). Laravel بيقرأها لوحده لما يبعت إيميل لهذا المستخدم، حتى لو الـ job اتنفذ بعدها بدقيقة في الـ worker.
- الترجمات: `lang/en/mail.php` و`lang/ar/mail.php`. جمل Laravel الجاهزة (مثل "جميع الحقوق محفوظة") في `lang/ar.json`.
- الإيميل العربي RTL: `resources/views/vendor/mail/html/layout.blade.php` (سطر `dir=` بس اتغير عن الأصلي).

## 6. الـ Scheduler
- `routes/console.php`: `tickets:remind-overdue` كل ساعة، و`tickets:close-idle` يوميًا 02:00. كلاهما `withoutOverlapping()` و`onOneServer()` (بيعتمدوا على lock في Redis).
- `app/Console/Commands/RemindOverdueTickets.php`: تذكير للتذاكر المتأخرة. عمود جديد `last_reminded_at` (migration `2026_12_20_100000_...`) علشان ما يبعتش نفس التذكير كل ساعة.
- `app/Console/Commands/CloseIdleTickets.php`: بيختار التذاكر الخاملة ويعمل Job لكل واحدة.
- `app/Jobs/AutoCloseIdleTicket.php`: بيقفل تذكرة واحدة، **بعد ما يتأكد تاني** إنها لسه خاملة (العميل ممكن يكون رد في الفاصل ده). وفيه `ShouldBeUnique` وretry وbackoff.
- "النشاط" = `updated_at`. علشان كده `TicketComment` فيه `$touches = ['ticket']`، فكل تعليق بيصفّر العداد.
- الأرقام في `config/tickets.php` (أيام الإغلاق، ساعات التأخير، فاصل التذكير).

## 7. حاجات لقيتها بالاختبارات (خدي بالك منها)
1. `saveQuietly(['touch' => false])` **ما بيمنعش** تحديث `updated_at` (الـ option ده بيمنع لمس الـ parents بس). كان التذكير هيصفّر عداد الخمول بنفسه. الحل: `Ticket::withoutTimestamps(...)`.
2. `UploadedFile::fake()` بيحدد النوع من الاسم (من الأسبوع اللي فات)، وهنا `Mail::fake` كان هيخبي مشاكل الترجمة، فاختبارات المحتوى بتبعت إيميلات حقيقية على الـ array mailer.

## 8. ازاي تجربي بإيدك
```bash
sail up -d                                  # لازم queue و scheduler يطلعوا في sail ps
sail artisan migrate                        # يضيف last_reminded_at
```
1. افتحي Mailpit: http://localhost:8025. اعملي تذكرة من Postman. بعد ثواني تلاقي 3 إيميلات (عميل + agent + admin).
2. غيّري `locale` للعميل: `sail artisan tinker --execute='App\Models\User::where("email","customer@resolvehub.test")->update(["locale"=>"ar"]);'` واعملي تذكرة تانية: إيميل العميل بالعربي، والموظفين بالإنجليزي.
3. جرّبي الفشل: `sail stop mailpit` ثم اعملي تذكرة، وشوفي `sail logs -f queue` (FAIL)، بعدين `sail start mailpit` وانتظري (10 ثواني ثم 60): الإيميل يوصل.
4. جرّبي الـ scheduler:
```bash
sail artisan tinker --execute='App\Models\Ticket::first()->forceFill(["status"=>"resolved","updated_at"=>now()->subDays(5)])->saveQuietly();'
sail artisan tickets:close-idle      # يقفلها ويبعت إيميل "تم إغلاقها تلقائيًا"
sail artisan schedule:list
```

## تعريف الإنجاز
- `Queue::fake` / `Notification::fake`: `tests/Feature/TicketNotificationsTest.php` و`AutoCloseIdleTicketsTest.php` و`OverdueReminderTest.php`
- اختبار الـ command المجدول: `ScheduleTest.php` + اختبارات الـ commands
- retry و`failed_jobs`: `QueueRetryTest.php`
- اللغة: `TicketEmailContentTest.php`
