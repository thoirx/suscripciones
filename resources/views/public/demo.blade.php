{{-- Vista autónoma: sin sesión, datos del catálogo, scripts ni formularios. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('nova-public.demo_title') }}</title>
    <x-brand-icons />
    @vite('resources/css/app.css')
</head>
<body>
    <div class="pub-shell nova-demo">
        <a class="pub-skip" href="#demo-main">{{ __('ui.skip') }}</a>
        <header class="pub-nav pub-limit">
            <a class="demo-brand" href="{{ route('home') }}"><img src="{{ asset('images/branding/header.png') }}" width="39" height="39" alt=""> ZanevSpace</a>
            <nav class="demo-language" aria-label="{{ __('ui.language') }}">
                @foreach (['es'=>'Español','en'=>'English'] as $code => $name)
                    <a href="{{ route('demo.show', ['language'=>$code]) }}" aria-label="{{ $name }}" lang="{{ $code }}"
                        @if (app()->getLocale() === $code) aria-current="page" @endif>{{ strtoupper($code) }}</a>
                @endforeach
            </nav>
        </header>
        <main class="pub-limit demo-main" id="demo-main" tabindex="-1">
            <h1>{{ __('nova-public.demo_title') }}</h1>
            <p>{{ __('nova-public.demo_intro') }}</p>
            <nav class="demo-jumps" aria-label="{{ __('ui.navigation') }}">
                <a href="#services">{{ __('nova-public.demo_services') }}</a>
                <a href="#billing">{{ __('nova-public.demo_billing') }}</a>
                <a href="#reminders">{{ __('nova-public.demo_reminders') }}</a>
            </nav>
            <section id="services" class="demo-card">
                <h2>{{ __('nova-public.demo_services') }}</h2>
                <p>{{ __('nova-public.monthly') }} · <strong>{{ \App\Support\MoneyAmount::display(array_sum(array_column($examples, 'amount')), 'EUR') }}</strong></p>
                <table>
                    <thead><tr><th scope="col">{{ __('nova-public.demo_service') }}</th><th scope="col">{{ __('nova-public.demo_amount') }}</th></tr></thead>
                    <tbody>
                        @foreach ($examples as $example)
                            <tr><th scope="row">{{ $example['name'] }}</th><td>{{ \App\Support\MoneyAmount::display($example['amount'], 'EUR') }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            <section id="billing" class="demo-card">
                <h2>{{ __('nova-public.demo_billing') }}</h2>
                <ul>
                    @foreach ($examples as $example)
                        <li><span>{{ __('nova-public.demo_day', ['day'=>$example['day']]) }}</span>{{ $example['name'] }}</li>
                    @endforeach
                </ul>
            </section>
            <section id="reminders" class="demo-card">
                <h2>{{ __('nova-public.demo_reminders') }}</h2>
                @foreach (array_slice($examples, 0, 3) as $example)
                    <details>
                        <summary>{{ $example['name'] }} <x-ui-icon name="plus" :size="18" /></summary>
                        <p>{{ __('nova-public.demo_message', [
                            'name'=>$example['name'], 'day'=>$example['day'],
                            'amount'=>\App\Support\MoneyAmount::display($example['amount'], 'EUR')
                        ]) }}</p>
                    </details>
                @endforeach
            </section>
        </main>
        <footer class="pub-footer pub-limit">
            <a href="{{ route('home') }}">{{ __('nova-public.demo_home') }}</a>
        </footer>
    </div>
</body>
</html>
