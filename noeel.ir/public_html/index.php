<?php
declare(strict_types=1);

require __DIR__.'/site.php';

header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https://babanoell.com; style-src 'self'; script-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'");

$uploads = 'https://babanoell.com/wp-content/uploads/';
$cooperation = 'https://panel.noeel.ir/cooperation/apply';
$publicCooperation = '/cooperation/';
$request = 'https://panel.noeel.ir/applicant/requests/new';
$slides = [
    ['Sl-4.png', 'طرح حامی بازنشستگان', '/plans/?plan=hami'],
    ['Sl-3.png', 'طرح چکیار', '/plans/?plan=chekyar'],
    ['Sl-2.png', 'درخواست همکاری فروشگاه', $publicCooperation],
    ['Sl-1.png', 'پلتفرم اعتباری بابانوئل', null],
];
$sellerSteps = [
    ['Layer-6.png', 'ثبت‌نام و بارگذاری مدارک', 'درخواست همکاری را ثبت و مدارک فروشگاه را تکمیل کنید.'],
    ['Layer-8.png', 'عقد قرارداد', 'پس از تأیید مدارک، قرارداد پذیرندگی را امضا کنید.'],
    ['Layer-7.png', 'شروع همکاری', 'از پنل پذیرندگی سفارش‌ها را ثبت و پیگیری کنید.'],
];
$buyerSteps = [
    ['Layer-9.png', 'ثبت‌نام و بارگذاری مدارک', 'درخواست تسهیلات را از حساب کاربری ثبت کنید.'],
    ['Layer-11-1.png', 'دریافت اعتبار', 'نتیجهٔ بررسی و اعتبارسنجی را از حساب کاربری پیگیری کنید.'],
    ['Layer-12-1.png', 'خرید کالا', 'فروشگاه را از فهرست پذیرندگان انتخاب کنید.'],
];
$sectors = [
    ['Shape-43.png','کالاهای دیجیتال'], ['Shape-41.png','لوازم خانگی'], ['Shape-44.png','طلا و منسوجات'],
    ['Shape-45.png','موتورسیکلت'], ['Shape-46.png','خودرو'], ['Shape-47.png','املاک و مسکن'],
];
$partners = [
    ['بانک-صادرات.png','بانک صادرات'], ['بلو-بانک.png','بلو بانک'], ['بانک-رفاه-کارگران.png','بانک رفاه کارگران'],
    ['بانک-ملت-1.jpg','بانک ملت'], ['بانک-آینده.jpg','بانک آینده'], ['سپه.png','بانک سپه'],
    ['golrang.png','گلرنگ'], ['لیزینگ-سپهر-صادرات.jpg','لیزینگ سپهر صادرات'], ['razi.jpg','رازی'],
    ['parsian.jpg','پارسیان'], ['تاپ.jpg','تاپ'], ['آموزش-و-پرورش.png','آموزش و پرورش'],
    ['بازمشستگان-کشوری.png','بازنشستگان کشوری'], ['پالایشگاه-اصفهان.png','پالایشگاه اصفهان'],
];

function journey(string $id, string $title, array $steps, string $button, string $href, string $uploads): void
{
    ?>
    <section class="home-journey" aria-labelledby="<?= e($id) ?>">
        <div class="home-journey-title">
            <h2 id="<?= e($id) ?>"><?= e($title) ?></h2>
            <a class="home-button" href="<?= e($href) ?>"><?= e($button) ?></a>
        </div>
        <ol>
            <?php foreach ($steps as [$icon, $heading, $description]): ?>
                <li><img src="<?= e($uploads.$icon) ?>" alt="" width="60" height="60" loading="lazy">
                    <h3><?= e($heading) ?></h3><p><?= e($description) ?></p></li>
            <?php endforeach; ?>
        </ol>
    </section>
    <?php
}

siteHeader('پلتفرم اعتباری بابانوئل', 'home', ['/assets/home.js']);
?>
<main id="main" class="site-container site-home">
    <h1>پلتفرم اعتباری بابانوئل</h1>
    <section class="home-slides" aria-label="طرح‌های بابانوئل" tabindex="0">
        <?php foreach ($slides as $index => [$image, $label, $href]): ?>
            <div class="home-slide"<?= $index > 0 ? ' hidden' : '' ?>>
                <?php if ($href !== null): ?><a href="<?= e($href) ?>"><?php endif; ?>
                <img src="<?= e($uploads.$image) ?>" alt="<?= e($label) ?>"<?= $index > 0 ? ' loading="lazy"' : ' fetchpriority="high"' ?>>
                <?php if ($href !== null): ?></a><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <button type="button" class="home-slide-control home-slide-previous" aria-label="بنر قبلی" hidden>›</button>
        <button type="button" class="home-slide-control home-slide-next" aria-label="بنر بعدی" hidden>‹</button>
    </section>
    <?php journey('sellers-journey', 'پیوستن به شبکه پذیرندگان بابانوئل', $sellerSteps, 'درخواست همکاری', $cooperation, $uploads); ?>
    <?php journey('buyers-journey', 'دریافت اعتبار مشتری', $buyerSteps, 'درخواست تسهیلات', $request, $uploads); ?>
    <section class="home-calculator" aria-labelledby="calculator-title">
        <h2 id="calculator-title">محاسبه‌گر اقساط</h2>
        <a class="home-button" href="https://panel.noeel.ir/calculator">محاسبهٔ اقساط</a>
    </section>
    <section class="home-sectors" aria-labelledby="sectors-title">
        <h2 id="sectors-title">حوزه‌های فعالیت پلتفرم</h2>
        <ul>
            <?php foreach ($sectors as [$icon, $name]): ?>
                <li><img src="<?= e($uploads.$icon) ?>" alt="" width="60" height="60" loading="lazy"><h3><?= e($name) ?></h3></li>
            <?php endforeach; ?>
        </ul>
        <a class="home-button" href="/merchants/">مشاهده پذیرندگان</a>
    </section>
    <section class="home-partners" aria-labelledby="partners-title">
        <h2 id="partners-title">طرف قراردادها</h2>
        <ul><?php foreach ($partners as [$image, $label]): ?>
            <li><img src="<?= e($uploads.$image) ?>" alt="<?= e($label) ?>" width="95" height="60" loading="lazy"></li>
        <?php endforeach; ?></ul>
    </section>
    <nav class="home-more" aria-label="درباره پلتفرم">
        <a class="home-button" href="/about-us/">درباره بابانوئل</a>
        <a class="home-button" href="/faq/">سوالات متداول</a>
    </nav>
</main>
<?php siteFooter(); ?>
