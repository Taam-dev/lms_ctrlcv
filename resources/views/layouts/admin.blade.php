@php
    $onDashboard = request()->routeIs('admin.dashboard');
    $tab = request()->query('tab');

    $panelLabel = 'Admin Panel';
    $breadcrumb = $breadcrumb ?? 'Bảng Điều Khiển Quản Trị';
    $panelHome = route('admin.dashboard');
    $topPending = ($pendingCoursesCount ?? 0) + ($pendingQuizzesCount ?? 0) + ($pendingReportsCount ?? 0);

    // tao danh sach badge cho duyet cu the tung muc
    $topPendingBadges = [];
    if (($pendingQuizzesCount ?? 0) > 0) {
        $topPendingBadges[] = [
            'label' => $pendingQuizzesCount . ' bài kiểm tra chờ duyệt',
            'url' => route('admin.quizzes.index', ['status' => 'pending']),
            'class' => 'bg-pink-600 hover:bg-pink-700',
        ];
    }
    if (($pendingCoursesCount ?? 0) > 0) {
        $topPendingBadges[] = [
            'label' => $pendingCoursesCount . ' khóa học chờ duyệt',
            'url' => route('admin.courses.index', ['status' => 'pending']),
            'class' => 'bg-amber-600 hover:bg-amber-700',
        ];
    }
    if (($pendingReportsCount ?? 0) > 0) {
        $topPendingBadges[] = [
            'label' => $pendingReportsCount . ' báo cáo chờ xử lý',
            'url' => route('admin.dashboard', ['tab' => 'reports', 'status' => 'pending']),
            'class' => 'bg-rose-600 hover:bg-rose-700',
        ];
    }

    // fallback url chuyen dung muc cho duyet thay vi mac dinh khoa hoc
    if (($pendingQuizzesCount ?? 0) > 0 && ($pendingCoursesCount ?? 0) === 0 && ($pendingReportsCount ?? 0) === 0) {
        $topPendingUrl = route('admin.quizzes.index', ['status' => 'pending']);
    } elseif (($pendingCoursesCount ?? 0) > 0 && ($pendingQuizzesCount ?? 0) === 0 && ($pendingReportsCount ?? 0) === 0) {
        $topPendingUrl = route('admin.courses.index', ['status' => 'pending']);
    } elseif (($pendingReportsCount ?? 0) > 0 && ($pendingCoursesCount ?? 0) === 0 && ($pendingQuizzesCount ?? 0) === 0) {
        $topPendingUrl = route('admin.dashboard', ['tab' => 'reports', 'status' => 'pending']);
    } elseif (($pendingQuizzesCount ?? 0) > 0 && (request()->routeIs('admin.quizzes.*') || ($onDashboard && $tab === 'quizzes'))) {
        $topPendingUrl = route('admin.quizzes.index', ['status' => 'pending']);
    } elseif (($pendingCoursesCount ?? 0) > 0) {
        $topPendingUrl = route('admin.courses.index', ['status' => 'pending']);
    } elseif (($pendingQuizzesCount ?? 0) > 0) {
        $topPendingUrl = route('admin.quizzes.index', ['status' => 'pending']);
    } else {
        $topPendingUrl = route('admin.dashboard');
    }

    $navGroups = [
        [
            'title' => 'Tổng quan',
            'items' => [
                [
                    'label' => 'Dashboard tổng quan',
                    'href' => route('admin.dashboard', ['tab' => 'overview']),
                    'active' => $onDashboard && (!$tab || $tab === 'overview'),
                ],
            ],
        ],
        [
            'title' => 'Đào tạo & duyệt',
            'items' => [
                [
                    'label' => 'Khóa học / Bài học',
                    'href' => ($pendingCoursesCount ?? 0) > 0 ? route('admin.courses.index', ['status' => 'pending']) : route('admin.courses.index'),
                    'active' => request()->routeIs('admin.courses.*') || ($onDashboard && in_array($tab, ['courses', 'lessons'])),
                    'badge' => ($pendingCoursesCount ?? 0) > 0 ? ($pendingCoursesCount . ' chờ duyệt') : ($totalCoursesCount ?? null),
                    'badgeWarn' => ($pendingCoursesCount ?? 0) > 0,
                ],
                [
                    'label' => 'Bài kiểm tra (Quizzes)',
                    'href' => ($pendingQuizzesCount ?? 0) > 0 ? route('admin.quizzes.index', ['status' => 'pending']) : route('admin.quizzes.index'),
                    'active' => request()->routeIs('admin.quizzes.*') || ($onDashboard && $tab === 'quizzes'),
                    'badge' => ($pendingQuizzesCount ?? 0) > 0 ? ($pendingQuizzesCount . ' chờ duyệt') : ($totalQuizzesCount ?? null),
                    'badgeWarn' => ($pendingQuizzesCount ?? 0) > 0,
                ],
                [
                    'label' => 'Kho tài liệu',
                    'href' => route('admin.documents.index'),
                    'active' => request()->routeIs('admin.documents.*'),
                    'badge' => ($totalDocumentsCount ?? \App\Models\Document::count()) ? (string) ($totalDocumentsCount ?? \App\Models\Document::count()) : null,
                ],
                [
                    'label' => 'Challenge (Code)',
                    'href' => route('admin.challenges.index'),
                    'active' => request()->routeIs('admin.challenges.*'),
                    'badge' => ($totalChallengesCount ?? 0) > 0 ? (string) $totalChallengesCount : null,
                ],
                [
                    'label' => 'Kết quả học viên',
                    'href' => route('admin.dashboard', ['tab' => 'attempts']),
                    'active' => ($onDashboard && $tab === 'attempts') || request()->routeIs('admin.quizzes.results*'),
                    'badge' => ($totalAttemptsCount ?? 0) > 0 ? (string) $totalAttemptsCount : null,
                ],
            ],
        ],
        [
            'title' => 'Người dùng & Báo cáo',
            'items' => [
                [
                    'label' => 'Tài khoản người dùng',
                    'href' => route('admin.dashboard', ['tab' => 'users']),
                    'active' => $onDashboard && $tab === 'users',
                    'badge' => $totalUsersCount ?? null,
                ],
                [
                    'label' => 'Báo cáo vi phạm',
                    'href' => route('admin.dashboard', ['tab' => 'reports']),
                    'active' => $onDashboard && $tab === 'reports',
                    'badge' => ($pendingReportsCount ?? 0) > 0 ? ($pendingReportsCount . ' chờ') : null,
                    'badgeWarn' => ($pendingReportsCount ?? 0) > 0,
                ],
            ],
        ],
        [
            'title' => 'Hệ thống',
            'items' => [
                ['label' => 'Quay về trang chủ', 'href' => route('home')],
                ['label' => 'Hồ sơ cá nhân', 'href' => route('profile.edit'), 'active' => request()->routeIs('profile.*')],
            ],
        ],
    ];
@endphp
@include('layouts.panel')
