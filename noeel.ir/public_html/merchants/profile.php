<?php
declare(strict_types=1);
require dirname(__DIR__).'/site.php';
publicHeaders();

$id = isset($_GET['id']) && is_string($_GET['id']) && preg_match('/^[1-9][0-9]{0,9}$/D', $_GET['id']) ? (int) $_GET['id'] : 0;
try {
    $index = json_decode((string) @file_get_contents(__DIR__.'/directory.json'), true, flags: JSON_THROW_ON_ERROR);
    $profiles = json_decode((string) @file_get_contents(__DIR__.'/profiles.json'), true, flags: JSON_THROW_ON_ERROR);
} catch (JsonException) {
    $index = $profiles = [];
}
$record = null;
foreach ($index['merchants'] ?? [] as $merchant) {
    if (($merchant['id'] ?? null) === $id) { $record = $merchant; break; }
}
$profile = $profiles[$id] ?? null;
if ($record === null || !is_array($profile)) {
    http_response_code($record === null ? 404 : 503);
    siteHeader('پذیرنده', 'merchants');
    echo '<main id="main" class="site-container information-page"><p class="directory-message">اطلاعات این پذیرنده در دسترس نیست. <a href="/merchants/">بازگشت به فهرست پذیرندگان</a></p></main>';
    siteFooter();
    exit;
}
$name = plain($record['name']);
$cover = publishedImage($record['cover'] ?? null);
$logo = publishedImage($record['logo'] ?? null);
$provinces = array_column($index['provinces'], 'name', 'id');
$categories = array_column($index['categories'], 'name', 'id');
siteHeader($name, 'merchants');
?>
<main id="main" class="site-container information-page seller-profile">
    <a class="home-link" href="/merchants/">فهرست پذیرندگان</a>
    <h1><?= e($name) ?></h1>
    <div class="seller-profile-grid">
        <?php if ($cover !== null): ?><figure class="seller-profile-cover"><img src="<?= e($cover) ?>" alt=""></figure><?php endif; ?>
        <section class="seller-profile-information" aria-label="اطلاعات فروشگاه">
            <?php if ($logo !== null): ?><img class="seller-profile-logo" src="<?= e($logo) ?>" alt="" width="78" height="78"><?php endif; ?>
            <h2><?= e($name) ?></h2>
            <?php if ($profile['contact'] !== ''): ?><p><strong>شماره تماس</strong> <bdi dir="ltr"><?= e($profile['contact']) ?></bdi></p><?php endif; ?>
            <?php if ($profile['address'] !== ''): ?><p><?= e($profile['address']) ?></p><?php endif; ?>
            <?php if ($profile['description'] !== ''): ?><p><?= e($profile['description']) ?></p><?php endif; ?>
            <div class="seller-profile-tags">
                <?php foreach ($record['provinces'] as $term): if (!isset($provinces[$term])) continue; ?>
                    <a href="/merchants/?province=<?= (int) $term ?>"><?= e(plain($provinces[$term])) ?></a>
                <?php endforeach; ?>
                <?php foreach ($record['categories'] as $term): if (!isset($categories[$term])) continue; ?>
                    <a href="/merchants/?category=<?= (int) $term ?>"><?= e(plain($categories[$term])) ?></a>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</main>
<?php siteFooter(); ?>
