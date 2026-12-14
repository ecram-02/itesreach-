<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Support\EmailBody;
use App\Support\EmailSignature;

class EmailRenderer
{
    public function render(
        Contact $contact,
        Campaign $campaign,
        CampaignContact $campaignContact,
    ): array {
        $unsubscribeUrl = route('unsubscribe.show', ['token' => $campaignContact->unsubscribe_token]);
        $values = $this->variables($contact, $campaign, $unsubscribeUrl);
        $subject = $this->replace((string) $campaign->subject, $values, false);
        $html = $this->replace((string) $campaign->body_html, $values, true);
        $html .= $this->signatureHtml($campaign->emailAccount);
        $html .= $this->unsubscribeFooter($unsubscribeUrl);

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => EmailBody::toText($html)."\n\nUnsubscribe: ".$unsubscribeUrl,
        ];
    }

    public function variables(Contact $contact, Campaign $campaign, string $unsubscribeUrl): array
    {
        $company = $this->clean((string) $contact->company);

        return [
            // Legacy campaigns may still use {{first_name}}; use the company
            // name so those messages keep a useful greeting.
            'first_name' => $company ?: 'there',
            'company' => $company,
            'full_name' => $this->clean($contact->full_name),
            'email' => $this->clean($contact->email),
            'position' => $this->clean((string) $contact->position),
            'category' => $this->clean((string) $contact->category),
            'country' => $this->clean((string) $contact->country),
            'assigned_officer' => $this->clean((string) ($campaign->owner?->displayName() ?? '')),
            'campaign_name' => $this->clean($campaign->name),
            'unsubscribe_url' => $unsubscribeUrl,
        ];
    }

    private function replace(string $content, array $values, bool $escape): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z_]+)\s*\}\}/', function (array $matches) use ($values, $escape) {
            $value = $values[$matches[1]] ?? '';

            return $escape ? e($value) : strip_tags((string) $value);
        }, $content) ?? $content;
    }

    private function clean(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    private function unsubscribeFooter(string $url): string
    {
        return '<p style="margin-top:28px;padding-top:16px;border-top:1px solid #e2e8f0;font-size:11px;color:#64748b;line-height:1.6;">'
            .'You are receiving this message because ITES believes this outreach may be relevant to your work. '
            .'<a href="'.e($url).'" style="color:#2563eb;">Unsubscribe from future outreach</a>.'
            .'</p>';
    }

    public function signatureHtml(?EmailAccount $account): string
    {
        return $this->signatureHtmlFromContent((string) $account?->signature);
    }

    public function signatureHtmlFromContent(string $signature): string
    {
        $html = EmailSignature::render($signature);

        if ($html === '') {
            return '';
        }

        return '<div style="margin-top:24px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:13px;line-height:1.6;color:#334155;">'
            .$html
            .'</div>';
    }
}
