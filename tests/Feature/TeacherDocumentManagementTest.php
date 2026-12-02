<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeacherDocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_instructor_panel_sidebar_contains_documents_links_and_scopes_index_to_owner(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'GV A']);
        $otherTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'GV B']);

        $ownDoc = Document::create([
            'user_id' => $teacher->id,
            'title' => 'Tài liệu riêng của GV A',
            'slug' => 'tai-lieu-rieng-cua-gv-a',
            'category' => 'Lập trình Web',
            'description' => 'Mô tả tài liệu của A',
            'download_count' => 15,
            'view_count' => 30,
        ]);

        Document::create([
            'user_id' => $otherTeacher->id,
            'title' => 'Tài liệu bí mật của GV B',
            'slug' => 'tai-lieu-bi-mat-cua-gv-b',
            'category' => 'Cơ sở dữ liệu',
            'description' => 'Mô tả tài liệu của B',
            'download_count' => 99,
            'view_count' => 199,
        ]);

        $dashboardRes = $this->actingAs($teacher)->get(route('instructor.dashboard'));
        $dashboardRes->assertOk();
        $dashboardRes->assertSee('Kho tài liệu');
        $dashboardRes->assertSee('Đăng tài liệu mới');
        $dashboardRes->assertSee(route('instructor.documents.index'), false);

        $indexRes = $this->actingAs($teacher)->get(route('instructor.documents.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('Kho Tài Liệu Của Tôi');
        $indexRes->assertSee($ownDoc->title);
        $indexRes->assertDontSee('Tài liệu bí mật của GV B');
    }

    public function test_instructor_can_create_edit_update_and_delete_own_documents(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $createRes = $this->actingAs($teacher)->get(route('instructor.documents.create'));
        $createRes->assertOk();
        $createRes->assertSee('Đăng Tải Tài Liệu Mới');

        $storeRes = $this->actingAs($teacher)->post(route('instructor.documents.store'), [
            'title' => 'Slide Laravel Chuyên Sâu',
            'category' => 'Lập trình Web',
            'description' => 'Slide bài giảng tuần 1',
            'files' => [
                UploadedFile::fake()->create('bai-giang-1.pdf', 120, 'application/pdf'),
            ],
        ]);

        $storeRes->assertRedirect(route('instructor.documents.index'));

        $document = Document::where('user_id', $teacher->id)->where('title', 'Slide Laravel Chuyên Sâu')->first();
        $this->assertNotNull($document);
        $this->assertCount(1, $document->files);

        $oldFile = $document->files->first();

        $editRes = $this->actingAs($teacher)->get(route('instructor.documents.edit', $document));
        $editRes->assertOk();
        $editRes->assertSee('Slide Laravel Chuyên Sâu');
        $editRes->assertSee('bai-giang-1.pdf');

        $updateRes = $this->actingAs($teacher)->put(route('instructor.documents.update', $document), [
            'title' => 'Slide Laravel Chuyên Sâu v2',
            'category' => 'Source Code & Đồ án mẫu',
            'description' => 'Đã cập nhật nội dung mới',
            'delete_file_ids' => [$oldFile->id],
            'new_files' => [
                UploadedFile::fake()->create('source-code-v2.zip', 240, 'application/zip'),
            ],
        ]);

        $updateRes->assertRedirect(route('instructor.documents.index'));

        $document->refresh();
        $this->assertEquals('Slide Laravel Chuyên Sâu v2', $document->title);
        $this->assertEquals('Source Code & Đồ án mẫu', $document->category);
        $this->assertDatabaseMissing('document_files', ['id' => $oldFile->id]);
        $this->assertDatabaseHas('document_files', [
            'document_id' => $document->id,
            'file_name' => 'source-code-v2.zip',
        ]);

        $destroyRes = $this->actingAs($teacher)->delete(route('instructor.documents.destroy', $document));
        $destroyRes->assertRedirect(route('instructor.documents.index'));
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
    }

    public function test_instructor_cannot_manage_other_instructors_documents_and_student_is_forbidden(): void
    {
        $owner = User::factory()->create(['role' => 'teacher']);
        $intruder = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);

        $otherDoc = Document::create([
            'user_id' => $owner->id,
            'title' => 'Tài liệu gốc của Owner',
            'slug' => 'tai-lieu-goc-cua-owner',
            'category' => 'Lập trình Web',
            'download_count' => 12,
            'view_count' => 45,
        ]);

        DocumentFile::create([
            'document_id' => $otherDoc->id,
            'file_name' => 'owner-file.pdf',
            'file_path' => 'documents/'.$otherDoc->id.'/owner-file.pdf',
            'file_size' => 1024,
            'file_type' => 'pdf',
            'download_count' => 12,
        ]);

        $this->actingAs($student)->get(route('instructor.documents.index'))->assertForbidden();

        $this->actingAs($intruder)->get(route('instructor.documents.edit', $otherDoc))->assertForbidden();
        $this->actingAs($intruder)->put(route('instructor.documents.update', $otherDoc), [
            'title' => 'Bị sửa trái phép',
            'category' => 'Lập trình Web',
        ])->assertForbidden();
        $this->actingAs($intruder)->delete(route('instructor.documents.destroy', $otherDoc))->assertForbidden();

        $this->assertDatabaseHas('documents', [
            'id' => $otherDoc->id,
            'title' => 'Tài liệu gốc của Owner',
        ]);

        $statsRes = $this->actingAs($intruder)->getJson(route('instructor.documents.stats'));
        $statsRes->assertOk();
        $statsRes->assertJson([
            'total_documents' => 0,
            'total_downloads' => 0,
        ]);
    }
}
