<div>
    <x-page-header
        eyebrow="Outreach · Contacts"
        :title="$isEditing ? 'Edit contact' : 'New contact'"
        :description="$isEditing ? 'Keep this contact and its group accurate so merge variables and reporting stay correct.' : 'Add a contact at a company. Groups collect related companies, and you can import a CSV for bulk lists.'"
        :breadcrumbs="$isEditing
            ? [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Contacts', 'url' => route('contacts.index')],
                ['label' => $contact->full_name, 'url' => route('contacts.show', $contact)],
                ['label' => 'Edit contact'],
            ]
            : [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Contacts', 'url' => route('contacts.index')],
                ['label' => 'New contact'],
            ]"
    />

    <form wire:submit="save">
        <div class="form-shell">
            <div class="stack">
                <x-panel title="Contact details" description="The company and email address you are reaching." class="form-panel">
                    <div class="form-grid">
                        <x-field label="Company name" name="company" class="field-full" required hint="The company this contact represents.">
                            <input type="text" class="form-control @error('company') is-invalid @enderror" wire:model="company" autocomplete="organization">
                        </x-field>
                        <x-field label="Email address" name="email" class="field-full" required hint="Each address can only appear once. Suppressed addresses cannot be added.">
                            <input type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email" autocomplete="email">
                        </x-field>
                        <x-field label="Position" name="position" optional>
                            <input type="text" class="form-control @error('position') is-invalid @enderror" wire:model="position" placeholder="e.g. Finance Director">
                        </x-field>
                        <x-field label="Phone" name="phone" optional>
                            <input type="text" class="form-control @error('phone') is-invalid @enderror" wire:model="phone" autocomplete="tel">
                        </x-field>
                        <x-field label="Group" name="category" class="field-full" optional hint="Groups collect many companies. Pick an existing group or type a new one.">
                            <input type="text" list="contact-group-options" class="form-control @error('category') is-invalid @enderror" wire:model="category" placeholder="e.g. Schools – Blantyre">
                            <datalist id="contact-group-options">
                                @foreach ($groups as $group)
                                    <option value="{{ $group }}"></option>
                                @endforeach
                            </datalist>
                        </x-field>
                    </div>
                </x-panel>

                <x-panel title="Internal notes" class="form-panel">
                    <x-field label="Notes" name="notes" optional hint="Context that helps colleagues personalise outreach. Notes are never included in emails automatically.">
                        <textarea rows="5" class="form-textarea @error('notes') is-invalid @enderror" wire:model="notes" placeholder="Relationship history, interests, preferred contact times…"></textarea>
                    </x-field>
                </x-panel>
            </div>

            <div class="stack">
                <x-panel title="Ownership" class="form-panel">
                    <div class="form-grid" style="grid-template-columns: minmax(0,1fr);">
                        <x-field label="Country" name="country" optional>
                            <input type="text" class="form-control" wire:model="country">
                        </x-field>
                        <x-field label="Timezone" name="timezone" optional hint="Leave blank to use the application timezone.">
                            <select class="form-select" wire:model="timezone">
                                <option value="">Application default</option>
                                @foreach (timezone_identifiers_list() as $zone)
                                    <option value="{{ $zone }}">{{ $zone }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field label="Assigned officer" name="assigned_officer_id" :required="! $canAssign" hint="{{ $canAssign ? 'The team member responsible for this relationship.' : 'Assigned to you.' }}">
                            <select class="form-select @error('assigned_officer_id') is-invalid @enderror" wire:model="assigned_officer_id" @disabled(! $canAssign)>
                                @foreach ($officers as $officer)
                                    <option value="{{ $officer->id }}">{{ $officer->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                </x-panel>

                <div class="action-group" style="justify-content: flex-end;">
                    <a href="{{ $isEditing ? route('contacts.show', $contact) : route('contacts.index') }}" class="button button-secondary">Cancel</a>
                    <button type="submit" class="button button-primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="save" class="inline">
                            <x-icon name="check" :size="14" />
                            {{ $isEditing ? 'Save changes' : 'Create contact' }}
                        </span>
                        <span wire:loading wire:target="save" class="inline">
                            <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                            Saving…
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
