<div>
    <x-page-header
        eyebrow="Engagement"
        title="Responses"
        description="See who replied, what they said, and which campaign it belongs to."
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
            Auto-replies <span class="tab-count">{{ $counts['auto_reply'] }}</span>
        </button>
    </div>

    @if ($counts['review'] > 0 && $filter !== 'review')
        <div class="alert alert-warning">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>{{ $counts['review'] }} {{ Str::plural('reply', $counts['review']) }} need review.</strong>
                These messages could not be matched confidently. Reviewing them prevents repeat emails from being sent to someone who has already responded.
                <button type="button" class="link-button" wire:click="$set('filter', 'review')">Review now</button>.
            </div>
        </div>
    @endif

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search replies…" aria-label="Search responses">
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
                :description="$filter === 'review' ? 'Every detected reply has been matched or reviewed.' : 'When contacts reply to campaign emails, mailbox sync records them here with the responder, their message and the campaign context.'"
            />
        @else
            <div class="response-feed">
                @foreach ($messages as $message)
                    @php
                        $receivedAt = $message->received_at ?? $message->created_at;
                        $isAutoReply = (bool) $message->is_auto_reply;
                    @endphp
                    <article class="response-card" wire:key="response-{{ $message->id }}">
                        <div class="response-card-head">
                            <div class="response-person">
                                <span class="avatar">{{ $message->contact?->initials() ?? str($message->from_name ?: $message->from_email)->substr(0, 2)->upper() }}</span>
                                <div class="response-person-copy">
                                    <strong>{{ $message->contact?->full_name ?? $message->from_name ?? $message->from_email }}</strong>
                                    <small>{{ $message->from_email }}</small>
                                    <div class="response-context">
                                        @if ($message->campaign)
                                            <a href="{{ route('campaigns.show', $message->campaign) }}" class="record-link">{{ $message->campaign->name }}</a>
                                        @else
                                            <span class="badge badge-amber">Unmatched</span>
                                        @endif

                                        @if ($message->needs_review)
                                            <x-status-pill tone="warning" label="Needs review" />
                                        @elseif ($message->review_status === 'dismissed')
                                            <x-status-pill tone="muted" label="Dismissed" />
                                        @elseif ($isAutoReply)
                                            <x-status-pill tone="neutral" label="Auto-reply" />
                                        @elseif ($message->campaign_id)
                                            <x-status-pill tone="success" label="Matched" />
                                        @else
                                            <x-status-pill tone="neutral" label="Recorded" />
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="response-when">
                                {{ $receivedAt?->format('j M Y') }}<br>
                                {{ $receivedAt?->format('H:i') }}
                            </div>
                        </div>

                        <blockquote class="response-quote">{{ $message->responseText(500) ?: 'No readable text was found in this reply.' }}</blockquote>

                        <div class="response-card-foot">
                            <span class="muted-small inline">
                                <x-icon name="inbox" :size="12" />
                                {{ $message->emailAccount?->name ?? 'Mailbox unavailable' }}
                                @if ($message->match_method)
                                    · {{ str($message->match_method)->replace('_', ' ')->title() }} match
                                @endif
                            </span>
                            <div class="action-group">
                                @if ($message->campaign)
                                    <a href="{{ route('campaigns.show', $message->campaign) }}" class="button button-ghost button-small">View campaign</a>
                                @endif
                                <button type="button" class="button button-secondary button-small" wire:click="openReview({{ $message->id }})">
                                    <x-icon name="eye" :size="13" />
                                    Read &amp; review
                                </button>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pagination-wrapper">
                <span>{{ $messages->firstItem() }}–{{ $messages->lastItem() }} of {{ $messages->total() }}</span>
                {{ $messages->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showReview" close="closeReview" title="Review reply" description="Read the response, check the campaign, then match or dismiss it." size="wide">
        @if ($reviewing)
            <div class="meta-grid" style="margin-bottom: 12px;">
                <div class="meta-card">
                    <small>Responder</small>
                    <strong>{{ $reviewing->contact?->full_name ?? $reviewing->from_name ?? $reviewing->from_email }}</strong>
                    <span>{{ $reviewing->from_email }}</span>
                </div>
                <div class="meta-card">
                    <small>Received</small>
                    <strong>{{ ($reviewing->received_at ?? $reviewing->created_at)?->format('j M Y, H:i') }}</strong>
                </div>
                <div class="meta-card">
                    <small>Campaign</small>
                    <strong>{{ $reviewing->campaign?->name ?? 'Not matched' }}</strong>
                </div>
                <div class="meta-card">
                    <small>Mailbox</small>
                    <strong>{{ $reviewing->emailAccount?->name ?? 'Unavailable' }}</strong>
                </div>
            </div>

            <div class="message-card is-response" style="margin-bottom: 14px;">
                <div class="message-head">
                    <span class="message-direction">
                        <x-icon name="reply" :size="13" />
                        {{ $reviewing->displaySubject() }}
                    </span>
                    <span class="message-meta">{{ $reviewing->from_email }}</span>
                </div>
                <div class="message-body">
                    {!! nl2br(e($reviewing->responseText() ?: (string) ($reviewing->body_text ?: strip_tags((string) $reviewing->body_html)))) !!}
                </div>
            </div>

            @can('responses.review')
                <div class="form-grid">
                    <x-field label="Match to campaign" name="matchCampaignId" class="field-full" hint="Only contacts already in the campaign can be matched. This cancels remaining repeat emails for that campaign only.">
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
            @if ($reviewing?->campaign)
                <a href="{{ route('campaigns.show', $reviewing->campaign) }}" class="button button-secondary">Open campaign</a>
            @endif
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
