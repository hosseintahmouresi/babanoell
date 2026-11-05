<?php
declare(strict_types=1);

header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https://babanoell.com; style-src 'self'; script-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
require dirname(__DIR__).'/site.php';

function taxonomyChoice(string $key, array $terms): int
{
    $value = $_GET[$key] ?? null;
    if (!is_string($value) || !ctype_digit($value)) return 0;
    $number = (int) $value;
    return isset($terms[$number]) ? $number : 0;
}

function searchText(string $value): string
{
    $value = strtr($value, ['ي'=>'ی', 'ى'=>'ی', 'ك'=>'ک', 'ۀ'=>'ه', 'ة'=>'ه', "\u{200C}"=>' ', "\u{200E}"=>'', "\u{200F}"=>'']);
    $value = preg_replace('/[\x{0640}\x{064B}-\x{065F}]/u', '', $value) ?? '';
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function taxonomyOptions(array $terms, int $selected, string $label): void
{
    echo '<option value="">'.e($label).'</option>';
    foreach ($terms as $id => $name) {
        echo '<option value="'.$id.'"'.($selected === $id ? ' selected' : '').'>'.e($name).'</option>';
    }
}

try {
    $json = file_get_contents(__DIR__.'/directory.json');
    if ($json === false) throw new RuntimeException('Missing directory');
    $directory = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    $provinces = array_map('plain', array_column($directory['provinces'], 'name', 'id'));
    $categories = array_map('plain', array_column($directory['categories'], 'name', 'id'));
    $merchants = $directory['merchants'];
    $available = is_array($merchants);
} catch (Throwable) {
    $available = false;
}
if (!$available) {
    http_response_code(503);
    $provinces = $categories = $merchants = [];
}

$province = taxonomyChoice('province', $provinces);
$category = taxonomyChoice('category', $categories);
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (strlen($query) > 400 || preg_match('//u', $query) !== 1) $query = '';
$tokens = preg_split('/\s+/u', searchText($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$results = [];
foreach ($merchants as $merchant) {
    if (($province > 0 && !in_array($province, $merchant['provinces'], true)) || ($category > 0 && !in_array($category, $merchant['categories'], true))) continue;
    $name = plain($merchant['name']);
    $normalized = searchText($name);
    foreach ($tokens as $token) {
        if (!str_contains($normalized, $token)) continue 2;
    }
    $results[] = $merchant + ['display_name'=>$name];
}

$perPage = 48;
$total = count($results);
$pages = max(1, (int) ceil($total / $perPage));
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 1;
if ($page > $pages) $page = $pages;
$visible = array_slice($results, ($page - 1) * $perPage, $perPage);

function merchantPageUrl(int $page, string $query, int $province, int $category): string
{
    $params = [];
    if ($query !== '') $params['q'] = $query;
    if ($province > 0) $params['province'] = $province;
    if ($category > 0) $params['category'] = $category;
    if ($page > 1) $params['page'] = $page;
    return '/merchants/'.($params === [] ? '' : '?'.http_build_query($params));
}

siteHeader('پذیرندگان بابانوئل', 'merchants', ['/assets/merchants.js']);
?>
<main id="main" class="site-container merchant-directory">
    <h1>پذیرندگان بابانوئل</h1>
    <?php if (!$available): ?>
        <p class="directory-message">فهرست پذیرندگان موقتاً در دسترس نیست. <a href="https://babanoell.com/merchants/">مشاهده فهرست بابانوئل</a></p>
    <?php else: ?>
        <form class="merchant-filters" method="get" action="/merchants/" aria-label="جست‌وجو و فیلتر پذیرندگان">
            <div class="merchant-search">
                <label class="visually-hidden" for="merchant-name">نام فروشگاه</label>
                <input id="merchant-name" type="search" name="q" value="<?= e($query) ?>" maxlength="100" placeholder="نام فروشگاه">
                <button class="merchant-search-button" type="submit" aria-label="جست‌وجو"><span aria-hidden="true"></span></button>
            </div>
            <div>
                <label class="visually-hidden" for="merchant-province">نمایش بر اساس استان</label>
                <select id="merchant-province" name="province"><?php taxonomyOptions($provinces, $province, 'نمایش بر اساس استان'); ?></select>
            </div>
            <div>
                <label class="visually-hidden" for="merchant-category">نمایش بر اساس دسته‌بندی</label>
                <select id="merchant-category" name="category"><?php taxonomyOptions($categories, $category, 'نمایش بر اساس دسته‌بندی'); ?></select>
            </div>
        </form>
        <?php if ($total > 0): ?>
            <div class="merchant-result-summary"><span><?= digits($total) ?> پذیرنده<?= $pages > 1 ? ' · صفحه '.digits($page).' از '.digits($pages) : '' ?></span><?php if ($query !== '' || $province > 0 || $category > 0 || $page > 1): ?><a href="/merchants/">پاک کردن فیلترها</a><?php endif; ?></div>
        <?php endif; ?>
        <?php if ($visible === []): ?>
            <p class="directory-message">پذیرنده‌ای با این مشخصات پیدا نشد.</p>
        <?php else: ?>
            <ul class="merchant-grid">
            <?php foreach ($visible as $index => $merchant):
                $name = $merchant['display_name'];
                $cover = publishedImage($merchant['cover'] ?? null);
                $logo = publishedImage($merchant['logo'] ?? null);
                $link = '/merchants/profile.php?id='.(int) $merchant['id'];
                $loading = $index < 4 ? 'eager' : 'lazy';
                $categoryNames = implode('، ', array_intersect_key($categories, array_flip($merchant['categories'])));
                $provinceNames = implode('، ', array_intersect_key($provinces, array_flip($merchant['provinces'])));
            ?>
                <li class="merchant-card">
                    <a class="merchant-link" href="<?= e($link) ?>">
                        <div class="merchant-cover">
                            <?php if ($cover !== null): ?><img src="<?= e($cover) ?>" alt="" loading="<?= $loading ?>" decoding="async"><?php endif; ?>
                        </div>
                        <div class="merchant-info">
                            <?php if ($logo !== null): ?><img class="merchant-logo" src="<?= e($logo) ?>" alt="" loading="<?= $loading ?>" decoding="async"><?php endif; ?>
                            <div>
                                <h2><?= e($name) ?></h2>
                                <?php if ($categoryNames !== ''): ?><p><strong>دسته‌بندی</strong> <?= e($categoryNames) ?></p><?php endif; ?>
                                <?php if ($provinceNames !== ''): ?><p><strong>استان</strong> <?= e($provinceNames) ?></p><?php endif; ?>
                            </div>
                        </div>
                    </a>
                </li>
            <?php endforeach; ?>
            </ul>
            <?php if ($pages > 1): ?>
                <nav class="merchant-pagination" aria-label="صفحه‌بندی پذیرندگان">
                    <?php if ($page > 1): ?><a rel="prev" href="<?= e(merchantPageUrl($page - 1, $query, $province, $category)) ?>">صفحه قبل</a><?php else: ?><span aria-hidden="true"></span><?php endif; ?>
                    <span>صفحه <?= digits($page) ?> از <?= digits($pages) ?></span>
                    <?php if ($page < $pages): ?><a rel="next" href="<?= e(merchantPageUrl($page + 1, $query, $province, $category)) ?>">صفحه بعد</a><?php else: ?><span aria-hidden="true"></span><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php siteFooter(); ?>
