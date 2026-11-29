@props([
    'member' => null,
    'user' => null,
    'name' => null,
    'size' => 30,
    'fontSize' => null,
])

@php
    // `member` có thể là MODEL (OrganizationMember) hoặc MẢNG (payload dạng
    // array từ `teachersPayload`) → phải tách 2 nhánh, vì `?->` trên mảng sẽ
    // báo lỗi "Attempt to read property ... on array".
    $memberData = is_array($member) ? $member : null;

    if ($memberData !== null) {
        $avatarPath = $memberData['avatar_path'] ?? null;
        $displayName = $name ?: ($memberData['full_name'] ?? 'U');
        $avatarUrl = route('organization.members.avatar', $memberData['id']);
    } else {
        $avatarPath = $member?->avatar_path ?: ($user?->avatar_path ?? null);
        $displayName = $name ?: ($member?->full_name ?? $member?->name ?? $user?->name ?? 'U');

        $currentUser = auth()->user();

        $isSelf = $member === null
            || ($currentUser !== null && (int) $member->user_id === (int) $currentUser->getKey());

        $avatarUrl = $member !== null && ! $isSelf
            ? route('organization.members.avatar', $member)
            : route('account.avatar');
    }

    $initial = strtoupper(mb_substr((string) $displayName, 0, 1));
    $fs = $fontSize ?: ($size >= 44 ? '1.1rem' : ($size >= 36 ? '.9rem' : '.7rem'));
    $style = sprintf('width:%dpx;height:%dpx;font-size:%s;', $size, $size, $fs);
@endphp

@if ($avatarPath)
    <span class="sap-avatar is-image" style="{{ $style }}">
        <img src="{{ $avatarUrl }}" alt="{{ $displayName }}" loading="lazy">
    </span>
@else
    <span class="sap-avatar" style="{{ $style }}">{{ $initial }}</span>
@endif
