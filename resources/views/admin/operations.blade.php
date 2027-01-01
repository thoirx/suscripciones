{{-- Nota de aprendizaje. Presenta la lectura operativa y confirma trabajos en el panel autorizado. --}}
@extends('layouts.app')
@section('title', __('operations.title'))
@section('section', __('operations.title'))

@section('content')
@php
    $number = fn ($value, $places = 0) => number_format($value, $places, app()->getLocale() === 'es' ? ',' : '.', app()->getLocale() === 'es' ? '.' : ',');
    $displayDate = fn ($value) => $date($value)?->isoFormat('L HH:mm') ?? __('operations.unknown');
    $elapsed = $cycle?->finished_at ? $number($date($cycle->started_at)->diffInSeconds($date($cycle->finished_at))).' s' : '—';
    $schedulerStatus = ['recent'=>'observed', 'paused'=>'inactive', 'unobserved'=>'no_signal'][$scheduler];
    $status = fn ($key) => __('operations.statuses.'.$key);
    $tones = ['completed'=>'good','observed'=>'good','queued'=>'warn','running'=>'warn','uncertain'=>'warn','failed'=>'bad'];
    $deliveryState = fn ($stats) => match (true) {
        $stats['uncertain'] > 0 => 'uncertain',
        $stats['failed'] > 0 => 'failed',
        $stats['retry'] + $stats['pending'] + $stats['sending'] > 0 => 'queued',
        $stats['sent'] > 0 => 'completed',
        default => 'unknown',
    };
    $mailState = $deliveryState($email);
    $cyclePending = $history->first(fn ($run) => $run->operation === 'cycle' && in_array($run->status, ['queued','running'], true));
    $rows = [
        'cycle'=>[$scheduled ? 'cycle' : null,$cycle?->started_at,$elapsed,$cyclePending?->status ?? $cycle?->status ?? 'unknown'],
        'email'=>['deliveries',$email['last'],'—',$mailState],
        'telegram'=>['deliveries',$channels['telegram']['last'],'—',config('alerts.telegram.enabled') ? $deliveryState($channels['telegram']) : 'inactive'],
        'worker'=>[$enabled ? 'minute' : null,$tick,'—',$running ? 'running' : ($pending ? 'queued' : $schedulerStatus)],
        'monitor'=>[config('monitor.enabled') ? 'monitor' : null,$monitor?->bucket,'—',$monitorStatus],
    ];
    $jobDialogs = ['email'=>'queue','telegram'=>'telegram','worker'=>'history'];
    $canRequest = fn ($operation) => $enabled && ! $active && ! in_array($operation, $used, true);
    $progress = $email['total'] ? $email['sent'] * 100 / $email['total'] : 0;
@endphp

