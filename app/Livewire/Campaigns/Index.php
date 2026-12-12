<?php

namespace App\Livewire\Campaigns;

use App\Models\Campaign;
use App\Models\EmailAccount;
use App\Services\AuditLogger;
use App\Services\CampaignSendingService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Campaigns')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $account = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->canAny(['campaigns.view.all', 'campaigns.view.assigned']), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedAccount(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'account');
        $this->resetPage();
    }

    public function delete(int $campaignId, CampaignSendingService $sender): void
    {
        $campaign = Campaign::query()->visibleTo(auth()->user())->findOrFail($campaignId);

        $this->authorize('delete', $campaign);

        $original = $campaign->only(['name', 'subject', 'status']);

        $sender->cancelBeforeDeletion($campaign);

        app(AuditLogger::class)->log('campaign.deleted', $campaign, $original);
        $campaign->delete();

        $this->resetPage();

        $this->dispatch('notify', type: 'success', message: 'Campaign deleted. Sent messages and contact history are retained.');
    }

    public function render()
    {
        $user = auth()->user();

        $campaigns = Campaign::query()
            ->visibleTo($user)
            ->with(['owner', 'creator', 'emailAccount', 'template'])
            ->withCount([
                'campaignContacts as recipients_count',
                'campaignContacts as responded_count' => fn ($query) => $query->whereNotNull('responded_at'),
                'campaignContacts as pending_count' => fn ($query) => $query->whereIn('status', ['pending', 'queued']),
            ])
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhere('description', 'like', $term));
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->account !== '', fn ($query) => $query->where('email_account_id', (int) $this->account))
            ->latest('updated_at')
            ->paginate(12);

        return view('livewire.campaigns.index', [
            'campaigns' => $campaigns,
            'accounts' => EmailAccount::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => [
                Campaign::STATUS_DRAFT => 'Draft',
                Campaign::STATUS_READY => 'Ready',
                Campaign::STATUS_SENDING => 'Sending',
                Campaign::STATUS_ACTIVE => 'Active',
                Campaign::STATUS_PAUSED => 'Paused',
                Campaign::STATUS_COMPLETED => 'Completed',
                Campaign::STATUS_CANCELLED => 'Cancelled',
            ],
        ]);
    }
}
