{{-- El navegador comprueba el formato. Solo el servidor conoce el código emitido y su vigencia. --}}
@props(['form'])
<x-identity-field name="account_code" id="account-code" :label="__('account.code')" icon="hash" autocomplete="one-time-code"
    :min="32" :max="32" pattern="[0-9a-fA-F]{32}" :form="$form" />