{{-- Conserva las tres tarjetas, la cola y la tabla del original. Los controles abren operaciones y detalles reales. --}}
<div class="adm-page nova-admin-overview nova-operations" data-operations>
    <header class="pagehead page-head">
        <div><h1>{{ __('operations.title') }}</h1><p>{{ __('operations.description') }}</p></div>
        @can('view-audit')
            <div class="adm-controls"><a class="adm-link" href="{{ route('admin.audit.index') }}">{{ __('operations.audit') }}<x-ui-icon name="arrow-up-right" :size="15" /></a></div>
        @endcan
    </header>
    @if (session()->has('operation_status'))
        <p role="status" class="operations-feedback">{{ __('operations.results.'.session('operation_status')) }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert" class="operations-feedback">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <div class="adm-stack">
        <div class="adm-summary" style="--adm-count:3">
            @foreach ([['send',$email['sent'],'sent','#59efc2'],['refresh-cw',$email['retry'],'retry','#ffbd75'],['list-checks',$successful,'healthy','#77adff']] as [$icon,$value,$label,$color])
                <div class="card">
                    <span class="adm-icon" style="--adm-color:{{ $color }}"><x-ui-icon :name="$icon" :size="19" /></span>
                    <div class="adm-caption"><strong>{{ $number($value) }}</strong><small>{{ __('operations.'.$label) }}</small></div>
                </div>
            @endforeach
        </div>
        <article class="card padded">
            <div class="adm-head">
                <h2>{{ __('operations.queue') }}</h2>
                <button type="button" @class(['badge','operations-state',$tones[$mailState] ?? 'neutral']) data-dialog="operations-queue" aria-haspopup="dialog">
                    {{ $status($mailState) }}
                    <span class="sr-only">{{ __('operations.queue_details') }}</span>
                </button>
            </div>
            <div class="adm-delivery">
                <div>
                    <div class="adm-track" aria-hidden="true"><span style="width:{{ $progress }}%"></span></div>
                    <small>{{ $email['total'] ? __('operations.progress', ['percent'=>$number($progress, 1),'sent'=>$number($email['sent']),'total'=>$number($email['total'])]) : __('operations.no_mail') }}</small>
                </div>
                <button type="button" class="adm-btn" data-dialog="operations-retry-email" aria-haspopup="dialog" @disabled(! $canRequest('retry-email') || ! $dueRetry)>
                    <x-ui-icon name="refresh-cw" :size="16" />{{ __('operations.retry-email') }}
                </button>
            </div>
        </article>
        <article class="card">
            <header class="adm-toolbar">
                <span class="adm-icon" style="--adm-color:#77adff"><x-ui-icon name="clock-3" :size="19" /></span>
                <div class="adm-caption">
                    <h2>{{ __('operations.scheduler') }}</h2>
                    <small>{{ __('operations.scheduler_state', ['last'=>$displayDate($tick),'next'=>$nextCycle?->isoFormat('L HH:mm') ?? __('operations.no_prediction')]) }}</small>
                </div>
            </header>
            <div class="adm-scroll">
                <table class="adm-table adm-list adm-job-list" role="table">
                    <caption class="sr-only">{{ __('operations.scheduler') }}</caption>
                    <thead role="rowgroup"><tr role="row">
                        @foreach (['job','frequency','last','duration','status','action'] as $column)
                            <th scope="col" role="columnheader">{{ __('operations.columns.'.$column) }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody role="rowgroup">
                        @foreach ($rows as $job => [$frequency,$last,$duration,$state])
                            <tr role="row" data-job="{{ $job }}">
                                <td role="cell"><b>{{ __('operations.jobs.'.$job) }}</b></td>
                                <td role="cell">{{ $frequency ? __('operations.frequencies.'.$frequency) : '—' }}</td>
                                <td role="cell">
                                    @if ($last)
                                        <time datetime="{{ $date($last)->toAtomString() }}" title="{{ $displayDate($last) }}">
                                            <span aria-hidden="true">{{ $date($last)->isoFormat('HH:mm') }}</span><span class="sr-only">{{ $displayDate($last) }}</span>
                                        </time>
                                    @else — @endif
                                </td>
                                <td role="cell">{{ $duration }}</td>
                                <td role="cell"><span @class(['badge','operations-state',$tones[$state] ?? 'neutral'])>{{ $status($state) }}</span></td>
                                <td role="cell">
                                    @if ($job === 'cycle')
                                        <button type="button" class="adm-btn small" data-dialog="operations-cycle" aria-haspopup="dialog" @disabled(! $canRequest('cycle'))>
                                            <x-ui-icon name="play" :size="15" />{{ __('operations.cycle') }}
                                        </button>
                                    @elseif ($job === 'monitor' && auth()->user()->can('view-monitor'))
                                        <a class="adm-btn small" href="{{ route('admin.monitor.index') }}"><x-ui-icon name="activity" :size="15" />{{ __('operations.details') }}</a>
                                    @elseif (isset($jobDialogs[$job]))
                                        <button type="button" class="adm-btn small" data-dialog="operations-{{ $jobDialogs[$job] }}" aria-haspopup="dialog">
                                            <x-ui-icon :name="$job === 'worker' ? 'list-checks' : 'circle-help'" :size="15" />{{ __('operations.'.($job === 'worker' ? 'history' : 'details')) }}
                                        </button>
                                    @else — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
    </div>

    {{-- Cada confirmación envía el tramo visible y un identificador de operación fijado por la ruta. --}}
    @foreach (['retry-email'=>'retry_description','cycle'=>'cycle_description'] as $operation => $description)
        <x-nova-dialog :id="'operations-'.$operation" :title="__('operations.'.$operation)">
            <form method="POST" action="{{ route('admin.operations.request', $operation) }}" class="operations-confirm">
                @csrf
                <input type="hidden" name="slot" value="{{ $slot }}">
                <p>{{ __('operations.'.$description) }}</p>
                <label><input type="checkbox" name="confirm" value="1" required> {{ __('operations.confirm') }}</label>
                <button type="submit" class="bt primary">{{ __('operations.submit') }}</button>
            </form>
        </x-nova-dialog>
    @endforeach
    <x-nova-dialog id="operations-queue" :title="__('operations.queue_details')">
        <p>{{ __('operations.failure_detail') }}</p>
        <dl class="operations-counts">
            @foreach (['pending','retry','sending','sent','failed','uncertain','skipped'] as $state)
                <div><dt>{{ __('operations.statuses.'.$state) }}</dt><dd>{{ $number($email[$state]) }}</dd></div>
            @endforeach
            <div><dt>{{ __('operations.pending_jobs') }}</dt><dd>{{ $number($pending) }}</dd></div>
            <div><dt>{{ __('operations.running_jobs') }}</dt><dd>{{ $number($running) }}</dd></div>
            <div><dt>{{ __('operations.queue_failures') }}</dt><dd>{{ $number($failures) }}</dd></div>
            <div><dt>{{ __('operations.last_failure') }}</dt><dd>{{ $displayDate($lastFailure) }}</dd></div>
        </dl>
    </x-nova-dialog>
    <x-nova-dialog id="operations-telegram" :title="__('operations.jobs.telegram')">
        <p>{{ config('alerts.telegram.enabled') ? __('operations.failure_detail') : $status('inactive') }}</p>
        <dl class="operations-counts">
            @foreach (['pending','retry','sending','sent','failed','uncertain','skipped'] as $state)
                <div><dt>{{ $status($state) }}</dt><dd>{{ $number($channels['telegram'][$state]) }}</dd></div>
            @endforeach
        </dl>
    </x-nova-dialog>
    <x-nova-dialog id="operations-history" :title="__('operations.history')">
        <ol class="operations-history">
            @forelse ($history as $run)
                <li>
                    <strong>{{ __('operations.'.($run->operation === 'cycle' ? 'cycle' : 'retry-email')) }}</strong>
                    <time datetime="{{ $date($run->requested_at)->toAtomString() }}">{{ $displayDate($run->requested_at) }}</time>
                    <small>{{ __('operations.source.'.$run->source) }} · {{ __('operations.statuses.'.$run->status) }}</small>
                    @foreach (json_decode($run->counts ?? '[]', true) ?? [] as $state => $count)
                        <small>{{ __('operations.statuses.'.$state) }} {{ $number($count) }}</small>
                    @endforeach
                </li>
            @empty
                <li>{{ __('operations.no_history') }}</li>
            @endforelse
        </ol>
    </x-nova-dialog>
</div>
@endsection
