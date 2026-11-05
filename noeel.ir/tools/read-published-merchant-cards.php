<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

$document = new DOMDocument();
$html = stream_get_contents(STDIN, 15 * 1024 * 1024 + 1);
if (!is_string($html) || strlen($html) > 15 * 1024 * 1024 || !@$document->loadHTML($html, LIBXML_NONET)) {
    fwrite(STDERR, "Unable to parse the published merchant grid.\n");
    exit(1);
}

function publicImage(DOMElement $element): ?string
{
    $source = $element->getAttribute('src');
    $url = parse_url($source);
    if (($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'babanoell.com'
        || array_intersect_key($url, array_flip(['user', 'pass', 'port', 'query', 'fragment'])) !== []
        || !preg_match('~^/wp-content/uploads/[^?#]+\.(?:webp|jpe?g|png|gif|avif)$~iD', $url['path'] ?? '')) {
        return null;
    }
    return $source;
}

$xpath = new DOMXPath($document);
$cards = [];
foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " e-loop-item ") and contains(concat(" ", normalize-space(@class), " "), " type-seller ")]') as $card) {
    if (!$card instanceof DOMElement || !preg_match('/(?:^|\s)e-loop-item-(\d+)(?=\s|$)/', $card->getAttribute('class'), $matches)) continue;
    $id = (int) $matches[1];
    if (isset($cards[$id])) continue;
    $images = $xpath->query('.//img', $card);
    $cover = $images->item(0);
    $logo = $images->item(1);
    $cards[$id] = ['id'=>$id, 'cover'=>$cover instanceof DOMElement ? publicImage($cover) : null,
        'logo'=>$logo instanceof DOMElement ? publicImage($logo) : null];
}
if ($cards === []) {
    fwrite(STDERR, "No published merchant cards were found.\n");
    exit(1);
}
echo json_encode(array_values($cards), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
