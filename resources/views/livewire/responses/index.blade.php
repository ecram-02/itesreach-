<div>
    <x-page-header
        eyebrow="Engagement"
        title="Responses"
        description="Replies from campaign recipients. Matched replies stop follow-ups for that campaign only; ambiguous replies stay here until a person reviews them. Unrelated inbox mail is ignored."
    />

    <div class="tabs" style="margin-bottom: 16px;">
        <a href="{{ route('responses.index') }}" class="tab {{ $filter === '' ? 'is-active' : '' }}">
            All replies <span class="tab-count">{{ $counts['all'] }}</span>
        </a>
        <button type="button" class="tab {{ $filter === 'review' ? 'is-active' : '' }}" wire:click="$set('filter', 'review')">
            Needs review <span class="tab-count">{{ $counts['review'] }}</span>
        </button>
        <button type="button" class="tab {{ $filter === 'matched' ? 'is-active' : '' }}" wire:click="$set('filter', 'matched')">
            Matched <span class="tab-count">{{ $counts['matched'] }}</span>
        </button>
        <button type="button" class="tab {{ $filter === 'auto_reply' ? 'is-active' : '' }}" wire:click="$set('filter', 'auto_reply')">
            Auto-replies
        </button>
    </div>

    @if ($counts['review'] > 0 && $filter !== 'review')
        <div class="alert alert-warning">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>{{ $counts['review'] }} {{ Str::plural('reply', $counts['review']) }} need review.</strong>
                These messages could not be matched confidently. Reviewing them prevents follow-ups from being sent to someone who has already responded.
                <button type="button" class="link-button" wire:click="$set('filter', 'review')">Review now</button>.
            </div>
        </div>
    @endif

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search sender, subject or snippet…" aria-label="Search responses">
                </label>
            </div>
            <div class="table-toolbar-right">
                <span class="counter">Showing <strong>{{ $messages->total() }}</strong> {{ Str::plural('reply', $messages->total()) }}</span>
            </div>
        </div>

        @if ($messages->isEmpty())
            <x-empty-state
                icon="reply"
                :title="$filter === 'review' ? 'No replies need review' : 'No replies yet'"
                :description="$filter === 'review' ? 'Every detected reply has been matched or reviewed.' : 'When contacts reply to campaign emails, IMAP synchronisation records them here and links them to the right campaign where possible.'"
            />
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>From</th>
                            <th>Subject</th>
                            <th>Campaign</th>
                            <th>Received</th>
                            <th>Status</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($messages as $message)
                            <tr wire:key="response-{{ $message->id }}">
                                <td>
                                    <span class="cell-title">{{ $message->contact?->full_name ?? $message->from_name ?? 'Unknown sender' }}</span>
                                    <small>{{ $message->from_email }}</small>
                                </td>
                                <td class="cell-truncate" style="max-width: 250px;">{{ $message->subject }}</td>
                                <td>
                                    @if ($message->campaign)
                                        <a href="{{ route('campaigns.show', $message->campaign) }}" class="record-link">{{ $message->campaign->name }}</a>
                                    @else
                                        <span class="badge badge-amber">Unmatched</span>
                                    @endif
                                    @if ($message->match_method)
                                        <small>{{ str($message->match_method)->replace('_', ' ') }} match</small>
                                    @endif
                                </td>
                                <td class="numeric">{{ ($message->received_at ?? $message->created_at)?->format('j M Y, H:i') }}</td>
                                <td>
                                    @if ($message->needs_review)
                                        <x-status-pill tone="warning" label="Needs review" />
                                    @elseif ($message->review_status === 'dismissed')
                                        <x-status-pill tone="muted" label="Dismissed" />
                                    @elseif ($message->is_auto_reply)
                                        <x-status-pill tone="neutral" label="Auto-reply" />
                                    @elseif ($message->campaign_id)
                                        <x-status-pill tone="success" label="Matched" />
                                    @else
                                        <x-status-pill tone="neutral" label="Recorded" />
                                    @endif
                                </td>
                                <td class="row-actions">
                                    <button type="button" class="button button-ghost button-small" wire:click="openReview({{ $message->id }})">
                                        <x-icon name="eye" :size="13" />
                                        Open
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pagination-wrapper">
                <span>{{ $messages->firstItem() }}–{{ $messages->lastItem() }} of {{ $messages->total() }}</span>
                {{ $messages->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showReview" close="closeReview" title="Review reply" description="Check the message, then match it to the correct campaign or dismiss it." size="wide">
        @if ($reviewing)
            <div class="meta-grid" style="margin-bottom: 12px;">
                <div class="meta-card">
                    <small>From</small>
                    <strong>{{ $reviewing->from_name ?: $reviewing->from_email }}</strong>
                    <span>{{ $reviewing->from_email }}</span>
                </div>
                <div class="meta-card">
                    <small>Received</small>
                    <strong>{{ ($reviewing->received_at ?? $reviewing->created_at)?->format('j M Y, H:i') }}</strong>
                </div>
                <div class="meta-card">
                    <small>Mailbox</small>
                    <strong>{{ $reviewing->emailAccount?->name ?? 'Unavailable' }}</strong>
                </div>
                <div class="meta-card">
                    <small>Current match</small>
                    <strong>{{ $reviewing->campaign?->name ?? 'None' }}</strong>
                </div>
            </div>

            <div class="message-card is-response" style="margin-bottom: 14px;">
                <div class="message-head">
                    <span class="message-direction">
                        <x-icon name="reply" :size="13" />
                        {{ $reviewing->subject }}
                    </span>
                    <span class="message-meta">{{ $reviewing->from_email }}</span>
                </div>
                <div class="message-body">
                    {!! nl2br(e(\Illuminate\Support\Str::limit((string) ($reviewing->body_text ?: strip_tags((string) $reviewing->body_html)), 4000))) !!}
                </div>
            </div>

            @can('responses.review')
                <div class="form-grid">
                    <x-field label="Match to campaign" name="matchCampaignId" class="field-full" hint="Only contacts already in the campaign can be matched. This cancels remaining follow-ups for that campaign only.">
                        <select class="form-select @error('matchCampaignId') is-invalid @enderror" wire:model="matchCampaignId">
                            <option value="">Select a campaign</option>
                            @foreach ($campaigns as $campaign)
                                <option value="{{ $campaign->id }}">{{ $campaign->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Review notes" name="reviewNotes" class="field-full" optional>
                        <textarea rows="2" class="form-textarea" wire:model="reviewNotes" placeholder="Why was this matched or dismissed?"></textarea>
                    </x-field>
                </div>

                @if (! $reviewing->contact_id)
                    <div class="alert alert-warning" style="margin-top: 12px;">
                        <x-icon name="alert-triangle" :size="15" />
                        <div>The sender is not linked to a contact record. Create or identify the contact first; matching cannot proceed without a contact.</div>
                    </div>
                @endif
            @endcan
        @endif

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeReview">Close</button>
            @can('responses.review')
                <button type="button" class="button button-secondary" wire:click="dismiss" wire:loading.attr="disabled">Dismiss</button>
                <button type="button" class="button button-primary" wire:click="match" wire:loading.attr="disabled" @disabled(! $reviewing?->contact_id)>
                    <x-icon name="check" :size="14" />
                    Match reply
                </button>
            @endcan
        </x-slot:footer>
    </x-modal>
</div>
