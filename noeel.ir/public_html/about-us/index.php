<?php
declare(strict_types=1);
require dirname(__DIR__).'/site.php';
publicHeaders();
$blocks = siteInformation()['about'] ?? [];
if ($blocks === []) http_response_code(503);
siteHeader('درباره ما', 'about');
?>
<main id="main" class="site-container information-page about-page">
    <h1>درباره ما</h1>
    <?php if ($blocks === []): ?>
        <p>محتوای این صفحه در دسترس نیست. <a href="https://babanoell.com/about-us/">درباره بابانوئل</a></p>
    <?php else: ?>
        <article class="information-content">
            <?php foreach ($blocks as $block):
                $value = $block['value'];
                $image = publishedImage($value);
            ?>
                <?php if ($block['type'] === 'heading'): ?>
                    <h2><?= e($value) ?></h2>
                <?php elseif ($block['type'] === 'image' && $image !== null): ?>
                    <figure><img src="<?= e($image) ?>" alt="" loading="lazy"></figure>
                <?php elseif ($block['type'] === 'text'): ?>
                    <p><?= e($value) ?></p>
                <?php endif; ?>
            <?php endforeach; ?>
        </article>
    <?php endif; ?>
</main>
<?php siteFooter(); ?>
