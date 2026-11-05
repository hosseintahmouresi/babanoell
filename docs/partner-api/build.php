<?php
/**
 * Renders guide.html into guide.rendered.html:
 *  - fills "صفحهٔ X از Y" footers with the real page index and total
 *  - fills the table-of-contents page numbers from each page's section chip
 *
 * Page numbering is derived from document order, so pages can be added or
 * removed without editing footers or the index by hand.
 */
declare(strict_types=1);

$dir = __DIR__;
$src = (string) file_get_contents($dir . '/guide.html');

const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

function toAsciiDigits(string $value): string
{
    return str_replace(FA_DIGITS, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);
}

function toFa(string $value): string
{
    return str_replace(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], FA_DIGITS, $value);
}

function normalizeNumber(string $value): string
{
    return str_replace(["\u{066B}", '٫', ' '], ['.', '.', ''], toAsciiDigits($value));
}

// Split into page fragments; everything after the last page stays attached to it.
$pages = preg_split('/(?=<section class="page)/u', $src, -1, PREG_SPLIT_NO_EMPTY);
$pageCount = 0;
foreach ($pages as $fragment) {
    if (str_starts_with($fragment, '<section class="page')) {
        $pageCount++;
    }
}

$pageOfSection = [];
$index = 0;
foreach ($pages as $i => $fragment) {
    if (!str_starts_with($fragment, '<section class="page')) {
        continue;
    }
    $index++;
    if (preg_match_all('/<span class="chip">([^<]+)<\/span>/u', $fragment, $matches)) {
        foreach ($matches[1] as $chip) {
            $number = normalizeNumber(trim($chip));
            if ($number !== '' && !isset($pageOfSection[$number])) {
                $pageOfSection[$number] = $index;
            }
        }
    }
    $pages[$i] = preg_replace_callback(
        '/صفحهٔ [۰-۹]+ از [۰-۹]+/u',
        fn (): string => 'صفحهٔ ' . toFa((string) $index) . ' از ' . toFa((string) $pageCount),
        $fragment,
        1
    );
}

$rendered = implode('', $pages);

// Table of contents: the label starts with the section number.
$cursor = 0;
$rendered = preg_replace_callback(
    '/(<span class="t">)(.*?)(<\/span><span class="d"><\/span><span class="p">)([^<]*)(<\/span>)/su',
    function (array $m) use (&$cursor, $pageOfSection): string {
        $label = trim(strip_tags($m[2]));
        $label = str_replace(["\u{200c}", "\u{200f}", "\u{200e}"], ' ', $label);
        $label = trim($label);
        if (!preg_match('/^([۰-۹]+(?:[٫.][۰-۹]+)?)/u', $label, $num)) {
            return $m[0];
        }
        $key = normalizeNumber($num[1]);
        $cursor++;
        if (!isset($pageOfSection[$key])) {
            fwrite(STDERR, "warning: no page found for section {$key}\n");
            return $m[0];
        }
        return $m[1] . $m[2] . $m[3] . toFa((string) $pageOfSection[$key]) . $m[5];
    },
    $rendered
);

file_put_contents($dir . '/guide.rendered.html', $rendered);
echo "pages={$pageCount}, toc={$cursor}\n";
