<?php

namespace App\Livewire\Contacts;

use App\Models\Contact;
use App\Models\Suppression;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Contact')]
class Form extends Component
{
    public ?Contact $contact = null;

    public bool $isEditing = false;

    public string $company = '';

    public string $email = '';

    public string $position = '';

    public string $phone = '';

    public string $country = '';

    public string $category = '';

    public ?int $assigned_officer_id = null;

    public string $notes = '';

    public string $timezone = '';

    public function mount(?Contact $contact = null): void
    {
        if ($contact?->exists) {
            $this->authorize('update', $contact);
            $this->contact = $contact;
            $this->isEditing = true;
            $this->company = (string) $contact->company;
            $this->email = (string) $contact->email;
            $this->position = (string) $contact->position;
            $this->phone = (string) $contact->phone;
            $this->country = (string) $contact->country;
            $this->category = (string) $contact->category;
            $this->assigned_officer_id = $contact->assigned_officer_id;
            $this->notes = (string) $contact->notes;
            $this->timezone = (string) $contact->timezone;

            return;
        }

        $this->authorize('create', Contact::class);
        $this->assigned_officer_id = auth()->id();
        $this->country = (string) app(ApplicationSettingsService::class)->get('app.default_country', 'Malawi');
        $this->timezone = (string) app(ApplicationSettingsService::class)->timezone();
    }

    public function save(): void
    {
        $userId = auth()->id();
        $canAssign = auth()->user()->can('contacts.view.all');

        $validated = $this->validate([
            'company' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('contacts', 'email')->ignore($this->contact?->id)],
            'position' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:80'],
            'assigned_officer_id' => [$canAssign ? 'nullable' : 'required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ]);

        $validated['company'] = trim($validated['company']);
        $validated['email'] = strtolower($validated['email']);
        $validated['assigned_officer_id'] = $canAssign ? $validated['assigned_officer_id'] : $userId;

        $suppressed = Suppression::query()->where('email', $validated['email'])->first();

        if ($suppressed) {
            $this->addError('email', 'This address is on the suppression list and cannot be added to outreach.');

            return;
        }

        if ($this->isEditing) {
            $old = $this->contact->only(array_keys($validated));
            $this->contact->update($validated);
            app(AuditLogger::class)->log('contact.updated', $this->contact, $old, $this->contact->only(array_keys($old)));

            $this->dispatch('notify', type: 'success', message: 'Contact updated.');
            $this->redirect(route('contacts.show', $this->contact), navigate: true);

            return;
        }

        $contact = Contact::query()->create([
            ...$validated,
            'status' => Contact::STATUS_NEW,
            'source' => 'manual',
        ]);

        app(AuditLogger::class)->log('contact.created', $contact, newValues: $contact->only(array_keys($validated)));

        $this->dispatch('notify', type: 'success', message: 'Contact created.');

        $this->redirect(route('contacts.show', $contact), navigate: true);
    }

    public function render()
    {
        return view('livewire.contacts.form', [
            'officers' => auth()->user()->can('contacts.view.all')
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : User::query()->whereKey(auth()->id())->get(['id', 'name']),
            'canAssign' => auth()->user()->can('contacts.view.all'),
            'groups' => Contact::query()
                ->visibleTo(auth()->user())
                ->whereNotNull('category')
                ->where('category', '!=', '')
                ->distinct()
                ->orderBy('category')
                ->pluck('category'),
        ]);
    }
}
