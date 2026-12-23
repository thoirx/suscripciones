@extends('layouts.app')

@section('title', __('subscriptions.categories'))
@section('section', __('ui.subscriptions'))

@section('content')
    <h1>{{ __('subscriptions.categories') }}</h1>
    <x-panel>
        <form method="POST" action="{{ route('expense-categories.store') }}" class="flex items-end gap-2">
            @csrf
            <label>{{ __('account.name') }}<input class="block" name="name" maxlength="120" required></label>
            <button class="button button-primary">{{ __('subscriptions.add_category') }}</button>
        </form>
    </x-panel>
    @forelse($categories as $category)
        <x-panel>
            <form method="POST" action="{{ route('expense-categories.update',$category) }}" class="flex items-end gap-2">
                @csrf @method('PATCH')
                <label>{{ __('account.name') }}<input class="block" name="name" value="{{ $category->name }}" maxlength="120" required></label>
                <button class="button">{{ __('account.save') }}</button>
            </form>
            <form method="POST" action="{{ route('expense-categories.destroy',$category) }}">
                @csrf @method('DELETE')
                <button class="button">{{ __('subscriptions.delete') }}</button>
            </form>
        </x-panel>
    @empty
        <x-empty-state :title="__('subscriptions.empty_categories')" />
    @endforelse
@endsection
