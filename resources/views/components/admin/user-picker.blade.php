@props([
    'name',
    'inputId' => null,
    'pickerData' => null,
    'defaultSelectedId' => null,
    'searchUrl' => null,
    'placeholder' => 'Tìm kiếm theo tên hoặc email...',
])

@php
    $resolvedId = $inputId ?: $name;
    $resolvedSearchUrl = $searchUrl ?: route('admin.users.search');
    $effectiveSelectedId = old($name, $defaultSelectedId);
    $effectiveSelectedId = is_numeric($effectiveSelectedId) ? (int) $effectiveSelectedId : null;

    if (is_array($pickerData) && isset($pickerData['options'])) {
        $initialOptions = $pickerData['options'];
        $totalCount = (int) ($pickerData['total_count'] ?? count($initialOptions));
        $selectedOption = $pickerData['selected'] ?? null;

        if ($effectiveSelectedId !== null && ($selectedOption['id'] ?? null) !== $effectiveSelectedId) {
            $selectedOption = collect($initialOptions)->firstWhere('id', $effectiveSelectedId);
            if ($selectedOption === null) {
                $fetched = \App\Models\User::find($effectiveSelectedId, ['id', 'name', 'email', 'role', 'avatar', 'avatar_frame', 'avatar_frame_color']);
                if ($fetched !== null) {
                    $selectedOption = $fetched->toPickerOption();
                    array_unshift($initialOptions, $selectedOption);
                }
            }
        }
    } else {
        $fallbackData = \App\Models\User::staffPickerData($effectiveSelectedId);
        $initialOptions = $fallbackData['options'];
        $totalCount = $fallbackData['total_count'];
        $selectedOption = $fallbackData['selected'];
    }
@endphp

<x-admin.searchable-select
    :name="$name"
    :input-id="$resolvedId"
    :initial-options="$initialOptions"
    :total-count="$totalCount"
    :selected="$selectedOption"
    :search-url="$resolvedSearchUrl"
    :placeholder="$placeholder"
    empty-option-label="-- Chọn tác giả / người đăng tải --"
    :nullable="false"
    :show-avatar="true"
    search-hint="Gõ tên hoặc email"
    data-admin-user-picker="true" />
