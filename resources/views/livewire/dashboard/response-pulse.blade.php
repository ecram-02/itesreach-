<div
    class="response-carousel-host"
    wire:poll.10s
    x-data="responsePulse({{ auth()->id() }})"
>
    <x-panel title="Recent responses" description="The latest replies across your campaigns, updating live." flush>
        <x-slot:actions>
            <span class="live-chip"><span class="live-chip-dot"></span>Live</span>
            <a href="{{ route('responses.index') }}" class="button button-ghost button-small">
                View all
                <x-icon name="chevron-right" :size="12" />
            </a>
        </x-slot:actions>

        @if ($items->isEmpty())
            <x-empty-state
                icon="reply"
                title="No replies yet"
                description="When a contact replies, the latest responses will rotate here automatically."
            />
        @else
            <div
                class="response-carousel"
                x-on:mouseenter="paused = true"
                x-on:mouseleave="paused = false"
                x-on:focusin="paused = true"
                x-on:focusout="paused = false"
                aria-roledescription="carousel"
                aria-label="Recent responses"
            >
                <div class="response-carousel-track">
                    @foreach ($items as $item)
                        <article
                            class="response-slide"
                            x-bind:class="active === {{ $loop->index }} ? 'is-active' : ''"
                            x-bind:inert="active !== {{ $loop->index }} ? '' : null"
                            x-bind:aria-hidden="active !== {{ $loop->index }} ? 'true' : 'false'"
                            wire:key="response-slide-{{ $item['id'] }}"
                            aria-roledescription="slide"
                            aria-label="Response {{ $loop->iteration }} of {{ $items->count() }}"
                        >
                            <header class="response-slide-head">
                                <span class="avatar">{{ $item['initials'] }}</span>
                                <div class="response-slide-person">
                                    <strong>{{ $item['name'] }}</strong>
                                    <small>{{ $item['email'] }}</small>
                                </div>
                                <span class="response-slide-time">{{ $item['received_label'] }}</span>
                            </header>

                            <div class="response-slide-tags">
                                @if ($item['campaign'])
                                    <a href="{{ $item['campaign_url'] }}" class="response-slide-campaign">{{ $item['campaign'] }}</a>
                                @else
                                    <span class="badge badge-amber">Unmatched</span>
                                @endif
                                <x-status-pill :tone="$item['tone']" :label="$item['status']" />
                            </div>

                            <blockquote class="response-slide-quote">
                                {{ $item['excerpt'] ?: 'No readable text was found in this reply.' }}
                            </blockquote>

                            <footer class="response-slide-foot">
                                <span class="response-slide-subject" title="{{ $item['subject'] }}">{{ Str::limit($item['subject'], 44) }}</span>
                                <a
                                    href="{{ $item['url'] }}"
                                    class="response-slide-link"
                                    x-on:click="markResponseOpened({{ $item['id'] }})"
                                >
                                    Open reply
                                    <x-icon name="chevron-right" :size="12" />
                                </a>
                            </footer>
                        </article>
                    @endforeach
                </div>

                @if ($items->count() > 1)
                    <div class="response-carousel-controls">
                        <button type="button" class="response-carousel-nav" x-on:click="previous()" aria-label="Previous response">
                            <x-icon name="chevron-left" :size="14" />
                        </button>

                        <div class="response-carousel-dots" role="tablist" aria-label="Choose response">
                            @foreach ($items as $item)
                                <button
                                    type="button"
                                    class="response-carousel-dot"
                                    x-bind:class="active === {{ $loop->index }} ? 'is-active' : ''"
                                    x-on:click="go({{ $loop->index }})"
                                    aria-label="Show response {{ $loop->iteration }}"
                                ></button>
                            @endforeach
                        </div>

                        <button type="button" class="response-carousel-nav" x-on:click="next()" aria-label="Next response">
                            <x-icon name="chevron-right" :size="14" />
                        </button>
                    </div>
                @endif
            </div>
        @endif
    </x-panel>

    <div class="response-popup-layer" aria-live="polite" aria-atomic="true">
        <div
            class="response-popup"
            x-show="popup"
            x-transition:enter.duration.300ms
            x-transition:leave.duration.200ms
            x-bind:class="popup && popup.type === 'reminder' ? 'is-reminder' : 'is-live'"
            x-cloak
            role="status"
        >
            <template x-if="popup">
                <div>
                    <div class="response-popup-head">
                        <span class="response-popup-signal">
                            <template x-if="popup.type === 'reminder'">
                                <x-icon name="clock" :size="16" />
                            </template>
                            <template x-if="popup.type !== 'reminder'">
                                <x-icon name="reply" :size="16" />
                            </template>
                        </span>
                        <div class="response-popup-heading">
                            <strong x-text="popup.type === 'reminder' ? 'Reply still waiting' : 'New response'"></strong>
                            <small x-text="popup.type === 'reminder' ? 'This reply has not been opened yet.' : 'A contact just replied to your outreach.'"></small>
                        </div>
                        <button type="button" class="response-popup-close" x-on:click="dismiss(false)" aria-label="Dismiss response popup">
                            &times;
                        </button>
                    </div>

                    <div class="response-popup-person">
                        <span class="avatar" x-text="popup.initials"></span>
                        <div>
                            <strong x-text="popup.name"></strong>
                            <small x-text="popup.campaign || popup.email"></small>
                        </div>
                    </div>

                    <blockquote x-text="popup.excerpt || 'No readable text was found in this reply.'"></blockquote>

                    <div class="response-popup-foot">
                        <span class="response-popup-time">
                            <x-icon name="clock" :size="11" />
                            <span x-text="popup.received_label"></span>
                        </span>
                        <a :href="popup.url" class="button button-primary button-small" x-on:click="markResponseOpened(popup.id)">
                            Open reply
                            <x-icon name="chevron-right" :size="12" />
                        </a>
                    </div>

                    <span
                        class="response-popup-progress"
                        :style="`animation-duration: ${popup.type === 'reminder' ? 6000 : 9000}ms`"
                    ></span>
                </div>
            </template>
        </div>
    </div>

    <div
        wire:key="response-pulse-scan-{{ $signature }}"
        x-init="scan({{ Illuminate\Support\Js::from($items) }})"
        hidden
    ></div>
</div>
