<?php

namespace App\Services;

use App\Models\EmailMessage;
use Illuminate\Support\Facades\URL;

class TrackingService
{
    public function prepare(EmailMessage $message, string $html, bool $trackOpens, bool $trackClicks): string
    {
        if (! $message->tracking_enabled) {
            return $html;
        }

        if ($trackClicks) {
            $html = $this->rewriteLinks($html, $message);
        }

        if ($trackOpens) {
            $pixel = URL::signedRoute('tracking.open', ['message' => $message->tracking_token]);
            $html .= '<img src="'.e($pixel).'" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;outline:none;" />';
        }

        return $html;
    }

    private function rewriteLinks(string $html, EmailMessage $message): string
    {
        return preg_replace_callback('/<a\b([^>]*?)href=(["\'])(.*?)\2([^>]*)>/i', function (array $matches) use ($message) {
            $url = html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5);

            if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
                return $matches[0];
            }

            if (str_contains($url, '/unsubscribe/') || str_contains($url, '/t/click/')) {
                return $matches[0];
            }

            $encoded = rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
            $tracked = URL::signedRoute('tracking.click', [
                'message' => $message->tracking_token,
                'url' => $encoded,
            ]);

            return '<a'.$matches[1].'href="'.e($tracked).'"'.$matches[4].'>';
        }, $html) ?? $html;
    }

    public function decodeUrl(string $encoded): ?string
    {
        $padded = str_pad(strtr($encoded, '-_', '+/'), (int) ceil(strlen($encoded) / 4) * 4, '=');
        $decoded = base64_decode($padded, true);

        if ($decoded === false) {
            return null;
        }

        if (! str_starts_with($decoded, 'http://') && ! str_starts_with($decoded, 'https://')) {
            return null;
        }

        return $decoded;
    }
}
