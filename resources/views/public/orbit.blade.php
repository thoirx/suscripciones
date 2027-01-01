{{-- Las coordenadas de la maqueta son fijas y la decoración queda fuera del árbol accesible. --}}
<div class="pub-orbit" @if($decoration ?? false) aria-hidden="true" inert @else data-public-orbit role="group" aria-label="{{ __('nova-public.orbit_label') }}" @endif>
    <svg class="pub-stars" aria-hidden="true" viewBox="0 0 640 580" fill="#c6fff1">
        @for ($n = 0; $n < 150; $n++)
            <circle cx="{{ ($n * $n * 17 + 515 * $n + 49) % 637 }}" cy="{{ ($n * $n * 29 + $n * 201 + 63) % 579 }}"
                r="{{ [.5, .75, 1, 1.3][$n % 4] }}" opacity="{{ [.25, .45, .65][$n % 3] }}"/>
        @endfor
        <g fill="#e1fff7">
            @foreach ([[98,237], [343,37], [530,407], [311,512], [580,143], [62,358]] as [$x,$y])
                <path transform="translate({{ $x }} {{ $y }})" d="M0 -7Q.45 -1 5 0Q.45 .5 0 7Q-.45 .5 -5 0Q-.45 -.5 0 -7Z"/>
            @endforeach
        </g>
    </svg>
    <svg class="pub-rings" aria-hidden="true" viewBox="0 0 640 580" fill="none">
        <defs>
            <linearGradient id="pub-line" x1="0%" y1="0%" x2="95%" y2="100%"><stop stop-color="#65b4ff"/><stop offset=".35" stop-color="#8f99ff" stop-opacity=".15"/><stop offset=".65" stop-color="#66ffdc"/><stop offset="1" stop-color="#7ebdff" stop-opacity=".18"/></linearGradient>
            <linearGradient id="pub-comet"><stop stop-color="#dfffff" stop-opacity="0"/><stop offset="1" stop-color="#85ffdf"/></linearGradient>
        </defs>
        @foreach ([128,165,218,263] as $radius)
            <circle r="{{ $radius }}" cx="320" cy="290" stroke="url(#pub-line)" opacity="{{ [.52,.41,.35,.21][$loop->index] }}"
                transform="rotate({{ $loop->index * 45 }} 320 290)"/>
        @endforeach
        <circle cx="320" cy="290" r="151" stroke="#7cf6d8" stroke-dasharray="1 9" opacity=".58"/>
        <ellipse rx="306" ry="113" cx="320" cy="290" transform="rotate(-24 320 290)" stroke="url(#pub-line)" opacity=".74"/>
        <g class="pub-comets">
            @foreach ([[89,165], [208,218], [280,128], [339,263]] as [$angle,$radius])
                <g transform="translate(320 290) rotate({{ $angle }})"><path d="M-58 {{ 8 - $radius }}Q-30 {{ -$radius }} 0 {{ -$radius }}" stroke-width="1.5" stroke="url(#pub-comet)"/><circle cy="{{ -$radius }}" r="4" fill="#9bffe3"/></g>
            @endforeach
        </g>
    </svg>
    <div class="pub-sphere">
        <div class="pub-readout" @unless($decoration ?? false) aria-live="polite" aria-atomic="true" @endunless>
            <span>{{ __('nova-public.monthly') }}</span>
            <strong>{{ \App\Support\MoneyAmount::display($total, 'EUR') }}</strong>
            <small>{{ __('nova-public.example_count', ['count'=>count($examples)]) }}</small>
        </div>
    </div>
    @foreach ($examples as $slug => $example)
        @php
            $amount = \App\Support\MoneyAmount::display($example['amount'], 'EUR');
            $when = __('nova-public.renewal_day', ['day'=>$example['day']]);
        @endphp
        @if ($decoration ?? false)
            {{-- El tamaño se define en la hoja externa para respetar la CSP del formulario. --}}
            <span class="pub-sat" data-decorative-planet="{{ $slug }}">
                <span @class(['logo', 'l-'.$slug])>
                    @if ($service = $marks->get($slug))
                        @if ($service->hasPublishedLogo())
                            <img class="catalog-mark" src="{{ route('catalog.logo', $service) }}" alt="" decoding="async">
                        @else
                            {{ $service->initials() }}
                        @endif
                    @else
                        {{ mb_strtoupper(mb_substr($example['name'], 0, 2)) }}
                    @endif
                </span>
            </span>
        @else
            <button class="pub-sat" type="button" data-pub-orbit="{{ $slug }}" aria-pressed="false"
                aria-label="{{ $example['name'] }} · {{ $amount }} · {{ $when }}"
                data-name="{{ $example['name'] }}" data-amount="{{ $amount }}" data-when="{{ $when }}">
                <x-catalog-mark :service="$marks->get($slug)" :name="$example['name']" :size="56" />
                <span class="pub-pop" aria-hidden="true">{{ $example['name'] }} · {{ $amount }}</span>
            </button>
        @endif
    @endforeach
</div>
