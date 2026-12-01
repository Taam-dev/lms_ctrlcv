<?php

namespace App\Http\Controllers;

use App\Models\Challenge;
use App\Models\ChallengeSubmission;
use App\Models\User;
use App\Services\Challenge\ChallengeRunnerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ChallengeController extends Controller
{
    /**
     * Hiển thị danh sách thử thách lập trình kiểu HackerRank.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $difficulty = trim((string) $request->query('difficulty', ''));
        $language = trim((string) $request->query('language', ''));

        $query = Challenge::where('is_active', true)->orderBy('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $query->where('difficulty', $difficulty);
        }

        if ($language !== '' && array_key_exists($language, Challenge::LANGUAGES)) {
            $query->where('language', $language);
        }

        $challenges = $query->withCount([
            'submissions as passed_submissions_count' => fn ($q) => $q
                ->where('is_passed', true)
                ->select(DB::raw('count(distinct user_id)')),
        ])->get();

        $user = Auth::user();
        $solvedChallengeIds = collect();
        $solvedCount = 0;

        if ($user) {
            $solvedChallengeIds = ChallengeSubmission::where('user_id', $user->id)
                ->where('is_passed', true)
                ->distinct()
                ->pluck('challenge_id')
                ->flip();
            $solvedCount = $user->solvedChallengesCount();
        }

        $requiredCount = User::GLOW_FRAME_REQUIRED_CHALLENGES;

        return view('challenges.index', compact(
            'challenges',
            'solvedChallengeIds',
            'solvedCount',
            'requiredCount',
            'search',
            'difficulty',
            'language'
        ));
    }

    /**
     * Hiển thị trang chi tiết đề bài & trình soạn thảo giải Challenge.
     */
    public function show(Challenge $challenge): View
    {
        if (! $challenge->is_active && ! Auth::user()?->isAdmin()) {
            abort(404);
        }

        $user = Auth::user();
        $submissions = collect();
        $isSolved = false;
        $latestCode = $challenge->starter_code ?: Challenge::defaultStarterCode($challenge->language ?: 'javascript');
        $solvedCount = 0;

        if ($user) {
            $submissions = ChallengeSubmission::where('user_id', $user->id)
                ->where('challenge_id', $challenge->id)
                ->latest()
                ->take(10)
                ->get();

            $isSolved = $challenge->isSolvedBy($user);
            $latestSubmission = $submissions->first();
            if ($latestSubmission && ! empty($latestSubmission->code)) {
                $latestCode = $latestSubmission->code;
            }
            $solvedCount = $user->solvedChallengesCount();
        }

        $sampleCases = $challenge->sampleTestCases();
        $totalTestCases = count($challenge->test_cases ?? []);
        $requiredCount = User::GLOW_FRAME_REQUIRED_CHALLENGES;

        return view('challenges.show', compact(
            'challenge',
            'sampleCases',
            'totalTestCases',
            'submissions',
            'isSolved',
            'latestCode',
            'solvedCount',
            'requiredCount'
        ));
    }

    /**
     * Chạy thử mã nguồn với các sample test case (không lưu lịch sử nộp bài).
     */
    public function run(Request $request, Challenge $challenge, ChallengeRunnerService $runner): JsonResponse
    {
        if (! $challenge->is_active && ! Auth::user()?->isAdmin()) {
            abort(404);
        }

        $challengeLanguage = $challenge->language ?: 'javascript';

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:65535'],
            'language' => ['nullable', 'string', 'in:'.implode(',', array_keys(Challenge::LANGUAGES))],
        ], [
            'code.required' => 'Vui lòng nhập mã nguồn trước khi chạy thử.',
        ]);

        $evaluation = $runner->evaluate(
            $challenge,
            $validated['code'],
            $validated['language'] ?? $challengeLanguage,
            true
        );

        return response()->json([
            'mode' => 'run',
            'passed_count' => $evaluation['passed_count'],
            'total_count' => $evaluation['total_count'],
            'is_passed' => $evaluation['is_passed'],
            'execution_time_ms' => $evaluation['execution_time_ms'],
            'error' => $evaluation['error'],
            'results' => $evaluation['results'],
        ]);
    }

    /**
     * Nộp bài và chấm điểm trên toàn bộ test case ẩn & công khai.
     */
    public function submit(Request $request, Challenge $challenge, ChallengeRunnerService $runner): JsonResponse
    {
        if (! $challenge->is_active && ! Auth::user()?->isAdmin()) {
            abort(404);
        }

        $challengeLanguage = $challenge->language ?: 'javascript';

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:65535'],
            'language' => ['nullable', 'string', 'in:'.implode(',', array_keys(Challenge::LANGUAGES))],
        ], [
            'code.required' => 'Vui lòng nhập mã nguồn trước khi nộp bài.',
        ]);

        $user = $request->user();
        $wasUnlocked = $user->hasUnlockedGlowFrame();

        $alreadySolvedResponse = function () use ($challenge, $user, $wasUnlocked): JsonResponse {
            return response()->json([
                'mode' => 'submit',
                'already_solved' => true,
                'passed_count' => count($challenge->test_cases ?? []),
                'total_count' => count($challenge->test_cases ?? []),
                'is_passed' => true,
                'execution_time_ms' => 0,
                'error' => 'Bạn đã hoàn thành thử thách này rồi, không thể nộp bài thêm lần nữa.',
                'results' => [],
                'solved_count' => $user->solvedChallengesCount(),
                'required_count' => User::GLOW_FRAME_REQUIRED_CHALLENGES,
                'glow_unlocked' => $wasUnlocked,
                'just_unlocked_glow' => false,
            ], 409);
        };

        if ($challenge->isSolvedBy($user)) {
            return $alreadySolvedResponse();
        }

        $lock = Cache::lock("challenge-submit:{$user->id}:{$challenge->id}", 10);
        if (! $lock->get()) {
            return response()->json([
                'mode' => 'submit',
                'passed_count' => 0,
                'total_count' => count($challenge->test_cases ?? []),
                'is_passed' => false,
                'execution_time_ms' => 0,
                'error' => 'Bài nộp trước đang được chấm, vui lòng đợi trong giây lát.',
                'results' => [],
            ], 429);
        }

        try {
            if ($challenge->isSolvedBy($user)) {
                return $alreadySolvedResponse();
            }

            $evaluation = $runner->evaluate(
                $challenge,
                $validated['code'],
                $validated['language'] ?? $challengeLanguage,
                false
            );

            if ($evaluation['error'] !== null) {
                return response()->json([
                    'mode' => 'submit',
                    'passed_count' => 0,
                    'total_count' => count($challenge->test_cases ?? []),
                    'is_passed' => false,
                    'execution_time_ms' => 0,
                    'error' => $evaluation['error'],
                    'results' => [],
                    'solved_count' => $user->solvedChallengesCount(),
                    'required_count' => User::GLOW_FRAME_REQUIRED_CHALLENGES,
                    'glow_unlocked' => $wasUnlocked,
                    'just_unlocked_glow' => false,
                ], 422);
            }

            $submission = DB::transaction(function () use ($user, $challenge, $validated, $challengeLanguage, $evaluation): ?ChallengeSubmission {
                $alreadyPassed = ChallengeSubmission::where('user_id', $user->id)
                    ->where('challenge_id', $challenge->id)
                    ->where('is_passed', true)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyPassed) {
                    return null;
                }

                return ChallengeSubmission::create([
                    'user_id' => $user->id,
                    'challenge_id' => $challenge->id,
                    'language' => $validated['language'] ?? $challengeLanguage,
                    'code' => $validated['code'],
                    'passed_count' => $evaluation['passed_count'],
                    'total_count' => $evaluation['total_count'],
                    'is_passed' => $evaluation['is_passed'],
                    'execution_time_ms' => $evaluation['execution_time_ms'],
                    'results' => $evaluation['results'],
                ]);
            });

            if ($submission === null) {
                return $alreadySolvedResponse();
            }

            $user->forgetChallengeProgressCache();
            $solvedCount = $user->solvedChallengesCount();
            $glowUnlocked = $user->hasUnlockedGlowFrame();
            $justUnlocked = ! $wasUnlocked && $glowUnlocked;

            return response()->json([
                'mode' => 'submit',
                'submission_id' => $submission->id,
                'passed_count' => $evaluation['passed_count'],
                'total_count' => $evaluation['total_count'],
                'is_passed' => $evaluation['is_passed'],
                'execution_time_ms' => $evaluation['execution_time_ms'],
                'error' => null,
                'results' => $evaluation['results'],
                'solved_count' => $solvedCount,
                'required_count' => User::GLOW_FRAME_REQUIRED_CHALLENGES,
                'glow_unlocked' => $glowUnlocked,
                'just_unlocked_glow' => $justUnlocked,
            ]);
        } finally {
            $lock->release();
        }
    }
}
