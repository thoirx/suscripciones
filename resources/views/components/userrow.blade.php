@props(['account'])
<div class="userrow">
    <span class="ava">{{ collect(preg_split('/\s+/u',trim($account->name)))->take(2)->map(fn($part)=>mb_strtoupper(mb_substr($part,0,1)))->join('') }}</span>
    <div><b>{{ $account->name }}</b><small>{{ $account->email }}</small></div>
</div>
