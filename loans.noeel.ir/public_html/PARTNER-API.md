# راهنمای API محاسبه‌گر اقساط (سامانه‌های بیرونی)

این سند برای تیم فنی سایت‌های همکار است که می‌خواهند از محاسبه‌گر اقساط بابانوئل در سایت خودشان استفاده کنند.

محاسبه با همان موتور و همان تنظیمات طرحی انجام می‌شود که در پنل بابانوئل ثبت شده است؛ بنابراین نتیجهٔ API با نتیجهٔ محاسبه‌گر رسمی یکسان است. هیچ محاسبه‌ای ذخیره نمی‌شود و این API هیچ داده‌ای از کاربران سایت شما دریافت نمی‌کند.

- نسخهٔ API: `v1`
- سرویس: `loans`
- قالب داده: JSON با کدگذاری UTF-8
- واحد همهٔ مبالغ: ریال (عدد صحیح)

---

## 1. آدرس پایه

```
https://loans.noeel.ir/api/v1/open/v1
```

| مسیر | روش | کاربرد |
| --- | --- | --- |
| `/meta` | GET | اطلاعات سرویس، محدودیت‌ها و پیوندها |
| `/plans` | GET | فهرست طرح‌های فعال و قابل نمایش در محاسبه‌گر |
| `/quote` | POST | محاسبهٔ اقساط برای یک طرح |

همهٔ پاسخ‌ها این ساختار را دارند:

```json
{
  "data": { },
  "meta": {
    "request_id": "0193f0f4c1e24f6a9b3a2f7d8c1e5b40",
    "api_version": "v1",
    "service": "loans",
    "environment": "production"
  }
}
```

خطاها با همان ساختار و کلید `error` برمی‌گردند:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "مبلغ درخواستی خارج از بازهٔ مجاز طرح است."
  },
  "meta": { "request_id": "…" }
}
```

`meta.request_id` را در گزارش خطا نگه دارید؛ پشتیبانی با همین شناسه درخواست را ردیابی می‌کند.

---

## 2. احراز هویت

برای هر سایت همکار یک **کلید API** جداگانه صادر می‌شود. کلید در سرآیند `X-Api-Key` فرستاده می‌شود:

```
X-Api-Key: nk_live_********************************
```

قواعد:

- کلید فقط در یک محل امن (متغیر محیطی یا مدیریت راز سرور) نگه داشته شود؛ در کد سمت مرورگر، مخزن عمومی یا گزارش خطا قرار نگیرد.
- کلید قابل بازیابی نیست؛ در صورت گم شدن یا افشا، کلید باطل و کلید تازه صادر می‌شود.
- هر کلید به دامنه‌های مشخصی محدود است و سقف درخواست جدای خودش را دارد.
- درخواست بدون کلید یا با کلید باطل: `401`.

### دو الگوی فراخوان

**الف) فراخوان از سرور خودتان (توصیه‌شده).** سایت شما فرم محاسبه‌گر را نمایش می‌دهد و درخواست را از بک‌اند خودش به API می‌فرستد. در این حالت کلید هرگز به مرورگر نمی‌رسد.

**ب) فراخوان مستقیم از مرورگر.** برای سایت‌های ایستا هم پشتیبانی می‌شود: دامنهٔ شما باید در فهرست مجاز کلید ثبت شده باشد و کلید با CORS فقط از همان دامنه پذیرفته می‌شود. توجه کنید در این الگو کلید در ابزار توسعه‌دهندهٔ مرورگر قابل مشاهده است؛ برای این کار یک کلید مجزا با سقف درخواست پایین درخواست کنید.

---

## 3. CORS

اگر از مرورگر فراخوان می‌کنید:

- مبدأ (Origin) درخواست باید دقیقاً برابر یکی از دامنه‌های ثبت‌شدهٔ کلید باشد (`https://example.com`، بدون مسیر و بدون `/` انتهایی).
- سرآیندهای مجاز: `Content-Type`، `X-Api-Key`، `X-Request-Id`.
- درخواست‌های `OPTIONS` (preflight) با کد `204` پاسخ داده می‌شوند.
- از دامنهٔ ثبت‌نشده: `403 origin_not_allowed`.

نمونهٔ فراخوان از مرورگر:

```js
const response = await fetch('https://loans.noeel.ir/api/v1/open/v1/quote', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-Api-Key': window.NOEL_API_KEY // فقط در الگوی «ب» و با کلید مجزا
  },
  body: JSON.stringify({
    plan_id: planId,
    amount: 200000000,
    installment_count: 12,
    installment_interval: 1
  })
});
const { data, error } = await response.json();
```

