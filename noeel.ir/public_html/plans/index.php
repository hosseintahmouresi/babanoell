<?php
declare(strict_types=1);
require dirname(__DIR__).'/site.php';
publicHeaders();

$campaigns = ['hami'=>'طرح حامی بازنشستگان','chekyar'=>'طرح چک‌یار'];
$key = $_GET['plan'] ?? null;
if (!is_string($key) || !isset($campaigns[$key])) {
    http_response_code(404);
    siteHeader('طرح‌های اقساطی', '');
    echo '<main class="site-container information-page" id="main"><h1>طرح‌های اقساطی</h1><ul>';
    foreach ($campaigns as $slug=>$title) echo '<li><a href="/plans/?plan='.$slug.'">'.e($title).'</a></li>';
    echo '</ul></main>';
    siteFooter();
    exit;
}
$fragment = __DIR__.'/'.$key.'.html';
if (!is_readable($fragment)) http_response_code(503);
siteHeader($campaigns[$key], '', [], ['/assets/plans.css']);
?>
<main id="main" class="campaign-page <?= e('campaign-'.$key) ?>">
    <?php if (is_readable($fragment)): ?>
        <?php readfile($fragment); ?>
    <?php else: ?>
        <p class="site-container directory-message">صفحهٔ این طرح موقتاً در دسترس نیست.</p>
    <?php endif; ?>
</main>
<?php siteFooter(); ?>
