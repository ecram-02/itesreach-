<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use Illuminate\Support\Str;

class EmailRenderer
{
    public function render(
        Contact $contact,
        Campaign $campaign,
        EmailTemplate $template,
        CampaignContact $campaignContact,
        string $kind = EmailMessage::KIND_INITIAL,
    ): array {
        $unsubscribeUrl = route('unsubscribe.show', ['token' => $campaignContact->unsubscribe_token]);
        $values = $this->variables($contact, $campaign, $unsubscribeUrl);
        $subject = $this->replace((string) ($kind === EmailMessage::KIND_INITIAL ? $campaign->subject : $template->subject), $values, false);

        $html = $this->replace((string) $template->body_html, $values, true);
        if ($template->signature_html) {
            $html .= $this->replace((string) $template->signature_html, $values, true);
        }

        $html .= $this->unsubscribeFooter($unsubscribeUrl);

        $text = $template->body_text
            ? $this->replace((string) $template->body_text, $values, false)
            : trim(strip_tags(str_replace(['</p>', '<br>', '<br />'], "\n", $html)));

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => $text."\n\nUnsubscribe: ".$unsubscribeUrl,
        ];
    }

    public function variables(Contact $contact, Campaign $campaign, string $unsubscribeUrl): array
    {
        return [
            'first_name' => $this->clean($contact->first_name) ?: 'there',
            'last_name' => $this->clean((string) $contact->last_name),
            'full_name' => $this->clean($contact->full_name),
            'email' => $this->clean($contact->email),
            'organisation' => $this->clean($contact->organisation?->name ?? '') ?: 'your organisation',
            'position' => $this->clean((string) $contact->position),
            'category' => $this->clean((string) $contact->category),
            'country' => $this->clean((string) $contact->country),
            'assigned_officer' => $this->clean((string) ($campaign->owner?->name ?? '')),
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
}
