<?php

namespace App\Livewire\Templates;

use App\Models\EmailTemplate;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Email templates')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $type = '';

    public bool $showForm = false;

    public ?EmailTemplate $editing = null;

    public string $name = '';

    public string $templateType = EmailTemplate::TYPE_INITIAL;

    public string $subject = '';

    public string $body_html = '';

    public string $body_text = '';

    public string $signature_html = '';

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize('viewAny', EmailTemplate::class);

        $editId = request()->integer('edit');

        if ($editId > 0) {
            $this->openEdit($editId);
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', EmailTemplate::class);
        $this->resetValidation();
        $this->editing = null;
        $this->reset('name', 'subject', 'body_html', 'body_text', 'signature_html');
        $this->templateType = EmailTemplate::TYPE_INITIAL;
        $this->is_active = true;
        $this->body_html = '<p>Dear {{first_name}},</p><p></p><p>Kind regards,<br>The ITES Team</p>';
        $this->showForm = true;
    }

    public function openEdit(int $templateId): void
    {
        $template = EmailTemplate::query()->findOrFail($templateId);
        $this->authorize('update', $template);

        $this->resetValidation();
        $this->editing = $template;
        $this->name = $template->name;
        $this->templateType = $template->type;
        $this->subject = $template->subject;
        $this->body_html = (string) $template->body_html;
        $this->body_text = (string) $template->body_text;
        $this->signature_html = (string) $template->signature_html;
        $this->is_active = $template->is_active;
        $this->showForm = true;
    }

    public function duplicate(int $templateId): void
    {
        $template = EmailTemplate::query()->findOrFail($templateId);
        $this->authorize('create', EmailTemplate::class);

        $copy = $template->replicate();
        $copy->name = $template->name.' (copy)';
        $copy->created_by = auth()->id();
        $copy->save();

        app(AuditLogger::class)->log('template.duplicated', $copy, newValues: ['source_id' => $template->id]);
        $this->dispatch('notify', type: 'success', message: 'Template duplicated. Open it to make changes.');
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editing = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize($this->editing ? 'update' : 'create', $this->editing ?? EmailTemplate::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'templateType' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(EmailTemplate::TYPES))],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:200000'],
            'body_text' => ['nullable', 'string', 'max:200000'],
            'signature_html' => ['nullable', 'string', 'max:50000'],
            'is_active' => ['boolean'],
        ]);

        $sanitizer = new \Symfony\Component\HtmlSanitizer\HtmlSanitizer(
            (new \Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig())->allowSafeElements()
        );

        $values = [
            'name' => $validated['name'],
            'type' => $validated['templateType'],
            'subject' => $validated['subject'],
            'body_html' => $sanitizer->sanitize($validated['body_html']),
            'body_text' => $validated['body_text'] ?: null,
            'signature_html' => $validated['signature_html'] ? $sanitizer->sanitize($validated['signature_html']) : null,
            'is_active' => $validated['is_active'],
        ];

        if ($this->editing) {
            $old = $this->editing->only(array_keys($values));
            $this->editing->update($values);
            app(AuditLogger::class)->log('template.updated', $this->editing, $old, $this->editing->only(array_keys($old)));
            $message = 'Template saved.';
        } else {
            $template = EmailTemplate::query()->create([
                ...$values,
                'created_by' => auth()->id(),
            ]);
            app(AuditLogger::class)->log('template.created', $template, newValues: $values);
            $message = 'Template created.';
        }

        $this->showForm = false;
        $this->editing = null;
        $this->dispatch('notify', type: 'success', message: $message);
    }

    public function toggleActive(int $templateId): void
    {
        $template = EmailTemplate::query()->findOrFail($templateId);
        $this->authorize('update', $template);

        $template->update(['is_active' => ! $template->is_active]);
        app(AuditLogger::class)->log('template.status_changed', $template, newValues: ['is_active' => $template->is_active]);

        $this->dispatch('notify', type: 'success', message: $template->is_active ? 'Template activated.' : 'Template deactivated.');
    }

    public function delete(int $templateId): void
    {
        $template = EmailTemplate::query()->findOrFail($templateId);
        $this->authorize('delete', $template);

        app(AuditLogger::class)->log('template.deleted', $template, $template->only(['name', 'type', 'subject']));
        $template->delete();

        $this->dispatch('notify', type: 'success', message: 'Template deleted.');
    }

    public function render()
    {
        $templates = EmailTemplate::query()
            ->with('author')
            ->withCount('campaigns')
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('subject', 'like', $term));
            })
            ->when($this->type !== '', fn ($query) => $query->where('type', $this->type))
            ->orderBy('type')
            ->orderBy('name')
            ->paginate(12);

        return view('livewire.templates.index', [
            'templates' => $templates,
            'types' => EmailTemplate::TYPES,
        ]);
    }
}
