<div>
    <x-page-header
        eyebrow="Insights"
        title="Analytics"
        description="Delivery and response trends calculated from stored message records. Use the range selector to compare recent outreach performance."
    >
        <x-slot:actions>
            <div class="action-group">
                @foreach ([7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => '12 months'] as $value => $label)
                    <button type="button" class="button {{ $days === $value ? 'button-primary' : 'button-secondary' }} button-small" wire:click="setRange({{ $value }})">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </x-slot:actions>
    </x-page-header>

    <div class="inline" style="margin-bottom: 14px; gap: 7px;">
        <span class="badge badge-blue">{{ $start->format('j M Y') }} – {{ $end->format('j M Y') }}</span>
        <span class="badge">{{ $timezone }}</span>
    </div>

    <div class="stat-grid">
        <x-stat-card label="Emails sent" :value="number_format($stats['sent'])" icon="send" tone="blue" :caption="number_format($stats['follow_ups']).' repeat emails included'" />
        <x-stat-card label="Replies received" :value="number_format($stats['replies'])" icon="reply" tone="teal" :caption="$stats['response_rate'].'% response rate'" />
        <x-stat-card label="Contacts reached" :value="number_format($stats['reached'])" icon="users" tone="green" caption="unique contacts emailed in this period" />
        <x-stat-card label="Deliverability issues" :value="number_format($stats['bounced'] + $stats['failed'])" icon="alert-triangle" tone="red" :caption="number_format($stats['bounced']).' bounced · '.number_format($stats['failed']).' failed'" />
    </div>

    <div class="content-grid analytics-detail-grid">
        <x-panel title="Sending and replies" description="Daily totals for the selected period." flush>
            <x-slot:actions>
                <span class="badge badge-blue">{{ number_format($stats['sent']) }} sent</span>
                <span class="badge badge-teal">{{ number_format($stats['replies']) }} replies</span>
            </x-slot:actions>

            @if (! $hasActivity)
                <x-empty-state icon="chart" title="No activity in this period" description="Launch a campaign or widen the date range to see sending and response trends." />
            @else
                <div class="analytics-chart-shell">
                    <div
                        wire:key="analytics-chart-{{ $days }}"
                        id="analytics-chart-{{ $days }}"
                        class="analytics-chart"
                        x-data
                        x-init="$nextTick(() => window.ITESReach.render($el, {{ Illuminate\Support\Js::from($chartOptions) }}))"
                    ></div>
                </div>
            @endif
        </x-panel>

        <div class="stack">
            <x-panel title="Health snapshot">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Active campaigns</dt><dd>{{ number_format($stats['active_campaigns']) }}</dd></div>
                    <div class="detail-row"><dt>Bounces</dt><dd>{{ number_format($stats['bounced']) }}</dd></div>
                    <div class="detail-row"><dt>Failed sends</dt><dd>{{ number_format($stats['failed']) }}</dd></div>
                    <div class="detail-row"><dt>Unsubscribes</dt><dd>{{ number_format($stats['unsubscribed']) }}</dd></div>
                    <div class="detail-row"><dt>Response rate</dt><dd>{{ $stats['response_rate'] }}%</dd></div>
                </dl>
                <p class="muted-small" style="margin: 10px 0 0;">Bounce and failure counts use the time a status change was recorded. Replies are counted once per received message.</p>
            </x-panel>

            <x-panel title="How to read this" flush>
                <div class="activity-list">
                    <div class="activity-row">
                        <div class="activity-copy">
                            <strong>Verified records only</strong>
                            <p>Counts come from sent and received message records. Open and click tracking appear only when enabled per campaign.</p>
                        </div>
                    </div>
                    <div class="activity-row">
                        <div class="activity-copy">
                            <strong>Response rate</strong>
                            <p>Replies divided by successful sends in the same period. It is not a unique-person rate.</p>
                        </div>
                    </div>
                </div>
            </x-panel>
        </div>
    </div>

    <x-panel title="Campaign comparison" description="Campaigns with activity in the selected period, ranked by sends." flush class="section-spaced">
        @if ($campaigns->isEmpty())
            <x-empty-state compact icon="campaigns" title="No campaign activity" description="Campaigns appear here once they have sends or replies in the selected period." />
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="row-number-header">#</th>
                            <th>Campaign</th>
                            <th>Status</th>
                            <th class="numeric">Sent</th>
                            <th class="numeric">Replies</th>
                            <th class="numeric">Response rate</th>
                            <th class="row-actions">Open</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($campaigns as $campaign)
                            <tr wire:key="analytics-campaign-{{ $campaign->id }}">
                                <td class="row-number-cell">{{ $loop->iteration }}</td>
                                <td>
                                    <span class="cell-title">{{ $campaign->name }}</span>
                                    <small>{{ $campaign->subject }}</small>
                                </td>
                                <td><x-status-pill :tone="$campaign->statusTone()" :label="$campaign->statusLabel()" /></td>
                                <td class="numeric"><span class="mobile-label">Sent</span>{{ number_format($campaign->sent_count) }}</td>
                                <td class="numeric"><span class="mobile-label">Replies</span>{{ number_format($campaign->reply_count) }}</td>
                                <td>
                                    <div class="progress"><span style="width: {{ min(100, $campaign->response_rate) }}%"></span></div>
                                    <small>{{ $campaign->response_rate }}%</small>
                                </td>
                                <td class="row-actions">
                                    <a href="{{ route('campaigns.show', $campaign) }}" class="button button-ghost button-small button-icon" aria-label="Open {{ $campaign->name }}">
                                        <x-icon name="chevron-right" :size="14" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>
</div>
