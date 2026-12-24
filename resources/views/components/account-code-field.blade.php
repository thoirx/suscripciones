@props(['form' => null])
<div class="field zs-field">
    <span><label for="account-code">{{ __('account.code') }}</label></span>
    <input id="account-code" name="account_code" type="text" autocomplete="one-time-code"
           autocapitalize="off" spellcheck="false" minlength="32" maxlength="32" pattern="[0-9a-fA-F]{32}" required
           @if (($form === null || session('feedback_form') === $form) && $errors->has('account_code')) aria-invalid="true" aria-describedby="account-code-error" @endif>
    <x-field-feedback name="account_code" id="account-code" :form="$form" />
</div>
