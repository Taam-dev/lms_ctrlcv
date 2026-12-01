@props([
    'language' => 'javascript',
    'size' => 'w-5 h-5',
])

@php
    $lang = strtolower((string) $language);
@endphp

@switch($lang)
    @case('javascript')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0 rounded-[4px]"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect width="24" height="24" rx="4" fill="#F7DF1E"/>
            <path d="M13.5 17.7c.4.7.8 1.2 1.7 1.2.8 0 1.3-.4 1.3-1 0-.7-.5-.9-1.5-1.3l-.5-.2c-1.4-.6-2.3-1.4-2.3-3 0-1.5 1.1-2.6 2.9-2.6 1.3 0 2.2.4 2.8 1.6l-1.5 1c-.3-.6-.7-.8-1.3-.8-.6 0-1 .4-1 .8 0 .6.4.8 1.3 1.2l.5.2c1.7.7 2.6 1.4 2.6 3.1 0 1.8-1.4 2.8-3.3 2.8-1.8 0-3-.9-3.6-2l1.6-.8zm-6.1.2c.3.5.6.9 1.2.9.6 0 1-.2 1-1.2V11h1.9v6.7c0 2-1.2 2.9-2.9 2.9-1.5 0-2.4-.8-2.9-1.7l1.7-1z" fill="#18181B"/>
        </svg>
        @break

    @case('typescript')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0 rounded-[4px]"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect width="24" height="24" rx="4" fill="#3178C6"/>
            <path d="M10.7 12.7H8.4V19H6.5v-6.3H4.2V11h6.5v1.7zm4.6 5c.4.7.9 1.1 1.8 1.1.7 0 1.2-.3 1.2-.9 0-.6-.5-.8-1.4-1.2l-.5-.2c-1.3-.5-2.1-1.3-2.1-2.8 0-1.4 1.1-2.5 2.7-2.5 1.2 0 2 .4 2.6 1.4l-1.4.9c-.3-.5-.7-.8-1.2-.8-.5 0-.9.3-.9.8 0 .5.3.8 1.2 1.1l.5.2c1.5.7 2.4 1.3 2.4 2.9 0 1.7-1.3 2.6-3.1 2.6-1.7 0-2.8-.8-3.4-1.8l1.6-.8z" fill="#FFFFFF"/>
        </svg>
        @break

    @case('python')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M11.9 2C7.4 2 7.7 3.9 7.7 3.9v2h4.3v.6H6.1S3.2 6.2 3.2 10.6c0 4.4 2.5 4.2 2.5 4.2h1.5v-2.1s-.1-2.5 2.4-2.5h4.2s2.3 0 2.3-2.2V4.3S16.5 2 11.9 2zm-2.3 1.3c.4 0 .8.4.8.8s-.4.8-.8.8-.8-.4-.8-.8.4-.8.8-.8z" fill="#3776AB"/>
            <path d="M12.1 22c4.5 0 4.2-1.9 4.2-1.9v-2h-4.3v-.6h5.9s2.9.3 2.9-4.1c0-4.4-2.5-4.2-2.5-4.2h-1.5v2.1s.1 2.5-2.4 2.5h-4.2s-2.3 0-2.3 2.2v3.7S7.5 22 12.1 22zm2.3-1.3c-.4 0-.8-.4-.8-.8s.4-.8.8-.8.8.4.8.8-.4.8-.8.8z" fill="#FFD43B"/>
        </svg>
        @break

    @case('php')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <ellipse cx="12" cy="12" rx="11" ry="6.5" fill="#777BB4"/>
            <text x="12" y="14.2" text-anchor="middle" fill="#FFFFFF" font-family="ui-sans-serif, system-ui, sans-serif" font-weight="900" font-size="7.5" letter-spacing="-0.4">php</text>
        </svg>
        @break

    @case('cpp')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 2L3.3 7v10L12 22l8.7-5V7L12 2z" fill="#00599C"/>
            <path d="M12 22l8.7-5V7L12 12v10z" fill="#004482"/>
            <text x="12" y="14.5" text-anchor="middle" fill="#FFFFFF" font-family="ui-sans-serif, system-ui, sans-serif" font-weight="900" font-size="7.5">C++</text>
        </svg>
        @break

    @case('c')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 2L3.3 7v10L12 22l8.7-5V7L12 2z" fill="#283593"/>
            <path d="M12 22l8.7-5V7L12 12v10z" fill="#1A237E"/>
            <text x="12" y="15.2" text-anchor="middle" fill="#FFFFFF" font-family="ui-sans-serif, system-ui, sans-serif" font-weight="900" font-size="10">C</text>
        </svg>
        @break

    @case('java')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M9.5 16.5s-.8.5.6.7c1.7.2 2.6.2 4.5-.2 0 0 .5.3 1.2.6-4.2 1.8-9.5-.1-6.3-1.1zm-.5-2.1s-.9.7.5.8c1.8.2 3.3.2 5.8-.3 0 0 .3.3.9.5-5 1.5-10.6.1-7.2-1z" fill="#5382A1"/>
            <path d="M12.9 10.7c1 1.1-.3 2.1-.3 2.1s2.6-1.3 1.4-3c-1.1-1.5-2-2.3 2.7-4.9 0 0-7.4 1.8-3.8 5.8z" fill="#EA2D2E"/>
            <path d="M17.3 18.2s.6.5-.7.9c-2.5.7-10.3 1-12.5 0-.8-.3.7-.8 1.2-.9.5-.1.8-.1.8-.1-.9-.6-5.8 1.2-2.5 1.8 9.1 1.4 16.5-.6 13.7-1.7z" fill="#5382A1"/>
            <path d="M9.8 12.2s-3.7.9-1.3 1.2c1 .1 3 .1 4.9-.1 1.5-.1 3-.4 3-.4s-.5.2-.9.5c-3.7 1-10.8.5-8.8-.5 1.7-.8 3.1-.7 3.1-.7z" fill="#5382A1"/>
            <path d="M12.4 2.5s1.9 1.9-1.8 4.8c-3 2.4-.7 3.7 0 5.3-1.8-1.6-3-3-2.2-4.3 1.3-1.9 4.8-2.8 4-5.8z" fill="#EA2D2E"/>
        </svg>
        @break

    @case('csharp')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 2L3.3 7v10L12 22l8.7-5V7L12 2z" fill="#68217A"/>
            <path d="M12 22l8.7-5V7L12 12v10z" fill="#512BD4"/>
            <text x="12" y="14.8" text-anchor="middle" fill="#FFFFFF" font-family="ui-sans-serif, system-ui, sans-serif" font-weight="900" font-size="8">C#</text>
        </svg>
        @break

    @case('go')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0 rounded-[4px]"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect width="24" height="24" rx="5" fill="#00ADD8"/>
            <text x="12" y="15.2" text-anchor="middle" fill="#FFFFFF" font-family="ui-sans-serif, system-ui, sans-serif" font-weight="900" font-style="italic" font-size="9.5">GO</text>
        </svg>
        @break

    @case('rust')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="9.5" fill="#18181B" stroke="#EA580C" stroke-width="2" stroke-dasharray="2.5 1.5"/>
            <text x="12" y="15" text-anchor="middle" fill="#FFFFFF" font-family="Georgia, serif" font-weight="900" font-size="10">R</text>
        </svg>
        @break

    @case('ruby')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M16.5 3.5H7.5L3 8.5 12 21l9-12.5-4.5-5z" fill="#CC342D"/>
            <path d="M3 8.5h18L12 21 3 8.5z" fill="#E11D48"/>
            <path d="M7.5 3.5L9.5 8.5 12 21l2.5-12.5 2-5h-9z" fill="#FB7185" fill-opacity="0.35"/>
        </svg>
        @break

    @case('swift')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0 rounded-[5px]"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect width="24" height="24" rx="5" fill="#F05138"/>
            <path d="M18.3 15.8c.7-2 .1-4.8-2.2-6.8.7 1.3.9 2.6.6 3.7-1.9-1.4-4.1-3.3-5.9-5.3 1.1 1.7 2.5 3.5 3.9 4.9-2-.9-4.1-2.4-5.7-4.1 1 1.8 2.6 3.6 4.7 4.9-2.2.7-4.7.2-6.6-1.1 1.8 2.8 5.2 4.3 8.2 3.4.9.5 1.9 1.2 2.9 1.9-.2-.5-.1-1 .1-1.5z" fill="#FFFFFF"/>
        </svg>
        @break

    @case('kotlin')
        @php $ktGradId = 'ktGrad_' . uniqid(); @endphp
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0 rounded-[4px]"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <defs>
                <linearGradient id="{{ $ktGradId }}" x1="0" y1="24" x2="24" y2="0" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#0095D5"/>
                    <stop offset="50%" stop-color="#7F52FF"/>
                    <stop offset="100%" stop-color="#F88909"/>
                </linearGradient>
            </defs>
            <path d="M3 3h18l-9 9 9 9H3V3z" fill="url(#{{ $ktGradId }})"/>
        </svg>
        @break

    @case('dart')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M6.5 6.5L15 3l6 6-3.5 8.5L11 21l-8-8V6.5h3.5z" fill="#0175C2"/>
            <path d="M6.5 6.5L15 3l6 6-8.5 3.5-6-6z" fill="#29B6F6"/>
            <path d="M3 13l8 8 6.5-3.5-8.5-8-6 3.5z" fill="#00D2B8"/>
        </svg>
        @break

    @case('sql')
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <ellipse cx="12" cy="6" rx="7.5" ry="3" fill="#0F766E"/>
            <path d="M4.5 6v5c0 1.66 3.36 3 7.5 3s7.5-1.34 7.5-3V6" fill="#0D9488"/>
            <path d="M4.5 11v6c0 1.66 3.36 3 7.5 3s7.5-1.34 7.5-3v-6" fill="#14B8A6"/>
            <ellipse cx="12" cy="6" rx="7.5" ry="3" fill="#2DD4BF"/>
        </svg>
        @break

    @default
        <svg {{ $attributes->merge(['class' => "{$size} shrink-0 text-slate-600"]) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/>
        </svg>
@endswitch
