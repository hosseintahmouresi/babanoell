<?php
declare(strict_types=1);
require dirname(__DIR__).'/site.php';
publicHeaders();
$uploads = 'https://babanoell.com/wp-content/uploads/';
$categories = [
    ['اخبار', '983fdfa9-5904-4e95-be03-94932b3941b9.png'],
    ['تکنولوژی', '95d98c05-e06d-46e4-a0bb-c7cc9b1d291c.png'],
    ['تکنولوژی', '7aaf82bc-f700-45d3-a9cf-fee882aa2ab6.png'],
    ['عمومی', 'af32561f-57cc-461b-a603-e6ae13f1c1d0.png'],
];
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (strlen($query) > 400 || preg_match('//u', $query) !== 1) $query = '';
siteHeader('مجله بابانوئل', 'blog');
?>
<main id="main" class="site-container information-page magazine-page">
    <h1>مجله بابانوئل</h1>
    <section aria-labelledby="magazine-categories">
        <h2 id="magazine-categories">دسته‌بندی‌ها</h2>
        <ul class="magazine-grid">
            <?php foreach ($categories as [$label, $image]): ?>
                <li><img src="<?= e($uploads.$image) ?>" alt="" loading="lazy"><h3><?= e($label) ?></h3></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <form class="magazine-search" method="get" action="/magazine/">
        <label for="magazine-query">جست‌وجوی مقالات</label>
        <input id="magazine-query" type="search" name="q" value="<?= e($query) ?>" maxlength="100">
        <button type="submit" class="home-button">جست‌وجو</button>
    </form>
    <p class="directory-message"><?= $query === '' ? 'مقاله‌ای در فهرست عمومی مجله موجود نیست.' : 'مقاله‌ای با این عبارت پیدا نشد.' ?></p>
</main>
<?php siteFooter(); ?>
