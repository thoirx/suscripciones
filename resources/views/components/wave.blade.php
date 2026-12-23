<svg class="wave" viewBox="0 0 250 120" preserveAspectRatio="none" fill="none" aria-hidden="true">
                                @foreach(range(0, 23) as $wave)
                                    <path d="M -5 {{ 68 + $wave * 4 }} C 75 {{ 90 + $wave * 4 }}, 88 {{ 5 + $wave * 6 }}, 150 {{ 64 + $wave * 2 }} S 219 {{ 30 + $wave * 3 }}, 264 {{ 18 + $wave * 2 }}" stroke="currentColor" stroke-width=".72" opacity="{{ .6 - $wave * .015 }}" />
                                @endforeach
                            </svg>
