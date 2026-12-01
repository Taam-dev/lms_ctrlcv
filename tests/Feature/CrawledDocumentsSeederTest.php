<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Database\Seeders\CrawledDocumentsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrawledDocumentsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_seeder_skips_missing_or_svg_covers_and_assigns_mined_authors(): void
    {
        Storage::fake('public');

        $existingAdmin = User::factory()->create([
            'name' => 'Custom Admin',
            'email' => 'admin@custom-docs.test',
            'password' => Hash::make('keep-custom-secret'),
            'role' => 'admin',
        ]);

        $tempDir = sys_get_temp_dir().'/crawled-docs-seeder-test-'.uniqid();
        File::ensureDirectoryExists($tempDir.'/covers');
        File::ensureDirectoryExists($tempDir.'/files');
        File::ensureDirectoryExists($tempDir.'/avatars');

        try {
            $sampleCover = File::glob(base_path('caotailieu/covers/*.png'))[0] ?? null;
            $sampleAvatar = File::glob(base_path('caotailieu/avatars/*.jpg'))[0] ?? null;
            $this->assertNotNull($sampleCover, 'Expected a sample PNG cover in caotailieu/covers.');
            $this->assertNotNull($sampleAvatar, 'Expected a sample avatar in caotailieu/avatars.');

            File::copy($sampleCover, $tempDir.'/covers/book-valid.png');
            File::put($tempDir.'/covers/book-badge.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100"/></svg>');
            File::copy($sampleAvatar, $tempDir.'/avatars/allen.downey.jpg');

            $samplePdfContent = "%PDF-1.4\n".str_repeat("Sample PDF body content for test.\n", 30);
            File::put($tempDir.'/files/valid-book.pdf', $samplePdfContent);
            File::put($tempDir.'/files/svg-book.pdf', $samplePdfContent);
            File::put($tempDir.'/files/nocover-book.pdf', $samplePdfContent);

            File::put($tempDir.'/users.json', json_encode([
                'default_password' => '12345678910tam',
                'users' => [
                    [
                        'name' => 'Allen Downey',
                        'email' => 'allen.downey@lms.edu.vn',
                        'password' => '12345678910tam',
                        'role' => 'teacher',
                        'avatar_local' => 'avatars/allen.downey.jpg',
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE));

            File::put($tempDir.'/documents.json', json_encode([
                'documents' => [
                    [
                        'title' => 'Think Python 2e &amp; Data Science',
                        'category' => 'Trí tuệ nhân tạo (AI)',
                        'description' => '<p>T&agrave;i li&ecirc;u <em>Python</em> chuẩn:</p><ul><li>Chủ đề 1</li><li>Chủ đề 2</li></ul>',
                        'author_name' => 'Allen Downey',
                        'author_email' => 'allen.downey@lms.edu.vn',
                        'cover_local' => 'covers/book-valid.png',
                        'is_featured' => true,
                        'files' => [
                            [
                                'file_name' => 'valid-book.pdf',
                                'local_path' => 'files/valid-book.pdf',
                                'file_type' => 'pdf',
                                'file_size' => strlen($samplePdfContent),
                            ],
                        ],
                    ],
                    [
                        'title' => 'Tài liệu SVG phải bị bỏ qua',
                        'category' => 'Khoa học máy tính',
                        'description' => 'SVG cover is invalid',
                        'author_name' => 'Allen Downey',
                        'author_email' => 'allen.downey@lms.edu.vn',
                        'cover_local' => 'covers/book-badge.svg',
                        'files' => [
                            ['file_name' => 'svg-book.pdf', 'local_path' => 'files/svg-book.pdf', 'file_type' => 'pdf'],
                        ],
                    ],
                    [
                        'title' => 'Tài liệu thiếu ảnh bìa phải bị bỏ qua',
                        'category' => 'Khoa học máy tính',
                        'description' => 'No cover image',
                        'author_name' => 'Allen Downey',
                        'author_email' => 'allen.downey@lms.edu.vn',
                        'cover_local' => null,
                        'files' => [
                            ['file_name' => 'nocover-book.pdf', 'local_path' => 'files/nocover-book.pdf', 'file_type' => 'pdf'],
                        ],
                    ],
                    [
                        'title' => 'Tài liệu thiếu file đính kèm phải bị bỏ qua',
                        'category' => 'Khoa học máy tính',
                        'description' => 'No file',
                        'author_name' => 'Allen Downey',
                        'author_email' => 'allen.downey@lms.edu.vn',
                        'cover_local' => 'covers/book-valid.png',
                        'files' => [],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE));

            (new CrawledDocumentsSeeder)->seedFromDirectory($tempDir);

            $this->assertDatabaseCount('documents', 1);
            $document = Document::with(['user', 'files'])->firstOrFail();

            $this->assertSame('Think Python 2e & Data Science', $document->title);
            $this->assertSame("Tài liêu Python chuẩn:\n\n- Chủ đề 1\n- Chủ đề 2", $document->description);
            $this->assertSame('documents/covers/crawled/book-valid.png', $document->cover_image);
            Storage::disk('public')->assertExists('documents/covers/crawled/book-valid.png');

            $this->assertCount(1, $document->files);
            Storage::disk('public')->assertExists($document->files->first()->file_path);

            $this->assertSame('allen.downey@lms.edu.vn', $document->user->email);
            $this->assertSame('avatars/crawled-docs/allen.downey.jpg', $document->user->avatar);
            Storage::disk('public')->assertExists('avatars/crawled-docs/allen.downey.jpg');
            $this->assertTrue(Hash::check('12345678910tam', $document->user->password));

            $existingAdmin->refresh();
            $this->assertTrue(Hash::check('keep-custom-secret', $existingAdmin->password));
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    public function test_caotailieu_dataset_has_verified_raster_covers_files_and_mined_authors(): void
    {
        $docsPayload = json_decode((string) File::get(base_path('caotailieu/documents.json')), true);
        $usersPayload = json_decode((string) File::get(base_path('caotailieu/users.json')), true);

        $this->assertIsArray($docsPayload['documents'] ?? null);
        $this->assertGreaterThanOrEqual(45, count($docsPayload['documents']));
        $this->assertSame('12345678910tam', $usersPayload['default_password'] ?? null);
        $this->assertNotEmpty($usersPayload['users'] ?? []);

        $userEmails = array_column($usersPayload['users'], 'email');
        foreach ($usersPayload['users'] as $user) {
            $this->assertSame('12345678910tam', $user['password'] ?? null);
        }

        foreach ($docsPayload['documents'] as $doc) {
            $cover = (string) ($doc['cover_local'] ?? '');
            $this->assertNotSame('', $cover);
            $this->assertFileExists(base_path('caotailieu/'.$cover));
            $this->assertNotSame('svg', strtolower(pathinfo($cover, PATHINFO_EXTENSION)));

            $this->assertContains($doc['author_email'] ?? '', $userEmails);
            $this->assertNotEmpty($doc['files'] ?? []);
            foreach ($doc['files'] as $file) {
                $this->assertFileExists(base_path('caotailieu/'.$file['local_path']));
            }

            $title = (string) ($doc['title'] ?? '');
            $description = (string) ($doc['description'] ?? '');
            $this->assertDoesNotMatchRegularExpression('/<\/?(?:p|ul|ol|li|em|strong|br|div)\b/i', $description);
            $this->assertDoesNotMatchRegularExpression('/&(?:agrave|aacute|amp|nbsp|rsquo);|&#\d+;/i', $description);
            $this->assertDoesNotMatchRegularExpression('/<\/?(?:p|ul|ol|li|em|strong|br|div)\b|&(?:amp|nbsp);/i', $title);
        }
    }
}
