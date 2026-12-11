<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Email preferences · ITES</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <style>
        :root { --navy:#123b5d; --blue:#2563eb; --teal:#14b8a6; --ink:#172033; --muted:#64748b; --line:#e2e8f0; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:grid; place-items:center; padding:24px; background:#f1f5f9; color:var(--ink); font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; font-size:14px; line-height:1.6; }
        .card { width:min(520px,100%); border:1px solid var(--line); border-radius:14px; background:#fff; box-shadow:0 18px 50px rgba(15,23,42,.08); overflow:hidden; }
        .head { padding:22px 26px; border-bottom:1px solid var(--line); background:linear-gradient(120deg,#f8fbff,#fff); }
        .brand { display:flex; align-items:center; gap:10px; color:var(--navy); font-weight:800; font-size:16px; letter-spacing:-.4px; }
        .brand em { color:var(--blue); font-style:normal; font-weight:500; }
        .body { padding:26px; }
        h1 { margin:0 0 8px; font-size:22px; letter-spacing:-.6px; line-height:1.25; }
        p { margin:0 0 14px; color:var(--muted); font-size:13px; }
        .note { padding:12px 14px; border:1px solid #dbeafe; border-radius:8px; background:#f8fbff; color:#3d5f84; font-size:12px; margin:16px 0; }
        .success { padding:14px; border:1px solid #c7f0df; border-radius:9px; background:#f3fdf8; color:#126a50; font-size:13px; }
        .actions { display:flex; gap:8px; flex-wrap:wrap; margin-top:20px; }
        button, a.button { display:inline-flex; align-items:center; justify-content:center; min-height:40px; padding:9px 16px; border-radius:8px; border:1px solid transparent; font:inherit; font-size:12px; font-weight:650; cursor:pointer; text-decoration:none; }
        .primary { background:var(--navy); color:#fff; border-color:var(--navy); }
        .secondary { background:#fff; color:#43536a; border-color:var(--line); }
        .muted { color:#94a3b8; font-size:11px; }
        .footer { padding:16px 26px; border-top:1px solid var(--line); background:#fcfdff; color:#94a3b8; font-size:10.5px; }
    </style>
</head>
<body>
    <main class="card">
        <header class="head">
            <div class="brand">
                <img src="{{ asset('images/ites-reach-mark.svg') }}" width="34" height="34" alt="">
                ITES <em>Reach</em>
            </div>
        </header>

        <div class="body">
            @if ($confirmed)
                <h1>You have been unsubscribed</h1>
                <div class="success">
                    <strong>{{ $contact?->email ?? 'This address' }}</strong> has been added to the ITES suppression list.
                    You will not receive further outreach emails from any ITES campaign.
                </div>
                <p style="margin-top:16px;">Any pending follow-up emails for this address have been cancelled. This does not affect replies to messages you send us directly.</p>
                <p class="muted">If this was a mistake, contact the ITES outreach team at {{ config('mail.from.address') }} and we can review your preferences.</p>
            @else
                <h1>Manage your email preferences</h1>
                <p>
                    {{ $contact?->full_name ? $contact->full_name.', ' : '' }}ITES sent you an email
                    @if ($campaign) regarding <strong>{{ $campaign->name }}</strong>@endif.
                    You can unsubscribe from further outreach at any time.
                </p>
                <div class="note">
                    Unsubscribing removes <strong>{{ $contact?->email ?? 'this address' }}</strong> from all future ITES outreach emails, not just this campaign.
                </div>
                <form method="POST" action="{{ route('unsubscribe.confirm', ['token' => $member->unsubscribe_token]) }}">
                    @csrf
                    <div class="actions">
                        <button type="submit" class="primary">Unsubscribe from outreach</button>
                        <a href="{{ url('/') }}" class="button secondary">Keep my subscription</a>
                    </div>
                </form>
            @endif
        </div>

        <footer class="footer">
            Information Technology &amp; Engineering Services · ITES Reach
        </footer>
    </main>
</body>
</html>
