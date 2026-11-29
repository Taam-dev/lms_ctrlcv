<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DocumentController as PublicDocumentController;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DocumentController extends Controller
{
    /**
     * Danh sách tài liệu trong Admin Panel
     */
    public function index(Request $request): View
    {
        $query = Document::with(['user:id,name,avatar,role,email', 'files'])
            ->withCount('files');

        // Tìm kiếm
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('files', function ($fq) use ($search) {
                        $fq->where('file_name', 'like', "%{$search}%");
                    });
            });
        }

        // Lọc theo Chuyên mục
        $selectedCategory = $request->input('category');
        if ($selectedCategory && in_array($selectedCategory, PublicDocumentController::CATEGORIES, true)) {
            $query->where('category', $selectedCategory);
        }

        // Sắp xếp
        $sort = $request->input('sort', 'newest');
        match ($sort) {
            'downloads' => $query->orderBy('download_count', 'desc')->orderBy('id', 'desc'),
            'views' => $query->orderBy('view_count', 'desc')->orderBy('id', 'desc'),
            'name' => $query->orderBy('title', 'asc'),
            default => $query->orderBy('is_featured', 'desc')->orderBy('id', 'desc'),
        };

        $documents = $query->paginate(15)->withQueryString();

        // Thống kê nhanh
        $totalDocuments = Document::count();
        $totalFiles = DocumentFile::count();
        $totalDownloads = (int) Document::sum('download_count');
        $featuredCount = Document::where('is_featured', true)->count();

        // Danh mục kèm số lượng
        $categoryCounts = Document::selectRaw('category, count(*) as count')
            ->groupBy('category')
            ->pluck('count', 'category')
            ->toArray();

        return view('admin.documents.index', [
            'documents' => $documents,
            'categories' => PublicDocumentController::CATEGORIES,
            'categoryCounts' => $categoryCounts,
            'selectedCategory' => $selectedCategory,
            'search' => $search,
            'sort' => $sort,
            'totalDocuments' => $totalDocuments,
            'totalFiles' => $totalFiles,
            'totalDownloads' => $totalDownloads,
            'featuredCount' => $featuredCount,
        ]);
    }

    /**
     * Form tạo tài liệu mới trong Admin
     */
    public function create(): View
    {
        $teachers = User::whereIn('role', ['teacher', 'admin'])
            ->orderBy('name')
            ->get();

        return view('admin.documents.create', [
            'categories' => PublicDocumentController::CATEGORIES,
            'defaultCovers' => PublicDocumentController::DEFAULT_COVERS,
            'teachers' => $teachers,
        ]);
    }

    /**
     * Lưu tài liệu mới do Admin tạo
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'author_id' => ['nullable', 'exists:users,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'cover_image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image_cropped_data' => ['nullable', 'string'],
            'cover_image_url' => ['nullable', 'url', 'max:500'],
            'is_featured' => ['nullable', 'boolean'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'file', 'max:51200'], // Tối đa 50MB/file
        ], [
            'title.required' => 'Vui lòng nhập tên tài liệu.',
            'category.required' => 'Vui lòng chọn chuyên mục tài liệu.',
            'files.required' => 'Vui lòng tải lên ít nhất 1 tệp tin đính kèm.',
            'files.min' => 'Vui lòng tải lên ít nhất 1 tệp tin đính kèm.',
            'files.*.max' => 'Mỗi tệp tin tải lên tối đa 50MB.',
            'cover_image_file.max' => 'Ảnh bìa tải lên không vượt quá 5MB.',
        ]);

        // Xử lý ảnh bìa
        $coverPath = null;
        if ($request->hasFile('cover_image_file')) {
            $coverPath = $request->file('cover_image_file')->store('documents/covers', 'public');
        } elseif ($request->filled('cover_image_cropped_data') && str_starts_with($request->cover_image_cropped_data, 'data:image/')) {
            if (preg_match('/^data:image\/(\w+);base64,/', $request->cover_image_cropped_data, $type)) {
                $data = substr($request->cover_image_cropped_data, strpos($request->cover_image_cropped_data, ',') + 1);
                $decoded = base64_decode($data);
                if ($decoded !== false) {
                    $ext = strtolower($type[1] === 'jpeg' ? 'jpg' : $type[1]);
                    $fileName = 'documents/covers/'.Str::uuid().'.'.$ext;
                    Storage::disk('public')->put($fileName, $decoded);
                    $coverPath = $fileName;
                }
            }
        } elseif (! empty($validated['cover_image_url'])) {
            $coverPath = $validated['cover_image_url'];
        } else {
            $cat = $validated['category'];
            $coverPath = PublicDocumentController::DEFAULT_COVERS[$cat] ?? PublicDocumentController::DEFAULT_COVERS['Tài liệu khác'];
        }

        $authorId = ! empty($validated['author_id']) ? (int) $validated['author_id'] : $request->user()->id;

        $document = Document::create([
            'user_id' => $authorId,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'description' => $validated['description'] ?? null,
            'cover_image' => $coverPath,
            'view_count' => 0,
            'download_count' => 0,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
        ]);

        // Lưu danh sách tệp đính kèm
        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                if ($file->isValid()) {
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
        }

        return redirect()->route('admin.documents.index')
            ->with('success', 'Đã thêm tài liệu "'.$document->title.'" vào Kho Tài Liệu thành công!');
    }

    /**
     * Form chỉnh sửa tài liệu trong Admin
     */
    public function edit(Document $document): View
    {
        $document->load('files');
        $teachers = User::whereIn('role', ['teacher', 'admin'])
            ->orderBy('name')
            ->get();

        return view('admin.documents.edit', [
            'document' => $document,
            'categories' => PublicDocumentController::CATEGORIES,
            'defaultCovers' => PublicDocumentController::DEFAULT_COVERS,
            'teachers' => $teachers,
        ]);
    }

    /**
     * Cập nhật tài liệu trong Admin
     */
    public function update(Request $request, Document $document): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'author_id' => ['nullable', 'exists:users,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'cover_image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image_cropped_data' => ['nullable', 'string'],
            'cover_image_url' => ['nullable', 'url', 'max:500'],
            'is_featured' => ['nullable', 'boolean'],
            'new_files' => ['nullable', 'array'],
            'new_files.*' => ['file', 'max:51200'],
            'delete_file_ids' => ['nullable', 'array'],
            'delete_file_ids.*' => ['integer'],
        ]);

        // Cập nhật ảnh bìa
        if ($request->hasFile('cover_image_file')) {
            if ($document->cover_image && ! str_starts_with($document->cover_image, 'http') && Storage::disk('public')->exists($document->cover_image)) {
                Storage::disk('public')->delete($document->cover_image);
            }
            $document->cover_image = $request->file('cover_image_file')->store('documents/covers', 'public');
        } elseif ($request->filled('cover_image_cropped_data') && str_starts_with($request->cover_image_cropped_data, 'data:image/')) {
            if (preg_match('/^data:image\/(\w+);base64,/', $request->cover_image_cropped_data, $type)) {
                $data = substr($request->cover_image_cropped_data, strpos($request->cover_image_cropped_data, ',') + 1);
                $decoded = base64_decode($data);
                if ($decoded !== false) {
                    if ($document->cover_image && ! str_starts_with($document->cover_image, 'http') && Storage::disk('public')->exists($document->cover_image)) {
                        Storage::disk('public')->delete($document->cover_image);
                    }
                    $ext = strtolower($type[1] === 'jpeg' ? 'jpg' : $type[1]);
                    $fileName = 'documents/covers/'.Str::uuid().'.'.$ext;
                    Storage::disk('public')->put($fileName, $decoded);
                    $document->cover_image = $fileName;
                }
            }
        } elseif (! empty($validated['cover_image_url'])) {
            $document->cover_image = $validated['cover_image_url'];
        }

        $document->title = $validated['title'];
        $document->category = $validated['category'];
        $document->description = $validated['description'] ?? null;
        if (! empty($validated['author_id'])) {
            $document->user_id = (int) $validated['author_id'];
        }
        $document->is_featured = (bool) ($validated['is_featured'] ?? false);
        $document->save();

        // Xóa tệp đã chọn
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

        // Tải thêm tệp mới
        if ($request->hasFile('new_files')) {
            foreach ($request->file('new_files') as $file) {
                if ($file->isValid()) {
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
        }

        return redirect()->route('admin.documents.index')
            ->with('success', 'Đã cập nhật thông tin tài liệu "'.$document->title.'" thành công!');
    }

    /**
     * Xóa tài liệu khỏi hệ thống
     */
    public function destroy(Document $document): RedirectResponse
    {
        // Xóa toàn bộ file vật lý
        foreach ($document->files as $file) {
            if (Storage::disk('public')->exists($file->file_path)) {
                Storage::disk('public')->delete($file->file_path);
            }
        }

        // Xóa ảnh bìa nếu là file local
        if ($document->cover_image && ! str_starts_with($document->cover_image, 'http') && Storage::disk('public')->exists($document->cover_image)) {
            Storage::disk('public')->delete($document->cover_image);
        }

        $title = $document->title;
        $document->delete();

        return redirect()->route('admin.documents.index')
            ->with('success', 'Đã xóa tài liệu "'.$title.'" khỏi hệ thống!');
    }

    /**
     * API thống kê số liệu thời gian thực cho Admin Panel
     */
    public function stats(): JsonResponse
    {
        $totalDownloads = (int) Document::sum('download_count');
        $totalDocuments = (int) Document::count();
        $totalFiles = (int) DocumentFile::count();
        $featuredCount = (int) Document::where('is_featured', true)->count();

        $docs = Document::select('id', 'download_count', 'view_count')
            ->get()
            ->mapWithKeys(function (Document $doc) {
                return [$doc->id => [
                    'download_count' => (int) $doc->download_count,
                    'formatted_download_count' => number_format($doc->download_count),
                    'view_count' => (int) $doc->view_count,
                    'formatted_view_count' => number_format($doc->view_count),
                ]];
            });

        return response()->json([
            'total_downloads' => $totalDownloads,
            'formatted_total_downloads' => number_format($totalDownloads),
            'total_documents' => $totalDocuments,
            'total_files' => $totalFiles,
            'featured_count' => $featuredCount,
            'documents' => $docs,
        ]);
    }
}
