<div class="field">
    <span><label for="account-code">{{ __('account.code') }}</label></span>
    <input id="account-code" name="account_code" type="text" autocomplete="one-time-code"
           autocapitalize="off" spellcheck="false" minlength="32" maxlength="32" pattern="[0-9a-fA-F]{32}" required>
</div>
