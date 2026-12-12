<?php

namespace App\Livewire\Campaigns;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailMessage;
use App\Models\ScheduledFollowUp;
use App\Services\AuditLogger;
use App\Services\CampaignSendingService;
use App\Services\SendingGuard;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Campaign')]
class Show extends Component
{
    use WithPagination;

    public Campaign $campaign;

    public string $recipientSearch = '';

    public bool $showRecipientsModal = false;

    public string $contactSearch = '';

    public array $selectedContacts = [];

    public function mount(Campaign $campaign): void
    {
        $this->authorize('view', $campaign);
        $this->campaign = $campaign;
        $this->campaign->loadMissing(['creator', 'owner', 'emailAccount', 'template', 'followUpRule']);
    }

    public function updatedRecipientSearch(): void
    {
        $this->resetPage('recipientsPage');
    }

    public function updatedContactSearch(): void
    {
        $this->selectedContacts = [];
    }

    public function markReady(): void
    {
        $this->authorize('update', $this->campaign);

        if ($this->campaign->status !== Campaign::STATUS_DRAFT) {
            $this->dispatch('notify', type: 'warning', message: 'Only draft campaigns can be marked ready.');

            return;
        }

        $this->campaign->update(['status' => Campaign::STATUS_READY]);
        app(AuditLogger::class)->log('campaign.ready', $this->campaign, ['status' => Campaign::STATUS_DRAFT], ['status' => Campaign::STATUS_READY]);

        $this->dispatch('notify', type: 'success', message: 'Campaign marked ready. It can now be launched.');
        $this->campaign->refresh();
    }

    public function launch(CampaignSendingService $sender): void
    {
        $this->authorize('launch', $this->campaign);

        try {
            $sender->launch($this->campaign);
            $this->campaign->refresh();
            app(AuditLogger::class)->log('campaign.launched', $this->campaign);

            $this->dispatch('notify', type: 'success', message: 'Campaign launched. Emails will be sent within the sending window.');
        } catch (\Throwable $exception) {
            $this->dispatch('notify', type: 'danger', message: $exception->getMessage());
        }
    }

    public function pause(CampaignSendingService $sender): void
    {
        $this->authorize('pause', $this->campaign);

        try {
            $sender->pause($this->campaign);
            $this->campaign->refresh();
            app(AuditLogger::class)->log('campaign.paused', $this->campaign);

            $this->dispatch('notify', type: 'success', message: 'Campaign paused. No further emails will be sent until it is resumed.');
        } catch (\Throwable $exception) {
            $this->dispatch('notify', type: 'danger', message: $exception->getMessage());
        }
    }

    public function resume(CampaignSendingService $sender): void
    {
        $this->authorize('pause', $this->campaign);

        try {
            $sender->resume($this->campaign);
            $this->campaign->refresh();
            app(AuditLogger::class)->log('campaign.resumed', $this->campaign);

            $this->dispatch('notify', type: 'success', message: 'Campaign resumed. Queued emails will continue within the sending window.');
        } catch (\Throwable $exception) {
            $this->dispatch('notify', type: 'danger', message: $exception->getMessage());
        }
    }

    public function cancelCampaign(CampaignSendingService $sender): void
    {
        $this->authorize('pause', $this->campaign);

        try {
            $sender->cancel($this->campaign);
            $this->campaign->refresh();
            app(AuditLogger::class)->log('campaign.cancelled', $this->campaign);

            $this->dispatch('notify', type: 'success', message: 'Campaign cancelled and pending repeat emails cleared.');
        } catch (\Throwable $exception) {
            $this->dispatch('notify', type: 'danger', message: $exception->getMessage());
        }
    }

    public function deleteCampaign(CampaignSendingService $sender): void
    {
        $this->authorize('delete', $this->campaign);

        $original = $this->campaign->only(['name', 'subject', 'status']);

        $sender->cancelBeforeDeletion($this->campaign);

        app(AuditLogger::class)->log('campaign.deleted', $this->campaign, $original);
        $this->campaign->delete();

        session()->flash('status', 'Campaign deleted.');

        $this->redirect(route('campaigns.index'), navigate: true);
    }

    public function openRecipients(): void
    {
        $this->authorize('manageRecipients', $this->campaign);
        $this->reset('contactSearch', 'selectedContacts');
        $this->showRecipientsModal = true;
    }

    public function closeRecipients(): void
    {
        $this->showRecipientsModal = false;
        $this->reset('contactSearch', 'selectedContacts');
    }

    public function addSelected(): void
    {
        $this->authorize('manageRecipients', $this->campaign);

        $selected = collect($this->selectedContacts)->filter()->map(fn ($id) => (int) $id)->unique()->take(100);

        if ($selected->isEmpty()) {
            $this->addError('selectedContacts', 'Select at least one contact to add.');

            return;
        }

        $existing = $this->campaign->campaignContacts()->pluck('contact_id');
        $contacts = Contact::query()
            ->visibleTo(auth()->user())
            ->eligibleForOutreach()
            ->whereIn('id', $selected->diff($existing))
            ->get();

        $added = 0;

        foreach ($contacts as $contact) {
            CampaignContact::query()->create([
                'campaign_id' => $this->campaign->id,
                'contact_id' => $contact->id,
                'assigned_officer_id' => $contact->assigned_officer_id ?? $this->campaign->owner_id,
                'status' => CampaignContact::STATUS_PENDING,
            ]);
            $added++;
        }

        $this->campaign->refreshCounters();
        app(AuditLogger::class)->log('campaign.recipients_added', $this->campaign, newValues: ['added' => $added, 'contact_ids' => $contacts->pluck('id')->all()]);

        $this->reset('selectedContacts');
        $this->showRecipientsModal = false;

        $this->dispatch(
            'notify',
            type: $added > 0 ? 'success' : 'warning',
            message: $added > 0
                ? $added.' '.str('contact')->plural($added).' added to the campaign.'
                : 'Those contacts already have the campaign, are suppressed, or are not available to you.'
        );
    }

