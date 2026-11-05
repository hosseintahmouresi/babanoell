<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_dir($argv[1])) exit(1);

function visibleProfileText(DOMXPath $xpath, DOMElement $profile, string $widget): string
{
    $element = $xpath->query('.//*[@data-id="'.$widget.'"]', $profile)->item(0);
    if ($element === null) return '';
    foreach ($xpath->query('.//*[@hidden or @aria-hidden="true" or self::script or self::style]', $element) as $hidden) {
        $hidden->parentNode?->removeChild($hidden);
    }
    $text = trim(preg_replace('/\s+/u', ' ', $element->textContent) ?? '');
    return strlen($text) <= 8000 ? $text : '';
}

$profiles = [];
foreach (glob($argv[1].'/*.html') ?: [] as $path) {
    $id = basename($path, '.html');
    if (!ctype_digit($id)) throw new RuntimeException('Unexpected profile input.');
    $html = file_get_contents($path);
    if (!is_string($html) || strlen($html) > 1800000) throw new RuntimeException('Published profile could not be read.');
    $document = new DOMDocument();
    if (!@$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET)) throw new RuntimeException('Published profile could not be parsed.');
    $xpath = new DOMXPath($document);
    $profile = $xpath->query('//*[@data-elementor-type="single-post" and contains(concat(" ", normalize-space(@class), " "), " type-seller ") and contains(concat(" ", normalize-space(@class), " "), " post-'.$id.' ")]')->item(0);
    if (!$profile instanceof DOMElement) throw new RuntimeException('Published profile heading did not match the seller ID '.$id.'.');
    $contact = visibleProfileText($xpath, $profile, '91e7a1c');
    if (!preg_match('/^[*0-9۰-۹٠-٩+ ()\-]{4,32}$/uD', $contact)) $contact = '';
    $profiles[$id] = [
        'contact'=>$contact,
        'address'=>visibleProfileText($xpath, $profile, 'b9c3a6d'),
        'description'=>visibleProfileText($xpath, $profile, '195b606'),
    ];
}
if ($profiles === []) throw new RuntimeException('No seller profile was parsed.');
echo json_encode($profiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
