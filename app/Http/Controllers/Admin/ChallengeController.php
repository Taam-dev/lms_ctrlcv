<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ChallengeController extends Controller
{
    /**
     * Danh sách thử thách trong Admin Panel (chỉ Admin được quản lý).
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $difficulty = trim((string) $request->query('difficulty', ''));

        $query = Challenge::with('creator:id,name')
            ->withCount([
                'submissions',
                'submissions as passed_submissions_count' => fn ($q) => $q
                    ->where('is_passed', true)
                    ->select(DB::raw('count(distinct user_id)')),
            ])
            ->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if (in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $query->where('difficulty', $difficulty);
        }

        $challenges = $query->paginate(15)->withQueryString();
        $totalChallenges = Challenge::count();
        $activeChallenges = Challenge::where('is_active', true)->count();
        $totalSubmissions = ChallengeSubmission::count();
        $passedSubmissions = DB::table('challenge_submissions')
            ->where('is_passed', true)
            ->select('user_id', 'challenge_id')
            ->distinct()
            ->get()
            ->count();

        return view('admin.challenges.index', compact(
            'challenges',
            'search',
            'difficulty',
            'totalChallenges',
            'activeChallenges',
            'totalSubmissions',
            'passedSubmissions'
        ));
    }

    /**
     * Form tạo Challenge mới.
     */
    public function create(): View
    {
        return view('admin.challenges.create');
    }

    /**
     * Lưu Challenge mới vào cơ sở dữ liệu.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateChallenge($request);

        $slug = $this->resolveUniqueSlug($validated['slug'] ?? '', $validated['title']);

        $testCases = $this->normalizeTestCases($validated['test_cases']);
        if (empty($testCases)) {
            return back()
                ->withErrors(['test_cases' => 'Vui lòng cung cấp ít nhất 1 test case hợp lệ (có kết quả mong đợi).'])
                ->withInput();
        }

        Challenge::create([
            'title' => $validated['title'],
            'slug' => $slug,
            'difficulty' => $validated['difficulty'],
            'category' => $validated['category'],
            'language' => $validated['language'],
            'description' => $validated['description'],
            'input_format' => $validated['input_format'] ?? null,
            'output_format' => $validated['output_format'] ?? null,
            'constraints' => $validated['constraints'] ?? null,
            'sample_input' => $validated['sample_input'] ?? ($testCases[0]['input'] ?? ''),
            'sample_output' => $validated['sample_output'] ?? ($testCases[0]['output'] ?? ''),
            'starter_code' => ! empty(trim((string) ($validated['starter_code'] ?? '')))
                ? $validated['starter_code']
                : Challenge::defaultStarterCode($validated['language']),
            'test_cases' => $testCases,
            'is_active' => $request->boolean('is_active', true),
            'created_by' => Auth::id(),
        ]);

        return redirect()
            ->route('admin.challenges.index')
            ->with('success', 'Đã tạo Challenge mới thành công!');
    }

    /**
     * Form chỉnh sửa Challenge.
     */
    public function edit(Challenge $challenge): View
    {
        return view('admin.challenges.edit', compact('challenge'));
    }

    /**
     * Cập nhật Challenge.
     */
    public function update(Request $request, Challenge $challenge): RedirectResponse
    {
        $validated = $this->validateChallenge($request);

        $slug = $this->resolveUniqueSlug($validated['slug'] ?? '', $validated['title'], $challenge->id);

        $testCases = $this->normalizeTestCases($validated['test_cases']);
        if (empty($testCases)) {
            return back()
                ->withErrors(['test_cases' => 'Vui lòng cung cấp ít nhất 1 test case hợp lệ (có kết quả mong đợi).'])
                ->withInput();
        }

        $challenge->update([
            'title' => $validated['title'],
            'slug' => $slug,
            'difficulty' => $validated['difficulty'],
            'category' => $validated['category'],
            'language' => $validated['language'],
            'description' => $validated['description'],
            'input_format' => $validated['input_format'] ?? null,
            'output_format' => $validated['output_format'] ?? null,
            'constraints' => $validated['constraints'] ?? null,
            'sample_input' => $validated['sample_input'] ?? ($testCases[0]['input'] ?? ''),
            'sample_output' => $validated['sample_output'] ?? ($testCases[0]['output'] ?? ''),
            'starter_code' => ! empty(trim((string) ($validated['starter_code'] ?? '')))
                ? $validated['starter_code']
                : $challenge->starter_code,
            'test_cases' => $testCases,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.challenges.index')
            ->with('success', 'Đã cập nhật Challenge thành công!');
    }

    /**
     * Xóa Challenge.
     */
    public function destroy(Challenge $challenge): RedirectResponse
    {
        $challenge->delete();

        return redirect()
            ->route('admin.challenges.index')
            ->with('success', 'Đã xóa Challenge khỏi hệ thống.');
    }

    /**
     * Xác thực dữ liệu biểu mẫu tạo/sửa Challenge.
     *
     * @return array<string, mixed>
     */
    protected function validateChallenge(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'difficulty' => ['required', 'string', 'in:easy,medium,hard'],
            'category' => ['required', 'string', 'max:80'],
            'language' => ['required', 'string', Rule::in(array_keys(Challenge::LANGUAGES))],
            'description' => ['required', 'string'],
            'input_format' => ['nullable', 'string'],
            'output_format' => ['nullable', 'string'],
            'constraints' => ['nullable', 'string'],
            'sample_input' => ['nullable', 'string'],
            'sample_output' => ['nullable', 'string'],
            'starter_code' => ['nullable', 'string'],
            'test_cases' => ['required', 'array', 'min:1'],
            'test_cases.*.input' => ['nullable', 'string'],
            'test_cases.*.output' => ['required', 'string'],
            'test_cases.*.is_sample' => ['nullable'],
        ], [
            'title.required' => 'Vui lòng nhập tiêu đề Challenge.',
            'description.required' => 'Vui lòng nhập đề bài chi tiết.',
            'test_cases.required' => 'Vui lòng thêm ít nhất 1 test case.',
            'test_cases.*.output.required' => 'Mỗi test case phải có kết quả mong đợi (Expected Output).',
        ]);
    }

    /**
     * Chuẩn hóa danh sách test case từ dữ liệu biểu mẫu.
     *
     * @param  array<int, array<string, mixed>>  $rawCases
     * @return array<int, array{input: string, output: string, is_sample: bool}>
     */
    protected function normalizeTestCases(array $rawCases): array
    {
        $cases = [];
        foreach ($rawCases as $case) {
            $output = trim((string) ($case['output'] ?? ''));
            if ($output === '') {
                continue;
            }
            $cases[] = [
                'input' => (string) ($case['input'] ?? ''),
                'output' => str_replace("\r\n", "\n", $output),
                'is_sample' => ! empty($case['is_sample']),
            ];
        }

        return $cases;
    }

    /**
     * Tạo slug duy nhất cho Challenge.
     */
    protected function resolveUniqueSlug(string $requestedSlug, string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($requestedSlug !== '' ? $requestedSlug : $title) ?: 'challenge';
        $slug = $base;
        $counter = 1;

        while (
            Challenge::where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
