<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px; color: #172033; font-family: DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.55; }
        .head { border-bottom: 2px solid #123b5d; padding-bottom: 14px; margin-bottom: 22px; }
        .brand { color: #2563eb; font-size: 10px; font-weight: bold; letter-spacing: .12em; text-transform: uppercase; }
        h1 { margin: 5px 0 4px; color: #123b5d; font-size: 22px; }
        .period { color: #64748b; font-size: 11px; }
        .meta { margin-top: 6px; color: #94a3b8; font-size: 9px; }
        h2 { margin: 24px 0 8px; color: #123b5d; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { padding: 7px 8px; border-bottom: 1px solid #cbd5e1; background: #f1f5f9; color: #475569; font-size: 9px; text-align: left; text-transform: uppercase; letter-spacing: .04em; }
        td { padding: 7px 8px; border-bottom: 1px solid #eef2f7; font-size: 10px; }
        .numeric { text-align: right; }
        .stat-grid { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px; }
        .stat-grid td { width: 25%; padding: 11px 12px; border: 1px solid #e2e8f0; border-radius: 7px; background: #fbfdff; }
        .stat-label { display: block; color: #64748b; font-size: 8.5px; text-transform: uppercase; letter-spacing: .05em; }
        .stat-value { display: block; margin-top: 3px; color: #123b5d; font-size: 18px; font-weight: bold; }
        .stat-caption { display: block; margin-top: 2px; color: #94a3b8; font-size: 8px; }
        .foot { margin-top: 26px; padding-top: 10px; border-top: 1px solid #e2e8f0; color: #94a3b8; font-size: 8px; }
        .muted { color: #94a3b8; }
    </style>
</head>
<body>
    <div class="head">
        <div class="brand">ITES Reach · Information Technology &amp; Engineering Services</div>
        <h1>{{ $title }}</h1>
        <div class="period">{{ $period }}</div>
        <div class="meta">
            Timezone: {{ $report->timezone }}
            · Generated: {{ $report->generated_at?->format('j M Y, H:i') }}
            · By: {{ $report->generator?->name ?? 'System' }}
            @if (isset($report->version))
                · Version {{ $report->version }}
            @endif
        </div>
    </div>

    @php $summary = $report->summary; @endphp

    <table class="stat-grid">
        <tr>
            <td>
                <span class="stat-label">Emails sent</span>
                <span class="stat-value">{{ number_format($summary['sent'] ?? 0) }}</span>
                <span class="stat-caption">{{ number_format($summary['initial_sent'] ?? 0) }} initial · {{ number_format($summary['follow_ups_sent'] ?? 0) }} repeat emails</span>
            </td>
            <td>
                <span class="stat-label">Replies</span>
                <span class="stat-value">{{ number_format($summary['replies'] ?? 0) }}</span>
                <span class="stat-caption">{{ $summary['response_rate'] ?? 0 }}% response rate</span>
            </td>
            <td>
                <span class="stat-label">Bounces</span>
                <span class="stat-value">{{ number_format($summary['bounces'] ?? 0) }}</span>
                <span class="stat-caption">{{ number_format($summary['failed'] ?? 0) }} failed sends</span>
            </td>
            <td>
                <span class="stat-label">Unsubscribes</span>
                <span class="stat-value">{{ number_format($summary['unsubscribed'] ?? 0) }}</span>
                <span class="stat-caption">{{ number_format($summary['new_contacts'] ?? 0) }} new contacts</span>
            </td>
        </tr>
    </table>

    <h2>Campaign performance</h2>

    @if (empty($summary['campaigns']))
        <p class="muted">No campaign messages were recorded in this period.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Campaign</th>
                    <th>Status</th>
                    <th class="numeric">Sent</th>
                    <th class="numeric">Replies</th>
                    <th class="numeric">Response rate</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary['campaigns'] as $campaign)
                    <tr>
                        <td>{{ $campaign['name'] }}</td>
                        <td>{{ $campaign['status'] }}</td>
                        <td class="numeric">{{ number_format($campaign['sent']) }}</td>
                        <td class="numeric">{{ number_format($campaign['replies']) }}</td>
                        <td class="numeric">{{ $campaign['response_rate'] }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($summary['top_contacts']))
        <h2>Most active contacts</h2>
        <table>
            <thead>
                <tr><th>Contact</th><th>Email</th><th class="numeric">Emails received</th></tr>
            </thead>
            <tbody>
                @foreach ($summary['top_contacts'] as $contact)
                    <tr>
                        <td>{{ $contact['name'] ?? 'Deleted contact' }}</td>
                        <td>{{ $contact['email'] ?? '—' }}</td>
                        <td class="numeric">{{ number_format($contact['sent']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="muted" style="margin-top: 16px;">
        {{ number_format($summary['needs_review'] ?? 0) }} replies in this period needed review. Figures are calculated from stored message records only.
    </p>

    <div class="foot">
        ITES Reach · Generated from verified platform records · {{ now()->format('j M Y, H:i') }}
    </div>
</body>
</html>
