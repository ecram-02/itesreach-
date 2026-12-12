@php
    $stats = $metrics['stats'];
    $firstName = str(auth()->user()->name)->explode(' ')->first();
    $activityIcons = [
        'email_sent' => ['send', 'blue'],
        'follow_up_sent' => ['repeat', 'purple'],
        'response_received' => ['reply', 'teal'],
        'bounce_detected' => ['alert-triangle', 'red'],
        'unsubscribe' => ['shield', 'muted'],
        'manual_action' => ['edit', 'navy'],
        'note' => ['file', 'muted'],
    ];
@endphp

<div>
    <x-breadcrumbs :items="[['label' => 'Dashboard']]" />

    <section class="dashboard-welcome">
        <div class="dashboard-welcome-copy">
            <p class="dashboard-date">{{ now($metrics['timezone'])->format('l, j F Y') }} · {{ $metrics['timezone'] }}</p>
            <h1>{{ $greeting }}, {{ $firstName }}.</h1>
            <p>
                @if ($stats['active_campaigns'] > 0 || $stats['due_follow_ups'] > 0)
                    You have {{ $stats['active_campaigns'] }} active {{ Str::plural('campaign', $stats['active_campaigns']) }}
                    and {{ $stats['due_follow_ups'] }} {{ Str::plural('repeat email', $stats['due_follow_ups']) }} due.
                    Here is how outreach is moving over the last 30 days.
                @else
                    Your outreach workspace is ready. Create a campaign or add contacts to begin tracking meaningful conversations.
                @endif
            </p>
        </div>
        <div class="dashboard-welcome-actions">
            @can('campaigns.create')
                <a href="{{ route('campaigns.create') }}" class="button button-primary">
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

    <div class="stat-grid">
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
            :caption="'of '.number_format($stats['total_contacts']).' contacts in your workspace'"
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
                <span class="badge badge-blue">{{ $stats['response_rate'] }}% reply rate</span>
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

    <div class="content-grid section-spaced">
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

        <x-panel title="Recent activity" description="What has happened across your outreach." flush>
            <x-slot:actions>
                <x-icon name="activity" :size="15" style="color:#94a3b8;" />
            </x-slot:actions>

            @if ($metrics['recentActivity']->isEmpty())
                <x-empty-state compact icon="activity" title="No activity recorded" description="Sends, replies and repeat emails will be listed here as they happen." />
            @else
                <div class="activity-list">
                    @foreach ($metrics['recentActivity'] as $activity)
                        @php
                            [$icon, $tone] = $activityIcons[$activity->type] ?? ['activity', 'navy'];
                        @endphp
                        <div class="activity-row" wire:key="activity-{{ $activity->id }}">
                            <span class="stat-icon stat-icon-{{ $tone }}" style="width:29px;height:29px;flex-basis:29px;border-radius:7px;">
                                <x-icon :name="$icon" :size="13" />
                            </span>
                            <div class="activity-copy">
                                <strong>{{ $activity->contact?->full_name ?? $activity->campaign?->name ?? 'System activity' }}</strong>
                                <p>{{ $activity->description }}</p>
                                <small>{{ $activity->created_at?->diffForHumans(short: true) }} · {{ $activity->actor?->name ?? 'Automation' }}</small>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-panel>
    </div>
</div>
