<?php

namespace App\Livewire\Suppressions;

use App\Models\Contact;
use App\Models\Suppression;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Suppression list')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $reason = '';

    public bool $showForm = false;

    public string $email = '';

    public string $newReason = Suppression::REASON_MANUAL;

    public string $notes = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Suppression::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'reason'], true)) {
            $this->resetPage();
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', Suppression::class);
        $this->resetValidation();
        $this->reset('email', 'notes');
        $this->newReason = Suppression::REASON_MANUAL;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetValidation();
        $this->reset('email', 'notes');
    }

    public function save(): void
    {
        $this->authorize('create', Suppression::class);

        $validated = $this->validate([
            'email' => ['required', 'email', 'max:255', 'unique:suppressions,email'],
            'newReason' => ['required', 'string', \Illuminate\Validation\Rule::in([
                Suppression::REASON_MANUAL,
                Suppression::REASON_INVALID,
                Suppression::REASON_COMPLAINT,
                Suppression::REASON_UNSUBSCRIBED,
                Suppression::REASON_BOUNCED,
            ])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $email = strtolower($validated['email']);
        $contact = Contact::withTrashed()->where('email', $email)->first();

        $suppression = Suppression::query()->create([
            'email' => $email,
            'reason' => $validated['newReason'],
            'contact_id' => $contact?->id,
            'source' => 'manual',
            'notes' => $validated['notes'] ?: null,
            'created_by' => auth()->id(),
        ]);

        if ($contact) {
            $contact->forceFill([
                'status' => $validated['newReason'] === Suppression::REASON_BOUNCED ? Contact::STATUS_BOUNCED : Contact::STATUS_UNSUBSCRIBED,
                'unsubscribed_at' => $validated['newReason'] === Suppression::REASON_UNSUBSCRIBED ? now() : $contact->unsubscribed_at,
            ])->save();

            \App\Models\ScheduledFollowUp::query()
                ->where('contact_id', $contact->id)
                ->whereIn('status', [\App\Models\ScheduledFollowUp::STATUS_PENDING, \App\Models\ScheduledFollowUp::STATUS_QUEUED])
                ->update([
                    'status' => \App\Models\ScheduledFollowUp::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'reason' => 'contact_suppressed',
                ]);
        }

        app(AuditLogger::class)->log('suppression.created', $suppression, newValues: $suppression->only(['email', 'reason', 'source']));
        $this->showForm = false;
        $this->dispatch('notify', type: 'success', message: 'Address added to the suppression list.');
    }

    public function delete(int $suppressionId): void
    {
        $suppression = Suppression::query()->findOrFail($suppressionId);
        $this->authorize('delete', Suppression::class);

        \Illuminate\Support\Facades\DB::transaction(function () use ($suppression) {
            $contact = $suppression->contact ?? Contact::withTrashed()->where('email', $suppression->email)->first();

            if ($contact && in_array($contact->status, [Contact::STATUS_UNSUBSCRIBED, Contact::STATUS_BOUNCED], true)) {
                $contact->forceFill([
                    'status' => Contact::STATUS_NEW,
                    'unsubscribed_at' => null,
                ])->save();
            }

            app(AuditLogger::class)->log('suppression.deleted', $suppression, $suppression->only(['email', 'reason', 'source']));
            $suppression->delete();
        });

        $this->dispatch('notify', type: 'success', message: 'Suppression removed. The address can be included in future outreach.');
    }

    public function render()
    {
        $suppressions = Suppression::query()
            ->with(['contact', 'creator'])
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('email', 'like', $term)
                    ->orWhere('notes', 'like', $term));
            })
            ->when($this->reason !== '', fn ($query) => $query->where('reason', $this->reason))
            ->latest()
            ->paginate(20);

        return view('livewire.suppressions.index', [
            'suppressions' => $suppressions,
            'reasons' => [
                Suppression::REASON_UNSUBSCRIBED => 'Unsubscribed',
                Suppression::REASON_BOUNCED => 'Bounced',
                Suppression::REASON_INVALID => 'Invalid address',
                Suppression::REASON_COMPLAINT => 'Complaint',
                Suppression::REASON_MANUAL => 'Manual',
            ],
        ]);
    }
}
