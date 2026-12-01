<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\User;
use App\Services\Ai\AiGuardrailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_guest_and_students_can_view_documents_index(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        Document::create([
            'user_id' => $teacher->id,
            'title' => 'Tài liệu Lập trình Laravel 11',
            'slug' => 'tai-lieu-lap-trinh-laravel-11',
            'category' => 'Lập trình Web',
            'description' => 'Mô tả tài liệu học tập Laravel',
            'cover_image' => 'https://example.com/cover.jpg',
            'view_count' => 10,
            'download_count' => 5,
        ]);

        $response = $this->get(route('documents.index'));

        $response->assertStatus(200);
        $response->assertSee('Kho Tài Liệu Học Tập');
        $response->assertSee('Tài liệu Lập trình Laravel 11');
        $response->assertSee('Lập trình Web');
    }

    public function test_students_cannot_access_create_document_page(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($student)->get(route('documents.create'));

        $response->assertStatus(403);
    }

    public function test_teacher_can_access_create_document_page(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $response = $this->actingAs($teacher)->get(route('documents.create'));

        $response->assertStatus(200);
        $response->assertSee('Đăng Tải Tài Liệu Học Tập');
    }

    public function test_teacher_can_upload_document_with_multiple_files(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $file1 = UploadedFile::fake()->create('slide-bai-giang.pdf', 500, 'application/pdf');
        $file2 = UploadedFile::fake()->create('source-code.zip', 1200, 'application/zip');

        $response = $this->actingAs($teacher)->post(route('documents.store'), [
            'title' => 'Giáo trình Clean Architecture',
            'category' => 'Khoa học máy tính',
            'description' => 'Hướng dẫn kiến trúc phần mềm chuẩn',
            'cover_image_url' => 'https://example.com/clean-arch.jpg',
            'files' => [$file1, $file2],
        ]);

        $this->assertDatabaseHas('documents', [
            'user_id' => $teacher->id,
            'title' => 'Giáo trình Clean Architecture',
            'category' => 'Khoa học máy tính',
        ]);

        $document = Document::where('title', 'Giáo trình Clean Architecture')->firstOrFail();

        $this->assertCount(2, $document->files);
        $this->assertDatabaseHas('document_files', [
            'document_id' => $document->id,
            'file_name' => 'slide-bai-giang.pdf',
            'file_type' => 'pdf',
        ]);
        $this->assertDatabaseHas('document_files', [
            'document_id' => $document->id,
            'file_name' => 'source-code.zip',
            'file_type' => 'zip',
        ]);

        $response->assertRedirect(route('documents.show', $document->slug ?: $document->id));
    }

    public function test_user_can_view_document_and_download_file(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);

        $document = Document::create([
            'user_id' => $teacher->id,
            'title' => 'Đề thi trắc nghiệm CSDL',
            'slug' => 'de-thi-trac-nghiem-csdl',
            'category' => 'Đề thi & Đề cương ôn tập',
            'description' => 'Đề thi kèm lời giải',
            'view_count' => 0,
            'download_count' => 0,
        ]);

        $storedPath = 'documents/'.$document->id.'/sample_test.docx';
        Storage::disk('public')->put($storedPath, 'Sample test file content');

        $docFile = DocumentFile::create([
            'document_id' => $document->id,
            'file_name' => 'De-thi-CSDL-2026.docx',
            'file_path' => $storedPath,
            'file_size' => 1024,
            'file_type' => 'docx',
            'download_count' => 0,
        ]);

        // Học viên vào xem trang chi tiết
        $viewResponse = $this->actingAs($student)->get(route('documents.show', $document->slug));
        $viewResponse->assertStatus(200);
        $viewResponse->assertSee('Đề thi trắc nghiệm CSDL');
        $viewResponse->assertSee('De-thi-CSDL-2026.docx');

        $this->assertEquals(1, $document->fresh()->view_count);

        // Học viên tải file xuống
        $downloadResponse = $this->actingAs($student)->get(route('documents.files.download', $docFile->id));
        $downloadResponse->assertStatus(200);

        // Kiểm tra biến đếm lượt tải
        $this->assertEquals(1, $docFile->fresh()->download_count);
        $this->assertEquals(1, $document->fresh()->download_count);
    }

    public function test_author_can_update_document_and_remove_file(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $document = Document::create([
            'user_id' => $teacher->id,
            'title' => 'Tài liệu ban đầu',
            'slug' => 'tai-lieu-ban-dau',
            'category' => 'Lập trình Web',
            'description' => 'Mô tả cũ',
        ]);

        $storedPath = 'documents/'.$document->id.'/old_file.pdf';
        Storage::disk('public')->put($storedPath, 'Old content');

        $docFile = DocumentFile::create([
            'document_id' => $document->id,
            'file_name' => 'old_file.pdf',
            'file_path' => $storedPath,
            'file_size' => 500,
            'file_type' => 'pdf',
        ]);

        $newFile = UploadedFile::fake()->create('new_document.pdf', 800, 'application/pdf');

        $response = $this->actingAs($teacher)->put(route('documents.update', $document->id), [
            'title' => 'Tài liệu đã cập nhật tiêu đề',
            'category' => 'Lập trình di động',
            'description' => 'Mô tả mới',
            'delete_file_ids' => [$docFile->id],
            'new_files' => [$newFile],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'title' => 'Tài liệu đã cập nhật tiêu đề',
            'category' => 'Lập trình di động',
        ]);

        // File cũ đã bị xóa
        $this->assertDatabaseMissing('document_files', ['id' => $docFile->id]);
        $this->assertFalse(Storage::disk('public')->exists($storedPath));

        // File mới đã được lưu
        $this->assertDatabaseHas('document_files', [
            'document_id' => $document->id,
            'file_name' => 'new_document.pdf',
        ]);
    }

    public function test_non_author_cannot_delete_document(): void
    {
        $author = User::factory()->create(['role' => 'teacher']);
        $anotherTeacher = User::factory()->create(['role' => 'teacher']);

        $document = Document::create([
            'user_id' => $author->id,
            'title' => 'Tài liệu riêng của tác giả',
            'slug' => 'tai-lieu-rieng',
            'category' => 'Lập trình Web',
        ]);

        $response = $this->actingAs($anotherTeacher)->delete(route('documents.destroy', $document->id));
        $response->assertStatus(403);

        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_admin_can_delete_any_document(): void
    {
        $author = User::factory()->create(['role' => 'teacher']);
        $admin = User::factory()->create(['role' => 'admin']);

        $document = Document::create([
            'user_id' => $author->id,
            'title' => 'Tài liệu tác giả',
            'slug' => 'tai-lieu-tac-gia',
            'category' => 'Lập trình Web',
        ]);

        $response = $this->actingAs($admin)->delete(route('documents.destroy', $document->id));
        $response->assertRedirect(route('documents.index'));

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
    }

    public function test_ai_guardrail_recognizes_document_library_queries(): void
    {
        $guardrail = new AiGuardrailService;

        $this->assertFalse($guardrail->isOffTopic('Tôi muốn tìm tài liệu học tập về Laravel'));
        $this->assertFalse($guardrail->isOffTopic('Cho tôi xin slide bài giảng cơ sở dữ liệu'));
        $this->assertFalse($guardrail->isOffTopic('Có giáo trình PDF nào về AI không?'));
        $this->assertFalse($guardrail->isOffTopic('Cách tải tài liệu trên hệ thống thế nào?'));
    }

    public function test_admin_can_access_admin_documents_index_while_student_cannot(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);

        $responseStudent = $this->actingAs($student)->get(route('admin.documents.index'));
        $responseStudent->assertStatus(403);

        $responseAdmin = $this->actingAs($admin)->get(route('admin.documents.index'));
        $responseAdmin->assertStatus(200);
        $responseAdmin->assertSee('Quản Lý Kho Tài Liệu Học Tập');
    }

    public function test_admin_can_create_document_in_admin_panel(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $file = UploadedFile::fake()->create('admin-curriculum.pdf', 800, 'application/pdf');

        $response = $this->actingAs($admin)->post(route('admin.documents.store'), [
            'title' => 'Giáo trình Quản trị mạng doanh nghiệp',
            'category' => 'DevOps & Điện toán đám mây',
            'author_id' => $teacher->id,
            'description' => 'Tài liệu do admin tạo gán cho giảng viên',
            'is_featured' => 1,
            'files' => [$file],
        ]);

        $response->assertRedirect(route('admin.documents.index'));

        $this->assertDatabaseHas('documents', [
            'title' => 'Giáo trình Quản trị mạng doanh nghiệp',
            'user_id' => $teacher->id,
            'is_featured' => 1,
        ]);
    }

    public function test_admin_can_update_and_delete_document_in_admin_panel(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $document = Document::create([
            'user_id' => $teacher->id,
            'title' => 'Tài liệu mẫu cần sửa',
            'slug' => 'tai-lieu-mau-can-sua',
            'category' => 'Source Code & Đồ án mẫu',
            'cover_image' => 'https://thuthuatnhanh.com/wp-content/uploads/2022/06/Hinh-sieu-nhan-cung-hop-luc.jpg',
        ]);

        $editResponse = $this->actingAs($admin)->get(route('admin.documents.edit', $document->id));
        $editResponse->assertStatus(200);
        $editResponse->assertSee('Tài liệu mẫu cần sửa');
        $editResponse->assertDontSee('Tự động mở khung cắt ảnh đa tỉ lệ');
        $editResponse->assertDontSee('💡 Gợi ý:');
        $editResponse->assertSee('documentCoverPickerComponent');

        $teacher = User::factory()->create(['role' => 'teacher']);
        $teacherDoc = Document::create([
            'user_id' => $teacher->id,
            'title' => 'Tài liệu giáo viên tự sửa',
            'slug' => 'tai-lieu-giao-vien-tu-sua',
            'category' => 'Source Code & Đồ án mẫu',
        ]);
        $teacherEditResponse = $this->actingAs($teacher)->get(route('documents.edit', $teacherDoc->id));
        $teacherEditResponse->assertStatus(200);
        $teacherEditResponse->assertSee('Tài liệu giáo viên tự sửa');
        $teacherEditResponse->assertDontSee('Tự động mở khung cắt ảnh đa tỉ lệ');
        $teacherEditResponse->assertDontSee('💡 Gợi ý:');
        $teacherEditResponse->assertSee('documentCoverPickerComponent');

        $updateResponse = $this->actingAs($admin)->put(route('admin.documents.update', $document->id), [
            'title' => 'Tài liệu đã được Admin cập nhật',
            'category' => 'Trí tuệ nhân tạo (AI)',
        ]);

        $updateResponse->assertRedirect(route('admin.documents.index'));
        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'title' => 'Tài liệu đã được Admin cập nhật',
            'category' => 'Trí tuệ nhân tạo (AI)',
        ]);

        $deleteResponse = $this->actingAs($admin)->delete(route('admin.documents.destroy', $document->id));
        $deleteResponse->assertRedirect(route('admin.documents.index'));
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
    }

    public function test_public_document_stats_api_returns_accurate_realtime_counts(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $document = Document::create([
            'user_id' => $teacher->id,
            'title' => 'Tài liệu kiểm tra stats',
            'slug' => 'tai-lieu-kiem-tra-stats',
            'category' => 'Lập trình Web',
            'download_count' => 10,
            'view_count' => 50,
        ]);

        $file = DocumentFile::create([
            'document_id' => $document->id,
            'file_name' => 'sample.pdf',
            'file_path' => 'documents/sample.pdf',
            'file_size' => 1024,
            'file_type' => 'pdf',
            'download_count' => 10,
        ]);

        $response = $this->get(route('documents.stats', $document->id));
        $response->assertStatus(200);
        $response->assertJson([
            'document_id' => $document->id,
            'download_count' => 10,
            'view_count' => 50,
            'files' => [
                $file->id => [
                    'download_count' => 10,
                ],
            ],
        ]);
    }

    public function test_admin_documents_stats_api_returns_aggregated_counts_for_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);

        // Student bị cấm truy cập API thống kê admin
        $studentResponse = $this->actingAs($student)->get(route('admin.documents.stats'));
        $studentResponse->assertStatus(403);

        // Admin truy cập được dữ liệu tổng quan
        $adminResponse = $this->actingAs($admin)->get(route('admin.documents.stats'));
        $adminResponse->assertStatus(200);
        $adminResponse->assertJsonStructure([
            'total_downloads',
            'formatted_total_downloads',
            'total_documents',
            'total_files',
            'featured_count',
            'documents',
        ]);
    }

    public function test_teacher_can_create_document_with_cropped_cover_data(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $pdf = UploadedFile::fake()->create('slide.pdf', 1024, 'application/pdf');

        // Tạo 1x1 png base64 giả lập ảnh đã crop từ Cropper.js
        $base64Image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $response = $this->actingAs($teacher)->post(route('documents.store'), [
            'title' => 'Tài liệu với ảnh bìa đã crop',
            'category' => 'Lập trình Web',
            'description' => 'Mô tả ngắn',
            'cover_image_cropped_data' => $base64Image,
            'files' => [$pdf],
        ]);

        $response->assertRedirect();
        $doc = Document::where('title', 'Tài liệu với ảnh bìa đã crop')->first();
        $this->assertNotNull($doc);
        $this->assertStringStartsWith('documents/covers/', $doc->cover_image);
        Storage::disk('public')->assertExists($doc->cover_image);
    }

    public function test_admin_can_create_document_with_cropped_cover_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pdf = UploadedFile::fake()->create('doc.pdf', 512, 'application/pdf');
        $base64Image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $response = $this->actingAs($admin)->post(route('admin.documents.store'), [
            'title' => 'Tài liệu Admin với ảnh bìa crop',
            'category' => 'Khoa học máy tính',
            'description' => 'Mô tả tài liệu admin',
            'cover_image_cropped_data' => $base64Image,
            'files' => [$pdf],
        ]);

        $response->assertRedirect(route('admin.documents.index'));
        $doc = Document::where('title', 'Tài liệu Admin với ảnh bìa crop')->first();
        $this->assertNotNull($doc);
        $this->assertStringStartsWith('documents/covers/', $doc->cover_image);
        Storage::disk('public')->assertExists($doc->cover_image);
    }

    public function test_admin_author_and_teacher_pickers_include_search_bar_and_ajax_endpoint(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Searchable']);
        $teacher = User::factory()->create([
            'role' => 'teacher',
            'name' => 'Giảng Viên Đặc Biệt',
            'email' => 'special-author@example.com',
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'name' => 'Special Student Ignored',
            'email' => 'special-student@example.com',
        ]);

        // Endpoint tìm kiếm chỉ dành cho Admin
        $this->actingAs($student)->getJson(route('admin.users.search', ['q' => 'special']))->assertForbidden();
        $this->actingAs($teacher)->getJson(route('admin.users.search', ['q' => 'special']))->assertForbidden();

        // Admin tìm theo tên hoặc email trả về giảng viên phù hợp, bỏ qua student
        $searchRes = $this->actingAs($admin)->getJson(route('admin.users.search', ['q' => 'special']));
        $searchRes->assertOk()
            ->assertJsonCount(1, 'users')
            ->assertJsonPath('users.0.id', $teacher->id)
            ->assertJsonPath('users.0.email', 'special-author@example.com');

        // Form tạo / sửa Tài liệu & Khóa học đều dùng bộ chọn có thanh tìm kiếm
        $this->actingAs($admin)
            ->get(route('admin.documents.create'))
            ->assertOk()
            ->assertSee('data-admin-user-picker="true"', false)
            ->assertSee('data-user-picker-search="true"', false)
            ->assertSee('adminSearchableSelect');

        $this->actingAs($admin)
            ->get(route('admin.courses.create'))
            ->assertOk()
            ->assertSee('data-admin-user-picker="true"', false)
            ->assertSee('data-user-picker-search="true"', false)
            ->assertSee('adminSearchableSelect');
    }
}
