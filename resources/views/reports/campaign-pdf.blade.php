<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Campaign report · {{ $campaign->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 30px; color: #172033; font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.5; }
        .head { border-bottom: 2px solid #123b5d; padding-bottom: 12px; margin-bottom: 18px; }
        .brand { color: #2563eb; font-size: 9px; font-weight: bold; letter-spacing: .12em; text-transform: uppercase; }
        h1 { margin: 4px 0 3px; color: #123b5d; font-size: 20px; }
        .subject { color: #475569; font-size: 11px; }
        .meta { margin-top: 5px; color: #94a3b8; font-size: 8.5px; }
        h2 { margin: 18px 0 7px; color: #123b5d; font-size: 12px; }
        .stat-grid { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 6px; }
        .stat-grid td { width: 12.5%; padding: 9px 10px; border: 1px solid #e2e8f0; border-radius: 4px; background: #f8fafc; }
        .stat-label { display: block; color: #64748b; font-size: 7.5px; font-weight: bold; letter-spacing: .05em; text-transform: uppercase; }
        .stat-value { display: block; margin-top: 2px; color: #123b5d; font-size: 17px; font-weight: bold; }
        table.recipients { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.recipients th { padding: 6px 7px; border-bottom: 1px solid #cbd5e1; background: #f1f5f9; color: #475569; font-size: 8px; text-align: left; text-transform: uppercase; letter-spacing: .04em; }
        table.recipients td { padding: 6px 7px; border-bottom: 1px solid #eef2f7; font-size: 9px; vertical-align: top; }
        .numeric { text-align: right; }
        .status { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 8px; font-weight: bold; }
        .status-responded { background: #e9f8f1; color: #0f7a56; }
        .status-awaiting { background: #eff6ff; color: #1d4ed8; }
        .status-pending { background: #f1f5f9; color: #64748b; }
        .status-problem { background: #fff1f0; color: #b42318; }
        .reply-text { color: #334155; line-height: 1.45; }
        .muted { color: #64748b; }
        .next-send { margin-top: 6px; color: #334155; font-size: 9px; }
        .footer { margin-top: 18px; padding-top: 10px; border-top: 1px solid #e2e8f0; color: #94a3b8; font-size: 8px; }
    </style>
</head>
<body>
    <div class="head">
        <div class="brand">ITES Reach · Campaign report</div>
        <h1>{{ $campaign->name }}</h1>
        <div class="subject">{{ $campaign->subject }}</div>
        <div class="meta">
            Status: {{ $campaign->statusLabel() }}
            · Created by: {{ $campaign->creator?->name ?? $campaign->owner?->name ?? 'Unknown' }}
            · Created: {{ $campaign->created_at?->timezone($timezone)->format('j M Y, H:i') ?? '—' }}
            · Owner: {{ $campaign->owner?->name ?? 'Unassigned' }}
            · Sender: {{ $campaign->emailAccount?->email ?? 'Not set' }}
        </div>
        <div class="meta">
            Audience: {{ number_format($campaign->campaignContacts()->count()) }} contacts
            · Launched: {{ $campaign->launched_at?->timezone($timezone)->format('j M Y, H:i') ?? 'Not launched' }}
            · Repeat emails sent: {{ number_format($summary['repeat_sent']) }}
            · Generated {{ $generatedAt->format('l, j M Y \a\t H:i') }} ({{ $timezone }})
        </div>
        <div class="next-send">
            @if ($nextSend)
                Next repeat email: <strong>{{ $nextSend->scheduled_for->timezone($timezone)->format('l, j M Y \a\t H:i') }}</strong>
                to {{ $nextSend->contact?->full_name ?? 'a recipient' }}
            @else
                Next repeat email: <strong>none scheduled</strong>
            @endif
        </div>
    </div>

    <table class="stat-grid">
        <tr>
            <td><span class="stat-label">Recipients</span><span class="stat-value">{{ number_format($summary['recipients']) }}</span></td>
            <td><span class="stat-label">Delivered</span><span class="stat-value">{{ number_format($summary['delivered']) }}</span></td>
            <td><span class="stat-label">Opened</span><span class="stat-value">{{ number_format($summary['opened']) }}</span></td>
            <td><span class="stat-label">Clicked</span><span class="stat-value">{{ number_format($summary['clicked']) }}</span></td>
            <td><span class="stat-label">Responded</span><span class="stat-value">{{ number_format($summary['responded']) }}</span></td>
            <td><span class="stat-label">No response</span><span class="stat-value">{{ number_format($summary['no_response']) }}</span></td>
            <td><span class="stat-label">Bounced / failed</span><span class="stat-value">{{ number_format($summary['bounced']) }}</span></td>
            <td><span class="stat-label">Unsubscribed</span><span class="stat-value">{{ number_format($summary['unsubscribed']) }}</span></td>
        </tr>
    </table>

    <h2>Recipient responses</h2>
    @if ($recipients->isEmpty())
        <p class="muted">No recipients have been added to this campaign.</p>
    @else
        <table class="recipients">
            <thead>
                <tr>
                    <th>Contact</th>
                    <th>Email address</th>
                    <th>Response status</th>
                    <th>Their response</th>
                    <th>Initial email</th>
                    <th class="numeric">Replies</th>
                    <th>Last reply</th>
                    <th>Next email</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($recipients as $row)
                    <tr>
                        <td>
                            <strong>{{ $row['name'] }}</strong>
                            @if ($row['position'])
                                <div class="muted">{{ $row['position'] }}</div>
                            @endif
                        </td>
                        <td>{{ $row['email'] }}</td>
                        <td>
                            <span class="status {{ match ($row['status']) {
                                'Responded' => 'status-responded',
                                'No response' => 'status-awaiting',
                                'Not sent yet' => 'status-pending',
                                default => 'status-problem',
                            } }}">{{ $row['status'] }}</span>
                        </td>
                        <td class="reply-text">{{ $row['last_reply_text'] ?: '—' }}</td>
                        <td>
                            {{ $row['initial_sent_at']?->timezone($timezone)->format('j M Y, H:i') ?? '—' }}
                        </td>
                        <td class="numeric">{{ number_format($row['reply_count']) }}</td>
                        <td>
                            {{ $row['last_reply_at']?->timezone($timezone)->format('j M Y, H:i') ?? '—' }}
                        </td>
                        <td>
                            {{ $row['next_send_at']?->timezone($timezone)->format('j M Y, H:i') ?? '—' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        Responded means a stored reply matched to this campaign. “No response” means the initial email was sent successfully but no matching reply has been received.
        Figures are taken from stored message records, not queue attempts. Suppressed, bounced and unsubscribed recipients are excluded from future sends.
    </div>
</body>
</html>
