<?php

namespace Database\Seeders;

use App\Http\Controllers\DocumentController;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CrawledDocumentsSeeder extends Seeder
{
    private const DEFAULT_CRAWLED_PASSWORD = '12345678910tam';

    /**
     * Replace existing documents and physical files with cover-verified documents and mined authors from caotailieu/.
     */
    public function run(): void
    {
        $this->seedFromDirectory(base_path('caotailieu'));
    }

    /**
     * Seed cover-verified documents and mined authors from a custom caotailieu directory.
     */
    public function seedFromDirectory(string $caotailieuDir): void
    {
        $caotailieuDir = rtrim($caotailieuDir, '/\\');
        $jsonPath = $caotailieuDir.'/documents.json';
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

        $hashedPassword = Hash::make(self::DEFAULT_CRAWLED_PASSWORD);

        // Remove existing physical document files & crawled document author avatars
        foreach (Storage::disk('public')->directories('documents') as $dir) {
            Storage::disk('public')->deleteDirectory($dir);
        }
        if (Storage::disk('public')->exists('avatars/crawled-docs')) {
            Storage::disk('public')->deleteDirectory('avatars/crawled-docs');
        }

        [$authorsByEmail, $authorsByName] = $this->seedMinedAuthors($caotailieuDir, $hashedPassword);

        // Keep all crawled/seeded @lms.edu.vn accounts synced on unified password
        User::where('email', 'like', '%@lms.edu.vn')->update(['password' => $hashedPassword]);

        $defaultAuthor = $authorsByEmail['goalkicker@lms.edu.vn']
            ?? $authorsByEmail['voer@lms.edu.vn']
            ?? User::whereIn('role', ['teacher', 'admin'])->first()
            ?? User::updateOrCreate(
                ['email' => 'admin@lms.edu.vn'],
                [
                    'name' => 'Quản trị viên',
                    'password' => $hashedPassword,
                    'role' => 'admin',
                ]
            );

        DB::transaction(function () use (
            $docsData,
            $caotailieuDir,
            &$authorsByEmail,
            &$authorsByName,
            $defaultAuthor,
            $hashedPassword
        ): void {
            DocumentFile::query()->delete();
            Document::query()->delete();

            $usedSlugs = [];

            foreach ($docsData as $dData) {
                $title = preg_replace('/\s+/u', ' ', CrawledCoursesSeeder::sanitizePlainText((string) ($dData['title'] ?? ''))) ?? '';
                if ($title === '') {
                    continue;
                }

                // Collect valid physical files first; skip if none exist
                $validFiles = [];
                foreach ($dData['files'] ?? [] as $fData) {
                    $localFileRel = trim((string) ($fData['local_path'] ?? ''));
                    if ($localFileRel === '') {
                        continue;
                    }
                    $absFile = $caotailieuDir.'/'.$localFileRel;
                    if (File::exists($absFile) && File::size($absFile) > 500) {
                        $fData['_abs_path'] = $absFile;
                        $validFiles[] = $fData;
                    }
                }
                if (empty($validFiles)) {
                    continue;
                }

                // Require a valid real cover image; skip documents without one
                $coverPath = $this->resolveAndStoreDocumentCover($dData, $caotailieuDir);
                if ($coverPath === null) {
                    continue;
                }

                $category = (string) ($dData['category'] ?? 'Tài liệu khác');
                if (! in_array($category, DocumentController::CATEGORIES, true)) {
                    $category = 'Tài liệu khác';
                }

                $author = $this->resolveDocumentAuthor(
                    $dData,
                    $authorsByEmail,
                    $authorsByName,
                    $defaultAuthor,
                    $hashedPassword
                );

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
                    'description' => CrawledCoursesSeeder::sanitizePlainText((string) ($dData['description'] ?? '')),
                    'cover_image' => $coverPath,
                    'view_count' => $viewCount,
                    'download_count' => $downloadCount,
                    'is_featured' => (bool) ($dData['is_featured'] ?? false),
                ]);

                foreach ($validFiles as $fIdx => $fData) {
                    $absFile = $fData['_abs_path'];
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

    /**
     * Seed mined document author accounts from caotailieu/users.json.
     *
     * @return array{0: array<string, User>, 1: array<string, User>}
     */
    private function seedMinedAuthors(string $caotailieuDir, string $hashedPassword): array
    {
        $authorsByEmail = [];
        $authorsByName = [];

        $usersPath = $caotailieuDir.'/users.json';
        if (! File::exists($usersPath)) {
            return [$authorsByEmail, $authorsByName];
        }

        $payload = json_decode((string) File::get($usersPath), true);
        foreach ($payload['users'] ?? [] as $uData) {
            $email = strtolower(trim((string) ($uData['email'] ?? '')));
            $name = trim((string) ($uData['name'] ?? ''));
            if ($email === '' || $name === '') {
                continue;
            }

            $role = ($uData['role'] ?? 'teacher') === 'student' ? 'student' : 'teacher';
            $avatarPath = null;
            $localAvatar = trim((string) ($uData['avatar_local'] ?? ''));
            if ($localAvatar !== '') {
                $absAvatar = $caotailieuDir.'/'.$localAvatar;
                if (File::exists($absAvatar) && File::size($absAvatar) > 500) {
                    $destAvatar = 'avatars/crawled-docs/'.basename($localAvatar);
                    Storage::disk('public')->put($destAvatar, File::get($absAvatar));
                    $avatarPath = $destAvatar;
                }
            } elseif (! empty($uData['avatar_remote'])) {
                $avatarPath = (string) $uData['avatar_remote'];
            }

            // Preserve any existing avatar on user if doc author lacks one
            $existing = User::where('email', $email)->first();
            if ($avatarPath === null && $existing !== null && ! empty($existing->avatar)) {
                $avatarPath = $existing->avatar;
            }

            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $hashedPassword,
                    'role' => $role,
                    'avatar' => $avatarPath,
                ]
            );

            $authorsByEmail[$email] = $user;
            $authorsByName[mb_strtolower($name)] = $user;
        }

        return [$authorsByEmail, $authorsByName];
    }

    /**
     * Validate that a document has a genuine raster cover image and store local files into public storage.
     *
     * @param  array<string, mixed>  $docData
     */
    private function resolveAndStoreDocumentCover(array $docData, string $caotailieuDir): ?string
    {
        $coverRel = trim((string) ($docData['cover_local'] ?? ''));
        if ($coverRel !== '') {
            $absCover = $caotailieuDir.'/'.$coverRel;
            if (! File::exists($absCover)) {
                return null;
            }

            $ext = strtolower(pathinfo($absCover, PATHINFO_EXTENSION));
            if ($ext === 'svg' || $ext === '' || File::size($absCover) < 5000) {
                return null;
            }

            $info = @getimagesize($absCover);
            if (! is_array($info)) {
                return null;
            }

            $width = (int) ($info[0] ?? 0);
            $height = (int) ($info[1] ?? 0);
            if ($width < 200 || $height < 200) {
                return null;
            }

            $destCover = 'documents/covers/crawled/'.basename($coverRel);
            Storage::disk('public')->put($destCover, File::get($absCover));

            return $destCover;
        }

        $remote = trim((string) ($docData['cover_remote'] ?? ''));
        if ($remote !== '' && str_starts_with($remote, 'http') && ! str_ends_with(strtolower($remote), '.svg')) {
            return $remote;
        }

        return null;
    }

    /**
     * Resolve or create the author user corresponding to a crawled document.
     *
     * @param  array<string, mixed>  $docData
     * @param  array<string, User>  $authorsByEmail
     * @param  array<string, User>  $authorsByName
     */
    private function resolveDocumentAuthor(
        array $docData,
        array &$authorsByEmail,
        array &$authorsByName,
        User $defaultAuthor,
        string $hashedPassword
    ): User {
        $authorEmail = strtolower(trim((string) ($docData['author_email'] ?? '')));
        if ($authorEmail !== '' && isset($authorsByEmail[$authorEmail])) {
            return $authorsByEmail[$authorEmail];
        }

        $authorName = trim((string) ($docData['author_name'] ?? ''));
        if ($authorName !== '') {
            $nameKey = mb_strtolower($authorName);
            if (isset($authorsByName[$nameKey])) {
                return $authorsByName[$nameKey];
            }

            $emailLocal = Str::slug($authorName, '.') ?: 'author';
            $resolvedEmail = $authorEmail !== '' ? $authorEmail : ($emailLocal.'@lms.edu.vn');
            $user = User::updateOrCreate(
                ['email' => $resolvedEmail],
                [
                    'name' => $authorName,
                    'password' => $hashedPassword,
                    'role' => 'teacher',
                ]
            );
            $authorsByEmail[strtolower($resolvedEmail)] = $user;
            $authorsByName[$nameKey] = $user;

            return $user;
        }

        return $defaultAuthor;
    }
}
