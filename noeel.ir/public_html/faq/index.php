<?php
declare(strict_types=1);
require dirname(__DIR__).'/site.php';
publicHeaders();
$groups = siteInformation()['faq'] ?? [];
if ($groups === []) http_response_code(503);
siteHeader('سوالات متداول', 'faq');
?>
<main id="main" class="site-container information-page faq-page">
    <h1>سوالات متداول</h1>
    <?php if ($groups === []): ?><p>پرسش‌ها در دسترس نیستند.</p><?php else: ?>
        <nav class="faq-nav" aria-label="موضوع پرسش‌ها">
            <?php foreach ($groups as $index => $group): ?><a href="#faq-<?= $index ?>"><?= e($group['title']) ?></a><?php endforeach; ?>
        </nav>
        <?php foreach ($groups as $index => $group): ?>
            <section class="faq-group" id="faq-<?= $index ?>" aria-labelledby="faq-title-<?= $index ?>">
                <h2 id="faq-title-<?= $index ?>"><?= e($group['title']) ?></h2>
                <?php foreach ($group['items'] as $item): ?>
                    <details><summary><?= e($item['question']) ?></summary><p><?= e($item['answer']) ?></p></details>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
<?php siteFooter(); ?>
