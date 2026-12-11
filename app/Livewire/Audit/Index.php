<?php

namespace App\Livewire\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Audit log')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $event = '';

    public string $userId = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public ?int $viewingId = null;

    public bool $showDetail = false;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('audit.view'), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'event', 'userId', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function openDetail(int $logId): void
    {
        abort_unless(auth()->user()->can('audit.view'), 403);
        $this->viewingId = $logId;
        $this->showDetail = true;
    }

    public function closeDetail(): void
    {
        $this->showDetail = false;
        $this->viewingId = null;
    }

    public function render()
    {
        $logs = AuditLog::query()
            ->with('user')
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('event', 'like', $term)
                    ->orWhere('auditable_type', 'like', $term)
                    ->orWhere('ip_address', 'like', $term));
            })
            ->when($this->event !== '', fn ($query) => $query->where('event', $this->event))
            ->when($this->userId !== '', fn ($query) => $query->where('user_id', $this->userId))
            ->when($this->from !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->from))
            ->when($this->to !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->to))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        $viewing = $this->showDetail && $this->viewingId
            ? AuditLog::query()->with('user')->find($this->viewingId)
            : null;

        return view('livewire.audit.index', [
            'logs' => $logs,
            'viewing' => $viewing,
            'events' => AuditLog::query()
                ->select('event')
                ->distinct()
                ->orderBy('event')
                ->pluck('event'),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
