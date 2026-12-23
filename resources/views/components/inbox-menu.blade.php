@props(['unread'=>0])
<a @class(['bell','new'=>$unread>0]) href="{{ route('inbox.index') }}" aria-label="{{ __('v2.inbox_count',['count'=>$unread]) }}"><x-ui-icon name="bell" :size="20"/></a>
