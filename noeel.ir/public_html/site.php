<?php
declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function plain(string $value): string
{
    return trim(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function digits(int $value): string
{
    return strtr((string) $value, array_combine(str_split('0123456789'), preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY)));
}

function publishedImage(mixed $url): ?string
{
    return is_string($url) && preg_match('~^https://babanoell\.com/wp-content/uploads/[^?#]+\.(?:webp|jpe?g|png|gif|avif)$~iD', $url) ? $url : null;
}

function publicHeaders(): void
{
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' https://babanoell.com; style-src 'self'; script-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
}

function asset(string $path): string
{
    $file = __DIR__.$path;
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return $path.'?v='.$version;
}

function siteInformation(): array
{
    $source = __DIR__.'/information.json';
    if (!is_readable($source)) return [];
    try {
        return json_decode((string) file_get_contents($source), true, flags: JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return [];
    }
}

function siteHeader(string $title, string $active, array $scripts = [], array $styles = []): void
{
    $navigation = [
        'home' => ['بابانوئل', '/'],
        'merchants' => ['پذیرندگان', '/merchants/'],
        'cooperation' => ['درخواست همکاری', '/cooperation/'],
        'about' => ['درباره ما', '/about-us/'],
        'faq' => ['سوالات متداول', '/faq/'],
        'blog' => ['مجله بابانوئل', '/magazine/'],
    ];
    ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1b3154">
    <title><?= e($title) ?> | پلتفرم اعتباری بابانوئل</title>
    <link rel="icon" href="/assets/favicon.png" type="image/png">
    <link rel="stylesheet" href="<?= e(asset('/assets/site.css')) ?>">
    <?php foreach ($styles as $stylesheet): ?><link rel="stylesheet" href="<?= e(asset($stylesheet)) ?>"><?php endforeach; ?>
    <script src="<?= e(asset('/assets/navigation.js')) ?>" defer></script>
    <?php foreach ($scripts as $script): ?><script src="<?= e(asset($script)) ?>" defer></script><?php endforeach; ?>
</head>
<body>
<a class="skip" href="#main">رفتن به محتوا</a>
<header class="site-header site-container">
    <a class="site-brand" href="<?= e($navigation['home'][1]) ?>">
        <img src="/assets/brand-logo.png" alt="بابانوئل" width="175" height="58">
    </a>
    <button class="site-menu-toggle" type="button" aria-label="منوی اصلی" aria-controls="site-main-nav" aria-expanded="false" hidden><span aria-hidden="true">☰</span></button>
    <nav class="site-nav" id="site-main-nav" aria-label="منوی اصلی">
        <?php foreach ($navigation as $key => [$label, $href]): ?>
            <a href="<?= e($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="site-actions">
        <a href="https://panel.noeel.ir/applicant/requests/new">درخواست تسهیلات</a>
        <a href="https://panel.noeel.ir/login">ورود به حساب کاربری</a>
    </div>
</header>
    <?php
}

function siteFooter(): void
{
    ?>
<footer class="site-footer site-container">
    <a href="https://babanoell.com/">پلتفرم اعتباری بابانوئل</a>
    <a href="https://panel.noeel.ir/cooperation/apply">درخواست همکاری فروشگاه</a>
</footer>
</body>
</html>
    <?php
}
