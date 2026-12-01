<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use Database\Seeders\CourseQuizzesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseQuizzesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_generates_requested_course_quizzes_with_five_questions_and_valid_options(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        for ($i = 1; $i <= 12; $i++) {
            Course::create([
                'teacher_id' => $teacher->id,
                'title' => $i % 2 === 0
                    ? "Python Machine Learning Course #{$i}"
                    : "ReactJS & Tailwind Web Dev #{$i}",
                'description' => 'Mô tả khóa học mẫu',
                'price' => 0,
                'status' => 'approved',
            ]);
        }

        (new CourseQuizzesSeeder)->seedQuizzes(10);

        $this->assertSame(10, Quiz::whereNotNull('course_id')->count());
        $this->assertSame(50, QuizQuestion::count());
        $this->assertSame(200, QuizOption::count());

        $quizzes = Quiz::with(['questions.options'])->get();
        foreach ($quizzes as $quiz) {
            $this->assertSame('approved', $quiz->status);
            $this->assertCount(5, $quiz->questions);

            foreach ($quiz->questions as $question) {
                $this->assertCount(4, $question->options);
                $this->assertSame(1, $question->options->where('is_correct', true)->count());
            }
        }
    }
}
