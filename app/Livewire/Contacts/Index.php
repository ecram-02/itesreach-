<?php

namespace App\Livewire\Contacts;

use App\Models\Contact;
use App\Models\Organisation;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ContactImportService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Contacts')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $organisation = '';

    #[Url(except: '')]
    public string $officer = '';

    #[Url(except: '')]
    public string $category = '';

    public bool $showImport = false;

    public $importFile;

    public string $importCategory = '';

    public array $importSummary = [];

    public function mount(): void
    {
        abort_unless(auth()->user()->canAny(['contacts.view.all', 'contacts.view.assigned']), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'organisation', 'officer', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'organisation', 'officer', 'category');
        $this->resetPage();
    }

    public function openImport(): void
    {
        $this->authorize('import', Contact::class);
        $this->reset('importFile', 'importSummary');
        $this->importCategory = $this->category;
        $this->showImport = true;
    }

    public function closeImport(): void
    {
        $this->showImport = false;
        $this->reset('importFile', 'importSummary', 'importCategory');
    }

    public function import(ContactImportService $importer): void
    {
        $this->authorize('import', Contact::class);

        $this->validate([
            'importFile' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'importCategory' => ['required', 'string', 'max:80'],
        ]);

        $this->importCategory = trim($this->importCategory);
        $this->importSummary = $importer->import($this->importFile, auth()->user(), $this->importCategory);
        $this->category = $this->importCategory;
        $this->resetPage();

        $this->dispatch(
            'notify',
            type: empty($this->importSummary['errors']) ? 'success' : 'warning',
            message: $this->importSummary['created'].' created, '.$this->importSummary['updated'].' updated, '.$this->importSummary['skipped'].' skipped in '.$this->importCategory.'.',
        );
    }

    public function delete(int $contactId): void
    {
        $contact = Contact::query()->visibleTo(auth()->user())->findOrFail($contactId);
        $this->authorize('delete', $contact);

        app(AuditLogger::class)->log('contact.deleted', $contact, $contact->only(['first_name', 'last_name', 'email']));
        $contact->delete();

        $this->dispatch('notify', type: 'success', message: 'Contact deleted. Sent messages and campaign history are retained.');
    }

    public function export()
    {
        $this->authorize('export', Contact::class);

        $query = $this->filteredQuery()->with(['organisation', 'assignedOfficer'])->orderBy('first_name');

        app(AuditLogger::class)->log('contacts.exported', Contact::class, newValues: ['filters' => request()->query()]);

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['first_name', 'last_name', 'email', 'organisation', 'position', 'phone', 'country', 'category', 'status', 'assigned_officer', 'last_contacted_at', 'created_at']);

            $query->chunk(500, function ($contacts) use ($handle) {
                foreach ($contacts as $contact) {
                    fputcsv($handle, [
                        $contact->first_name,
                        $contact->last_name,
                        $contact->email,
                        $contact->organisation?->name,
                        $contact->position,
                        $contact->phone,
                        $contact->country,
                        $contact->category,
                        $contact->status,
                        $contact->assignedOfficer?->name,
                        $contact->last_contacted_at?->toDateTimeString(),
                        $contact->created_at?->toDateTimeString(),
                    ]);
                }
            });

            fclose($handle);
        }, 'ites-reach-contacts-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function filteredQuery()
    {
        return Contact::query()
            ->visibleTo(auth()->user())
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('position', 'like', $term)
                    ->orWhereHas('organisation', fn ($org) => $org->where('name', 'like', $term)));
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->organisation !== '', fn ($query) => $query->where('organisation_id', (int) $this->organisation))
            ->when($this->officer !== '', fn ($query) => $query->where('assigned_officer_id', (int) $this->officer))
            ->when($this->category !== '', fn ($query) => $query->where('category', $this->category));
    }

    public function render()
    {
        $contacts = $this->filteredQuery()
            ->with(['organisation', 'assignedOfficer'])
            ->withCount('campaignContacts')
            ->latest('updated_at')
            ->paginate(15);

        return view('livewire.contacts.index', [
            'contacts' => $contacts,
            'organisations' => Organisation::query()->orderBy('name')->get(['id', 'name']),
            'officers' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => Contact::query()
                ->visibleTo(auth()->user())
                ->whereNotNull('category')
                ->where('category', '!=', '')
                ->distinct()
                ->orderBy('category')
                ->pluck('category'),
            'statuses' => [
                Contact::STATUS_NEW => 'New',
                Contact::STATUS_CONTACTED => 'Contacted',
                Contact::STATUS_AWAITING => 'Awaiting response',
                Contact::STATUS_RESPONDED => 'Responded',
                Contact::STATUS_BOUNCED => 'Bounced',
                Contact::STATUS_UNSUBSCRIBED => 'Unsubscribed',
                Contact::STATUS_FAILED => 'Failed',
            ],
            'hasFilters' => $this->search !== '' || $this->status !== '' || $this->organisation !== '' || $this->officer !== '' || $this->category !== '',
        ]);
    }
}
