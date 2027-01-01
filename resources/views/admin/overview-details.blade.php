{{-- Nota de aprendizaje. Los detalles del resumen muestran estados agregados por capacidad vigente. --}}
{{-- Los destinos futuros se adelantan solo como detalle del resumen, con cifras agregadas de lectura. --}}
@foreach($metrics as $key => $metric)
    <x-nova-dialog id="adm-table-{{ $key }}" :title="__('admin_nova.metrics.'.$key)">
        <p>{{ __('admin_nova.notes.'.$key) }}</p>
        <table class="adm-data">
            <thead><tr>@foreach(['period', 'current', 'previous'] as $heading)<th scope="col">{{ __('admin_nova.'.$heading) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($metric['points'] as $point)
                    <tr><th scope="row">{{ $point['label'] }}</th><td>{{ $format($point['current']) }}</td><td>{{ $format($point['previous']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </x-nova-dialog>
@endforeach

@foreach($health as $key => [$icon, $status])
    <x-nova-dialog id="adm-service-{{ $key }}" :title="__('admin_nova.health.'.$key)">
        <p><strong>{{ $status }}</strong></p><p>{{ __('admin_nova.health_notes.'.$key) }}</p>
    </x-nova-dialog>
@endforeach

<x-nova-dialog id="adm-monitor" :title="__('monitor.queue_incidents')">
    <p>{{ __('admin_nova.monitor_note') }}</p>
    <div class="stat"><span>{{ __('admin_nova.metrics.incidents') }}</span><strong>{{ $format($metrics['incidents']['value']) }}</strong></div>
    @forelse($failures as $failure)
        @php($happened = $date($failure))
        <div class="stat"><span>{{ __('admin_nova.job_failure') }}</span><time datetime="{{ $happened->toIso8601String() }}">{{ $happened->isoFormat('L LT') }}</time></div>
    @empty
        <p>{{ __('admin_nova.no_incidents') }}</p>
    @endforelse
</x-nova-dialog>

<x-nova-dialog id="adm-operations" :title="__('operations.queue_summary')">
    <div class="stat"><span>{{ __('admin_nova.queued') }}</span><strong>{{ $format($queuedJobs) }}</strong></div>
    <div class="stat"><span>{{ __('admin_nova.delivery_issues') }}</span><strong>{{ $format($deliveryIssues) }}</strong></div>
    <div class="stat"><span>{{ __('admin_nova.health.scheduler') }}</span>{{ __('admin_nova.'.($scheduled ? 'enabled' : 'disabled')) }}</div>
</x-nova-dialog>

<x-nova-dialog id="adm-events" :title="__('admin_nova.activity')">
    @forelse($events as $record)
        @php($happened = $date($record->created_at))
        <div class="stat"><span>{{ __('admin_nova.actions.'.str_replace('.', '_', $record->action)) }}</span>
            <time datetime="{{ $happened->toIso8601String() }}">{{ $happened->isoFormat('L LT') }}</time></div>
    @empty
        <p>{{ __('admin_nova.no_events') }}</p>
    @endforelse
</x-nova-dialog>

@foreach($events->take(4) as $record)
    <x-nova-dialog id="adm-event-{{ $loop->index }}" :title="__('admin_nova.actions.'.str_replace('.', '_', $record->action))">
        @php($happened = $date($record->created_at))
        <div class="stat"><span>{{ __('admin_nova.audit') }}</span><time datetime="{{ $happened->toIso8601String() }}">{{ $happened->isoFormat('L LT') }}</time></div>
    </x-nova-dialog>
@endforeach

@can('approval-policy')
    <x-nova-dialog id="adm-settings" :title="__('admin_nova.settings')">
        {{-- Ambos formularios comparten la lectura inicial. Una casilla por política exige una decisión del operador. --}}
        @foreach(['registration'=>'reg_open', 'approval'=>'approval'] as $key => $label)
            @php($enabled = $policies[$key])
            <form id="adm-policy-form-{{ $key }}" method="POST" action="{{ route('admin.approval') }}" class="field-stack">
                @csrf @method('PATCH')
                <input type="hidden" name="policy" value="{{ $key }}">
                <input type="hidden" name="revision" value="{{ $policyRevision }}">
                <label for="adm-policy-{{ $key }}">{{ __('fintech.'.$label) }}</label>
                <select name="enabled" id="adm-policy-{{ $key }}">
                    <option value="1" @selected($enabled)>{{ __('admin_nova.yes') }}</option>
                    <option value="0" @selected(! $enabled)>{{ __('admin_nova.no') }}</option>
                </select>
                <label for="adm-policy-confirm-{{ $key }}">
                    <input type="checkbox" id="adm-policy-confirm-{{ $key }}" name="confirm" value="1" required>
                    {{ __('admin_nova.policy_confirm.'.$key) }}
                </label>
                <button type="submit" class="bt soft">{{ __('account.save') }}</button>
            </form>
        @endforeach
    </x-nova-dialog>
@endcan
