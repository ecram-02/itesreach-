<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

class EmailSignature
{
    public static function render(string $signature): string
    {
        $signature = trim(str_replace(["\r\n", "\r", "\xEF\xBB\xBF"], ["\n", "\n", ''], $signature));

        if ($signature === '') {
            return '';
        }

        if (! EmailBody::looksLikeHtml($signature)) {
            return EmailBody::prepare($signature);
        }

        $documentStyle = null;

        // HTML signature files often rely on class rules in a <style> block.
        // Inline those rules first so the formatting survives email clients
        // that strip <style>; the sanitizer below still removes unsafe CSS.
        try {
            $signature = (new CssToInlineStyles)->convert($signature);
            $documentStyle = self::bodyStyle($signature);
        } catch (\Throwable) {
            // Keep the original HTML; sanitization below still makes it safe.
        }

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowAttribute('style', '*')
            ->withAttributeSanitizer(new SafeInlineStyleSanitizer)
            ->withMaxInputLength(100_000);

        $html = trim((new HtmlSanitizer($config))->sanitize($signature));

        if ($html === '') {
            return '';
        }

        // Styles on <body> (font, size, colour) are not copied onto the
        // elements by the CSS inliner. Wrap the signature so a downloaded
        // HTML file keeps its intended typography in the email and preview.
        if ($documentStyle !== null) {
            $documentStyle = (new SafeInlineStyleSanitizer)
                ->sanitizeAttribute('div', 'style', $documentStyle, $config);
        }

        if ($documentStyle !== null && $documentStyle !== '') {
            return '<div style="'.htmlspecialchars($documentStyle, ENT_QUOTES | ENT_HTML5, 'UTF-8').'">'
                .$html
                .'</div>';
        }

        return $html;
    }

    private static function bodyStyle(string $html): ?string
    {
        if (! preg_match('/<body\b([^>]*)>/i', $html, $bodyMatch)) {
            return null;
        }

        if (! preg_match('/\bstyle\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $bodyMatch[1], $styleMatch)) {
            return null;
        }

        $style = $styleMatch[2] !== '' ? $styleMatch[2] : ($styleMatch[3] ?? '');
        $style = trim(html_entity_decode($style, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $style === '' ? null : $style;
    }
}