---

## 4. محدودیت نرخ درخواست

پیش‌فرض هر کلید **۶۰ درخواست در دقیقه** است (قابل تنظیم در زمان صدور کلید). شمارش در پنجره‌های یک‌دقیقه‌ای انجام می‌شود.

سرآیندهای پاسخ:

| سرآیند | معنی |
| --- | --- |
| `X-RateLimit-Limit` | سقف درخواست در دقیقه برای این کلید |
| `X-RateLimit-Remaining` | درخواست‌های باقی‌مانده در پنجرهٔ جاری |
| `X-RateLimit-Reset` | ثانیهٔ باقی‌مانده تا شروع پنجرهٔ بعد |
| `Retry-After` | فقط در پاسخ `429`؛ ثانیهٔ انتظار پیش از تلاش دوباره |

عبور از سقف: `429 rate_limit_exceeded`. محاسبه‌گر را طوری طراحی کنید که در این حالت پیام «لطفاً چند لحظه بعد دوباره تلاش کنید» نشان دهد و درخواست را خودکار تکرار نکند.

---

## 5. `GET /meta`

اطلاعات سرویس و محدودیت‌های کلید شما.

```bash
curl -s https://loans.noeel.ir/api/v1/open/v1/meta \
  -H "X-Api-Key: $NOEL_API_KEY"
```

```json
{
  "data": {
    "service": "loans",
    "api_version": "v1",
    "service_version": "2.18.7",
    "plan_types": ["market", "leasing"],
    "endpoints": {
      "plans": "/api/v1/open/v1/plans",
      "quote": "/api/v1/open/v1/quote",
      "meta": "/api/v1/open/v1/meta"
    },
    "limits": {
      "max_body_bytes": 4096,
      "plans_page_size": 100,
      "rate_limit_per_minute": 60
    },
    "server_time": "2026-12-07T10:20:30+00:00"
  },
  "meta": { "request_id": "…", "api_version": "v1", "service": "loans" }
}
```

از این مسیر برای بررسی سلامت اتصال و کلید در مرحلهٔ راه‌اندازی استفاده کنید.

---

## 6. `GET /plans`

فهرست طرح‌هایی که مدیر بابانوئل برای نمایش در محاسبه‌گر فعال کرده است. طرح‌های غیرفعال، آرشیو‌شده یا خارج از حوزهٔ محاسبه‌گر در این فهرست نمی‌آیند.

پارامترها:

| پارامتر | نوع | پیش‌فرض | توضیح |
| --- | --- | --- | --- |
| `page` | عدد صحیح | `1` | شمارهٔ صفحه؛ هر صفحه ۱۰۰ طرح |

```bash
curl -s "https://loans.noeel.ir/api/v1/open/v1/plans?page=1" \
  -H "X-Api-Key: $NOEL_API_KEY"
```

```json
{
  "data": {
    "items": [
      {
        "id": "01j9z6c8m4v0s7r2q5t8x1b3np",
        "name": "طرح فروش اقساطی کالا",
        "type": "market",
        "min_amount": 50000000,
        "max_amount": 2000000000,
        "installments": [6, 12, 18, 24],
        "min_interval": 1,
        "max_interval": 1,
        "conditions": "شرایط طرح به‌صورت متن آزاد؛ ممکن است خالی باشد.",
        "documents": ["کارت ملی", "فیش حقوقی"]
      }
    ],
    "total": 1,
    "page": 1,
    "per_page": 100
  },
  "meta": { "request_id": "…" }
}
```

شرح فیلدها:

| فیلد | توضیح |
| --- | --- |
| `id` | شناسهٔ طرح؛ همان مقدار را در `/quote` بفرستید |
| `name` | نام نمایشی طرح |
| `type` | `market` (فروش اقساطی) یا `leasing` (لیزینگ) |
| `min_amount` / `max_amount` | بازهٔ مجاز مبلغ درخواستی (ریال) |
| `installments` | گزینه‌های مجاز تعداد قسط (ماه) |
| `min_interval` / `max_interval` | بازهٔ مجاز فاصلهٔ اقساط (ماه)؛ برای `market` همیشه `1` |
| `conditions` | متن شرایط طرح (ممکن است خالی باشد) |
| `documents` | عنوان مدارک لازم برای همان طرح |

