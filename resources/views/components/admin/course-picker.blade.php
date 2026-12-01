@props([
    'name' => 'course_id',
    'inputId' => null,
    'pickerData' => null,
    'defaultSelectedId' => null,
    'teacherId' => null,
    'searchUrl' => null,
    'placeholder' => 'Tìm khóa học theo tên hoặc giảng viên...',
])

@php
    $resolvedId = $inputId ?: $name;
    $resolvedSearchUrl = $searchUrl ?: route('admin.courses.search');
    $effectiveSelectedId = old($name, $defaultSelectedId);
    $effectiveSelectedId = is_numeric($effectiveSelectedId) ? (int) $effectiveSelectedId : null;
    $resolvedTeacherId = is_numeric($teacherId) ? (int) $teacherId : null;

    if (is_array($pickerData) && isset($pickerData['options'])) {
        $initialOptions = $pickerData['options'];
        $totalCount = (int) ($pickerData['total_count'] ?? count($initialOptions));
        $selectedOption = $pickerData['selected'] ?? null;

        if ($effectiveSelectedId !== null && ($selectedOption['id'] ?? null) !== $effectiveSelectedId) {
            $selectedOption = collect($initialOptions)->firstWhere('id', $effectiveSelectedId);
            if ($selectedOption === null) {
                $fetchedQuery = \App\Models\Course::with('teacher:id,name');
                if ($resolvedTeacherId !== null) {
                    $fetchedQuery->where('teacher_id', $resolvedTeacherId);
                }
                $fetched = $fetchedQuery->find($effectiveSelectedId, ['id', 'title', 'teacher_id', 'status']);
                if ($fetched !== null) {
                    $selectedOption = $fetched->toPickerOption();
                    array_unshift($initialOptions, $selectedOption);
                }
            }
        } elseif ($effectiveSelectedId === null) {
            $selectedOption = null;
        }
    } else {
        $fallbackData = \App\Models\Course::pickerData($effectiveSelectedId, 30, $resolvedTeacherId);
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
    empty-option-label="Tự do (Không theo khóa học nào)"
    :nullable="true"
    :show-avatar="false"
    search-hint="Gõ tên khóa học hoặc GV"
    data-admin-course-picker="true" />
