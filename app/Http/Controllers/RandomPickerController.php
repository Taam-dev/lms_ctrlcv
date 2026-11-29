<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RandomPickerController extends Controller
{
    /**
     * Display the Random Picker Game Hub.
     */
    public function index(Request $request): View
    {
        $sampleStudents = [
            'Nguyễn Văn An',
            'Trần Thị Bích',
            'Lê Hoàng Nam',
            'Phạm Minh Tuấn',
            'Đỗ Quỳnh Anh',
            'Vũ Quốc Bảo',
            'Hoàng Thu Trang',
            'Phan Văn Đức',
            'Đặng Thùy Linh',
            'Bùi Đình Trọng',
            'Dương Gia Huy',
            'Hồ Ngọc Hà',
            'Ngô Kiến Huy',
            'Mai Phương Thúy',
            'Trịnh Thăng Bình',
            'Lý Hải',
            'Đinh Tiến Đạt',
            'Lâm Khánh Chi',
            'Tạ Quang Thắng',
            'Võ Hoàng Yến',
        ];

        $teacherCourses = [];
        if (auth()->check()) {
            $user = auth()->user();
            if ($user->isAdmin() || $user->isTeacher() || $user->isInstructor()) {
                $query = $user->isAdmin()
                    ? Course::query()
                    : Course::where('teacher_id', $user->id);

                $teacherCourses = $query->with(['enrollments.student:id,name'])
                    ->select('id', 'title')
                    ->get()
                    ->map(function ($c) {
                        return [
                            'id' => $c->id,
                            'title' => $c->title,
                            'students' => $c->enrollments
                                ->map(fn ($e) => $e->student?->name)
                                ->filter()
                                ->values()
                                ->all(),
                        ];
                    })
                    ->filter(fn ($c) => count($c['students']) > 0)
                    ->values()
                    ->all();
            }
        }

        return view('random.index', [
            'sampleStudents' => $sampleStudents,
            'teacherCourses' => $teacherCourses,
        ]);
    }
}
