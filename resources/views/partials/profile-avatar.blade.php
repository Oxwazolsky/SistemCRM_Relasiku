@php
    $avatarName = trim((string) ($name ?? ''));
    $avatarWords = preg_split('/\s+/u', $avatarName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $avatarInitials = $avatarName === ''
        ? '?'
        : mb_strtoupper(
            count($avatarWords) > 1
                ? mb_substr($avatarWords[0], 0, 1, 'UTF-8').mb_substr(end($avatarWords), 0, 1, 'UTF-8')
                : mb_substr($avatarName, 0, 1, 'UTF-8'),
            'UTF-8',
        );
    $avatarTone = crc32($avatarName ?: '?') % 4;
    $avatarSize = in_array($size ?? 'md', ['sm', 'md', 'lg'], true) ? $size : 'md';
@endphp
<span class="profile-avatar profile-avatar--{{ $avatarSize }} profile-avatar--tone{{ $avatarTone }}" aria-hidden="true">@if($icon ?? false)<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M4 21a8 8 0 0 1 16 0"/></svg>@else{{ $avatarInitials }}@endif</span>
