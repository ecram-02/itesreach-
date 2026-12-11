<?php

namespace App\Livewire\Contacts;

use App\Models\Contact;
use App\Models\Suppression;
use App\Services\ActivityLogger;
use App\Services\AuditLogger;
use App\Services\FollowUpScheduler;
use App\Models\CampaignContact;
use App\Models\ScheduledFollowUp;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Contact')]
class Show extends Component
{
    use WithPagination;

    public Contact $contact;

    public string $note = '';

    public function mount(Contact $contact): void
    {
        $this->authorize('view', $contact);
        $this->contact = $contact;
    }

    public function addNote(ActivityLogger $activity): void
    {
        $this->authorize('update', $this->contact);

        $this->validate(['note' => ['required', 'string', 'max:2000']]);

        $activity->log('note', $this->note, contact: $this->contact);
        $this->dispatch('notify', type: 'success', message: 'Note added to the contact history.');
        $this->reset('note');
    }

    public function suppress(): void
    {
        $this->authorize('update', $this->contact);

        if ($this->contact->isSuppressed()) {
            $this->dispatch('notify', type: 'warning', message: 'This contact is already suppressed.');

            return;
        }

        \Illuminate\Support\Facades\DB::transaction(function () {
            Suppression::query()->firstOrCreate(
                ['email' => $this->contact->email],
                [
                    'reason' => Suppression::REASON_MANUAL,
                    'contact_id' => $this->contact->id,
                    'source' => 'manual',
                    'notes' => 'Added from the contact record.',
                    'created_by' => auth()->id(),
                ],
            );

            $this->contact->forceFill([
                'status' => Contact::STATUS_UNSUBSCRIBED,
                'unsubscribed_at' => now(),
            ])->save();

            CampaignContact::query()
                ->where('contact_id', $this->contact->id)
                ->whereIn('status', [CampaignContact::STATUS_PENDING, CampaignContact::STATUS_QUEUED])
                ->update(['status' => CampaignContact::STATUS_CANCELLED, 'next_follow_up_at' => null]);

            ScheduledFollowUp::query()
                ->where('contact_id', $this->contact->id)
                ->whereIn('status', [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED])
                ->update([
                    'status' => ScheduledFollowUp::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'reason' => 'contact_suppressed',
                ]);

            app(ActivityLogger::class)->log(
                'unsubscribe',
                'Contact suppressed manually by an administrator.',
                contact: $this->contact,
            );
            app(AuditLogger::class)->log('contact.suppressed', $this->contact);
        });

        $this->contact->refresh();
        $this->dispatch('notify', type: 'success', message: 'Contact added to the suppression list. Pending outreach was cancelled.');
    }

    public function removeSuppression(): void
    {
        $this->authorize('update', $this->contact);

        Suppression::query()->where('email', $this->contact->email)->delete();

        $this->contact->forceFill([
            'status' => Contact::STATUS_NEW,
            'unsubscribed_at' => null,
        ])->save();

        app(AuditLogger::class)->log('contact.suppression_removed', $this->contact);
        $this->dispatch('notify', type: 'success', message: 'Suppression removed. The contact can be included in future campaigns.');
        $this->contact->refresh();
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->contact);

        app(AuditLogger::class)->log('contact.deleted', $this->contact, $this->contact->only(['first_name', 'last_name', 'email']));
        $this->contact->delete();

        session()->flash('status', 'Contact deleted.');

        $this->redirect(route('contacts.index'), navigate: true);
    }

    public function render()
    {
        $this->contact->refresh();

        return view('livewire.contacts.show', [
            'campaigns' => $this->contact->campaignContacts()
                ->with(['campaign'])
                ->latest()
                ->get(),
            'messages' => $this->contact->messages()
                ->latest('created_at')
                ->limit(25)
                ->get(),
            'activities' => $this->contact->activities()->with('actor')->limit(20)->get(),
            'suppression' => Suppression::query()->where('email', $this->contact->email)->first(),
            'stats' => [
                'campaigns' => $this->contact->campaignContacts()->count(),
                'responses' => $this->contact->messages()->incoming()->count(),
                'sent' => $this->contact->messages()->outgoing()->successful()->count(),
            ],
        ]);
    }
}