    public function removeRecipient(int $memberId): void
    {
        $this->authorize('manageRecipients', $this->campaign);

        $member = $this->campaign->campaignContacts()->with('contact')->findOrFail($memberId);

        if ($member->initial_sent_at !== null) {
            $this->dispatch('notify', type: 'warning', message: 'This contact has already been emailed and cannot be removed from the audience.');

            return;
        }

        $name = $member->contact?->full_name ?? 'The contact';
        $member->delete();
        $this->campaign->refreshCounters();

        app(AuditLogger::class)->log('campaign.recipient_removed', $this->campaign, metadata: ['contact_id' => $member->contact_id]);

        $this->dispatch('notify', type: 'success', message: $name.' removed from the audience.');
    }

    public function render()
    {
        $this->campaign->refresh();
        $this->campaign->loadMissing(['creator', 'owner', 'emailAccount', 'template', 'followUpRule']);

        $recipients = $this->campaign->campaignContacts()
            ->with(['contact', 'assignedOfficer'])
            ->withCount([
                'messages as sent_messages_count' => fn ($query) => $query->outgoing()->successful(),
                'messages as opened_messages_count' => fn ($query) => $query->outgoing()->where('open_count', '>', 0),
                'messages as clicked_messages_count' => fn ($query) => $query->outgoing()->where('click_count', '>', 0),
                'messages as reply_messages_count' => fn ($query) => $query->incoming(),
            ])
            ->when($this->recipientSearch !== '', function ($query) {
                $term = '%'.trim($this->recipientSearch).'%';
                $query->whereHas('contact', fn ($inner) => $inner
                    ->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->orderBy('id')
            ->paginate(4, pageName: 'recipientsPage');

        $existingIds = $this->campaign->campaignContacts()->pluck('contact_id');

        $availableContacts = Contact::query()
            ->visibleTo(auth()->user())
            ->eligibleForOutreach()
            ->whereNotIn('id', $existingIds)
            ->when($this->contactSearch !== '', function ($query) {
                $term = '%'.trim($this->contactSearch).'%';
                $query->where(fn ($inner) => $inner
                    ->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->orderBy('first_name')
            ->limit(8)
            ->get();

        $stats = [
            'recipients' => $this->campaign->campaignContacts()->count(),
            'sent' => $this->campaign->messages()->outgoing()->successful()->count(),
            'delivered' => $this->campaign->messages()->outgoing()->successful()->count(),
            'opened' => $this->campaign->messages()->outgoing()->successful()->where('open_count', '>', 0)->count(),
            'open_count' => (int) $this->campaign->messages()->outgoing()->sum('open_count'),
            'clicked' => $this->campaign->messages()->outgoing()->successful()->where('click_count', '>', 0)->count(),
            'click_count' => (int) $this->campaign->messages()->outgoing()->sum('click_count'),
            'responses' => $this->campaign->messages()->incoming()->count(),
            'responded' => $this->campaign->campaignContacts()->whereNotNull('responded_at')->count(),
            'no_response' => $this->campaign->campaignContacts()->whereNotNull('initial_sent_at')->whereNull('responded_at')->count(),
            'bounced' => $this->campaign->messages()->outgoing()->where('status', EmailMessage::STATUS_BOUNCED)->count(),
            'failed' => $this->campaign->messages()->outgoing()->where('status', EmailMessage::STATUS_FAILED)->count(),
            'repeat_sent' => $this->campaign->messages()->outgoing()->where('kind', EmailMessage::KIND_FOLLOW_UP)->successful()->count(),
            'repeat_pending' => $this->campaign->scheduledFollowUps()->where('status', ScheduledFollowUp::STATUS_PENDING)->count(),
            'repeat_completed' => $this->campaign->scheduledFollowUps()->where('status', ScheduledFollowUp::STATUS_SENT)->count(),
            'unsubscribed' => $this->campaign->campaignContacts()->where('status', CampaignContact::STATUS_UNSUBSCRIBED)->count(),
            'awaiting' => $this->campaign->campaignContacts()->whereNotNull('initial_sent_at')->whereNull('responded_at')->count(),
        ];

        $recentResponses = $this->campaign->messages()
            ->incoming()
            ->with('contact')
            ->latest('received_at')
            ->latest('id')
            ->limit(5)
            ->get();

        $nextSend = $this->campaign->scheduledFollowUps()
            ->with(['contact', 'step.template'])
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->orderBy('scheduled_for')
            ->first();

        $unsentRecipients = $this->campaign->campaignContacts()->whereNull('initial_sent_at')->count();

        return view('livewire.campaigns.show', [
            'recipients' => $recipients,
            'availableContacts' => $availableContacts,
            'availableCount' => Contact::query()->visibleTo(auth()->user())->eligibleForOutreach()->whereNotIn('id', $existingIds)->count(),
            'stats' => $stats,
            'recentResponses' => $recentResponses,
            'nextSend' => $nextSend,
            'unsentRecipients' => $unsentRecipients,
            'nextWindowAt' => app(SendingGuard::class)->nextWindowAt($this->campaign),
        ]);
    }
}
