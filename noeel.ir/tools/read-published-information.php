<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 3) exit(1);

function readPublishedPage(string $path): DOMXPath
{
    $html = file_get_contents($path);
    $document = new DOMDocument();
    if (!is_string($html) || !@$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET)) {
        throw new RuntimeException('Published page could not be parsed.');
    }
    return new DOMXPath($document);
}

function publishedText(DOMNode $node): string
{
    return trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
}

$aboutPage = readPublishedPage($argv[1]);
$about = [];
$widgets = '//*[@data-elementor-type="wp-page"]//*[@data-widget_type="heading.default" or @data-widget_type="text-editor.default" or @data-widget_type="image.default"]';
foreach ($aboutPage->query($widgets) as $widget) {
    $type = $widget->getAttribute('data-widget_type');
    if ($type === 'image.default') {
        $url = $aboutPage->query('.//img', $widget)->item(0)?->getAttribute('src');
        if (is_string($url) && preg_match('~^https://babanoell\.com/wp-content/uploads/[^?#]+\.(?:jpe?g|png|webp)$~iD', $url)) {
            $about[] = ['type'=>'image', 'value'=>$url];
        }
    } else {
        $text = publishedText($widget);
        if ($text !== '') $about[] = ['type'=>$type === 'heading.default' ? 'heading' : 'text', 'value'=>$text];
    }
}

$faqPage = readPublishedPage($argv[2]);
$faq = [];
$labels = ['درخواست همکاری', 'نحوه ارائه تسهیلات', 'طرح‌های اقساطی'];
foreach ($faqPage->query('//*[@data-elementor-type="wp-page"]//*[@data-widget_type="cz_accordion.default"]') as $accordion) {
    $items = [];
    $questions = $faqPage->query('.//*[contains(concat(" ",normalize-space(@class)," ")," cz_acc_child ")]', $accordion);
    foreach ($questions as $question) {
        $answer = $faqPage->query('following-sibling::*[contains(concat(" ",normalize-space(@class)," ")," cz_acc_child_content ")][1]', $question)->item(0);
        if (!$answer) continue;
        $title = publishedText($question);
        $description = publishedText($answer);
        if ($title !== '' && $description !== '') $items[] = ['question'=>$title, 'answer'=>$description];
    }
    if ($items !== []) $faq[] = ['title'=>$labels[count($faq)] ?? '', 'items'=>$items];
}
if (count($about) < 5 || count($faq) !== count($labels)) throw new RuntimeException('The published page structure changed.');
echo json_encode(['about'=>$about, 'faq'=>$faq], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
