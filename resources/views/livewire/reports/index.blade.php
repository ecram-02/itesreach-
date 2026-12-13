<div>
    <x-page-header
        eyebrow="Insights"
        title="Reports"
        description="Live campaign activity is read from the system immediately. Saved daily and weekly reports are frozen snapshots for closed periods; weekly reporting covers Monday 00:00 to the Friday cutoff (13:00 by default) in the application timezone."
    >
        <x-slot:actions>
            @can('reports.generate')
                @if ($tab === 'daily')
                    <button type="button" class="button button-primary" wire:click="generateDaily" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="generateDaily" class="inline">
                            <x-icon name="report" :size="14" />
                            Generate daily report
                        </span>
                        <span wire:loading wire:target="generateDaily" class="inline"><span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span> Generating…</span>
                    </button>
                @else
                    <button type="button" class="button button-primary" wire:click="generateWeekly" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="generateWeekly" class="inline">
                            <x-icon name="report" :size="14" />
                            Generate weekly report
                        </span>
                        <span wire:loading wire:target="generateWeekly" class="inline"><span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span> Generating…</span>
                    </button>
                @endif
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-panel
        title="Live campaign performance"
        description="These figures come straight from campaigns, sent messages and received replies. They update as work happens and are not limited to a closed reporting period. Use the saved reports below for a fixed daily or weekly snapshot."
        class="section-spaced"
    >
        <x-slot:actions>
            <span class="counter">Live at {{ $liveAsOf->format('H:i') }} · {{ $timezone }}</span>
        </x-slot:actions>

        <div class="stat-grid stat-grid-compact" style="margin-bottom: 16px;">
            <x-stat-card label="Sent today" :value="number_format($today['sent'] ?? 0)" icon="send" tone="teal" :caption="number_format($today['initial_sent'] ?? 0).' initial · '.number_format($today['follow_ups_sent'] ?? 0).' repeat emails'" />
            <x-stat-card label="Replies today" :value="number_format($today['replies'] ?? 0)" icon="reply" tone="green" :caption="($today['response_rate'] ?? 0).'% response rate today'" />
            <x-stat-card label="Needs review" :value="number_format($today['needs_review'] ?? 0)" icon="alert-triangle" tone="orange" caption="replies received today" />
            <x-stat-card label="Next email" :value="$nextSends->isNotEmpty() ? $nextSends->first()->scheduled_for->timezone($timezone)->format('D H:i') : 'None'" icon="clock" tone="navy" :caption="$nextSends->isNotEmpty() ? 'to '.($nextSends->first()->contact?->full_name ?? 'a recipient') : 'no repeat emails scheduled'" />
        </div>

        @if ($nextSends->isNotEmpty())
            <div class="form-note" style="margin-bottom: 14px; align-items: flex-start;">
                <x-icon name="calendar" :size="14" />
                <span>
                    <strong>Next scheduled email:</strong>
                    {{ $nextSends->first()->scheduled_for->timezone($timezone)->format('l, j M Y \a\t H:i') }}
                    to {{ $nextSends->first()->contact?->full_name ?? 'a recipient' }}
                    @if ($nextSends->first()->campaign)
                        · {{ $nextSends->first()->campaign->name }}
                    @endif
                    @if ($nextSends->first()->step?->template)
                        · {{ $nextSends->first()->step->template->name }}
                    @else
                        · Same as campaign
                    @endif
                </span>
            </div>
        @endif

        @if (empty($liveCampaigns))
            <x-empty-state compact icon="campaigns" title="No campaigns yet" description="Campaign activity will appear here as soon as a campaign is created." />
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="row-number-header">#</th>
                            <th>Campaign</th>
                            <th>Status</th>
                            <th class="numeric">Sent</th>
                            <th>Engagement</th>
                            <th class="numeric">Replied</th>
                            <th class="numeric">Awaiting</th>
                            <th>Next email</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($liveCampaigns as $row)
                            <tr wire:key="live-campaign-{{ $row['campaign_id'] }}">
                                <td class="row-number-cell">{{ $loop->iteration }}</td>
                                <td>
                                    <a href="{{ route('campaigns.show', $row['slug']) }}" class="cell-title record-link">{{ $row['name'] }}</a>
                                    <small class="cell-subtitle">{{ $row['subject'] }}</small>
                                </td>
                                <td><x-status-pill :tone="$row['status_tone']" :label="$row['status']" /></td>
                                <td class="numeric"><span class="mobile-label">Sent</span>{{ number_format($row['sent']) }}</td>
                                <td>
                                    <span class="tracking-flags">
                                        @if ($row['sent'] > 0)
                                            <span class="badge badge-blue">{{ number_format($row['opened']) }} opened</span>
                                            <span class="badge badge-teal">{{ number_format($row['clicked']) }} clicked</span>
                                            @if ($row['bounced'] > 0)
                                                <span class="badge badge-red">{{ number_format($row['bounced']) }} bounced</span>
                                            @endif
                                        @else
                                            <span class="muted-small">Not sent</span>
                                        @endif
                                    </span>
                                </td>
                                <td class="numeric">
                                    <span class="mobile-label">Replied</span>
                                    {{ number_format($row['responded']) }}
                                    <small>{{ $row['response_rate'] }}%</small>
                                </td>
                                <td class="numeric"><span class="mobile-label">Awaiting</span>{{ number_format($row['awaiting']) }}</td>
                                <td class="numeric mobile-show">
                                    <span class="mobile-label">Next email</span>
                                    {{ $row['next_send_at']?->timezone($timezone)->format('j M, H:i') ?? '—' }}
                                </td>
                                <td class="row-actions">
                                    <div class="action-group" style="justify-content: flex-end;">
                                        <a href="{{ route('campaigns.show', $row['slug']) }}" class="button button-ghost button-small">Open</a>
                                        <a href="{{ route('reports.campaign.pdf', $row['slug']) }}" class="button button-ghost button-small button-icon" aria-label="Download PDF report for {{ $row['name'] }}">
                                            <x-icon name="download" :size="13" />
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>

    <div class="tabs" style="margin-bottom: 16px;">
        <button type="button" class="tab {{ $tab === 'weekly' ? 'is-active' : '' }}" wire:click="setTab('weekly')">
            Weekly reports
        </button>
        <button type="button" class="tab {{ $tab === 'daily' ? 'is-active' : '' }}" wire:click="setTab('daily')">
            Daily reports
        </button>
    </div>

    @if ($tab === 'daily')
        <x-panel title="Generate a daily report" description="Reports use stored message records for a single day in {{ $timezone }}. A daily report must be generated after the day has ended." class="section-spaced">
            <div class="filter-bar" style="border:0; padding:0; background:transparent;">
                <div class="filter-field">
                    <label for="daily-date">Report date</label>
                    <input id="daily-date" type="date" class="form-control" wire:model="dailyDate" max="{{ now($timezone)->toDateString() }}">
                </div>
                @can('reports.generate')
                    <div class="filter-actions" style="align-self: flex-end;">
                        <button type="button" class="button button-primary button-small" wire:click="generateDaily" wire:loading.attr="disabled">Generate</button>
                    </div>
                @endcan
            </div>
            @error('dailyDate') <p class="field-error">{{ $message }}</p> @enderror
        </x-panel>

        <x-panel flush class="section-spaced">
            @if ($daily->isEmpty())
                <x-empty-state icon="report" title="No daily reports yet" description="Generate a report for yesterday, or let the scheduler create it automatically once daily reporting is enabled." />
            @else
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="row-number-header">#</th>
                                <th>Report date</th>
                                <th class="numeric">Sent</th>
                                <th class="numeric">Replies</th>
                                <th class="numeric">Rate</th>
                                <th class="numeric">Bounces</th>
                                <th>Generated</th>
                                <th class="row-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daily as $report)
                                <tr wire:key="daily-report-{{ $report->id }}">
                                    <td class="row-number-cell">{{ $loop->iteration }}</td>
                                    <td>
                                        <span class="cell-title">{{ $report->report_date->format('l, j M Y') }}</span>
                                        <small>{{ $report->timezone }}</small>
                                    </td>
                                    <td class="numeric"><span class="mobile-label">Sent</span>{{ number_format($report->summary['sent'] ?? 0) }}</td>
                                    <td class="numeric"><span class="mobile-label">Replies</span>{{ number_format($report->summary['replies'] ?? 0) }}</td>
                                    <td class="numeric"><span class="mobile-label">Response rate</span>{{ $report->summary['response_rate'] ?? 0 }}%</td>
                                    <td class="numeric">{{ number_format($report->summary['bounces'] ?? 0) }}</td>
                                    <td class="numeric">
                                        {{ $report->generated_at?->format('j M Y, H:i') }}
                                        <small>{{ $report->generator?->name ?? 'System' }}</small>
                                    </td>
                                    <td class="row-actions">
                                        <div class="action-group" style="justify-content: flex-end;">
                                            <button type="button" class="button button-ghost button-small" wire:click="openViewer('daily', {{ $report->id }})">View</button>
                                            @can('reports.export')
                                                <a href="{{ route('reports.daily.pdf', $report) }}" class="button button-ghost button-small button-icon" aria-label="Download PDF"><x-icon name="download" :size="13" /></a>
                                                <a href="{{ route('reports.daily.excel', $report) }}" class="button button-ghost button-small" aria-label="Download Excel">XLSX</a>
                                            @endcan
                                            @can('reports.regenerate')
                                                <x-confirm-button action="regenerateDaily" :params="$report->id" title="Regenerate this daily report?" message="The report summary and line items will be replaced with current stored data for that date." confirm-label="Regenerate" icon="repeat" class="button button-ghost button-small">Regenerate</x-confirm-button>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pagination-wrapper">
                    {{ $daily->links() }}
                </div>
            @endif
        </x-panel>
    @else
        <x-panel flush>
            <div class="table-toolbar">
                <div class="table-toolbar-left">
                    <span class="counter">Weekly period: Monday 00:00 – Friday cutoff, {{ $timezone }}</span>
                </div>
                <div class="table-toolbar-right">
                    <span class="counter"><strong>{{ $weekly->total() }}</strong> report versions</span>
                </div>
            </div>

            @if ($weekly->isEmpty())
                <x-empty-state icon="report" title="No weekly reports yet" description="The weekly report is generated on Friday after the cutoff. An administrator can also generate the most recently completed period manually." />
            @else
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="row-number-header">#</th>
                                <th>Week beginning</th>
                                <th>Period</th>
                                <th class="numeric">Sent</th>
                                <th class="numeric">Replies</th>
                                <th class="numeric">Rate</th>
                                <th>Version</th>
                                <th class="row-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($weekly as $report)
                                <tr wire:key="weekly-report-{{ $report->id }}">
                                    <td class="row-number-cell">{{ $loop->iteration }}</td>
                                    <td>
                                        <span class="cell-title">{{ $report->week_start->format('j M Y') }}</span>
                                        <small>{{ $report->generated_at?->format('j M Y, H:i') }}</small>
                                    </td>
                                    <td class="numeric" style="white-space: normal;">
                                        {{ $report->period_start_at->setTimezone($report->timezone)->format('D j M, H:i') }}
                                        –
                                        {{ $report->period_end_at->setTimezone($report->timezone)->format('D j M, H:i') }}
                                    </td>
                                    <td class="numeric"><span class="mobile-label">Sent</span>{{ number_format($report->summary['sent'] ?? 0) }}</td>
                                    <td class="numeric"><span class="mobile-label">Replies</span>{{ number_format($report->summary['replies'] ?? 0) }}</td>
                                    <td class="numeric"><span class="mobile-label">Response rate</span>{{ $report->summary['response_rate'] ?? 0 }}%</td>
                                    <td>
                                        <span class="badge {{ $report->is_current ? 'badge-blue' : '' }}">v{{ $report->version }}</span>
                                        @if ($report->is_current)
                                            <small>Current</small>
                                        @endif
                                    </td>
                                    <td class="row-actions">
                                        <div class="action-group" style="justify-content: flex-end;">
                                            <button type="button" class="button button-ghost button-small" wire:click="openViewer('weekly', {{ $report->id }})">View</button>
                                            @can('reports.export')
                                                <a href="{{ route('reports.weekly.pdf', $report) }}" class="button button-ghost button-small button-icon" aria-label="Download PDF"><x-icon name="download" :size="13" /></a>
                                                <a href="{{ route('reports.weekly.excel', $report) }}" class="button button-ghost button-small" aria-label="Download Excel">XLSX</a>
                                            @endcan
                                            @can('reports.regenerate')
                                                <x-confirm-button action="regenerateWeekly" :params="$report->id" title="Create a new report version?" message="A new version is generated from current stored records for the same Monday–Friday period. The existing version remains available." confirm-label="Create new version" icon="repeat" class="button button-ghost button-small">New version</x-confirm-button>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pagination-wrapper">
                    {{ $weekly->links() }}
                </div>
            @endif
        </x-panel>
    @endif

    <x-modal :show="$showViewer" close="closeViewer" :title="$viewerType === 'daily' ? 'Daily report' : 'Weekly report'" description="Counts are calculated from stored message records for the stated period." size="wide">
        @if ($viewer)
            @php
                $summary = $viewer->summary;
                $periodLabel = $viewerType === 'daily'
                    ? $viewer->report_date->format('l, j M Y')
                    : $viewer->period_start_at->setTimezone($viewer->timezone)->format('D j M, H:i').' – '.$viewer->period_end_at->setTimezone($viewer->timezone)->format('D j M, H:i');
            @endphp

            <div class="inline" style="justify-content: space-between; width: 100%; flex-wrap: wrap; margin-bottom: 12px;">
                <div>
                    <strong style="font-size: 13px; color: var(--ink);">{{ $periodLabel }}</strong>
                    <p class="muted-small" style="margin: 2px 0 0;">{{ $viewer->timezone }} · generated {{ $viewer->generated_at?->format('j M Y, H:i') }} by {{ $viewer->generator?->name ?? 'System' }}</p>
                </div>
                @if ($viewerType === 'weekly')
                    <span class="badge badge-blue">Version {{ $viewer->version }}{{ $viewer->is_current ? ' · current' : '' }}</span>
                @endif
            </div>

            <div class="stat-grid stat-grid-compact" style="margin-bottom: 16px;">
                <x-stat-card label="Emails sent" :value="number_format($summary['sent'] ?? 0)" icon="send" tone="teal" :caption="number_format($summary['initial_sent'] ?? 0).' initial · '.number_format($summary['follow_ups_sent'] ?? 0).' repeat emails'" />
                <x-stat-card label="Replies" :value="number_format($summary['replies'] ?? 0)" icon="reply" tone="green" :caption="($summary['response_rate'] ?? 0).'% response rate'" />
                <x-stat-card label="Bounces" :value="number_format($summary['bounces'] ?? 0)" icon="alert-triangle" tone="red" :caption="number_format($summary['failed'] ?? 0).' failed sends'" />
                <x-stat-card label="Unsubscribes" :value="number_format($summary['unsubscribed'] ?? 0)" icon="shield" tone="navy" :caption="number_format($summary['new_contacts'] ?? 0).' new contacts'" />
            </div>

            <h3 class="form-section-title">Campaign performance</h3>
            @if (empty($summary['campaigns']))
                <p class="muted-small">No campaign messages were recorded in this period.</p>
            @else
                <div class="table-wrap" style="border:1px solid var(--line); border-radius:8px;">
                    <table class="data-table" data-no-normalize>
                        <thead><tr><th>Campaign</th><th>Status</th><th class="numeric">Sent</th><th class="numeric">Replies</th><th class="numeric">Rate</th></tr></thead>
                        <tbody>
                            @foreach ($summary['campaigns'] as $row)
                                <tr>
                                    <td><span class="cell-title">{{ $row['name'] }}</span></td>
                                    <td class="mobile-show"><span class="mobile-label">Status</span>{{ $row['status'] }}</td>
                                    <td class="numeric mobile-show"><span class="mobile-label">Sent</span>{{ number_format($row['sent']) }}</td>
                                    <td class="numeric mobile-show"><span class="mobile-label">Replies</span>{{ number_format($row['replies']) }}</td>
                                    <td class="numeric mobile-show"><span class="mobile-label">Response rate</span>{{ $row['response_rate'] }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (! empty($summary['top_contacts']))
                <h3 class="form-section-title" style="margin-top: 16px;">Most active contacts</h3>
                <div class="table-wrap" style="border:1px solid var(--line); border-radius:8px;">
                    <table class="data-table" data-no-normalize>
                        <thead><tr><th>Contact</th><th>Email</th><th class="numeric">Emails received</th></tr></thead>
                        <tbody>
                            @foreach ($summary['top_contacts'] as $row)
                                <tr>
                                    <td>{{ $row['name'] ?? 'Deleted contact' }}</td>
                                    <td class="mobile-show"><span class="mobile-label">Email</span>{{ $row['email'] ?? '—' }}</td>
                                    <td class="numeric mobile-show"><span class="mobile-label">Emails received</span>{{ number_format($row['sent']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <p class="muted-small" style="margin-top: 12px;">
                {{ number_format($summary['needs_review'] ?? 0) }} replies in this period still need review. Report counts are not adjusted for unverified replies.
            </p>
        @endif

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeViewer">Close</button>
            @if ($viewer)
                @can('reports.export')
                    <a href="{{ $viewerType === 'daily' ? route('reports.daily.pdf', $viewer) : route('reports.weekly.pdf', $viewer) }}" class="button button-secondary">
                        <x-icon name="download" :size="14" />
                        PDF
                    </a>
                    <a href="{{ $viewerType === 'daily' ? route('reports.daily.excel', $viewer) : route('reports.weekly.excel', $viewer) }}" class="button button-primary">
                        <x-icon name="download" :size="14" />
                        Excel
                    </a>
                @endcan
            @endif
        </x-slot:footer>
    </x-modal>
</div>
