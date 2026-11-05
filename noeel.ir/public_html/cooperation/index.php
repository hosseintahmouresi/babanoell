<?php
declare(strict_types=1);

require dirname(__DIR__).'/site.php';

header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https://babanoell.com; style-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'");

$uploads = 'https://babanoell.com/wp-content/uploads/';
$apply = 'https://panel.noeel.ir/cooperation/apply?new=1';
$benefits = [
    ['Layer-75.png', 'تسویه حساب سریع', 'وضعیت و تاریخ تسویه را از پنل پذیرندگی پیگیری کنید.'],
    ['Layer-76.png', 'مدارک مشخص', 'فهرست اطلاعات و مدارک لازم را در فرم درخواست ببینید.'],
    ['Layer-77.png', 'پشتیبانی', 'در صورت نیاز، با کارشناسان بابانوئل در ارتباط باشید.'],
];
$steps = ['درخواست نمایندگی', 'تکمیل اطلاعات و تأیید فروشگاه', 'آموزش فروشگاه', 'ثبت سفارش و ارسال مدارک', 'تسویه حساب با فروشگاه'];

siteHeader('درخواست همکاری فروشگاه', 'cooperation');
?>
<main id="main" class="site-container public-cooperation">
    <section class="cooperation-intro" aria-labelledby="cooperation-title">
        <h1 id="cooperation-title">درخواست همکاری فروشگاه</h1>
        <a class="home-button" href="#cooperation-forms">درخواست همکاری</a>
    </section>
    <section class="cooperation-benefits" aria-labelledby="cooperation-benefits-title">
        <h2 id="cooperation-benefits-title">مزایای همکاری</h2>
        <ul>
            <?php foreach ($benefits as [$icon, $title, $description]): ?>
                <li><img src="<?= e($uploads.$icon) ?>" alt="" width="68" height="68" loading="lazy"><h3><?= e($title) ?></h3><p><?= e($description) ?></p></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <section class="cooperation-steps" aria-labelledby="cooperation-steps-title">
        <h2 id="cooperation-steps-title">مراحل فروشنده شدن و ثبت سفارش</h2>
        <ol><?php foreach ($steps as $step): ?><li><?= e($step) ?></li><?php endforeach; ?></ol>
    </section>
    <section class="cooperation-form-links" id="cooperation-forms" aria-labelledby="cooperation-forms-title">
        <h2 id="cooperation-forms-title">فرم درخواست همکاری</h2>
        <p>نوع درخواست را انتخاب کنید تا فرم فروشگاه یا شرکت باز شود.</p>
        <div>
            <a class="home-button" href="<?= e($apply.'&type=individual') ?>">درخواست همکاری حقیقی</a>
            <a class="home-button home-button-secondary" href="<?= e($apply.'&type=legal') ?>">درخواست همکاری حقوقی</a>
            <a class="home-link" href="https://panel.noeel.ir/cooperation/claim">پیگیری درخواست</a>
        </div>
    </section>
</main>
<?php siteFooter(); ?>
