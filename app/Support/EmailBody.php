<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class EmailBody
{
    /**
     * Recognise real HTML tags without treating plain-text email addresses
     * in angle brackets (for example "ITES <info@itesmw.com>") as markup.
     */
    private const HTML_TAG_PATTERN = '/<\/?(?:a|abbr|address|article|aside|b|blockquote|body|br|caption|center|code|col|colgroup|dd|del|div|dl|dt|em|figcaption|figure|font|footer|h[1-6]|head|header|hr|html|i|iframe|img|ins|li|main|mark|meta|nav|o:p|ol|p|pre|s|section|small|span|strike|strong|style|sub|sup|table|tbody|td|tfoot|th|thead|time|title|tr|u|ul|wbr)\b[^>]*>/i';

    public static function looksLikeHtml(string $content): bool
    {
        return preg_match(self::HTML_TAG_PATTERN, $content) === 1;
    }

    /**
     * Turn pasted content into safe HTML. Plain text becomes paragraphs;
     * pasted HTML keeps its safe formatting.
     */
    public static function prepare(string $content): string
    {
        $content = trim(str_replace(["\r\n", "\r"], "\n", $content));

        if ($content === '') {
            return '';
        }

        if (! self::looksLikeHtml($content)) {
            $paragraphs = preg_split('/\n{2,}/', $content) ?: [];
            $html = '';

            foreach ($paragraphs as $paragraph) {
                $paragraph = trim($paragraph);

                if ($paragraph !== '') {
                    $html .= '<p>'.nl2br(e($paragraph), false).'</p>';
                }
            }

            return $html;
        }

        return (new HtmlSanitizer((new HtmlSanitizerConfig())->allowSafeElements()))->sanitize($content);
    }

    public static function toText(string $html): string
    {
        $text = preg_replace('/<\/(p|div|h[1-6]|li|tr)>/i', "\n", $html) ?? $html;
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
