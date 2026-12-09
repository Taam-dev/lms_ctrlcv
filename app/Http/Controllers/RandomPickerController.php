<?php

namespace App\Http\Controllers;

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

        return view('random.index', [
            'sampleStudents' => $sampleStudents,
        ]);
    }
}
