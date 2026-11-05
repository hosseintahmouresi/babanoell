# انتقال پروژه به GitHub

پیشنهاد برای این پروژه، یک مخزن **Private** با نامی مثل `noel-platform` است. کد هفت سرویس و افزونه مرجع در یک مخزن باقی می‌ماند؛ معماری مستقل سرویس‌ها با این کار تغییر نمی‌کند.

## محتوای مخزن

- کد سرویس‌ها در [domains](../domains/).
- افزونه مرجع در [plugin](../plugin/).
- مستندات در [docs](./).
- تست‌ها و ابزارها در [tests](../tests/) و [tools](../tools/).
- ساختار و migrationهای دیتابیس داخل پوشه هر سرویس.

[تنظیمات Git](../.gitignore) خروجی‌های دیتابیس در پوشه ریشه، تنظیمات نصب واقعی، override کلید مشترک، storage، بکاپ‌ها، vendor و خروجی‌های build را کنار می‌گذارد. فایل‌های نمونه تنظیمات باقی می‌مانند. خصوصی‌بودن مخزن، جایگزین حذف رمز و اطلاعات مشتری از فایل‌های قابل ارسال نیست.

## ساخت مخزن مقصد

1. در حساب GitHub وارد [ساخت مخزن](https://github.com/new) شوید.
2. نام مخزن را وارد و **Private** را انتخاب کنید.
3. مخزن را خالی بسازید؛ گزینه‌های افزودن README، مجوز و gitignore را برای اولین انتقال فعال نکنید.
4. لینک مخزن ساخته‌شده را بردارید، مثل `https://github.com/YOUR-ACCOUNT/noel-platform`.

## اولین انتقال از رایانه

Git روی این رایانه موجود است. پیش از اولین commit، فهرست فایل‌ها و محتوای قابل ارسال باید بررسی شود؛ به‌خصوص هر پوشه دیگری که رمز یا داده واقعی دارد.

در PowerShell پوشه پروژه:

```powershell
Set-Location 'C:\Users\Hossein-PC\Desktop\B'
git init -b main
git status --short
```

پس از بررسی خروج فایل‌های خصوصی و بازبینی محتوای نامزد commit:

```powershell
git add .
git diff --cached --stat
git diff --cached
git commit -m "Initial source import"
git remote add origin https://github.com/YOUR-ACCOUNT/noel-platform.git
git push -u origin main
```

لینک نمونه را با لینک واقعی مخزن خود عوض کنید. اگر Git نام یا ایمیل نویسنده را درخواست کرد، مشخصات حساب خودتان یا ایمیل خصوصی GitHub را تنظیم کنید؛ مقدار ساختگی وارد نکنید. احراز هویت GitHub از فرایند ورود خود Git یا VS Code انجام می‌شود؛ رمز پنل سامانه برای GitHub نیست و نباید در URL یا فایل پروژه نوشته شود.

برای مسیر گرافیکی، بخش Source Control در VS Code گزینه‌های Initialize Repository و Publish to GitHub را ارائه می‌دهد. پیش از انتشار، فایل‌های commit را بازبینی و مخزن خصوصی را انتخاب کنید.

## بسته‌های نصب و دیتابیس

ZIPهای آپدیتر در مخزن سورس قرار نمی‌گیرند؛ می‌توان آن‌ها را بعداً به Release همان مخزن پیوست کرد. پوشه build و بکاپ‌های محلی حذف نمی‌شوند؛ فقط وارد Git نمی‌شوند. برای انتقال محیط عملیاتی، دیتابیس و تنظیمات نصب جداگانه و با روش خصوصی جابه‌جا می‌شوند. clone مخزن به‌تنهایی شامل دیتابیس واقعی و رمزهای هاست نیست.

راهنماهای پروژه: [آزمون و ساخت انتشار](testing.fa.md)، [معماری و ارزیابی پروژه](project-assessment-2026-10-29.fa.md)، [وضعیت نسخه‌های نصب‌شده](updater-version-verification-result.fa.md).

منبع روش انتقال: [راهنمای رسمی GitHub برای کد محلی](https://docs.github.com/en/migrations/importing-source-code/using-the-command-line-to-import-source-code/adding-locally-hosted-code-to-github).
