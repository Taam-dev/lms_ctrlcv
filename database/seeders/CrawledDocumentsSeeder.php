<?php

namespace Database\Seeders;

use App\Http\Controllers\DocumentController;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CrawledDocumentsSeeder extends Seeder
{
    /**
     * Replace existing documents and physical files with the scraped dataset from caotailieu/documents.json.
     */
    public function run(): void
    {
        $jsonPath = base_path('caotailieu/documents.json');
        if (! File::exists($jsonPath)) {
            $this->command?->warn('Khong tim thay file caotailieu/documents.json');

            return;
        }

        $payload = json_decode((string) File::get($jsonPath), true);
        $docsData = $payload['documents'] ?? [];
        if (empty($docsData)) {
            $this->command?->warn('Danh sach tai lieu trong caotailieu/documents.json dang trong.');

            return;
        }

        $instructors = User::whereIn('role', ['teacher', 'admin'])->get();
        if ($instructors->isEmpty()) {
            $admin = User::firstOrCreate(
                ['email' => 'admin@lms.edu.vn'],
                [
                    'name' => 'Quản trị viên',
                    'password' => bcrypt('password'),
                    'role' => 'admin',
                ]
            );
            $instructors = collect([$admin]);
        }

        // Remove all existing physical document files & crawled covers
        foreach (Storage::disk('public')->directories('documents') as $dir) {
            Storage::disk('public')->deleteDirectory($dir);
        }

        DB::transaction(function () use ($docsData, $instructors): void {
            DocumentFile::query()->delete();
            Document::query()->delete();

            $usedSlugs = [];

            foreach ($docsData as $index => $dData) {
                $title = trim((string) ($dData['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $category = (string) ($dData['category'] ?? 'Tài liệu khác');
                if (! in_array($category, DocumentController::CATEGORIES, true)) {
                    $category = 'Tài liệu khác';
                }

                $author = $instructors->get($index % $instructors->count());

                $coverPath = DocumentController::DEFAULT_COVERS[$category] ?? DocumentController::DEFAULT_COVERS['Tài liệu khác'];
                $coverRel = $dData['cover_local'] ?? null;
                if (! empty($coverRel)) {
                    $absCover = base_path('caotailieu/'.$coverRel);
                    if (File::exists($absCover)) {
                        $destCover = 'documents/covers/crawled/'.basename($coverRel);
                        Storage::disk('public')->put($destCover, File::get($absCover));
                        $coverPath = $destCover;
                    }
                }

                $baseSlug = Str::slug($title) ?: 'tai-lieu';
                $slug = $baseSlug;
                $counter = 1;
                while (isset($usedSlugs[$slug])) {
                    $slug = $baseSlug.'-'.$counter;
                    $counter++;
                }
                $usedSlugs[$slug] = true;

                $viewCount = rand(240, 1850);
                $downloadCount = rand(80, 620);

                $document = Document::create([
                    'user_id' => $author->id,
                    'title' => $title,
                    'slug' => $slug,
                    'category' => $category,
                    'description' => (string) ($dData['description'] ?? ''),
                    'cover_image' => $coverPath,
                    'view_count' => $viewCount,
                    'download_count' => $downloadCount,
                    'is_featured' => (bool) ($dData['is_featured'] ?? false),
                ]);

                $files = $dData['files'] ?? [];
                foreach ($files as $fIdx => $fData) {
                    $localFileRel = $fData['local_path'] ?? '';
                    $absFile = base_path('caotailieu/'.$localFileRel);
                    if ($localFileRel === '' || ! File::exists($absFile)) {
                        continue;
                    }

                    $fileName = (string) ($fData['file_name'] ?? basename($absFile));
                    $ext = strtolower((string) ($fData['file_type'] ?? pathinfo($fileName, PATHINFO_EXTENSION)));
                    $storedPath = 'documents/'.$document->id.'/'.Str::random(16).'.'.$ext;

                    Storage::disk('public')->put($storedPath, File::get($absFile));

                    DocumentFile::create([
                        'document_id' => $document->id,
                        'file_name' => $fileName,
                        'file_path' => $storedPath,
                        'file_size' => (int) ($fData['file_size'] ?? File::size($absFile)),
                        'file_type' => $ext,
                        'download_count' => $fIdx === 0 ? $downloadCount : rand(20, 150),
                    ]);
                }
            }
        });
    }
}
