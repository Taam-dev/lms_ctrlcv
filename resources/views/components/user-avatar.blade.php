@props([
    'user' => null,
    'name' => null,
    'size' => 'w-8 h-8',
    'rounded' => 'rounded-full',
    'textSize' => 'text-xs',
    'fallbackClass' => 'bg-pink-600 text-white',
    'imgClass' => '',
])

@once
    <style>
        @keyframes avatarGlowPulse {
            0%, 100% {
                filter: drop-shadow(0 0 4px var(--avatar-glow-color, #ec4899));
            }
            50% {
                filter: drop-shadow(0 0 10px var(--avatar-glow-color, #ec4899));
            }
        }
        .avatar-glow-active {
            animation: avatarGlowPulse 2.4s ease-in-out infinite;
        }
    </style>
@endonce

@php
    $displayName = $user?->name ?? $name ?? 'U';
    $avatarUrl = $user?->avatar_url;
    $hasGlow = $user && method_exists($user, 'hasActiveGlowFrame') && $user->hasActiveGlowFrame();
    $glowStyle = $hasGlow ? $user->avatar_frame_style : '';
    $initial = strtoupper(mb_substr($displayName, 0, 1, 'UTF-8'));
@endphp

@if($avatarUrl)
    <img src="{{ $avatarUrl }}"
         alt="{{ $displayName }}"
         @if($glowStyle !== '') style="{{ $glowStyle }}" @endif
         {{ $attributes->merge([
             'class' => trim("{$size} {$rounded} object-cover shrink-0 {$imgClass} " . ($hasGlow ? 'avatar-glow-active' : '')),
         ]) }} />
@else
    <div @if($glowStyle !== '') style="{{ $glowStyle }}" @endif
         {{ $attributes->merge([
             'class' => trim("{$size} {$rounded} {$fallbackClass} flex items-center justify-center font-black {$textSize} shrink-0 {$imgClass} " . ($hasGlow ? 'avatar-glow-active' : '')),
         ]) }}>
        {{ $initial }}
    </div>
@endif
