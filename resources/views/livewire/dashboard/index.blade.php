@php
    $stats = $metrics['stats'];
    $analytics = $metrics['analytics'];
    $firstName = str(auth()->user()->displayName())->explode(' ')->first();
    $segmentsTotal = fn (array $segments): int => (int) array_sum(array_column($segments, 'value'));
    $percentage = fn (int $value, int $total): int => $total > 0 ? (int) round(($value / $total) * 100) : 0;
    $introSummary = [];
    if ($stats['active_campaigns'] > 0) {
        $introSummary[] = $stats['active_campaigns'].' active '.Str::plural('campaign', $stats['active_campaigns']);
    }
    if ($stats['due_follow_ups'] > 0) {
        $introSummary[] = $stats['due_follow_ups'].' '.Str::plural('repeat email', $stats['due_follow_ups']).' due';
    }
@endphp

<div>
    <x-breadcrumbs :items="[['label' => 'Dashboard']]" />

    <section class="dashboard-intro">
        <div class="dashboard-intro-copy">
            <p class="dashboard-date">{{ now($metrics['timezone'])->format('l, j F Y') }} · {{ $metrics['timezone'] }}</p>
            <h1>Overview</h1>
            <p class="dashboard-subtitle">
                {{ $greeting }}, {{ $firstName }}. Here is what is happening across your outreach over the last 30 days.
                @if ($introSummary !== [])
                    You have {{ implode(' and ', $introSummary) }}.
                @endif
            </p>
        </div>
        <div class="dashboard-intro-actions">
            @can('campaigns.create')
                <a href="{{ route('campaigns.create') }}" class="button button-primary dashboard-primary">
                    <x-icon name="plus" :size="14" />
                    New campaign
                </a>
            @endcan
            @can('reports.view')
                <a href="{{ route('reports.index') }}" class="button button-secondary">
                    <x-icon name="report" :size="14" />
                    View reports
                </a>
            @endcan
        </div>
    </section>

    <div class="stat-grid dashboard-stat-grid">
        <x-stat-card
            label="Active campaigns"
            :value="number_format($stats['active_campaigns'])"
            icon="campaigns"
            tone="blue"
            :caption="$stats['draft_campaigns'].' draft '.Str::plural('campaign', $stats['draft_campaigns']).' awaiting launch'"
            :href="route('campaigns.index')"
        />
        <x-stat-card
            label="Contacts reached · 30 days"
            :value="number_format($stats['reached'])"
            icon="users"
            tone="teal"
            :caption="'of '.number_format($stats['total_contacts']).' '.Str::plural('contact', $stats['total_contacts']).' in your workspace'"
            :href="route('contacts.index')"
        />
        <x-stat-card
            label="Replies received · 30 days"
            :value="number_format($stats['replies'])"
            icon="reply"
            tone="green"
            :caption="$stats['response_rate'].'% response rate from '.number_format($stats['sent']).' '.Str::plural('send', $stats['sent'])"
            :href="route('responses.index')"
        />
        <x-stat-card
            label="Repeat emails due"
            :value="number_format($stats['due_follow_ups'])"
            icon="clock"
            tone="orange"
            :caption="$stats['needs_review'].' '.Str::plural('reply', $stats['needs_review']).' waiting for review'"
            :href="route('follow-ups.index')"
        />
    </div>

    <div class="dashboard-main-grid">
        <x-panel
            title="Outreach activity"
            description="Messages sent and replies received over the last 14 days."
            flush
        >
            <x-slot:actions>
                <span class="period-label">{{ $stats['response_rate'] }}% reply rate</span>
            </x-slot:actions>

            @if (array_sum($metrics['chart']['sent']) === 0 && array_sum($metrics['chart']['replies']) === 0)
                <x-empty-state
                    icon="activity"
                    title="No message activity yet"
                    description="Once a campaign starts sending, daily delivery and reply trends will appear here."
                />
            @else
                <x-chart id="dashboard-activity-chart" :options="$chartOptions" :height="258" />
            @endif
        </x-panel>

        <livewire:dashboard.response-pulse />
    </div>

    <div class="dashboard-analytics-grid">
        <x-panel title="Campaign pulse" description="Your campaigns by current stage." class="analytics-panel">
            <x-slot:actions>
                <span class="period-label">Current</span>
            </x-slot:actions>

            @php $statusTotal = $segmentsTotal($analytics['campaign_status']); @endphp
            <div class="donut-chart">
                @if ($statusTotal > 0)
                    <x-chart id="dashboard-status-chart" :options="$statusChart" :height="188" class="chart-host-donut" />
                @else
                    <div class="donut-empty-ring"></div>
                @endif
                <div class="donut-center">
                    <strong>{{ number_format($statusTotal) }}</strong>
                    <span>Campaigns</span>
                </div>
            </div>
            <ul class="donut-legend">
                @foreach ($analytics['campaign_status'] as $segment)
                    <li>
                        <i class="donut-dot" style="--dot: {{ $segment['color'] }}"></i>
                        <span>{{ $segment['label'] }}</span>
                        <strong>{{ number_format($segment['value']) }}</strong>
                        <small>{{ $percentage($segment['value'], $statusTotal) }}%</small>
                    </li>
                @endforeach
            </ul>
        </x-panel>

        <x-panel title="Delivery health" description="Delivery outcomes for the last 30 days." class="analytics-panel">
            <x-slot:actions>
                <span class="period-label">30 days</span>
            </x-slot:actions>

            @php $deliveryTotal = $segmentsTotal($analytics['delivery']); @endphp
            <div class="donut-chart">
                @if ($deliveryTotal > 0)
                    <x-chart id="dashboard-delivery-chart" :options="$deliveryChart" :height="188" class="chart-host-donut" />
                @else
                    <div class="donut-empty-ring"></div>
                @endif
                <div class="donut-center">
                    <strong>{{ number_format($deliveryTotal) }}</strong>
                    <span>Messages</span>
                </div>
            </div>
            <ul class="donut-legend">
                @foreach ($analytics['delivery'] as $segment)
                    <li>
                        <i class="donut-dot" style="--dot: {{ $segment['color'] }}"></i>
                        <span>{{ $segment['label'] }}</span>
                        <strong>{{ number_format($segment['value']) }}</strong>
                        <small>{{ $percentage($segment['value'], $deliveryTotal) }}%</small>
                    </li>
                @endforeach
            </ul>
        </x-panel>

        <x-panel title="Reply coverage" description="Who has answered among the contacts you reached." class="analytics-panel">
            <x-slot:actions>
                <span class="period-label">30 days</span>
            </x-slot:actions>

            @php $replyTotal = $segmentsTotal($analytics['reply_coverage']); @endphp
            <div class="donut-chart">
                @if ($replyTotal > 0)
                    <x-chart id="dashboard-reply-chart" :options="$replyChart" :height="188" class="chart-host-donut" />
                @else
                    <div class="donut-empty-ring"></div>
                @endif
                <div class="donut-center">
                    <strong>{{ number_format($replyTotal) }}</strong>
                    <span>Contacts</span>
                </div>
            </div>
            <ul class="donut-legend">
                @foreach ($analytics['reply_coverage'] as $segment)
                    <li>
                        <i class="donut-dot" style="--dot: {{ $segment['color'] }}"></i>
                        <span>{{ $segment['label'] }}</span>
                        <strong>{{ number_format($segment['value']) }}</strong>
                        <small>{{ $percentage($segment['value'], $replyTotal) }}%</small>
                    </li>
                @endforeach
            </ul>
        </x-panel>

        <x-panel title="Engagement funnel" description="How far contacts move from delivery to reply." class="analytics-panel">
            <x-slot:actions>
                <span class="period-label">30 days</span>
            </x-slot:actions>

            @if ($segmentsTotal($analytics['engagement']) > 0)
                <x-chart id="dashboard-engagement-chart" :options="$engagementChart" :height="210" class="chart-host-donut" />
            @else
                <x-empty-state compact icon="activity" title="No engagement yet" description="Opens, clicks and replies will appear here as your campaigns run." />
            @endif

            <div class="engagement-rate-row">
                <div class="engagement-rate">
                    <span>Open rate</span>
                    <strong>{{ $analytics['rates']['open'] }}%</strong>
                </div>
                <div class="engagement-rate">
                    <span>Click rate</span>
                    <strong>{{ $analytics['rates']['click'] }}%</strong>
                </div>
                <div class="engagement-rate">
                    <span>Reply rate</span>
                    <strong>{{ $analytics['rates']['reply'] }}%</strong>
                </div>
            </div>
        </x-panel>
    </div>

    <div class="content-grid dashboard-recent-grid section-spaced">
        <x-panel title="Recent campaigns" description="The campaigns your team has worked on most recently." flush>
            <x-slot:actions>
                <a href="{{ route('campaigns.index') }}" class="button button-secondary button-small">All campaigns</a>
            </x-slot:actions>

            @if ($metrics['recentCampaigns']->isEmpty())
                <x-empty-state
                    icon="campaigns"
                    title="No campaigns yet"
                    description="Create your first campaign to start reaching people with a clear, measurable message."
                >
                    @can('campaigns.create')
                        <a href="{{ route('campaigns.create') }}" class="button button-primary button-small">
                            <x-icon name="plus" :size="13" />
                            Create a campaign
                        </a>
                    @endcan
                </x-empty-state>
            @else
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="row-number-header">#</th>
                                <th>Campaign</th>
                                <th>Status</th>
                                <th>Progress</th>
                                <th class="numeric">Replies</th>
                                <th>Updated</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($metrics['recentCampaigns'] as $campaign)
                                <tr wire:key="recent-campaign-{{ $campaign->id }}">
                                    <td class="row-number-cell">{{ $loop->iteration }}</td>
                                    <td>
                                        <a href="{{ route('campaigns.show', $campaign) }}" class="cell-title record-link">{{ $campaign->name }}</a>
                                        <small>{{ $campaign->owner?->name ?? 'Unassigned owner' }}</small>
                                    </td>
                                    <td>
                                        <x-status-pill :tone="$campaign->statusTone()" :label="$campaign->statusLabel()" />
                                    </td>
                                    <td>
                                        <span class="mobile-label">Progress</span>
                                        <div class="progress"><span style="width: {{ $campaign->progressPercentage() }}%"></span></div>
                                        <small>{{ number_format($campaign->sent_count) }} of {{ number_format(max($campaign->total_recipients, $campaign->recipients_count)) }} sent</small>
                                    </td>
                                    <td class="numeric">
                                        <span class="mobile-label">Replies</span>
                                        <span class="text-strong">{{ number_format($campaign->responded_count) }}</span>
                                        <small>{{ $campaign->responseRate() }}%</small>
                                    </td>
                                    <td class="numeric">{{ $campaign->updated_at?->diffForHumans(short: true) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-panel>

        <div class="dashboard-side-stack">
            <x-panel title="Quick actions" description="Common outreach tasks." flush>
                <div class="quick-actions">
                    @can('campaigns.create')
                        <a href="{{ route('campaigns.create') }}" class="quick-action">
                            <span class="quick-action-icon"><x-icon name="campaigns" :size="15" /></span>
                            <span class="quick-action-copy">
                                <strong>Create campaign</strong>
                                <small>Plan a new outreach</small>
                            </span>
                        </a>
                    @endcan
                    @can('contacts.create')
                        <a href="{{ route('contacts.create') }}" class="quick-action">
                            <span class="quick-action-icon"><x-icon name="users" :size="15" /></span>
                            <span class="quick-action-copy">
                                <strong>Add contact</strong>
                                <small>Grow your audience</small>
                            </span>
                        </a>
                    @endcan
                    @can('responses.view')
                        <a href="{{ route('responses.index') }}" class="quick-action">
                            <span class="quick-action-icon"><x-icon name="reply" :size="15" /></span>
                            <span class="quick-action-copy">
                                <strong>Review replies</strong>
                                <small>{{ $stats['needs_review'] }} awaiting attention</small>
                            </span>
                        </a>
                    @endcan
                    @can('reports.view')
                        <a href="{{ route('reports.index') }}" class="quick-action">
                            <span class="quick-action-icon"><x-icon name="report" :size="15" /></span>
                            <span class="quick-action-copy">
                                <strong>Reports</strong>
                                <small>Daily &amp; weekly results</small>
                            </span>
                        </a>
                    @endcan
                </div>
            </x-panel>

            <x-panel title="Upcoming repeat emails" description="The next messages in the automated schedule." flush>
                <x-slot:actions>
                    <a href="{{ route('follow-ups.index') }}" class="button button-ghost button-small">View all</a>
                </x-slot:actions>

                @if ($metrics['dueFollowUps']->isEmpty())
                    <x-empty-state compact icon="check-circle" title="Nothing overdue" description="Scheduled repeat emails will appear here when they are due." />
                @else
                    <div>
                        @foreach ($metrics['dueFollowUps'] as $followUp)
                            <div class="due-item" wire:key="due-follow-up-{{ $followUp->id }}">
                                <div class="due-date">
                                    <strong>{{ $followUp->scheduled_for->timezone($metrics['timezone'])->format('j') }}</strong>
                                    <small>{{ $followUp->scheduled_for->timezone($metrics['timezone'])->format('M') }}</small>
                                </div>
                                <div class="due-copy">
                                    <strong>{{ $followUp->contact?->full_name ?? 'Contact removed' }}</strong>
                                    <small>{{ $followUp->campaign?->name }} · Step {{ $followUp->sequence }} · {{ $followUp->scheduled_for->timezone($metrics['timezone'])->format('D, H:i') }}</small>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>
        </div>
    </div>
</div>