فرم سایت شما باید گزینه‌های `installments` و بازهٔ `min_amount`…`max_amount` را از همین پاسخ بسازد و به کاربر نگذارد مقدار خارج از بازه بفرستد (سرور هم دوباره آن را اعتبارسنجی می‌کند).

---

## 7. `POST /quote`

محاسبهٔ اقساط برای یک طرح.

```bash
curl -s https://loans.noeel.ir/api/v1/open/v1/quote \
  -H "X-Api-Key: $NOEL_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{
        "plan_id": "01j9z6c8m4v0s7r2q5t8x1b3np",
        "amount": 200000000,
        "installment_count": 12,
        "installment_interval": 1
      }'
```

### بدنهٔ درخواست

| فیلد | نوع | الزامی | توضیح |
| --- | --- | --- | --- |
| `plan_id` | رشته | بله | شناسهٔ طرح از `/plans` (۲۶ نویسهٔ هگزادسیمال) |
| `amount` | عدد یا رشته | بله | مبلغ درخواستی به ریال؛ ارقام فارسی و جداکنندهٔ هزارگان هم پذیرفته می‌شود (`۲۰۰٬۰۰۰٬۰۰۰`) |
| `installment_count` | عدد یا رشته | بله | تعداد قسط از فهرست `installments` همان طرح |
| `installment_interval` | عدد یا رشته | خیر | فاصلهٔ اقساط به ماه؛ پیش‌فرض `1` |

قواعد اعتبارسنجی:

- بدنه باید JSON باشد و بیش از ۴۰۹۶ بایت نباشد.
- `amount` باید داخل بازهٔ `min_amount`…`max_amount` طرح باشد.
- `installment_count` باید در فهرست `installments` طرح باشد.
- برای طرح‌های `market` فاصلهٔ اقساط فقط `1` است؛ برای `leasing` بین `min_interval` و `max_interval`.
- فیلد اضافی در بدنه پذیرفته نمی‌شود؛ فقط همان چهار کلید بالا مجاز است.

### پاسخ موفق

```json
{
  "data": {
    "plan": {
      "id": "01j9z6c8m4v0s7r2q5t8x1b3np",
      "name": "طرح فروش اقساطی کالا",
      "type": "market",
      "min_amount": 50000000,
      "max_amount": 2000000000,
      "installments": [6, 12, 18, 24],
      "min_interval": 1,
      "max_interval": 1,
      "conditions": "",
      "documents": ["کارت ملی", "فیش حقوقی"]
    },
    "result": {
      "loanAmount": 200000000,
      "numberOfInstallments": 12,
      "prepayment": 40000000,
      "installmentAmount": 25300000,
      "totalPayment": 303600000
    }
  },
  "meta": { "request_id": "…", "api_version": "v1" }
}
```

معنی فیلدهای `result` (همه ریال، عدد صحیح):

| فیلد | توضیح |
| --- | --- |
| `loanAmount` | مبلغ تسهیلات (مبلغ درخواستی) |
| `numberOfInstallments` | تعداد قسط |
| `prepayment` | پیش‌پرداخت |
| `installmentAmount` | مبلغ هر قسط |
| `totalPayment` | مبلغ کل بازپرداخت (بدون پیش‌پرداخت) |

اعداد نمونه؛ مقدارها بر اساس تنظیمات واقعی طرح محاسبه می‌شوند.

> برای طرح لیزینگ، پیش‌پرداخت همان سهم نقدی خریدار است و `totalPayment` جمع اقساط است.

---

## 8. کد نمونه

### PHP

```php
$ch = curl_init('https://loans.noeel.ir/api/v1/open/v1/quote');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-Api-Key: ' . getenv('NOEL_API_KEY'),
    ],
    CURLOPT_POSTFIELDS => json_encode([
        'plan_id' => $planId,
        'amount' => $amount,
        'installment_count' => $installments,
        'installment_interval' => 1,
    ], JSON_UNESCAPED_UNICODE),
]);
$body = json_decode((string) curl_exec($ch), true);
$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

if ($status === 200) {
    $installment = $body['data']['result']['installmentAmount'];
} else {
    $message = $body['error']['message'] ?? 'محاسبه در دسترس نیست.';
}
```

### Node.js

```js
const response = await fetch('https://loans.noeel.ir/api/v1/open/v1/quote', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', 'X-Api-Key': process.env.NOEL_API_KEY },
  body: JSON.stringify({ plan_id: planId, amount, installment_count: installments, installment_interval: 1 })
});
const payload = await response.json();
if (!response.ok) throw new Error(payload.error?.message ?? 'quote_failed');
const { installmentAmount } = payload.data.result;
```

