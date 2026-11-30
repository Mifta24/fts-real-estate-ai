@php
    $quickTopics = collect(['listings', 'mortgage', 'area', 'viewing', 'agent'])->map(fn ($key) => ['label' => __('site.advisor.quick.'.$key), 'message' => __('site.advisor.quick_q.'.$key)]);
    $labels = [
        'intro' => __('site.advisor.intro'),
        'suggestions' => __('site.advisor.suggestions'),
        'thinking' => __('site.advisor.thinking'),
        'send' => __('site.advisor.send'),
        'handedOver' => __('site.advisor.handed_over'),
        'statusSent' => __('site.advisor.status_sent'),
        'statusWaiting' => __('site.advisor.status_waiting'),
        'statusReplied' => __('site.advisor.status_replied'),
        'error' => __('site.advisor.error'),
        'slow' => __('site.advisor.slow'),
        'retry' => __('site.advisor.retry'),
        'connectionError' => __('site.advisor.connection_error'),
        'agent' => __('site.advisor.agent'),
        'talkAgent' => __('site.advisor.talk_agent'),
        'viewDetails' => __('site.advisor.view_details'),
        'detailsQuestion' => __('site.advisor.details_q'),
        'schedule' => __('site.advisor.schedule'),
        'scheduleQuestion' => __('site.advisor.schedule_q'),
        'mortgageTitle' => __('site.advisor.mortgage_title'),
        'monthly' => __('site.advisor.monthly'),
        'downPayment' => __('site.advisor.down_payment'),
        'loan' => __('site.advisor.loan'),
        'tenor' => __('site.advisor.tenor'),
        'years' => __('site.advisor.years'),
        'rate' => __('site.advisor.rate'),
        'income' => __('site.advisor.income'),
        'slotsTitle' => __('site.advisor.slots_title'),
        'noSlots' => __('site.advisor.no_slots'),
        'viewingReceived' => __('site.advisor.viewing_received'),
        'reference' => __('site.advisor.reference'),
        'perYear' => __('site.common.per_year'),
        'sale' => __('site.common.sale'),
        'rent' => __('site.common.rent'),
        'bedroomsShort' => __('site.common.short.bedrooms'),
        'bathroomsShort' => __('site.common.short.bathrooms'),
        'propertyTypes' => __('site.common.property_types'),
        'mic' => __('site.advisor.mic'),
        'micListening' => __('site.advisor.mic_listening'),
        'micDenied' => __('site.advisor.mic_denied'),
        'micNospeech' => __('site.advisor.mic_nospeech'),
        'voice' => __('site.advisor.voice'),
        'voiceOn' => __('site.advisor.voice_on'),
        'call' => __('site.advisor.call'),
        'callOn' => __('site.advisor.call_on'),
        'callEnded' => __('site.advisor.call_ended'),
    ];
@endphp
<div class="advisor" id="advisor-app" data-advisor
    data-agency-slug="{{ $agency->slug }}"
    data-locale="{{ $locale }}"
    data-currency="{{ $agency->currency }}"
    data-start-url="{{ route('advisor.start', $agency->slug) }}"
    data-message-url="{{ route('advisor.message', $agency->slug) }}"
    data-history-url="{{ route('advisor.history', $agency->slug) }}"
    data-storage-key="advisor_token_{{ $agency->slug }}"
    data-label-mic-denied="{{ __('site.advisor.mic_denied') }}"
    data-tts-enabled="{{ config('services.tts.enabled') && config('services.tts.api_key') ? '1' : '0' }}"
    data-tts-url="{{ route('advisor.speech', $agency->slug) }}"
    data-property-url="{{ route('agency.listing', ['agencySlug' => $agency->slug, 'propertySlug' => '__SLUG__', 'lang' => $locale]) }}"
    data-viewing-url="{{ route('agency.viewing', ['agencySlug' => $agency->slug, 'lang' => $locale, 'property' => '__SLUG__']) }}"
    data-agents-url="{{ route('agency.agents', ['agencySlug' => $agency->slug, 'lang' => $locale]) }}"
>
    <button type="button" class="advisor-launcher" data-advisor-launcher aria-controls="advisor-panel" aria-expanded="false">
        <span class="advisor-avatar" aria-hidden="true">{{ mb_substr(__('site.advisor.name'), 0, 1) }}</span>
        <span class="advisor-launcher-dot" aria-hidden="true"></span>
        <span>{{ __('site.advisor.open') }}</span>
    </button>

    <section id="advisor-panel" class="advisor-panel" aria-label="{{ __('site.advisor.name') }} · {{ __('site.advisor.role') }}" aria-hidden="true">
        <header class="advisor-head">
            <span class="advisor-avatar" aria-hidden="true">{{ mb_substr(__('site.advisor.name'), 0, 1) }}</span>
            <div class="min-w-0">
                <p class="advisor-head-name">{{ __('site.advisor.name') }} <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span></p>
                <p class="advisor-head-role truncate">{{ __('site.advisor.role') }} · {{ __('site.advisor.subtitle') }}</p>
                <p class="advisor-status" data-advisor-status aria-live="polite" hidden></p>
            </div>
            <button type="button" class="advisor-close" data-advisor-close aria-label="{{ __('site.advisor.close') }}"><span aria-hidden="true">×</span></button>
        </header>

        <div class="advisor-messages" data-advisor-messages role="log" aria-live="polite"></div>

        <div class="advisor-thinking" data-advisor-thinking role="status" hidden>
            <span class="thinking-dots" aria-hidden="true"><i></i><i></i><i></i></span>
            <span>{{ __('site.advisor.thinking') }}</span>
        </div>
        <div class="advisor-banner" data-advisor-banner hidden></div>

        <form class="advisor-composer" data-advisor-form>
            <input type="text" data-advisor-input aria-label="{{ __('site.advisor.placeholder') }}" maxlength="2000" placeholder="{{ __('site.advisor.placeholder') }}" autocomplete="off">
            <button type="button" data-advisor-mic class="advisor-mic" aria-label="{{ __('site.advisor.mic') }}" aria-pressed="false" title="{{ __('site.advisor.mic') }}" hidden>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>
            </button>
            <button type="button" data-advisor-call class="advisor-call" aria-label="{{ __('site.advisor.call') }}" aria-pressed="false" title="{{ __('site.advisor.call') }}" hidden>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
            </button>
            <button type="button" data-advisor-voice class="advisor-voice" aria-label="{{ __('site.advisor.voice') }}" aria-pressed="false" title="{{ __('site.advisor.voice') }}" hidden>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H3v6h3l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/></svg>
            </button>
            <button type="submit" data-advisor-submit>{{ __('site.advisor.send') }}</button>
        </form>

        <div class="advisor-draft" data-advisor-draft role="dialog" aria-modal="false" aria-labelledby="advisor-draft-title" hidden>
            <p id="advisor-draft-title" class="font-semibold">{{ __('site.advisor.draft_title') }}</p>
            <p class="mt-1 text-sm text-muted">{{ __('site.advisor.draft_body') }}</p>
            <div class="mt-3 flex justify-end gap-2">
                <button type="button" class="btn btn-ghost btn-sm" data-advisor-draft-keep>{{ __('site.advisor.draft_keep') }}</button>
                <button type="button" class="btn btn-dark btn-sm" data-advisor-draft-discard>{{ __('site.advisor.draft_discard') }}</button>
            </div>
        </div>
    </section>

    <script type="application/json" data-advisor-labels>@json($labels)</script>
    <script type="application/json" data-advisor-topics>@json($quickTopics)</script>
</div>
