<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_dir($argv[1])) exit(2);
$public = dirname(__DIR__).'/public_html';

function planEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function planImage(string $src, string $public): ?string
{
    if (!preg_match('/^data:image\/webp;base64,([A-Za-z0-9+\/=]+)$/D', $src, $matches) || strlen($matches[1]) > 900000) return null;
    $bytes = base64_decode($matches[1], true);
    if (!is_string($bytes) || (@getimagesizefromstring($bytes)['mime'] ?? null) !== 'image/webp') return null;
    $file = '/assets/plans/'.substr(hash('sha256', $bytes), 0, 20).'.webp';
    $target = $public.$file;
    if (!is_file($target) && file_put_contents($target, $bytes, LOCK_EX) !== strlen($bytes)) throw new RuntimeException('Cannot save campaign artwork.');
    return $file;
}

function planMarkup(DOMNode $node, string $public): string
{
    if ($node instanceof DOMText) return planEscape($node->nodeValue);
    if (!$node instanceof DOMElement || in_array($node->tagName, ['style','script','svg','iframe','form','meta','link'], true)) return '';
    $tag = $node->tagName;
    $class = $node->getAttribute('class');
    $classes = preg_split('/\s+/', $class, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $inner = '';
    if (in_array('bn-faq-item', $classes, true) || in_array('item', $classes, true)) {
        $summary = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && $child->tagName === 'button') $summary = planEscape(trim($child->textContent));
            else $inner .= planMarkup($child, $public);
        }
        return $summary !== '' ? '<details class="plan-faq"><summary>'.$summary.'</summary>'.$inner.'</details>' : $inner;
    }
    if ($tag === 'img') {
        $source = planImage($node->getAttribute('src'), $public);
        return $source === null ? '' : '<img src="'.planEscape($source).'" alt="'.planEscape($node->getAttribute('alt')).'" loading="lazy">';
    }
    foreach ($node->childNodes as $child) $inner .= planMarkup($child, $public);
    if (!in_array($tag, ['section','div','article','p','span','h1','h2','h3','h4','ul','ol','li','strong','b','em','small','br','a'], true)) return $inner;
    $attrs = '';
    if ($classes !== [] && preg_match('/^[A-Za-z0-9_-]+(?: [A-Za-z0-9_-]+)*$/D', implode(' ', $classes))) {
        $attrs .= ' class="'.planEscape(implode(' ', $classes)).'"';
    }
    $id = $node->getAttribute('id');
    if (preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $id)) $attrs .= ' id="'.planEscape($id).'"';
    if ($tag === 'a') {
        $url = $node->getAttribute('href');
        if (in_array($url, ['https://babanoell.com/panel/','https://babanoell.com/panel'], true)) $url = 'https://panel.noeel.ir/applicant/requests/new';
        if (!preg_match('~^(?:#[A-Za-z][A-Za-z0-9_-]*|tel:\+[0-9]{8,16}|mailto:[a-z0-9._+-]+@babanoell\.com|https://panel\.noeel\.ir/applicant/requests/new)$~iD', $url)) return $inner;
        $attrs .= ' href="'.planEscape($url).'"';
    }
    return '<'.$tag.$attrs.'>'.($tag === 'br' ? '' : $inner.'</'.$tag.'>');
}

foreach (['hami','chekyar'] as $key) {
    $source = file_get_contents($argv[1].'/'.$key.'-reference.html');
    $document = new DOMDocument();
    if (!is_string($source) || !@$document->loadHTML('<?xml encoding="UTF-8">'.$source, LIBXML_NONET)) throw new RuntimeException('Could not parse the published plan.');
    $xpath = new DOMXPath($document);
    $sections = $xpath->query('//*[@data-elementor-type="wp-page"]//section[not(ancestor::section)]');
    if ($sections->length !== 8) throw new RuntimeException('The published '.$key.' page structure changed.');
    $content = '';
    foreach ($sections as $section) $content .= planMarkup($section, $public)."\n";
    if (file_put_contents($public.'/plans/'.$key.'.html', $content, LOCK_EX) !== strlen($content)) throw new RuntimeException('Cannot save the campaign text.');
}
