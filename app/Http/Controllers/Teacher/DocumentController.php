<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DocumentController as PublicDocumentController;
use App\Models\Document;
use App\Models\DocumentFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DocumentController extends Controller
{
    /**
     * Danh sách tài liệu thuộc quyền quản lý của giảng viên đang đăng nhập.
     */
    public function index(Request $request): View
    {
        $teacherId = $request->user()->id;

        $query = Document::where('user_id', $teacherId)
            ->with(['files'])
            ->withCount('files');

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('files', function ($fq) use ($search): void {
                        $fq->where('file_name', 'like', "%{$search}%");
                    });
            });
        }

        $selectedCategory = $request->input('category');
        if ($selectedCategory && in_array($selectedCategory, PublicDocumentController::CATEGORIES, true)) {
            $query->where('category', $selectedCategory);
        }

        $sort = $request->input('sort', 'newest');
        match ($sort) {
            'downloads' => $query->orderBy('download_count', 'desc')->orderBy('id', 'desc'),
            'views' => $query->orderBy('view_count', 'desc')->orderBy('id', 'desc'),
            'name' => $query->orderBy('title', 'asc'),
            default => $query->orderBy('id', 'desc'),
        };

        $documents = $query->paginate(15)->withQueryString();

        $teacherDocIds = Document::where('user_id', $teacherId)->pluck('id');
        $totalDocuments = $teacherDocIds->count();
        $totalFiles = DocumentFile::whereIn('document_id', $teacherDocIds)->count();
        $totalDownloads = (int) Document::where('user_id', $teacherId)->sum('download_count');
        $totalViews = (int) Document::where('user_id', $teacherId)->sum('view_count');

        $categoryCounts = Document::where('user_id', $teacherId)
            ->selectRaw('category, count(*) as count')
            ->groupBy('category')
            ->pluck('count', 'category')
            ->toArray();

        return view('teacher.documents.index', [
            'documents' => $documents,
            'categories' => PublicDocumentController::CATEGORIES,
            'categoryCounts' => $categoryCounts,
            'selectedCategory' => $selectedCategory,
            'search' => $search,
            'sort' => $sort,
            'totalDocuments' => $totalDocuments,
            'totalFiles' => $totalFiles,
            'totalDownloads' => $totalDownloads,
            'totalViews' => $totalViews,
        ]);
    }

    /**
     * Giao diện đăng tài liệu mới trong GV Panel.
     */
    public function create(): View
    {
        return view('teacher.documents.create', [
            'categories' => PublicDocumentController::CATEGORIES,
            'defaultCovers' => PublicDocumentController::DEFAULT_COVERS,
        ]);
    }

    /**
     * Lưu tài liệu mới của giảng viên.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'cover_image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image_cropped_data' => ['nullable', 'string'],
            'cover_image_url' => ['nullable', 'url', 'max:500'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'file', 'max:51200'],
        ], [
            'title.required' => 'Vui lòng nhập tên tài liệu.',
            'category.required' => 'Vui lòng chọn chuyên mục tài liệu.',
            'files.required' => 'Vui lòng tải lên ít nhất 1 tệp tin đính kèm.',
            'files.min' => 'Vui lòng tải lên ít nhất 1 tệp tin đính kèm.',
            'files.*.max' => 'Mỗi tệp tin tải lên tối đa 50MB.',
            'cover_image_file.max' => 'Ảnh bìa tải lên không vượt quá 5MB.',
        ]);

        $coverPath = $this->resolveCoverImage($request, $validated['category'], $validated['cover_image_url'] ?? null)
            ?? (PublicDocumentController::DEFAULT_COVERS[$validated['category']] ?? PublicDocumentController::DEFAULT_COVERS['Tài liệu khác']);

        $document = Document::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'description' => $validated['description'] ?? null,
            'cover_image' => $coverPath,
            'view_count' => 0,
            'download_count' => 0,
            'is_featured' => false,
        ]);

        $this->storeUploadedFiles($request, $document, 'files');

        return redirect()->route($this->routeBase($request).'.documents.index')
            ->with('success', 'Đã đăng tài liệu "'.$document->title.'" vào Kho Tài Liệu thành công!');
    }

    /**
     * Form chỉnh sửa tài liệu của chính giảng viên.
     */
    public function edit(Request $request, Document $document): View
    {
        abort_if($document->user_id !== $request->user()->id, 403, 'Bạn không có quyền chỉnh sửa tài liệu này.');

        $document->load('files');

        return view('teacher.documents.edit', [
            'document' => $document,
            'categories' => PublicDocumentController::CATEGORIES,
            'defaultCovers' => PublicDocumentController::DEFAULT_COVERS,
        ]);
    }

    /**
     * Cập nhật thông tin, ảnh bìa và tệp tin đính kèm cho tài liệu của giảng viên.
     */
    public function update(Request $request, Document $document): RedirectResponse
    {
        abort_if($document->user_id !== $request->user()->id, 403, 'Bạn không có quyền chỉnh sửa tài liệu này.');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'cover_image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image_cropped_data' => ['nullable', 'string'],
            'cover_image_url' => ['nullable', 'url', 'max:500'],
            'new_files' => ['nullable', 'array'],
            'new_files.*' => ['file', 'max:51200'],
            'delete_file_ids' => ['nullable', 'array'],
            'delete_file_ids.*' => ['integer'],
        ], [
            'title.required' => 'Vui lòng nhập tên tài liệu.',
            'category.required' => 'Vui lòng chọn chuyên mục tài liệu.',
            'new_files.*.max' => 'Mỗi tệp tin tải lên tối đa 50MB.',
            'cover_image_file.max' => 'Ảnh bìa tải lên không vượt quá 5MB.',
        ]);

        $newCover = $this->resolveCoverImage($request, $validated['category'], $validated['cover_image_url'] ?? null, $document->cover_image);
        if ($newCover !== null) {
            $document->cover_image = $newCover;
        }

        $document->title = $validated['title'];
        $document->category = $validated['category'];
        $document->description = $validated['description'] ?? null;
        $document->save();

        if (! empty($validated['delete_file_ids'])) {
            $filesToDelete = DocumentFile::where('document_id', $document->id)
                ->whereIn('id', $validated['delete_file_ids'])
                ->get();

            foreach ($filesToDelete as $df) {
                if (Storage::disk('public')->exists($df->file_path)) {
                    Storage::disk('public')->delete($df->file_path);
                }
                $df->delete();
            }
        }

        $this->storeUploadedFiles($request, $document, 'new_files');

        return redirect()->route($this->routeBase($request).'.documents.index')
            ->with('success', 'Đã cập nhật thông tin tài liệu "'.$document->title.'" thành công!');
    }

    /**
     * Xóa tài liệu của chính giảng viên.
     */
    public function destroy(Request $request, Document $document): RedirectResponse
    {
        abort_if($document->user_id !== $request->user()->id, 403, 'Bạn không có quyền xóa tài liệu này.');

        $document->load('files');
        foreach ($document->files as $file) {
            if (Storage::disk('public')->exists($file->file_path)) {
                Storage::disk('public')->delete($file->file_path);
            }
        }

        $this->deleteLocalCover($document->cover_image);

        $title = $document->title;
        $document->delete();

        return redirect()->route($this->routeBase($request).'.documents.index')
            ->with('success', 'Đã xóa tài liệu "'.$title.'" khỏi hệ thống!');
    }

    /**
     * API thống kê lượt tải và lượt xem thời gian thực cho tài liệu của giảng viên.
     */
    public function stats(Request $request): JsonResponse
    {
        $teacherId = $request->user()->id;
        $teacherDocIds = Document::where('user_id', $teacherId)->pluck('id');
        $totalDownloads = (int) Document::where('user_id', $teacherId)->sum('download_count');
        $totalViews = (int) Document::where('user_id', $teacherId)->sum('view_count');

        $docs = Document::where('user_id', $teacherId)
            ->select('id', 'download_count', 'view_count')
            ->get()
            ->mapWithKeys(function (Document $doc): array {
                return [$doc->id => [
                    'download_count' => (int) $doc->download_count,
                    'formatted_download_count' => number_format($doc->download_count),
                    'view_count' => (int) $doc->view_count,
                    'formatted_view_count' => number_format($doc->view_count),
                ]];
            });

        return response()->json([
            'total_downloads' => $totalDownloads,
            'total_views' => $totalViews,
            'total_documents' => $teacherDocIds->count(),
            'total_files' => DocumentFile::whereIn('document_id', $teacherDocIds)->count(),
            'documents' => $docs,
        ]);
    }

    /**
     * Xác định tiền tố route đang dùng (`instructor` hoặc `teacher`).
     */
    protected function routeBase(Request $request): string
    {
        return $request->routeIs('teacher.*') ? 'teacher' : 'instructor';
    }

    /**
     * Xử lý ảnh bìa từ file upload, ảnh crop base64 hoặc URL ngoài.
     */
    protected function resolveCoverImage(Request $request, string $category, ?string $coverUrl = null, ?string $existingCover = null): ?string
    {
        if ($request->hasFile('cover_image_file')) {
            $this->deleteLocalCover($existingCover);

            return $request->file('cover_image_file')->store('documents/covers', 'public');
        }

        if ($request->filled('cover_image_cropped_data') && str_starts_with((string) $request->cover_image_cropped_data, 'data:image/')) {
            if (preg_match('/^data:image\/(\w+);base64,/', (string) $request->cover_image_cropped_data, $type)) {
                $raw = substr((string) $request->cover_image_cropped_data, strpos((string) $request->cover_image_cropped_data, ',') + 1);
                $decoded = base64_decode($raw);
                if ($decoded !== false) {
                    $this->deleteLocalCover($existingCover);
                    $ext = strtolower($type[1] === 'jpeg' ? 'jpg' : $type[1]);
                    $fileName = 'documents/covers/'.Str::uuid().'.'.$ext;
                    Storage::disk('public')->put($fileName, $decoded);

                    return $fileName;
                }
            }
        }

        if (! empty($coverUrl)) {
            return $coverUrl;
        }

        return null;
    }

    /**
     * Lưu danh sách tệp đính kèm được upload lên storage public.
     */
    protected function storeUploadedFiles(Request $request, Document $document, string $field): void
    {
        if (! $request->hasFile($field)) {
            return;
        }

        foreach ($request->file($field) as $file) {
            if (! $file->isValid()) {
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $ext = strtolower($file->getClientOriginalExtension() ?: 'file');
            $fileSize = $file->getSize();
            $storedPath = $file->store('documents/'.$document->id, 'public');

            DocumentFile::create([
                'document_id' => $document->id,
                'file_name' => $originalName,
                'file_path' => $storedPath,
                'file_size' => $fileSize,
                'file_type' => $ext,
                'download_count' => 0,
            ]);
        }
    }

    /**
     * Xóa ảnh bìa lưu cục bộ nếu tồn tại.
     */
    protected function deleteLocalCover(?string $coverPath): void
    {
        if ($coverPath && ! str_starts_with($coverPath, 'http') && Storage::disk('public')->exists($coverPath)) {
            Storage::disk('public')->delete($coverPath);
        }
    }
}