---

## 9. کدهای خطا

| کد HTTP | `error.code` | معنی و راه‌حل |
| --- | --- | --- |
| 401 | `api_key_required` | سرآیند `X-Api-Key` ارسال نشده است |
| 401 | `api_key_invalid` | کلید نادرست یا باطل است؛ کلید تازه درخواست کنید |
| 403 | `origin_not_allowed` | دامنهٔ فراخوان در فهرست مجاز کلید نیست |
| 404 | `route_not_found` | مسیر اشتباه است؛ مسیرها را از `/meta` بردارید |
| 405 | `method_not_allowed` | روش درخواست اشتباه است (`GET` برای فهرست، `POST` برای محاسبه) |
| 413 | `request_too_large` | بدنهٔ درخواست بیش از ۴۰۹۶ بایت است |
| 415 | `unsupported_media_type` | `Content-Type: application/json` فرستاده نشده است |
| 422 | `validation_failed` | طرح یا ورودی معتبر نیست؛ متن `message` برای نمایش به کاربر مناسب است |
| 429 | `rate_limit_exceeded` | سقف درخواست؛ پس از `Retry-After` دوباره تلاش کنید |
| 500 | `internal_error` | خطای موقت سرویس؛ با `request_id` به پشتیبانی اطلاع دهید |
| 503 | `partner_api_disabled` | دسترسی API برای سامانه‌های بیرونی خاموش است |

برای `422` پیام فارسی و آمادهٔ نمایش برگردانده می‌شود؛ ولی توصیه می‌شود پیش از ارسال، مقادیر را با `/plans` اعتبارسنجی کنید.

---

## 10. نمونهٔ جریان کامل

1. یک بار در شروع کار `GET /plans` را بگیرید و نتیجه را حداکثر ۱۰ دقیقه در حافظهٔ سرور/مرورگر نگه دارید.
2. فرم را از روی `installments`، `min_amount`، `max_amount` و `min_interval`…`max_interval` همان طرح بسازید.
3. با هر تغییر مبلغ یا تعداد قسط، `POST /quote` بفرستید (نه بیشتر از سقف درخواست).
4. `result.installmentAmount`، `result.prepayment` و `result.totalPayment` را نمایش دهید.
5. اگر طرح از فهرست حذف شد (`422`)، فهرست را دوباره بگیرید و طرح را از فرم بردارید.

---

## 11. نکات امنیتی و پایداری

- کلید API یک راز است؛ در مخزن کد، بستهٔ فرانت‌اند، گزارش خطا یا پشتیبان عمومی قرار نگیرد.
- مبدأهای مجاز دقیقاً ثبت می‌شوند؛ افزودن دامنهٔ جدید فقط از طرف بابانوئل انجام می‌شود.
- سرویس فقط محاسبه می‌کند: نه هویت کاربر، نه مدارک و نه اطلاعاتی از متقاضیان سایت شما دریافت یا ذخیره نمی‌شود.
- نتیجهٔ محاسبه تعهدآور نیست؛ مبلغ نهایی در قرارداد و بر اساس تنظیمات همان زمان طرح قطعی می‌شود. متن مناسب برای نمایش زیر محاسبه‌گر: «این محاسبه تقریبی است و مبلغ نهایی در قرارداد مشخص می‌شود.»
- برای خطای شبکه یا `5xx` حداکثر یک بار و با فاصلهٔ کوتاه دوباره تلاش کنید؛ برای `429` فقط پس از `Retry-After`.
- تغییرات ناسازگار در API فقط با نسخهٔ جدید (`v2`) منتشر می‌شود؛ افزودن فیلد تازه در پاسخ‌ها ممکن است، پس مصرف‌کننده باید فیلدهای ناشناخته را نادیده بگیرد.

---

## 12. پشتیبانی

- پرسش فنی و صدور یا ابطال کلید: تیم فنی بابانوئل.
- در هر گزارش، `request_id` پاسخ، زمان درخواست و مسیر فراخوانی را ذکر کنید.

## 13. تغییرات

| تاریخ | نسخه | تغییر |
| --- | --- | --- |
| ۲۰۲۶-۱۲-۰۷ | v1 | انتشار اولیهٔ API محاسبه‌گر برای سامانه‌های بیرونی |
