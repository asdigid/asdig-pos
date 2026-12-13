@props(['name'])

<svg class="receipt-action-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('print')
            <path d="M6 8V3h12v5M6 17H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
            <path d="M6 14h12v7H6zM18 11h1"/>
            @break
        @case('whatsapp')
            <path d="M21 11.7a9 9 0 0 1-13.3 8L3 21l1.3-4.5A9 9 0 1 1 21 11.7Z"/>
            <path d="M8.2 7.5c-.7 0-1.2.6-1.2 1.5 0 2.8 3.6 6.5 6.7 6.5.8 0 1.6-.6 1.6-1.3l-2.5-1.3-.8 1c-1.4-.6-2.4-1.6-3-3l.9-.8-1.2-2.6h-.5Z"/>
            @break
        @case('telegram')
            <path d="m3 10 18-7-4 18-5-5-3 3v-5L3 10Zm6 4L21 3M9 14l3 2"/>
            @break
        @case('email')
            <rect x="3" y="5" width="18" height="14" rx="2"/>
            <path d="m3 7 9 6 9-6"/>
            @break
    @endswitch
</svg>
