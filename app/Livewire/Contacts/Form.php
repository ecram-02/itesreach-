<?php

namespace App\Livewire\Contacts;

use App\Models\Contact;
use App\Models\Organisation;
use App\Models\User;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Contact')]
class Form extends Component
{
    public ?Contact $contact = null;

    public bool $isEditing = false;

    public string $first_name = '';

    public string $last_name = '';

    public string $email = '';

    public ?int $organisation_id = null;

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
            $this->fill($contact->only([
                'first_name', 'last_name', 'email', 'organisation_id', 'position', 'phone',
                'country', 'category', 'assigned_officer_id', 'notes', 'timezone',
            ]));
            $this->last_name = (string) $contact->last_name;
            $this->position = (string) $contact->position;
            $this->phone = (string) $contact->phone;
            $this->country = (string) $contact->country;
            $this->category = (string) $contact->category;
            $this->notes = (string) $contact->notes;
            $this->timezone = (string) $contact->timezone;

            return;
        }

        $this->authorize('create', Contact::class);
        $this->assigned_officer_id = auth()->id();
        $this->country = (string) app(\App\Services\ApplicationSettingsService::class)->get('app.default_country', 'Malawi');
        $this->timezone = (string) app(\App\Services\ApplicationSettingsService::class)->timezone();
    }

    public function save(): void
    {
        $userId = auth()->id();
        $canAssign = auth()->user()->can('contacts.view.all');

        $validated = $this->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('contacts', 'email')->ignore($this->contact?->id)],
            'organisation_id' => ['nullable', 'integer', 'exists:organisations,id'],
            'position' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:80'],
            'assigned_officer_id' => [$canAssign ? 'nullable' : 'required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ]);

        $validated['email'] = strtolower($validated['email']);
        $validated['assigned_officer_id'] = $canAssign ? $validated['assigned_officer_id'] : $userId;

        $suppressed = \App\Models\Suppression::query()->where('email', $validated['email'])->first();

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
            'organisations' => Organisation::query()->orderBy('name')->get(['id', 'name']),
            'officers' => auth()->user()->can('contacts.view.all')
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : User::query()->whereKey(auth()->id())->get(['id', 'name']),
            'canAssign' => auth()->user()->can('contacts.view.all'),
        ]);
    }
}
