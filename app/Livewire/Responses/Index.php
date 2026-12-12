<?php

namespace App\Livewire\Responses;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailConversation;
use App\Models\EmailMessage;
use App\Services\ActivityLogger;
use App\Services\AuditLogger;
use App\Services\FollowUpScheduler;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Responses')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    #[Url(except: '')]
    public string $filter = '';

    #[Url]
    public ?int $open = null;

    public bool $showReview = false;

    public ?int $reviewingId = null;

    public ?int $matchCampaignId = null;

    public string $reviewNotes = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('responses.view'), 403);

        if ($this->open) {
            $this->openReview($this->open);
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    public function openReview(int $messageId): void
    {
        $message = EmailMessage::query()->incoming()->with(['contact', 'campaign'])->findOrFail($messageId);

        $this->reviewingId = $message->id;
        $this->matchCampaignId = $message->campaign_id;
        $this->reviewNotes = (string) $message->review_notes;
        $this->resetValidation();
        $this->showReview = true;
    }

    public function closeReview(): void
    {
        $this->showReview = false;
        $this->reviewingId = null;
        $this->matchCampaignId = null;
        $this->reviewNotes = '';
        $this->open = null;
        $this->resetValidation();
    }

    public function match(): void
    {
        abort_unless(auth()->user()->can('responses.review'), 403);

        $validated = $this->validate([
            'matchCampaignId' => ['required', 'integer', 'exists:campaigns,id'],
            'reviewNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        $message = EmailMessage::query()->incoming()->with('contact')->findOrFail($this->reviewingId);
        $campaign = Campaign::query()->visibleTo(auth()->user())->findOrFail($validated['matchCampaignId']);
        $member = CampaignContact::query()
            ->where('campaign_id', $campaign->id)
            ->where('contact_id', $message->contact_id)
            ->first();

        if (! $message->contact_id || ! $member) {
            $this->addError('matchCampaignId', 'The sender is not a recipient of that campaign. Add the contact to the campaign before matching.');

            return;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($message, $campaign, $member, $validated) {
            $conversation = EmailConversation::query()->firstOrCreate(
                ['campaign_id' => $campaign->id, 'contact_id' => $member->contact_id],
                [
                    'email_account_id' => $message->email_account_id,
                    'subject' => $message->subject ?: $campaign->subject,
                    'status' => 'open',
                ],
            );

            $message->forceFill([
                'campaign_id' => $campaign->id,
                'campaign_contact_id' => $member->id,
                'email_conversation_id' => $conversation->id,
                'match_method' => 'manual',
                'match_confidence' => 1,
                'needs_review' => false,
                'review_status' => 'matched',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_notes' => ($validated['review_notes'] ?? null) ?: null,
            ])->save();

            $conversation->forceFill([
                'first_response_at' => $conversation->first_response_at ?? $message->received_at ?? now(),
                'last_message_at' => $message->received_at ?? now(),
                'status' => 'responded',
            ])->save();

            $member->forceFill([
                'status' => CampaignContact::STATUS_RESPONDED,
                'responded_at' => $member->responded_at ?? ($message->received_at ?? now()),
                'last_contacted_at' => $member->last_contacted_at,
            ])->save();

            $message->contact?->forceFill([
                'status' => Contact::STATUS_RESPONDED,
                'last_responded_at' => $message->received_at ?? now(),
            ])->save();

            app(FollowUpScheduler::class)->cancelFor($member, 'contact_responded');
            $campaign->refreshCounters();

            app(ActivityLogger::class)->log(
                'response_received',
                'Reply manually matched to '.$campaign->name.' by '.auth()->user()->name.'.',
                contact: $message->contact,
                campaign: $campaign,
                campaignContact: $member,
                message: $message,
            );

            app(AuditLogger::class)->log('response.matched', $message, newValues: [
                'campaign_id' => $campaign->id,
                'contact_id' => $member->contact_id,
            ]);
        });

        $this->showReview = false;
        $this->dispatch('notify', type: 'success', message: 'Reply matched. Remaining repeat emails for that campaign were cancelled.');
    }

    public function dismiss(): void
    {
        abort_unless(auth()->user()->can('responses.review'), 403);

        $message = EmailMessage::query()->incoming()->findOrFail($this->reviewingId);

        $message->forceFill([
            'needs_review' => false,
            'review_status' => 'dismissed',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_notes' => $this->reviewNotes ?: null,
        ])->save();

        app(AuditLogger::class)->log('response.dismissed', $message);
        $this->showReview = false;
        $this->dispatch('notify', type: 'success', message: 'Reply marked as reviewed without matching to a campaign.');
    }

    public function render()
    {
        abort_unless(auth()->user()->can('responses.view'), 403);

        $messages = EmailMessage::query()
            ->incoming()
            ->with(['contact', 'campaign', 'emailAccount', 'reviewer'])
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('from_email', 'like', $term)
                    ->orWhere('from_name', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhere('snippet', 'like', $term));
            })
            ->when($this->filter === 'review', fn ($query) => $query->where('needs_review', true))
            ->when($this->filter === 'matched', fn ($query) => $query->whereNotNull('campaign_id')->where('needs_review', false))
            ->when($this->filter === 'auto_reply', fn ($query) => $query->where('is_auto_reply', true))
            ->latest('received_at')
            ->latest('id')
            ->paginate(15);

        $reviewing = $this->reviewingId ? EmailMessage::query()->with(['contact', 'campaign', 'emailAccount'])->find($this->reviewingId) : null;

        return view('livewire.responses.index', [
            'messages' => $messages,
            'reviewing' => $reviewing,
            'campaigns' => Campaign::query()
                ->visibleTo(auth()->user())
                ->orderBy('name')
                ->get(['id', 'name']),
            'counts' => [
                'review' => EmailMessage::query()->incoming()->where('needs_review', true)->count(),
                'matched' => EmailMessage::query()->incoming()->whereNotNull('campaign_id')->where('needs_review', false)->count(),
                'auto_reply' => EmailMessage::query()->incoming()->where('is_auto_reply', true)->count(),
                'all' => EmailMessage::query()->incoming()->count(),
            ],
        ]);
    }
}
