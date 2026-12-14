<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps presentation-only inline CSS for email signatures while dropping
 * properties that can execute code or load unexpected remote content.
 */
class SafeInlineStyleSanitizer implements AttributeSanitizerInterface
{
    private const ALLOWED_PROPERTIES = [
        'background',
        'background-color',
        'border',
        'border-bottom',
        'border-bottom-color',
        'border-bottom-style',
        'border-bottom-width',
        'border-collapse',
        'border-color',
        'border-left',
        'border-left-color',
        'border-left-style',
        'border-left-width',
        'border-radius',
        'border-right',
        'border-right-color',
        'border-right-style',
        'border-right-width',
        'border-spacing',
        'border-style',
        'border-top',
        'border-top-color',
        'border-top-style',
        'border-top-width',
        'border-width',
        'box-sizing',
        'color',
        'display',
        'font',
        'font-family',
        'font-size',
        'font-style',
        'font-weight',
        'height',
        'letter-spacing',
        'line-height',
        'margin',
        'margin-bottom',
        'margin-left',
        'margin-right',
        'margin-top',
        'max-height',
        'max-width',
        'min-height',
        'min-width',
        'mso-line-height-rule',
        'mso-padding-alt',
        'mso-table-lspace',
        'mso-table-rspace',
        'overflow-wrap',
        'padding',
        'padding-bottom',
        'padding-left',
        'padding-right',
        'padding-top',
        'table-layout',
        'text-align',
        'text-decoration',
        'text-indent',
        'text-transform',
        'vertical-align',
        'white-space',
        'width',
        'word-break',
        'word-wrap',
    ];

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $declarations = [];

        foreach (explode(';', $value) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $propertyValue] = explode(':', $declaration, 2);

            $property = strtolower(trim($property));
            $propertyValue = trim(preg_replace('/\s+/', ' ', $propertyValue) ?? '');

            if ($property === '' || $propertyValue === '' || ! in_array($property, self::ALLOWED_PROPERTIES, true)) {
                continue;
            }

            if (preg_match('/(expression|javascript\s*:|vbscript\s*:|@import|behavior\s*:|-moz-binding|<)/i', $propertyValue)) {
                continue;
            }

            // Logos and other images should use <img> so email clients can
            // display them consistently; CSS URL loading is deliberately blocked.
            if (preg_match('/url\s*\(/i', $propertyValue)) {
                continue;
            }

            $declarations[] = $property.': '.$propertyValue;
        }

        return $declarations === [] ? null : implode('; ', $declarations);
    }
}
