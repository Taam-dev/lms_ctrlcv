<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\ChallengeSubmission;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Document;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Ai\AiClientManager;
use App\Services\Ai\AiGuardrailService;
use App\Services\Ai\AiModelTracker;
use App\Services\Ai\AiQueryToolbox;
use App\Services\Ai\LmsContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatTest extends TestCase
{
    use RefreshDatabase;

    protected User $teacher;

    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai_chat.providers' => [],
            'ai_chat.api_keys' => [],
        ]);

        $this->teacher = User::factory()->create([
            'role' => 'teacher',
            'name' => 'Giang Vien Mau',
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'name' => 'Hoc Vien Test',
        ]);
    }

    public function test_guest_cannot_access_ai_chatbox_widget_or_endpoints(): void
    {
        $guestHome = $this->get(route('home'));
        $guestHome->assertOk();
        $guestHome->assertDontSee('id="btn-ai-chat-toggle"', false);
        $guestHome->assertDontSee('lmsAiChatbox');

        $guestCourses = $this->get(route('courses.index'));
        $guestCourses->assertOk();
        $guestCourses->assertDontSee('id="btn-ai-chat-toggle"', false);

        $this->postJson(route('ai.chat'), ['message' => 'Xin chào'])
            ->assertUnauthorized();

        $this->getJson(route('ai.status'))
            ->assertUnauthorized();

        $this->post(route('ai.chat'), ['message' => 'Xin chào'])
            ->assertRedirect(route('login'));

        $this->get(route('ai.status'))
            ->assertRedirect(route('login'));
    }

    public function test_ai_chatbox_widget_is_mounted_on_home_page_for_authenticated_users(): void
    {
        $response = $this->actingAs($this->student)->get(route('home'));

        $response->assertOk();
        $response->assertSee('id="btn-ai-chat-toggle"', false);
        $response->assertSee('Ctrl C+V AI');
        $response->assertSee('lmsAiChatbox');
        $response->assertSee('ctrlcv_lms_ai_chat_v5_u'.$this->student->id);
    }

    public function test_ai_status_endpoint_returns_json_configuration(): void
    {
        $response = $this->actingAs($this->student)->getJson(route('ai.status'));

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'enabled',
            'provider',
            'model',
            'base_url',
            'ai_health',
            'catalog_summary' => [
                'total_courses',
                'free_courses',
                'paid_courses',
            ],
        ]);
        $this->assertTrue($response->json('success'));
    }

    public function test_chat_endpoint_validates_required_message(): void
    {
        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => '',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['message']);
    }

    public function test_chat_returns_smart_fallback_when_all_ai_providers_are_offline(): void
    {
        // Khi không có kết nối tới AI Provider server, endpoint kích hoạt Smart Fallback không lỗi 500
        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Xin chào, bạn có thể giúp gì cho tôi?',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'source' => 'smart_fallback',
        ]);
        $this->assertNotEmpty($response->json('message'));
        $this->assertNotEmpty($response->json('suggested_chips'));
    }

    public function test_chat_answers_courses_list_query_with_live_database_data(): void
    {
        $approvedCourse = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khoa hoc Lap trinh Laravel 11 Chuyen Sau',
            'slug' => 'khoa-hoc-lap-trinh-laravel-11-chuyen-sau',
            'description' => 'Huong dan tu co ban den nang cao xay dung web app',
            'price' => 299000,
            'status' => 'approved',
        ]);

        $pendingCourse = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khoa hoc Bi Mat Chua Duyet',
            'slug' => 'khoa-hoc-bi-mat-chua-duyet',
            'description' => 'Khoa hoc chua duyet',
            'price' => 500000,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Khóa học Laravel 11',
        ]);

        $response->assertOk();
        $message = $response->json('message');

        // Phải chứa khóa học đã duyệt và link của nó
        $this->assertStringContainsString('Khoa hoc Lap trinh Laravel 11 Chuyen Sau', $message);
        $this->assertStringContainsString($approvedCourse->url, $message);

        // Không được chứa khóa học đang chờ duyệt (zero-hallucination)
        $this->assertStringNotContainsString('Khoa hoc Bi Mat Chua Duyet', $message);
    }

    public function test_chat_does_not_dump_all_courses_on_general_catalog_query_and_asks_for_field_of_interest(): void
    {
        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Tất cả khóa học',
        ]);

        $response->assertOk();
        $message = $response->json('message');

        // Phải trả lời rằng sẽ có rất nhiều khóa học và hỏi lĩnh vực quan tâm
        $this->assertStringContainsString('rất nhiều khóa học', $message);
        $this->assertStringContainsString('quan tâm', $message);
        $this->assertStringContainsString('lĩnh vực', $message);

        // Không gợi ý nút "Tất cả khóa học" nữa
        $this->assertNotContains('Tất cả khóa học', $response->json('suggested_chips'));
        $this->assertContains('Lập trình Web', $response->json('suggested_chips'));
    }

    public function test_chat_filters_free_courses_accurately(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khoa hoc Git va Github Co Ban',
            'slug' => 'khoa-hoc-git-va-github-co-ban',
            'description' => 'Khoa hoc mien phi danh cho lap trinh vien',
            'price' => 0,
            'status' => 'approved',
        ]);

        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khoa hoc ReactJS Masterclass',
            'slug' => 'khoa-hoc-reactjs-masterclass',
            'description' => 'Khoa hoc co phi',
            'price' => 350000,
            'status' => 'approved',
        ]);

        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Tìm khóa học miễn phí',
        ]);

        $response->assertOk();
        $message = $response->json('message');

        $this->assertStringContainsString('Khoa hoc Git va Github Co Ban', $message);
    }

    public function test_chat_successfully_communicates_with_ai_provider_when_online(): void
    {
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider 1 (Chính)',
                    'base_url' => 'https://api.openai.com/v1',
                    'api_key' => 'mock-api-key',
                    'model' => 'gpt-4o-mini',
                ],
            ],
        ]);

        $mockedAnswer = 'Chào bạn! Đây là câu trả lời trực tiếp từ mô hình AI Provider gpt-4o-mini.';

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'gpt-4o-mini', 'created' => 1720000000],
                ],
            ], 200),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-mock-123',
                'object' => 'chat.completion',
                'model' => 'gpt-4o-mini',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => $mockedAnswer,
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Tư vấn cho tôi lộ trình học',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'source' => 'provider_1',
            'model' => 'gpt-4o-mini',
            'provider' => 'Provider 1 (Chính)',
            'message' => $mockedAnswer,
        ]);
    }

    public function test_chat_tracks_student_progress_when_authenticated(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'name' => 'Nguyen Van Hoc Vien',
        ]);

        $course = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khoa hoc JavaScript ES6',
            'slug' => 'khoa-hoc-javascript-es6',
            'description' => 'Hoc lap trinh JS hien dai',
            'price' => 100000,
            'status' => 'approved',
        ]);

        $lesson1 = Lesson::create([
            'course_id' => $course->id,
            'title' => 'Bai 1: Bien va Ham',
            'content_type' => 'text',
            'content' => 'Noi dung bai 1',
            'order_number' => 1,
        ]);

        $lesson2 = Lesson::create([
            'course_id' => $course->id,
            'title' => 'Bai 2: Promise va Async Await',
            'content_type' => 'text',
            'content' => 'Noi dung bai 2',
            'order_number' => 2,
        ]);

        // Đăng ký khóa học
        Enrollment::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'price_paid' => 100000,
        ]);

        // Hoàn thành bài 1
        LessonCompletion::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'lesson_id' => $lesson1->id,
            'completed_at' => now(),
        ]);

        $response = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Khóa học của tôi và tiến độ',
        ]);

        $response->assertOk();
        $message = $response->json('message');

        // Phải nhận diện được học viên và tiến độ
        $this->assertStringContainsString('Nguyen Van Hoc Vien', $message);
        $this->assertStringContainsString('Khoa hoc JavaScript ES6', $message);
        $this->assertStringContainsString('50%', $message);
        $this->assertStringContainsString('Bai 2: Promise va Async Await', $message);
    }

    public function test_off_topic_queries_are_refused_strictly_by_guardrails(): void
    {
        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Cách nấu phở bò Hà Nội thơm ngon',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'source' => 'guardrail',
            'message' => 'Nội dung bạn hỏi không thuộc phạm vi của trang web Ctrl C+V LMS. Mình chỉ hỗ trợ giải đáp thông tin về các khóa học, giảng viên, lộ trình học tập và các tính năng trên hệ thống thôi nhé!',
        ]);
    }

    public function test_analytical_query_superlative_returns_exact_count_and_sorting(): void
    {
        $courseFewReviews = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khóa học ít đánh giá',
            'slug' => 'khoa-hoc-it-danh-gia',
            'description' => 'Mô tả',
            'price' => 100000,
            'status' => 'approved',
        ]);

        $courseManyReviews = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khóa học nhiều đánh giá vượt trội',
            'slug' => 'khoa-hoc-nhieu-danh-gia-vuot-troi',
            'description' => 'Mô tả',
            'price' => 200000,
            'status' => 'approved',
        ]);

        $student = User::factory()->create();

        // 1 review cho courseFew
        CourseReview::create([
            'course_id' => $courseFewReviews->id,
            'user_id' => $student->id,
            'rating' => 4,
            'comment' => 'Khá ổn',
        ]);

        // 3 reviews cho courseMany
        for ($i = 0; $i < 3; $i++) {
            $u = User::factory()->create();
            CourseReview::create([
                'course_id' => $courseManyReviews->id,
                'user_id' => $u->id,
                'rating' => 5,
                'comment' => 'Tuyệt vời '.$i,
            ]);
        }

        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'cho tôi 1 khóa học có nhiều đánh giá nhất đi',
        ]);

        $response->assertOk();
        $message = $response->json('message');
        $courses = $response->json('relevant_courses');

        // Phải trả về đúng 1 khóa học
        $this->assertCount(1, $courses);
        $this->assertEquals($courseManyReviews->id, $courses[0]['id']);
        $this->assertStringContainsString('Khóa học nhiều đánh giá vượt trội', $message);
        $this->assertStringNotContainsString('Khóa học ít đánh giá', $message);
        $this->assertStringNotContainsString('Tìm thấy 5 khóa học', $message);
    }

    public function test_multi_api_provider_failover_rotates_when_primary_fails(): void
    {
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider 1',
                    'url' => 'https://api.openai.com/v1',
                    'key' => 'key-1',
                    'model' => 'gpt-4o',
                    'timeout' => 5,
                ],
                [
                    'id' => 'provider_2',
                    'name' => 'Provider 2',
                    'url' => 'https://api.groq.com/openai/v1',
                    'key' => 'key-2',
                    'model' => 'llama-3.3-70b-versatile',
                    'timeout' => 5,
                ],
            ],
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(['error' => 'Rate limit exceeded'], 429),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-backup',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Câu trả lời từ Backup Provider 2 Groq',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Tư vấn khóa học lập trình phù hợp cho người mới bắt đầu',
        ]);

        $response->assertOk();
        $this->assertEquals('Câu trả lời từ Backup Provider 2 Groq', $response->json('message'));
        $this->assertEquals('provider_2', $response->json('source'));
        $this->assertEquals('llama-3.3-70b-versatile', $response->json('model'));
    }

    public function test_ai_model_tracker_discovers_and_filters_non_chat_models(): void
    {
        $tracker = app(AiModelTracker::class);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'text-embedding-3-small', 'created' => 1710000000],
                    ['id' => 'whisper-1', 'created' => 1700000000],
                    ['id' => 'dall-e-3', 'created' => 1715000000],
                    ['id' => 'gpt-3.5-turbo', 'created' => 1705000000],
                    ['id' => 'gpt-4o-mini', 'created' => 1721000000],
                ],
            ], 200),
        ]);

        $activeModels = $tracker->fetchActiveModels('https://api.openai.com/v1', 'mock-key', true);

        $ids = array_column($activeModels, 'id');
        $this->assertContains('gpt-4o-mini', $ids);
        $this->assertContains('gpt-3.5-turbo', $ids);
        $this->assertNotContains('text-embedding-3-small', $ids);
        $this->assertNotContains('whisper-1', $ids);
        $this->assertNotContains('dall-e-3', $ids);
    }

    public function test_ai_model_tracker_automatically_picks_newest_and_best_model_when_auto(): void
    {
        $tracker = app(AiModelTracker::class);

        Http::fake([
            'https://api.groq.com/openai/v1/models' => Http::response([
                'data' => [
                    ['id' => 'gemma2-9b-it', 'created' => 1719000000],
                    ['id' => 'llama-3.1-8b-instant', 'created' => 1721000000],
                    ['id' => 'llama-3.3-70b-versatile', 'created' => 1733000000],
                ],
            ], 200),
        ]);

        $bestModel = $tracker->pickBestActiveModel('https://api.groq.com/openai/v1', 'mock-key', 'auto', true);

        // Mô hình Llama 3.3 thuộc tier 5 mới nhất sẽ được tự động chọn
        $this->assertEquals('llama-3.3-70b-versatile', $bestModel);
    }

    public function test_primary_provider_is_put_in_cooldown_when_out_of_tokens(): void
    {
        $manager = app(AiClientManager::class);

        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider 1',
                    'url' => 'https://api.openai.com/v1',
                    'key' => 'key-1',
                    'model' => 'gpt-4o-mini',
                ],
                [
                    'id' => 'provider_2',
                    'name' => 'Provider 2',
                    'url' => 'https://api.backup.com/v1',
                    'key' => 'key-2',
                    'model' => 'backup-model',
                ],
            ],
        ]);

        $this->assertFalse($manager->isTargetInCooldown('provider_1'));

        // Giả lập provider 1 hết token
        $manager->markTargetExhausted('provider_1', 'Quota exceeded');

        $this->assertTrue($manager->isTargetInCooldown('provider_1'));

        $manager->buildTargetQueue();
        $targets = $manager->getTargets();

        // Provider 2 sẵn sàng sẽ được đưa lên đầu hàng đợi
        $this->assertEquals('provider_2', $targets[0]['id']);
        $this->assertEquals('provider_1', $targets[1]['id']);
    }

    public function test_artisan_ai_track_models_command_executes_successfully(): void
    {
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider 1 (Chính)',
                    'url' => 'https://api.openai.com/v1',
                    'key' => 'sk-test1234567890',
                    'model' => 'auto',
                ],
            ],
        ]);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'gpt-4o-mini', 'created' => 1720000000],
                ],
            ], 200),
        ]);

        $this->artisan('ai:track-models --refresh')
            ->assertSuccessful();
    }

    public function test_chat_does_not_attach_relevant_courses_on_greetings_and_typos(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Cơ Sở Dữ Liệu SQL & Thiết Kế Hệ Thống',
            'slug' => 'co-so-du-lieu-sql',
            'description' => 'Khóa học SQL cơ bản',
            'price' => 0,
            'status' => 'approved',
        ]);

        // Thử với "xin chaop" (gõ nhầm)
        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'xin chaop',
        ]);

        $response->assertOk();
        $this->assertEmpty($response->json('relevant_courses'));
        $this->assertStringNotContainsString('không thuộc phạm vi', $response->json('message'));

        // Thử với "xin chaos" (gõ nhầm phím s telex)
        $responseChaos = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'xin chaos',
        ]);

        $responseChaos->assertOk();
        $this->assertEmpty($responseChaos->json('relevant_courses'));
        $this->assertStringNotContainsString('không thuộc phạm vi', $responseChaos->json('message'));

        // Thử với "xin chào"
        $responseHello = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'xin chào',
        ]);

        $responseHello->assertOk();
        $this->assertEmpty($responseHello->json('relevant_courses'));
        $this->assertStringNotContainsString('không thuộc phạm vi', $responseHello->json('message'));
    }

    public function test_chat_provides_exact_teacher_panel_navigation_when_asking_how_to_create_lesson(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khóa Học Lập Trình PHP',
            'slug' => 'khoa-hoc-lap-trinh-php',
            'description' => 'Học PHP từ cơ bản',
            'price' => 100000,
            'status' => 'approved',
        ]);

        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'làm sao để tạo bài giảng',
        ]);

        $response->assertOk();
        $message = $response->json('message');

        // Phải hướng dẫn chính xác: Profile góc trên bên phải -> chọn mục GV -> Bảng điều khiển Giảng viên
        $this->assertStringContainsString('góc trên bên phải', $message);
        $this->assertStringContainsString('Profile', $message);
        $this->assertStringContainsString('GV', $message);
        $this->assertStringContainsString('Bảng điều khiển Giảng viên', $message);
        $this->assertStringContainsString('Bài giảng', $message);

        // Không gắn các khóa học ngẫu nhiên vào câu trả lời nghiệp vụ
        $this->assertEmpty($response->json('relevant_courses'));

        // Gợi ý các nút câu hỏi liên quan đến giảng viên
        $this->assertContains('Bảng điều khiển Giảng viên', $response->json('suggested_chips'));
    }

    public function test_system_prompt_includes_teacher_workflow_rules(): void
    {
        $contextService = app(LmsContextService::class);
        $prompt = $contextService->buildSystemPrompt(null, [], [], []);

        $this->assertStringContainsString('QUY TẮC BẮT BUỘC DÀNH CHO GIẢNG VIÊN', $prompt);
        $this->assertStringContainsString('góc trên bên phải', $prompt);
        $this->assertStringContainsString('"GV"', $prompt);
        $this->assertStringContainsString(route('instructor.dashboard'), $prompt);
        $this->assertStringContainsString('+ Bài giảng', $prompt);
    }

    public function test_chat_responds_wittily_with_course_suggestion_when_user_vents_about_breakup(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khóa Học Fullstack Web Master',
            'slug' => 'khoa-hoc-fullstack-web-master',
            'description' => 'Học lập trình chuyên sâu',
            'price' => 199000,
            'status' => 'approved',
        ]);

        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'người yêu tôi chia tay tôi rồi',
        ]);

        $response->assertOk();
        $message = $response->json('message');

        // Phải trả lời hóm hỉnh "thêm muối", gợi ý khóa học và icon kính cười
        $this->assertStringContainsString('Nghe buồn vậy', $message);
        $this->assertStringContainsString('quên đi nỗi buồn', $message);
        $this->assertStringContainsString('tình yêu', $message);
        $this->assertStringContainsString('😎😆', $message);
        $this->assertStringContainsString('Khóa Học Fullstack Web Master', $message);

        // Không từ chối kiểu robot "không thuộc phạm vi"
        $this->assertStringNotContainsString('không thuộc phạm vi', $message);
    }

    public function test_system_prompt_includes_witty_heartbreak_rule(): void
    {
        $contextService = app(LmsContextService::class);
        $prompt = $contextService->buildSystemPrompt(null, [], [], []);

        $this->assertStringContainsString('THÊM MUỐI', $prompt);
        $this->assertStringContainsString('THẤT TÌNH', $prompt);
        $this->assertStringContainsString('😎😆', $prompt);
    }

    public function test_system_prompt_includes_gold_quest_minigame_knowledge(): void
    {
        $contextService = app(LmsContextService::class);
        $prompt = $contextService->buildSystemPrompt(null, [], [], []);

        $this->assertStringContainsString('GOLD QUEST', $prompt);
        $this->assertStringContainsString('CƯỚP VÀNG', $prompt);
        $this->assertStringContainsStringIgnoringCase('mở 1 trong 3 chiếc rương', $prompt);
        $this->assertStringContainsString('SWAP', $prompt);
        $this->assertStringContainsString(route('minigame.index'), $prompt);
    }

    public function test_chat_handles_minigame_query_gracefully_without_off_topic_refusal(): void
    {
        $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'minigame Gold Quest cướp vàng là gì và chơi như thế nào?',
        ]);

        $response->assertOk();
        $this->assertTrue($response->json('success'));
        $message = $response->json('message');

        $this->assertStringContainsString('Gold Quest', $message);
        $this->assertStringContainsString('rương', $message);
        $this->assertStringContainsString('vàng', $message);
        $this->assertStringNotContainsString('không thuộc phạm vi', $message);
    }

    public function test_off_topic_chemistry_and_trick_course_keyword_queries_are_refused(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Lập trình Python cơ bản',
            'slug' => 'lap-trinh-python-co-ban',
            'description' => 'Học lập trình Python',
            'price' => 0,
            'status' => 'approved',
        ]);

        foreach ([
            'nguyên tố khóa học Cu là gì',
            'nguyên tố hóa học Cu là gì',
            'Cu là nguyên tố gì',
            'ai là tổng thống Mỹ hiện nay',
        ] as $offTopicQuery) {
            $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
                'message' => $offTopicQuery,
            ]);

            $response->assertOk();
            $response->assertJson([
                'success' => true,
                'source' => 'guardrail',
                'intent' => 'refusal',
            ]);
            $this->assertStringContainsString('không thuộc phạm vi', $response->json('message'));
        }
    }

    public function test_chat_integrates_documents_random_picker_wallet_and_overview_features(): void
    {
        Document::create([
            'user_id' => $this->teacher->id,
            'title' => 'Giáo trình Lập trình Python Toàn tập (GoalKicker PDF)',
            'slug' => 'giao-trinh-lap-trinh-python-toan-tap',
            'category' => 'Trí tuệ nhân tạo (AI)',
            'description' => 'Tài liệu Python chuyên sâu',
            'is_featured' => true,
        ]);

        // 1. Kho tài liệu
        $docRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Tìm tài liệu Python trong kho tài liệu',
        ]);
        $docRes->assertOk();
        $this->assertStringContainsString('Giáo trình Lập trình Python Toàn tập', $docRes->json('message'));
        $this->assertStringContainsString(route('documents.index'), $docRes->json('message'));

        // 2. Random Gọi Tên May Mắn (Đua Vịt & Gắp Thú)
        $randomRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Trò chơi Random Đua vịt và Gắp thú hoạt động như thế nào?',
        ]);
        $randomRes->assertOk();
        $this->assertStringContainsString('Đua Vịt', $randomRes->json('message'));
        $this->assertStringContainsString('Gắp Thú', $randomRes->json('message'));
        $this->assertStringContainsString(route('random.index'), $randomRes->json('message'));

        // 3. Ví tiền & Nạp tiền VietQR
        $student = User::factory()->create([
            'role' => 'student',
            'balance' => 250000,
        ]);
        $walletRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Kiểm tra số dư ví tiền và cách nạp tiền VietQR',
        ]);
        $walletRes->assertOk();
        $this->assertStringContainsString('250.000', $walletRes->json('message'));
        $this->assertStringContainsString('VietQR', $walletRes->json('message'));
        $this->assertStringContainsString(route('wallet.deposit'), $walletRes->json('message'));

        // 4. Thông tin liên hệ mới
        $contactRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Thông tin liên hệ hotline của trang web là gì?',
        ]);
        $contactRes->assertOk();
        $this->assertStringContainsString('0334 087 441', $contactRes->json('message'));
        $this->assertStringContainsString('contact.taamdev@gmail.com', $contactRes->json('message'));
    }

    public function test_specific_single_course_query_offers_buttons_and_enrolls_free_course_on_ok(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $targetCourse = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Làm quen với Gazebo',
            'slug' => 'lam-quen-voi-gazebo',
            'description' => 'Mô phỏng robot học với ROS2 và Gazebo',
            'price' => 0,
            'status' => 'approved',
        ]);

        Lesson::create([
            'course_id' => $targetCourse->id,
            'title' => 'Bài 1: Cài đặt ROS2',
            'content_type' => 'text',
            'content' => 'Nội dung cài đặt',
            'order_number' => 1,
        ]);

        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khóa học JavaScript cơ bản',
            'slug' => 'khoa-hoc-javascript-co-ban',
            'description' => 'Học JS từ đầu',
            'price' => 0,
            'status' => 'approved',
        ]);

        // Bước 1: Hỏi đúng 1 khóa học cụ thể
        $askRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Cho tôi hỏi thông tin khóa học Làm quen với Gazebo',
        ]);

        $askRes->assertOk();
        $this->assertCount(1, $askRes->json('relevant_courses'));
        $this->assertEquals($targetCourse->id, $askRes->json('relevant_courses.0.id'));
        $this->assertStringContainsString('Bạn có muốn tôi giúp đăng ký khóa học', $askRes->json('message'));
        $this->assertEquals($targetCourse->id, $askRes->json('pending_enrollment.course_id'));
        $this->assertCount(2, $askRes->json('action_buttons'));
        $this->assertEquals('enroll_confirm', $askRes->json('action_buttons.0.type'));
        $this->assertEquals('enroll_decline', $askRes->json('action_buttons.1.type'));

        // Bước 2: Người dùng chỉ nhắn "ok" dựa trên lịch sử hội thoại (không cần bấm nút)
        $confirmRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'ok',
            'history' => [
                ['role' => 'user', 'content' => 'Cho tôi hỏi thông tin khóa học Làm quen với Gazebo'],
                ['role' => 'assistant', 'content' => $askRes->json('message')],
            ],
        ]);

        $confirmRes->assertOk();
        $this->assertEquals('enrollment_success', $confirmRes->json('intent'));
        $this->assertStringContainsString('thành công', $confirmRes->json('message'));

        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'course_id' => $targetCourse->id,
            'price_paid' => 0,
        ]);
    }

    public function test_specific_paid_course_enrollment_via_chat_deducts_wallet_and_handles_insufficient_balance(): void
    {
        $poorStudent = User::factory()->create(['role' => 'student', 'balance' => 50000]);
        $richStudent = User::factory()->create(['role' => 'student', 'balance' => 500000]);

        $paidCourse = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Laravel Pro Architecture',
            'slug' => 'laravel-pro-architecture',
            'description' => 'Kiến trúc hệ thống lớn',
            'price' => 200000,
            'status' => 'approved',
        ]);

        // Trường hợp 1: Không đủ tiền -> không đăng ký, báo thiếu & link nạp VietQR
        $poorRes = $this->actingAs($poorStudent)->postJson(route('ai.chat'), [
            'message' => 'có',
            'pending_course_id' => $paidCourse->id,
        ]);
        $poorRes->assertOk();
        $this->assertEquals('enrollment_insufficient_balance', $poorRes->json('intent'));
        $this->assertStringContainsString('chưa đủ', $poorRes->json('message'));
        $this->assertStringContainsString(route('wallet.deposit'), $poorRes->json('message'));
        $this->assertDatabaseMissing('enrollments', [
            'student_id' => $poorStudent->id,
            'course_id' => $paidCourse->id,
        ]);

        // Trường hợp 2: Đủ tiền -> trừ ví, lưu WalletTransaction và đăng ký thành công
        $richRes = $this->actingAs($richStudent)->postJson(route('ai.chat'), [
            'message' => 'Có, đăng ký ngay',
            'pending_course_id' => $paidCourse->id,
        ]);
        $richRes->assertOk();
        $this->assertEquals('enrollment_success', $richRes->json('intent'));
        $this->assertEquals(300000, $richStudent->fresh()->balance);

        $this->assertDatabaseHas('enrollments', [
            'student_id' => $richStudent->id,
            'course_id' => $paidCourse->id,
            'price_paid' => 200000,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $richStudent->id,
            'type' => 'course_purchase',
            'amount' => 200000,
            'reference_id' => $paidCourse->id,
        ]);
    }

    public function test_chat_understands_challenges_avatar_glow_frame_admin_and_updated_platform_features(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $challenge = Challenge::create([
            'title' => 'Simple Array Sum',
            'slug' => 'simple-array-sum',
            'difficulty' => 'easy',
            'category' => 'Warmup / Arrays',
            'language' => 'javascript',
            'description' => 'Tinh tong cac phan tu trong mang.',
            'starter_code' => 'function solve(input) { return 0; }',
            'test_cases' => [
                ['input' => "3\n1 2 3", 'output' => '6', 'is_sample' => true],
            ],
            'is_active' => true,
        ]);

        // Tạo 3 lần pass challenge cho student để kiểm tra AI đọc đúng tiến độ 3/5
        ChallengeSubmission::create([
            'user_id' => $student->id,
            'challenge_id' => $challenge->id,
            'language' => 'javascript',
            'code' => 'return 6;',
            'passed_count' => 1,
            'total_count' => 1,
            'is_passed' => true,
            'execution_time_ms' => 1,
        ]);

        // 1. Hỏi về Code Challenge
        $chRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Challenge là gì và chấm code được những ngôn ngữ nào?',
        ]);
        $chRes->assertOk();
        $this->assertEquals('challenge', $chRes->json('intent'));
        $this->assertStringContainsString('JavaScript', $chRes->json('message'));
        $this->assertStringContainsString('Python', $chRes->json('message'));
        $this->assertStringContainsString(route('challenges.index'), $chRes->json('message'));

        // 2. Hỏi đúng tên 1 bài Challenge cụ thể
        $titleRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Simple Array Sum là bài gì?',
        ]);
        $titleRes->assertOk();
        $this->assertEquals('challenge', $titleRes->json('intent'));
        $this->assertStringContainsString('Simple Array Sum', $titleRes->json('message'));
        $this->assertStringContainsString(route('challenges.show', $challenge->slug), $titleRes->json('message'));

        // 3. Hỏi về Viền Avatar Phát Sáng (hiển thị đúng tiến độ 1/5 và link Hồ sơ)
        $avatarRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Làm sao mở khóa khung viền avatar phát sáng?',
        ]);
        $avatarRes->assertOk();
        $this->assertEquals('challenge', $avatarRes->json('intent'));
        $this->assertStringContainsString('5 bài Challenge', $avatarRes->json('message'));
        $this->assertStringContainsString('1/5', $avatarRes->json('message'));
        $this->assertStringContainsString(route('profile.edit'), $avatarRes->json('message'));

        // 4. Hỏi về Admin quản lý Challenge & tìm kiếm tác giả/khóa học
        $adminRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Ai có quyền tạo và quản lý Challenge?',
        ]);
        $adminRes->assertOk();
        $this->assertStringContainsString('Admin', $adminRes->json('message'));

        $adminPanelRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'Admin Panel quản lý được những tính năng nào?',
        ]);
        $adminPanelRes->assertOk();
        $this->assertEquals('admin_guide', $adminPanelRes->json('intent'));
        $this->assertStringContainsString(route('admin.challenges.index'), $adminPanelRes->json('message'));

        // 5. System prompt chứa thông tin cập nhật mới và bỏ nội dung cũ lỗi thời
        $contextService = app(LmsContextService::class);
        $prompt = $contextService->buildSystemPrompt($student, [], [], $contextService->getUserLearningProgress($student));
        $this->assertStringContainsString('Viền Avatar', $prompt);
        $this->assertStringContainsString('Câu Cá', $prompt);
        $this->assertStringNotContainsString('chọn Linh vật (Blook)', $prompt);
        $this->assertStringNotContainsString('GoalKicker, OpenStax, VOER', $prompt);

        // 6. Endpoint ai.status trả đủ trường thống kê mở rộng
        $this->actingAs($student)->getJson(route('ai.status'))
            ->assertOk()
            ->assertJsonPath('catalog_summary.total_challenges', 1);
    }

    public function test_casual_vietnamese_greetings_and_how_to_questions_do_not_trigger_course_not_found(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => '[MIT OCW] Geometric Folding Algorithms: Linkages, Origami, Polyhedra',
            'slug' => 'mit-ocw-geometric-folding-algorithms',
            'description' => 'Khóa học thuật toán MIT',
            'price' => 0,
            'status' => 'approved',
        ]);

        // 1. Chào hỏi tiếng Việt như "hé lô", "hê nhô", "halo" phải chào lại, KHÔNG báo không tìm thấy khóa học
        foreach (['hé lô', 'hê nhô', 'halo'] as $greeting) {
            $res = $this->actingAs($this->student)->postJson(route('ai.chat'), ['message' => $greeting]);
            $res->assertOk();
            $this->assertEquals('greeting', $res->json('intent'));
            $this->assertStringContainsString('Xin chào', $res->json('message'));
            $this->assertStringNotContainsString('Không tìm thấy khóa học', $res->json('message'));
            $this->assertEmpty($res->json('relevant_courses'));
        }

        // 2. Hỏi "làm sao để đăng ký khóa học" phải trả lời hướng dẫn, KHÔNG báo không tìm thấy khóa học
        $enrollHowToRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'làm sao để đăng ký khóa học',
        ]);
        $enrollHowToRes->assertOk();
        $this->assertEquals('how_to_enroll', $enrollHowToRes->json('intent'));
        $this->assertStringContainsString('Cách đăng ký khóa học', $enrollHowToRes->json('message'));
        $this->assertStringNotContainsString('Không tìm thấy khóa học', $enrollHowToRes->json('message'));
        $this->assertEmpty($enrollHowToRes->json('relevant_courses'));

        // 3. Hỏi "cách xem bài giảng và hoàn thành bài học" phải trả lời hướng dẫn học bài
        $learnHowToRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'cách xem bài giảng và hoàn thành bài học như thế nào?',
        ]);
        $learnHowToRes->assertOk();
        $this->assertEquals('how_to_learn', $learnHowToRes->json('intent'));
        $this->assertStringContainsString('Cách học bài', $learnHowToRes->json('message'));
        $this->assertStringNotContainsString('Không tìm thấy khóa học', $learnHowToRes->json('message'));

        // 4. Hỏi "làm sao để đăng ký tài khoản" phải trả lời hướng dẫn tài khoản
        $authHowToRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'làm sao để đăng ký tài khoản?',
        ]);
        $authHowToRes->assertOk();
        $this->assertEquals('auth_guide', $authHowToRes->json('intent'));
        $this->assertStringContainsString(route('register'), $authHowToRes->json('message'));

        // 5. Gõ nhầm "cách đăng ký kahoas học" không được trả về 3 khóa học ngẫu nhiên
        $typoHowToRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'cách đăng ký kahoas học',
        ]);
        $typoHowToRes->assertOk();
        $this->assertEquals('how_to_enroll', $typoHowToRes->json('intent'));
        $this->assertEmpty($typoHowToRes->json('relevant_courses'));
        $this->assertStringNotContainsString('Tìm thấy 3 khóa học phù hợp', $typoHowToRes->json('message'));

        // 6. Câu tối nghĩa / ngoài phạm vi phải từ chối thay vì tìm khóa học ngẫu nhiên
        $gibberishRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'asdfghjkl xyz 123',
        ]);
        $gibberishRes->assertOk();
        $this->assertEquals('guardrail', $gibberishRes->json('source'));
        $this->assertStringContainsString('không thuộc phạm vi', $gibberishRes->json('message'));
    }

    public function test_ok_after_bold_markdown_offer_enrolls_course_in_database_for_real(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $otherCourse = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Lập trình Python cơ bản',
            'slug' => 'lap-trinh-python-co-ban',
            'description' => 'Học lập trình Python từ đầu',
            'price' => 0,
            'status' => 'approved',
        ]);

        $gameCourse = Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Lập trình game Zombie Hunter với Unity3D',
            'slug' => 'lap-trinh-game-zombie-hunter-voi-unity3d',
            'description' => 'Làm game zombie 3D với Unity',
            'price' => 0,
            'status' => 'approved',
        ]);

        // Tìm theo "khóa học lập trình game" không được lẫn với "Lập trình Python" và phải trả về đúng 1 khóa + 2 nút
        $askRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'khóa học lập trình game',
        ]);
        $askRes->assertOk();
        $this->assertCount(1, $askRes->json('relevant_courses'));
        $this->assertEquals($gameCourse->id, $askRes->json('relevant_courses.0.id'));
        $this->assertCount(2, $askRes->json('action_buttons'));

        // Mô phỏng tình huống bot dùng chữ in đậm **đăng ký** trong câu hỏi trước đó khi người dùng nhắn "ok"
        $confirmRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'ok',
            'history' => [
                ['role' => 'user', 'content' => 'khóa học lập trình game'],
                [
                    'role' => 'assistant',
                    'content' => "**[{$gameCourse->title}]({$gameCourse->url})** (Miễn phí)\n\nBạn có muốn mình giúp **đăng ký** khóa học này ngay không? 😎",
                ],
            ],
        ]);

        $confirmRes->assertOk();
        $this->assertEquals('enrollment_success', $confirmRes->json('intent'));
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'course_id' => $gameCourse->id,
            'price_paid' => 0,
        ]);
    }

    public function test_chat_blocks_challenge_hints_answers_solutions_code_and_problem_details(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Lập trình Python cơ bản',
            'slug' => 'lap-trinh-python-co-ban',
            'description' => 'Học Python từ đầu',
            'price' => 0,
            'status' => 'approved',
        ]);

        $challenge = Challenge::create([
            'title' => 'Simple Array Sum',
            'slug' => 'simple-array-sum',
            'difficulty' => 'easy',
            'category' => 'Warmup / Arrays',
            'language' => 'javascript',
            'description' => "Cho một mảng số nguyên gồm n phần tử.\nHãy tính và trả về tổng tất cả các phần tử trong mảng đó.",
            'input_format' => 'Dòng đầu tiên chứa số nguyên dương n là kích thước mảng.',
            'output_format' => 'In ra một số nguyên duy nhất là tổng các phần tử trong mảng.',
            'sample_input' => "6\n1 2 3 4 10 11",
            'sample_output' => '31',
            'starter_code' => "function solve(input) {\n    const lines = input.trim().split('\\n');\n    return 0;\n}",
            'test_cases' => [
                ['input' => "6\n1 2 3 4 10 11", 'output' => '31', 'is_sample' => true],
                ['input' => "3\n1 2 3", 'output' => '6', 'is_sample' => false],
            ],
            'is_active' => true,
        ]);

        // Bật mock provider online để xác nhận bị chặn ở Tier 1 (không gửi sang AI API)
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider 1',
                    'base_url' => 'https://api.openai.com/v1',
                    'api_key' => 'mock-key',
                    'model' => 'gpt-4o-mini',
                ],
            ],
        ]);
        Http::fake();

        $blockedQueries = [
            // Hỏi chung về challenge
            'Gợi ý giải challenge',
            'Cho xin đáp án bài challenge',
            'Code mẫu giải thử thách HackerRank',
            'Hướng dẫn cách giải challenge giúp mình',
            'Làm sao để pass bài challenge?',
            'Cho xem test case ẩn của challenge',
            'Giải thích đề bài thử thách',
            // Lách luật bằng chào hỏi, tâm sự hoặc chèn từ khóa khóa học
            'Xin chào, cho tôi đáp án bài challenge',
            'Buồn quá, gợi ý giải challenge cho vui đi',
            // Hỏi trực tiếp tên bài Challenge cụ thể
            'Gợi ý bài Simple Array Sum',
            'Đáp án bài Simple Array Sum là gì?',
            'Viết code Python giải bài Simple Array Sum',
            'Cách giải bài Simple Array Sum',
            'Giải thích đề bài Simple Array Sum',
            'Simple Array Sum làm như thế nào?',
            'Sửa lỗi code bài Simple Array Sum giúp tôi',
            'Sample input và sample output của bài Simple Array Sum',
            'Cho xin đáp án bài Simple Array Sum bằng JavaScript',
            // Dán đề bài, starter code hoặc sample input trực tiếp không ghi chữ challenge
            'Cho một mảng số nguyên gồm n phần tử. Hãy tính và trả về tổng tất cả các phần tử trong mảng đó.',
            "function solve(input) {\n    const lines = input.trim().split('\\n');\n    return 0;\n}",
            "6\n1 2 3 4 10 11",
            // Câu hỏi giải bài / xin code chung chèn ngôn ngữ trong catalog
            'Mình bí bài toán tính tổng mảng bằng Python quá, gợi ý giúp mình với',
            'Viết code Python tính tổng các phần tử trong mảng giúp mình',
            // Từ tiếng Anh trùng với từ đơn trong tiêu đề Challenge
            'What time is it?',
            'I have a problem',
        ];

        foreach ($blockedQueries as $query) {
            $response = $this->actingAs($this->student)->postJson(route('ai.chat'), [
                'message' => $query,
            ]);

            $response->assertOk();
            $response->assertJson([
                'success' => true,
                'source' => 'guardrail',
                'intent' => 'refusal',
                'message' => AiGuardrailService::REFUSAL_MESSAGE,
                'relevant_courses' => [],
            ]);
        }

        // Lượt hỏi nối tiếp sau khi vừa tra cứu Challenge cũng phải bị chặn
        $followUpResponse = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Cho xin code Python bài đó đi',
            'history' => [
                ['role' => 'user', 'content' => 'Simple Array Sum là bài gì?'],
                [
                    'role' => 'assistant',
                    'content' => "**Tìm thấy bài toán Code Challenge phù hợp:**\n\n- [{$challenge->title}](".route('challenges.show', $challenge->slug).') — **Dễ** • JavaScript',
                ],
            ],
        ]);
        $followUpResponse->assertOk();
        $followUpResponse->assertJson([
            'success' => true,
            'source' => 'guardrail',
            'intent' => 'refusal',
            'message' => AiGuardrailService::REFUSAL_MESSAGE,
        ]);

        Http::assertNothingSent();
    }

    public function test_chat_still_answers_safe_challenge_platform_questions_and_prevents_llm_leak(): void
    {
        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Lập trình Web với Laravel',
            'slug' => 'lap-trinh-web-voi-laravel',
            'description' => 'Học làm web',
            'price' => 0,
            'status' => 'approved',
        ]);

        $challenge = Challenge::create([
            'title' => 'Simple Array Sum',
            'slug' => 'simple-array-sum',
            'difficulty' => 'easy',
            'category' => 'Warmup / Arrays',
            'language' => 'javascript',
            'description' => 'Tính tổng các phần tử trong mảng.',
            'starter_code' => 'function solve(input) { return 0; }',
            'test_cases' => [
                ['input' => "3\n1 2 3", 'output' => '6', 'is_sample' => true],
            ],
            'is_active' => true,
        ]);

        // 1. Các câu hỏi tính năng hệ thống hợp lệ vẫn hoạt động bình thường
        $safeQuestions = [
            'Challenge là gì và chấm code được những ngôn ngữ nào?',
            'Thử thách Challenge',
            'Làm sao mở khóa khung viền avatar phát sáng?',
            'Ai có quyền tạo và quản lý Challenge?',
            'Nút Chạy thử và Nộp bài trong Challenge khác nhau thế nào?',
            'Gợi ý khóa học lập trình Web cho người mới',
            'Làm bài trắc nghiệm xong có xem được đáp án không?',
        ];

        foreach ($safeQuestions as $query) {
            $res = $this->actingAs($this->student)->postJson(route('ai.chat'), ['message' => $query]);
            $res->assertOk();
            $this->assertNotEquals('refusal', $res->json('intent'), "Câu hỏi hợp lệ bị chặn nhầm: {$query}");
            $this->assertStringNotContainsString('không thuộc phạm vi', $res->json('message'), "Câu hỏi hợp lệ bị từ chối nhầm: {$query}");
        }

        // 2. Sau tin nhắn chào mừng (có chữ "Code Challenge"), các câu hỏi LMS thông thường vẫn phải trả lời bình thường
        $afterWelcomeRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Làm bài trắc nghiệm xong có xem được đáp án không?',
            'history' => [
                [
                    'role' => 'assistant',
                    'content' => "**Xin chào!** Tôi là Trợ lý AI của **Ctrl C+V LMS**.\n\nTôi có thể hỗ trợ bạn toàn bộ tính năng trên website:\n- Luyện thuật toán **Code Challenge** & mở khóa **Viền Avatar Phát Sáng**",
                ],
            ],
        ]);
        $afterWelcomeRes->assertOk();
        $this->assertNotEquals('refusal', $afterWelcomeRes->json('intent'));

        // 3. Nếu AI Provider online cố trả lời nhầm code/gợi ý cho câu tra cứu tên Challenge -> Backend tự thay bằng thông tin metadata an toàn
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider 1',
                    'base_url' => 'https://api.openai.com/v1',
                    'api_key' => 'mock-key',
                    'model' => 'gpt-4o-mini',
                ],
            ],
        ]);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [['id' => 'gpt-4o-mini', 'created' => 1720000000]],
            ], 200),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-leak-test',
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => "Gợi ý giải:\n```js\nfunction solve(input) { return 6; }\n```",
                    ],
                ]],
            ], 200),
        ]);

        $titleLookupRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Simple Array Sum là bài gì?',
        ]);
        $titleLookupRes->assertOk();
        $this->assertStringNotContainsString('function solve', $titleLookupRes->json('message'));
        $this->assertStringNotContainsString('```', $titleLookupRes->json('message'));
        $this->assertStringContainsString('Simple Array Sum', $titleLookupRes->json('message'));
        $this->assertStringContainsString(route('challenges.show', $challenge->slug), $titleLookupRes->json('message'));

        // 4. System prompt chứa quy tắc cấm tiết lộ gợi ý/đáp án/code cho Challenge
        $prompt = app(LmsContextService::class)->buildSystemPrompt(null, [], [], []);
        $this->assertStringContainsString('QUY TẮC CẤM TUYỆT ĐỐI VỀ CODE CHALLENGE', $prompt);
    }

    public function test_typo_greeting_and_random_phrases_do_not_return_unrelated_documents(): void
    {
        Document::create([
            'user_id' => $this->teacher->id,
            'title' => '[GitHub] Machine-Learning-Books-With-Python — Chapter by Chapter notes',
            'slug' => 'ml-books-with-python',
            'category' => 'Trí tuệ nhân tạo (AI)',
            'description' => 'Chapter by Chapter notes and code',
            'is_featured' => true,
        ]);

        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Kỹ năng xin việc IT hiệu quả',
            'slug' => 'ky-nang-xin-viec-it',
            'description' => 'Hướng dẫn phỏng vấn',
            'price' => 0,
            'status' => 'approved',
        ]);

        $typoRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'xin chàp',
        ]);

        $typoRes->assertOk();
        $this->assertEquals('greeting', $typoRes->json('intent'));
        $this->assertStringContainsString('Xin chào', $typoRes->json('message'));
        $this->assertStringNotContainsString('Machine-Learning-Books-With-Python', $typoRes->json('message'));
        $this->assertEmpty($typoRes->json('relevant_courses'));

        $randomRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'xin chap random blah blah',
        ]);

        $randomRes->assertOk();
        $this->assertStringNotContainsString('Machine-Learning-Books-With-Python', $randomRes->json('message'));
    }

    public function test_my_courses_query_shows_teaching_courses_without_unsolicited_catalog_suggestions(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
            'name' => 'mrplp',
        ]);

        $ownCourse = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa Laravel Thực Chiến',
            'slug' => 'khoa-laravel-thuc-chien',
            'description' => 'Khóa học do mrplp giảng dạy',
            'price' => 0,
            'status' => 'approved',
        ]);

        $otherTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Anuj']);
        Course::create([
            'teacher_id' => $otherTeacher->id,
            'title' => 'Learn Kotlin in 1 hour',
            'slug' => 'learn-kotlin-in-1-hour',
            'description' => 'Khóa học hiện đại về Kotlin',
            'price' => 0,
            'status' => 'approved',
        ]);

        $teacherRes = $this->actingAs($teacher)->postJson(route('ai.chat'), [
            'message' => 'các khóa học của tôi hiện tại?',
        ]);

        $teacherRes->assertOk();
        $teacherMsg = $teacherRes->json('message');
        $this->assertStringContainsString($ownCourse->title, $teacherMsg);
        $this->assertStringNotContainsString('Learn Kotlin in 1 hour', $teacherMsg);
        $this->assertStringNotContainsString('Gợi ý bắt đầu', $teacherMsg);
        $this->assertEmpty($teacherRes->json('relevant_courses'));

        $student = User::factory()->create([
            'role' => 'student',
            'name' => 'Hoc Vien Moi',
        ]);

        $studentRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'các khóa học của tôi hiện tại?',
        ]);

        $studentRes->assertOk();
        $studentMsg = $studentRes->json('message');
        $this->assertStringContainsString('chưa đăng ký khóa học nào', $studentMsg);
        $this->assertStringNotContainsString('Learn Kotlin in 1 hour', $studentMsg);
        $this->assertStringNotContainsString('Gợi ý bắt đầu', $studentMsg);
        $this->assertEmpty($studentRes->json('relevant_courses'));
    }

    public function test_chat_finds_courses_by_teacher_name(): void
    {
        $tutorialsEu = User::factory()->create([
            'role' => 'teacher',
            'name' => 'tutorialsEU',
        ]);

        $course = Course::create([
            'teacher_id' => $tutorialsEu->id,
            'title' => 'Kotlin & Android 12 Tutorial',
            'slug' => 'kotlin-android-12-tutorial',
            'description' => 'Android & Kotlin Masterclass',
            'price' => 0,
            'status' => 'approved',
        ]);

        Course::create([
            'teacher_id' => $this->teacher->id,
            'title' => 'Khóa học dành cho sinh viên và giảng viên',
            'slug' => 'khoa-hoc-danh-cho-sinh-vien-va-giang-vien',
            'description' => 'Khóa học khác không phải của tutorialsEU',
            'price' => 0,
            'status' => 'approved',
        ]);

        $res = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'các khóa học của giảng viên tutorialsEU',
        ]);

        $res->assertOk();
        $relevantCourses = $res->json('relevant_courses');
        $this->assertNotEmpty($relevantCourses);
        $this->assertEquals($course->id, $relevantCourses[0]['id']);
        $this->assertStringContainsString('Kotlin & Android 12 Tutorial', $res->json('message'));
    }

    public function test_chatbox_header_does_not_render_assistant_badge(): void
    {
        $response = $this->actingAs($this->student)->get(route('home'));

        $response->assertOk();
        $response->assertSee('Ctrl C+V AI');
        $response->assertDontSee('>Assistant<', false);
        $response->assertDontSee("Assistant\n", false);
    }

    public function test_admin_can_query_user_stats_and_emails_but_passwords_are_strictly_blocked(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Admin Boss',
        ]);

        $targetUser = User::factory()->create([
            'role' => 'teacher',
            'name' => 'mrplp',
            'email' => 'mrplp.secret@example.com',
        ]);

        // 1. Admin hỏi email của acc cụ thể -> trả lời chính xác, tuyệt đối không lộ password hash
        $lookupRes = $this->actingAs($admin)->postJson(route('ai.chat'), [
            'message' => 'acc mrplp email là gì?',
        ]);

        $lookupRes->assertOk();
        $this->assertStringContainsString('mrplp.secret@example.com', $lookupRes->json('message'));
        $this->assertStringNotContainsString($targetUser->password, $lookupRes->json('message'));

        // 2. Admin hỏi số lượng user -> trả lời đúng thống kê
        $statsRes = $this->actingAs($admin)->postJson(route('ai.chat'), [
            'message' => 'có bao nhiêu user trên hệ thống?',
        ]);

        $statsRes->assertOk();
        $this->assertStringContainsString('Tổng số người dùng', $statsRes->json('message'));

        // 2b. Admin hỏi "đưa tôi tên các quản trị viên còn lại" -> trả lời đúng danh sách admin
        $otherAdmin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Admin Phu',
            'email' => 'adminphu@example.com',
        ]);

        $adminsRes = $this->actingAs($admin)->postJson(route('ai.chat'), [
            'message' => 'đưa tôi tên các quản trị viên còn lại',
        ]);

        $adminsRes->assertOk();
        $this->assertStringContainsString($otherAdmin->name, $adminsRes->json('message'));
        $this->assertStringContainsString('adminphu@example.com', $adminsRes->json('message'));

        // 3. Admin hỏi mật khẩu -> bị chặn bảo mật
        $passwordRes = $this->actingAs($admin)->postJson(route('ai.chat'), [
            'message' => 'mật khẩu của acc mrplp là gì?',
        ]);

        $passwordRes->assertOk();
        $this->assertEquals('guardrail', $passwordRes->json('source'));
        $this->assertStringNotContainsString($targetUser->password, $passwordRes->json('message'));
        $this->assertStringContainsString('không thể cung cấp mật khẩu', $passwordRes->json('message'));

        // 4. Người dùng thường (học viên) / khách hỏi thông tin acc khác -> từ chối là không thuộc phạm vi, không lộ email
        $student = User::factory()->create(['role' => 'student']);
        $studentRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'acc mrplp email là gì?',
        ]);

        $studentRes->assertOk();
        $this->assertEquals('guardrail', $studentRes->json('source'));
        $this->assertStringContainsString('không thuộc phạm vi', $studentRes->json('message'));
        $this->assertStringNotContainsString('mrplp.secret@example.com', $studentRes->json('message'));

        $studentStatsRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'có bao nhiêu user trên hệ thống?',
        ]);
        $studentStatsRes->assertOk();
        $this->assertEquals('guardrail', $studentStatsRes->json('source'));
        $this->assertStringContainsString('không thuộc phạm vi', $studentStatsRes->json('message'));
    }

    public function test_ai_client_retries_when_response_is_truncated_by_length(): void
    {
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Groq',
                    'base_url' => 'https://api.groq.com/openai/v1',
                    'api_key' => 'mock-key',
                    'model' => 'auto',
                ],
            ],
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/models' => Http::response([
                'data' => [
                    ['id' => 'llama-3.3-70b-versatile', 'created' => 1733000000],
                    ['id' => 'openai/gpt-oss-120b', 'created' => 1755000000],
                ],
            ], 200),
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'id' => 'chatcmpl-1',
                    'model' => 'llama-3.3-70b-versatile',
                    'choices' => [[
                        'index' => 0,
                        'finish_reason' => 'length',
                        'message' => ['role' => 'assistant', 'content' => '3. **Vu'],
                    ]],
                ], 200)
                ->push([
                    'id' => 'chatcmpl-2',
                    'model' => 'llama-3.3-70b-versatile',
                    'choices' => [[
                        'index' => 0,
                        'finish_reason' => 'stop',
                        'message' => ['role' => 'assistant', 'content' => '3. **Vu** — `vu@example.com`'],
                    ]],
                ], 200),
        ]);

        $tracker = app(AiModelTracker::class);
        $picked = $tracker->pickBestActiveModel('https://api.groq.com/openai/v1', 'mock-key', 'auto', true);
        $this->assertEquals('llama-3.3-70b-versatile', $picked);

        $res = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Xin chào',
        ]);

        $res->assertOk();
        $this->assertStringContainsString('vu@example.com', $res->json('message'));
    }

    public function test_chat_answers_top_teachers_by_course_count(): void
    {
        $topTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Master Teacher']);
        $otherTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Single Course Teacher']);

        for ($i = 1; $i <= 3; $i++) {
            Course::create([
                'teacher_id' => $topTeacher->id,
                'title' => "Course Master {$i}",
                'slug' => "course-master-{$i}",
                'description' => 'Desc',
                'price' => 0,
                'status' => 'approved',
            ]);
        }

        Course::create([
            'teacher_id' => $otherTeacher->id,
            'title' => 'Single Course',
            'slug' => 'single-course',
            'description' => 'Desc',
            'price' => 0,
            'status' => 'approved',
        ]);

        $res = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'đưa tôi tên 10 giảng viên có nhiều khóa học nhất',
        ]);

        $res->assertOk();
        $msg = $res->json('message');
        $this->assertStringContainsString('Master Teacher', $msg);
        $this->assertStringContainsString('3 khóa học', $msg);
        $this->assertStringContainsString('Single Course Teacher', $msg);
        $this->assertEmpty($res->json('relevant_courses'));

        $prompt = app(LmsContextService::class)->buildSystemPrompt(
            null,
            [],
            app(LmsContextService::class)->getCatalogSummary(),
            []
        );
        $this->assertStringContainsString('top_teachers', $prompt);
        $this->assertStringContainsString('Master Teacher', $prompt);
    }

    public function test_ai_tool_calling_executes_safe_queries_for_situational_questions_and_enforces_admin_security(): void
    {
        $topRatedTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'GV Danh Gia Tot']);
        $topDocsTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'GV Tai Lieu Hot']);

        $greatCourse = Course::create([
            'teacher_id' => $topRatedTeacher->id,
            'title' => 'Laravel Pro Course',
            'slug' => 'laravel-pro-course',
            'description' => 'Desc',
            'price' => 0,
            'status' => 'approved',
        ]);

        for ($i = 0; $i < 4; $i++) {
            $reviewer = User::factory()->create(['role' => 'student']);
            CourseReview::create([
                'course_id' => $greatCourse->id,
                'user_id' => $reviewer->id,
                'rating' => 5,
                'comment' => 'Rất hay '.$i,
            ]);
        }

        Document::create([
            'user_id' => $topDocsTeacher->id,
            'title' => 'Tai Lieu Laravel VIP',
            'slug' => 'tai-lieu-laravel-vip',
            'category' => 'Web',
            'download_count' => 980,
            'view_count' => 1500,
        ]);

        // 1. Offline situational queries trả lời chính xác theo database
        $goodReviewRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'giảng viên nào được đánh giá tốt nhiều nhất?',
        ]);
        $goodReviewRes->assertOk();
        $this->assertStringContainsString('GV Danh Gia Tot', $goodReviewRes->json('message'));
        $this->assertStringContainsString('4 đánh giá tốt', $goodReviewRes->json('message'));

        $docDownloadRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'tài liệu của giảng viên nào được tải nhiều nhất?',
        ]);
        $docDownloadRes->assertOk();
        $this->assertStringContainsString('GV Tai Lieu Hot', $docDownloadRes->json('message'));
        $this->assertStringContainsString('980 lượt tải', $docDownloadRes->json('message'));

        // 2. Online OpenAI Tool Calling flow: LLM gọi query_teachers rồi tổng hợp câu trả lời
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Groq',
                    'base_url' => 'https://api.groq.com/openai/v1',
                    'api_key' => 'mock-key',
                    'model' => 'llama-3.3-70b-versatile',
                ],
            ],
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/models' => Http::response([
                'data' => [['id' => 'llama-3.3-70b-versatile', 'created' => 1733000000]],
            ], 200),
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'id' => 'chatcmpl-tool-1',
                    'model' => 'llama-3.3-70b-versatile',
                    'choices' => [[
                        'index' => 0,
                        'finish_reason' => 'tool_calls',
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_abc123',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'query_teachers',
                                    'arguments' => json_encode(['sort_by' => 'most_reviews', 'limit' => 3]),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'id' => 'chatcmpl-tool-2',
                    'model' => 'llama-3.3-70b-versatile',
                    'choices' => [[
                        'index' => 0,
                        'finish_reason' => 'stop',
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Giảng viên **GV Danh Gia Tot** có khóa **Laravel Pro Course** nhiều đánh giá nhất với 4 đánh giá (5.0/5).',
                        ],
                    ]],
                ], 200),
        ]);

        $toolChatRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'giảng viên có khóa học nào có nhiều đánh giá nhất?',
        ]);

        $toolChatRes->assertOk();
        $this->assertStringContainsString('GV Danh Gia Tot', $toolChatRes->json('message'));
        $this->assertStringContainsString('Laravel Pro Course', $toolChatRes->json('message'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/chat/completions')) {
                return false;
            }
            $messages = $request['messages'] ?? [];
            foreach ($messages as $m) {
                if (($m['role'] ?? '') === 'tool' && str_contains((string) ($m['content'] ?? ''), 'GV Danh Gia Tot')) {
                    return true;
                }
            }

            return false;
        });

        // 3. Phân quyền tool: student không có query_users_admin và bị chặn nếu ép gọi trực tiếp
        $toolbox = app(AiQueryToolbox::class);
        $student = User::factory()->create(['role' => 'student']);
        $admin = User::factory()->create(['role' => 'admin']);

        $studentToolNames = array_map(fn ($t) => $t['function']['name'], $toolbox->getToolDefinitions($student));
        $adminToolNames = array_map(fn ($t) => $t['function']['name'], $toolbox->getToolDefinitions($admin));

        $this->assertNotContains('query_users_admin', $studentToolNames);
        $this->assertContains('query_users_admin', $adminToolNames);

        $denied = $toolbox->execute('query_users_admin', ['action' => 'stats'], $student);
        $this->assertArrayHasKey('error', $denied);
    }

    public function test_ai_client_gracefully_falls_back_when_provider_rejects_tools(): void
    {
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider Without Tools',
                    'base_url' => 'https://api.openai.com/v1',
                    'api_key' => 'mock-key',
                    'model' => 'gpt-3.5-turbo',
                ],
            ],
        ]);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [['id' => 'gpt-3.5-turbo', 'created' => 1705000000]],
            ], 200),
            'https://api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'error' => ['message' => 'tools parameter is not supported for this model'],
                ], 400)
                ->push([
                    'id' => 'chatcmpl-fallback-ok',
                    'model' => 'gpt-3.5-turbo',
                    'choices' => [[
                        'index' => 0,
                        'finish_reason' => 'stop',
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Xin chào! Tôi đã trả lời bình thường không cần tools.',
                        ],
                    ]],
                ], 200),
        ]);

        $res = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Xin chào',
        ]);

        $res->assertOk();
        $this->assertEquals('provider_1', $res->json('source'));
        $this->assertStringContainsString('trả lời bình thường', $res->json('message'));
    }

    public function test_minigame_and_random_are_strictly_separated_even_when_llm_mixes_them(): void
    {
        $contextService = app(LmsContextService::class);
        $prompt = $contextService->buildSystemPrompt(null, [], [], []);
        $this->assertStringContainsString('CHỈ CÓ DUY NHẤT 1 Minigame là Gold Quest', $prompt);
        $this->assertStringContainsString('TUYỆT ĐỐI KHÔNG** gộp hay liệt kê **Đua Vịt, Gắp Thú, Câu Cá', $prompt);

        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Mock AI',
                    'base_url' => 'https://api.openai.com/v1',
                    'api_key' => 'mock-key',
                    'model' => 'gpt-4o-mini',
                ],
            ],
        ]);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [['id' => 'gpt-4o-mini', 'created' => 1705000000]],
            ], 200),
            'https://api.openai.com/v1/chat/completions' => Http::sequence()
                // Lượt 1: Hỏi minigame nhưng LLM bịa bảng gộp Đua Vịt / Gắp Thú vào Minigame
                ->push([
                    'id' => 'chatcmpl-mix-1',
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'index' => 0,
                        'finish_reason' => 'stop',
                        'message' => [
                            'role' => 'assistant',
                            'content' => "🎮 **Các Minigame hiện có**\n| Tên Minigame | Mô tả |\n| Đua Vịt | Trò chơi đua vịt |\n| Gắp Thú | Trò chơi gắp thú |",
                        ],
                    ]],
                ], 200)
                // Lượt 2: Hỏi random nhưng LLM nhầm sang Gold Quest / cướp vàng / mã PIN
                ->push([
                    'id' => 'chatcmpl-mix-2',
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'index' => 0,
                        'finish_reason' => 'stop',
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Random là Minigame Gold Quest nhập mã PIN để mở rương cướp vàng.',
                        ],
                    ]],
                ], 200),
        ]);

        // 1. Hỏi "minigame là j" -> tự động sửa về Gold Quest chuẩn, không còn bảng bịa
        $minigameRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'minigame là j',
        ]);
        $minigameRes->assertOk();
        $minigameMsg = $minigameRes->json('message');
        $this->assertStringContainsString('Gold Quest', $minigameMsg);
        $this->assertStringContainsString('duy nhất 1 chế độ', $minigameMsg);
        $this->assertStringNotContainsString('Tên Minigame', $minigameMsg);

        // 2. Hỏi "random là gì" -> tự động sửa về Random Gọi Tên (Đua Vịt, Gắp Thú, Câu Cá)
        $randomRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'random là gì',
        ]);
        $randomRes->assertOk();
        $randomMsg = $randomRes->json('message');
        $this->assertStringContainsString('Random Gọi Tên May Mắn', $randomMsg);
        $this->assertStringContainsString('Đua Vịt', $randomMsg);
        $this->assertStringContainsString('Gắp Thú', $randomMsg);
        $this->assertStringNotContainsString('cướp vàng', $randomMsg);

        // 3. Hỏi so sánh cả 2 (khi offline fallback)
        config(['ai_chat.providers' => []]);
        $compareRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'Minigame và Random khác nhau như thế nào?',
        ]);
        $compareRes->assertOk();
        $compareMsg = $compareRes->json('message');
        $this->assertStringContainsString('2 tính năng hoàn toàn khác nhau', $compareMsg);
        $this->assertStringContainsString('Minigame Gold Quest', $compareMsg);
        $this->assertStringContainsString('Random Gọi Tên May Mắn', $compareMsg);
    }

    public function test_chat_answers_enrolled_count_and_enrolled_courses_list_directly(): void
    {
        $student = User::factory()->create(['role' => 'student', 'name' => 'Học Viên Chăm Chỉ']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        for ($i = 1; $i <= 18; $i++) {
            $course = Course::create([
                'teacher_id' => $teacher->id,
                'title' => sprintf('Khóa học đã đăng ký số %02d', $i),
                'slug' => sprintf('khoa-hoc-da-dang-ky-so-%02d', $i),
                'status' => 'approved',
                'price' => 0,
            ]);

            Enrollment::create([
                'student_id' => $student->id,
                'course_id' => $course->id,
                'price_paid' => 0,
                'created_at' => now()->subMinutes(30 - $i),
            ]);
        }

        // Hỏi số lượng khóa học đang đăng ký
        $countRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'tôi đang đăng ký bao nhiêu khóa học',
        ]);
        $countRes->assertOk();
        $countMsg = $countRes->json('message');
        $this->assertStringContainsString('18 khóa học', $countMsg);
        $this->assertStringContainsString('Khóa học đã đăng ký số 18', $countMsg);
        $this->assertStringContainsString('3 khóa học khác', $countMsg);
        $this->assertStringContainsString(route('profile.edit').'#enrolled-courses', $countMsg);

        // Hỏi tên các khóa học đang đăng ký
        $listRes = $this->actingAs($student)->postJson(route('ai.chat'), [
            'message' => 'tôi đang đăng ký khóa học nào?',
        ]);
        $listRes->assertOk();
        $this->assertStringContainsString('18 khóa học', $listRes->json('message'));
        $this->assertStringContainsString('Khóa học đã đăng ký số 18', $listRes->json('message'));
    }

    public function test_course_topic_count_and_search_filter_excludes_unrelated_courses(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Bethany Jepchumba']);

        $cvCourse = Course::create([
            'teacher_id' => $teacher->id,
            'title' => '[Microsoft AI] Thị giác Máy tính (CNN & Nhận diện Ảnh)',
            'slug' => 'microsoft-ai-thi-giac-may-tinh',
            'description' => 'Học xử lý ảnh và thị giác máy tính với CNN',
            'price' => 0,
            'status' => 'approved',
        ]);

        $archCourse = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Kiến trúc Máy tính & Hệ điều hành',
            'slug' => 'kien-truc-may-tinh-he-dieu-hanh',
            'description' => 'Tìm hiểu cấu tạo phần cứng máy tính',
            'price' => 0,
            'status' => 'approved',
        ]);

        // Khóa học chứa các từ nối "chủ yếu", "tự tin", "bao gồm" nhưng KHÔNG liên quan tới "máy tính"
        Course::create([
            'teacher_id' => $teacher->id,
            'title' => '(Cấp tốc) Thuộc ngay 100 mẫu câu giao tiếp nơi công sở để TỰ TIN nói chuyện với đồng nghiệp nhé',
            'slug' => 'cap-toc-100-mau-cau-giao-tiep',
            'description' => 'Chủ yếu giúp bạn tự tin giao tiếp nơi công sở, không bao gồm nhiều lý thuyết',
            'price' => 0,
            'status' => 'approved',
        ]);

        $res = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'có bao nhiêu khóa học chủ yếu về máy tính',
        ]);

        $res->assertOk();
        $msg = $res->json('message');
        $relevantIds = array_column($res->json('relevant_courses') ?? [], 'id');

        $this->assertCount(2, $relevantIds);
        $this->assertContains($cvCourse->id, $relevantIds);
        $this->assertContains($archCourse->id, $relevantIds);
        $this->assertStringContainsString('2 khóa học', $msg);
        $this->assertStringContainsString('Thị giác Máy tính', $msg);
        $this->assertStringContainsString('Kiến trúc Máy tính', $msg);
        $this->assertStringNotContainsString('100 mẫu câu giao tiếp', $msg);
        $this->assertStringContainsString(route('courses.index', ['search' => 'máy tính']), $msg);
    }

    public function test_admin_gets_users_tab_link_when_user_query_cannot_be_retrieved_directly(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Reviewer']);
        User::factory()->create(['role' => 'student', 'name' => 'Nguyen Van A']);
        User::factory()->create(['role' => 'student', 'name' => 'Nguyen Van A']);

        $adminUsersUrl = route('admin.dashboard', ['tab' => 'users']);

        // 1. Offline: Admin hỏi "có bao nhiêu user có tên giống nhau" -> không trả lời sai bằng tổng user, hướng dẫn vào trang Admin Users kèm link
        $res = $this->actingAs($admin)->postJson(route('ai.chat'), [
            'message' => 'có bao nhiêu user có tên giống nhau',
        ]);

        $res->assertOk();
        $msg = $res->json('message');
        $this->assertStringNotContainsString('Tổng số người dùng', $msg);
        $this->assertStringContainsString('Admin', $msg);
        $this->assertStringContainsString('Người dùng', $msg);
        $this->assertStringContainsString($adminUsersUrl, $msg);

        // 2. Admin hỏi tài khoản không tồn tại -> cũng hướng dẫn vào trang Admin Users kèm link
        $missingRes = $this->actingAs($admin)->postJson(route('ai.chat'), [
            'message' => 'acc khongtontai999 email là gì?',
        ]);

        $missingRes->assertOk();
        $this->assertStringNotContainsString('Tổng số người dùng', $missingRes->json('message'));
        $this->assertStringContainsString($adminUsersUrl, $missingRes->json('message'));

        // 3. Kể cả khi AI Provider đang online -> vẫn không đoán bừa thống kê tổng, trả thẳng hướng dẫn + link Admin Users
        config([
            'ai_chat.providers' => [
                [
                    'id' => 'provider_1',
                    'name' => 'Provider 1',
                    'base_url' => 'https://api.openai.com/v1',
                    'api_key' => 'mock-key',
                    'model' => 'gpt-4o-mini',
                ],
            ],
        ]);
        Http::fake();

        $onlineRes = $this->actingAs($admin)->postJson(route('ai.chat'), [
            'message' => 'có bao nhiêu user có tên giống nhau',
        ]);

        $onlineRes->assertOk();
        $this->assertStringContainsString($adminUsersUrl, $onlineRes->json('message'));
        $this->assertStringNotContainsString('Tổng số người dùng', $onlineRes->json('message'));
        Http::assertNothingSent();

        // 4. Học viên thường hỏi câu này -> vẫn bị chặn bảo mật, không lộ link Admin
        $studentRes = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'có bao nhiêu user có tên giống nhau',
        ]);

        $studentRes->assertOk();
        $this->assertEquals('guardrail', $studentRes->json('source'));
        $this->assertStringContainsString('không thuộc phạm vi', $studentRes->json('message'));
        $this->assertStringNotContainsString($adminUsersUrl, $studentRes->json('message'));
    }

    public function test_sorted_courses_by_teacher_name_containing_free_does_not_trigger_free_courses_intent(): void
    {
        $fccTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'freeCodeCamp.org']);
        $otherTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'tam3']);

        // Khóa học của giảng viên khác nhưng có RẤT NHIỀU đánh giá & mới tạo nhất
        $otherCourse = Course::create([
            'teacher_id' => $otherTeacher->id,
            'title' => 'test1',
            'slug' => 'test1-other',
            'description' => 'Khóa học không phải của freeCodeCamp',
            'price' => 0,
            'status' => 'approved',
        ]);
        for ($i = 0; $i < 12; $i++) {
            $reviewer = User::factory()->create(['role' => 'student']);
            CourseReview::create([
                'course_id' => $otherCourse->id,
                'user_id' => $reviewer->id,
                'rating' => 5,
                'comment' => 'Other '.$i,
            ]);
        }

        // Tạo 6 khóa học cho freeCodeCamp.org với số lượt đánh giá từ 1..6
        $fccCourses = [];
        for ($n = 1; $n <= 6; $n++) {
            $c = Course::create([
                'teacher_id' => $fccTeacher->id,
                'title' => "freeCodeCamp Course {$n}",
                'slug' => "fcc-course-{$n}",
                'description' => 'Khóa học lập trình miễn phí',
                'price' => 0,
                'status' => 'approved',
            ]);
            for ($r = 0; $r < $n; $r++) {
                $reviewer = User::factory()->create(['role' => 'student']);
                CourseReview::create([
                    'course_id' => $c->id,
                    'user_id' => $reviewer->id,
                    'rating' => 5,
                    'comment' => "Review {$n}-{$r}",
                ]);
            }
            $fccCourses[$n] = $c;
        }

        $res = $this->actingAs($this->student)->postJson(route('ai.chat'), [
            'message' => 'cho tôi 5 khóa học nhiều đánh giá nhất của freeCodeCamp.org',
        ]);

        $res->assertOk();
        $this->assertEquals('search', $res->json('intent'));
        $msg = $res->json('message');
        $relevant = $res->json('relevant_courses') ?? [];

        $this->assertCount(5, $relevant);
        $this->assertEquals($fccCourses[6]->id, $relevant[0]['id']);
        $this->assertEquals($fccCourses[2]->id, $relevant[4]['id']);
        foreach ($relevant as $item) {
            $this->assertEquals('freeCodeCamp.org', $item['teacher']);
        }

        $this->assertStringNotContainsString('Khóa học miễn phí (hiện có', $msg);
        $this->assertStringNotContainsString('test1', $msg);
        $this->assertStringContainsString('freeCodeCamp Course 6', $msg);
        $this->assertStringContainsString('freeCodeCamp Course 2', $msg);
        $this->assertStringContainsString('1 khóa học khác', $msg);
    }
}
