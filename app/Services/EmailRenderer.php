<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Support\EmailBody;

class EmailRenderer
{
    public function render(
        Contact $contact,
        Campaign $campaign,
        ?EmailTemplate $template,
        CampaignContact $campaignContact,
        string $kind = EmailMessage::KIND_INITIAL,
    ): array {
        $unsubscribeUrl = route('unsubscribe.show', ['token' => $campaignContact->unsubscribe_token]);
        $values = $this->variables($contact, $campaign, $unsubscribeUrl);
        $subjectSource = $kind === EmailMessage::KIND_INITIAL || ! $template
            ? $campaign->subject
            : $template->subject;
        $subject = $this->replace((string) $subjectSource, $values, false);

        $body = match (true) {
            $kind === EmailMessage::KIND_INITIAL && filled($campaign->body_html) => (string) $campaign->body_html,
            filled($template?->body_html) => (string) $template->body_html,
            default => (string) ($campaign->body_html ?: $campaign->template?->body_html),
        };

        $html = $this->replace($body, $values, true);
        if ($template?->signature_html) {
            $html .= $this->replace((string) $template->signature_html, $values, true);
        }

        $html .= $this->unsubscribeFooter($unsubscribeUrl);

        $text = $kind !== EmailMessage::KIND_INITIAL && filled($template?->body_text)
            ? $this->replace((string) $template->body_text, $values, false)
            : EmailBody::toText($html);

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
}
