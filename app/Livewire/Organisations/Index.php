<?php

namespace App\Livewire\Organisations;

use App\Models\Organisation;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Organisations')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showForm = false;

    public ?Organisation $editing = null;

    public string $name = '';

    public string $domain = '';

    public string $industry = '';

    public string $website = '';

    public string $notes = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Organisation::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('create', Organisation::class);
        $this->resetValidation();
        $this->editing = null;
        $this->reset('name', 'domain', 'industry', 'website', 'notes');
        $this->showForm = true;
    }

    public function openEdit(int $organisationId): void
    {
        $organisation = Organisation::query()->findOrFail($organisationId);
        $this->authorize('update', $organisation);

        $this->resetValidation();
        $this->editing = $organisation;
        $this->fill($organisation->only(['name', 'domain', 'industry', 'website', 'notes']));
        $this->domain = (string) $organisation->domain;
        $this->industry = (string) $organisation->industry;
        $this->website = (string) $organisation->website;
        $this->notes = (string) $organisation->notes;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editing = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize($this->editing ? 'update' : 'create', $this->editing ?? Organisation::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:180', \Illuminate\Validation\Rule::unique('organisations', 'name')->ignore($this->editing?->id)],
            'domain' => ['nullable', 'string', 'max:190'],
            'industry' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'url', 'max:190'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        if ($this->editing) {
            $old = $this->editing->only(array_keys($validated));
            $this->editing->update($validated);
            app(AuditLogger::class)->log('organisation.updated', $this->editing, $old, $this->editing->only(array_keys($old)));
            $message = 'Organisation updated.';
        } else {
            $organisation = Organisation::query()->create($validated);
            app(AuditLogger::class)->log('organisation.created', $organisation, newValues: $validated);
            $message = 'Organisation created.';
        }

        $this->showForm = false;
        $this->editing = null;
        $this->dispatch('notify', type: 'success', message: $message);
    }

    public function delete(int $organisationId): void
    {
        $organisation = Organisation::query()->findOrFail($organisationId);
        $this->authorize('delete', $organisation);

        app(AuditLogger::class)->log('organisation.deleted', $organisation, $organisation->only(['name', 'domain']));
        $organisation->delete();

        $this->dispatch('notify', type: 'success', message: 'Organisation deleted.');
    }

    public function render()
    {
        $organisations = Organisation::query()
            ->withCount('contacts')
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('domain', 'like', $term)
                    ->orWhere('industry', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.organisations.index', [
            'organisations' => $organisations,
        ]);
    }
}
