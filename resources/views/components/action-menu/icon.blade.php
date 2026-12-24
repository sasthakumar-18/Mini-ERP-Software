@props([
    'name',
])

<svg
    {{ $attributes->merge(['class' => 'h-4 w-4 shrink-0']) }}
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.75"
    aria-hidden="true"
>
    @switch($name)
        @case('view')
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-6.75 9.75-6.75S21.75 12 21.75 12 18 18.75 12 18.75 2.25 12 2.25 12Z" />
            <circle cx="12" cy="12" r="2.25" />
            @break
        @case('edit')
            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L8.25 18.402 4.5 19.5l1.098-3.75L16.862 4.487Z" />
            @break
        @case('print')
            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 9V4.5h10.5V9M6.75 18H5.25A2.25 2.25 0 0 1 3 15.75v-4.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v4.5A2.25 2.25 0 0 1 18.75 18H17.25M6.75 14.25h10.5V21H6.75v-6.75Z" />
            @break
        @case('pdf')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5.25 19.5h13.5" />
            @break
        @case('credit-note')
            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 7.5h7.5M8.25 12h4.5M6 3.75h12A1.5 1.5 0 0 1 19.5 5.25v13.5A1.5 1.5 0 0 1 18 20.25H6A1.5 1.5 0 0 1 4.5 18.75V5.25A1.5 1.5 0 0 1 6 3.75Z" />
            @break
        @case('payment')
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3M3.75 19.5h16.5A1.5 1.5 0 0 0 21.75 18V6A1.5 1.5 0 0 0 20.25 4.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Z" />
            @break
        @case('delete')
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 7.5h12M9.75 7.5V5.25h4.5V7.5M8.25 7.5l.75 12h6l.75-12" />
            @break
        @case('cancel')
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" />
            @break
        @default
            <circle cx="12" cy="12" r="2.25" />
    @endswitch
</svg>
