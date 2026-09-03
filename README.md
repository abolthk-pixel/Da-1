# سامانه مدیریت مدرسه (Advanced School Management System)

بک‌اند **Laravel (PHP)** که یک فرانت‌اند **React + TypeScript (Vite)** را سرو
می‌کند — همه‌چیز روی یک اوریجین: `/api/*` برای JSON (JWT) و هر مسیر دیگر
`index.html` باندل‌شدهٔ فرانت را می‌دهد (SPA).

> این ریپو جانشین نسخهٔ قبلی (Node.js/Express + PostgreSQL) است؛ بک‌اند از
> Node به Laravel پورت شده با این قانون که قرارداد API، شکل JSON و پیام‌های
> خطا بایت‌به‌بایت ثابت بمانند — فرانت بدون هیچ تغییری با بک‌اند جدید کار می‌کند.

## ساختار

```
├── app/  routes/  config/  database/  resources/  public/  ...   ← بک‌اند Laravel (ریشهٔ ریپو)
├── frontend/                ← فرانت‌اند React/TS/Vite
│   └── dist/                ← باندل تولیدی که Laravel سرو می‌کند (gitignored — بسازید)
├── uploads/                 ← فایل‌های آپلودشده (/uploads/*)
└── README.md
```

ماژول‌ها (همه در `routes/api.php`، مجموعاً ۳۵۱ روت API): احراز هویت دو-توکنی،
RBAC کامل (ماتریس `app/Support/Constants.php::PERMISSIONS`)، دانش‌آموزان،
معلمان، کلاس‌ها، دروس، نمرات، حضور و غیاب، تکالیف، اطلاعیه/پیام/اعلان،
گزارش‌ها + ماژول‌های enterprise: تحصیلی (ترم/آزمون/کارنامه)، مالی کامل،
مقالات، گالری، تقویم، فایل‌ها، افتخارات، کتابخانه، سرویس مدرسه، والدین
(نوبت‌ملاقات) و پیام‌رسان.

## شروع سریع (توسعهٔ محلی)

پیش‌نیاز: PHP 8.2+ و Composer؛ برای فرانت Node 18+.

```bash
# ۱) وابستگی‌ها
composer install
cd frontend && npm install && cd ..

# ۲) محیط
cp .env.example .env
php artisan key:generate
# دیتابیس — گزینهٔ SQLite (ساده):
#   DB_CONNECTION=sqlite و DB_DATABASE=<مسیر مطلق>/database/database.sqlite  (فایل را بسازید)
# یا گزینهٔ MySQL: یک دیتابیس خالی (مثلاً sms_db) بسازید و در .env تنظیم کنید

# ۳) اسکیما + سید کامل (۲۶۱ دانش‌آموز، ۱۲ معلم، ۹ کلاس، ۸ درس، ~۶٬۳۰۰ نمره،
#    ~۱۰٬۴۰۰ حضور و غیاب و همهٔ ماژول‌های enterprise)
php artisan migrate --seed

# ۴) باندل فرانت (Laravel همین dist را سرو می‌کند)
cd frontend && npm run build && cd ..

# ۵) اجرا
php artisan serve            # http://127.0.0.1:8000
```

ورود دمو: `admin@madresan.ir` / `Admin@12345`

### نکتهٔ مهم دربارهٔ باندل فرانت
فرانت به‌صورت SPA از `frontend/dist` سرو می‌شود (`routes/web.php`) — `index.html`
با `Cache-Control: no-store` و asset ها با نام هش‌شده و کش یک‌ساله. هیچ
cache-buster `?v=` به asset ها اضافه نکنید (باندل را به دو نمونهٔ جدا می‌شکند)
و `@tanstack/react-query` را داخل چانک vendor نگه دارید (`frontend/vite.config.ts`).

## API و داده

- فرمت پاسخ: `{ "success": true, "data": ..., "pagination"? }`؛ خطاها
  `{ "success": false, "message": "…", "errors"? }` با پیام فارسی.
- احراز هویت: `Authorization: Bearer <accessToken>`؛ بعد از ۴۰۱ یک بار refresh
  بی‌صدا (`/api/auth/refresh-token`) و در صورت شکست logout.
- لیبل‌های فارسی (نوع ارزیابی، وضعیت‌ها، نقش‌ها و…) به‌صورت `*Label` روی رکوردها
  و یک‌جا از `GET /api/settings/labels` می‌آیند؛ متن آن‌ها فقط در
  `app/Support/Constants.php` تعریف شده.
- SQLite در محیط محلی (گیت‌نادیده)، MySQL هدف تولید است — کوئری‌ها و سید روی هر دو کار می‌کنند.

## باقی‌مانده (صادقانه)

Realtime Socket.io (فعلاً polling هر ~۲۰ ثانیه اعلان‌ها را می‌چرخاند)، زمان‌بند
پیام‌های زمان‌بندی‌شده، و پنل مدیریت دیتابیس (جایگزین AdminJS — پیشنهاد: Filament).
تاریخچهٔ این ریپو با نسخهٔ نهایی لاراول از نو شروع شده است.
