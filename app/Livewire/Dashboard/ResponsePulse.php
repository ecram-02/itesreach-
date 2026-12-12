<?php

namespace App\Livewire\Dashboard;

use App\Services\DashboardMetrics;
use Illuminate\Support\Str;
use Livewire\Component;

class ResponsePulse extends Component
{
    public function render()
    {
        $user = auth()->user();

        $responses = $user->can('responses.view')
            ? app(DashboardMetrics::class)->recentResponses($user, 8)
            : collect();

        $items = $responses->map(function ($message) {
            $receivedAt = $message->received_at ?? $message->created_at;
            $name = $message->contact?->full_name ?? $message->from_name ?? $message->from_email;
            $initials = $message->contact?->initials()
                ?? Str::upper(Str::substr((string) ($message->from_name ?: $message->from_email), 0, 2));

            $status = match (true) {
                (bool) $message->needs_review => 'Needs review',
                (bool) $message->is_auto_reply => 'Auto-reply',
                (bool) $message->campaign_id => 'Matched',
                default => 'Recorded',
            };

            $tone = match (true) {
                (bool) $message->needs_review => 'warning',
                (bool) $message->is_auto_reply => 'neutral',
                (bool) $message->campaign_id => 'success',
                default => 'muted',
            };

            return [
                'id' => $message->id,
                'name' => $name,
                'email' => $message->from_email,
                'initials' => $initials,
                'campaign' => $message->campaign?->name,
                'campaign_url' => $message->campaign ? route('campaigns.show', $message->campaign) : null,
                'subject' => $message->displaySubject(),
                'excerpt' => Str::limit($message->responseText(), 180),
                'received_at' => $receivedAt?->toIso8601String(),
                'received_label' => $receivedAt?->diffForHumans(short: true) ?? 'Just now',
                'needs_review' => (bool) $message->needs_review,
                'status' => $status,
                'tone' => $tone,
                'url' => route('responses.index', ['open' => $message->id]),
            ];
        })->values();

        $signature = $items
            ->map(fn (array $item) => $item['id'].':'.($item['needs_review'] ? '1' : '0'))
            ->implode('|');

        return view('livewire.dashboard.response-pulse', [
            'items' => $items,
            'signature' => md5($signature.'|'.$items->count()),
        ]);
    }
}
