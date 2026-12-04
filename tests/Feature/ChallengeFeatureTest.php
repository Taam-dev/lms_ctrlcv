<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\ChallengeSubmission;
use App\Models\User;
use App\Services\Challenge\ChallengeRunnerService;
use Database\Seeders\ChallengeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChallengeFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_navbar_displays_challenge_link_after_random(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee(route('challenges.index'));
        $response->assertSee('Challenge');

        $html = $response->getContent();
        $randomPos = strpos($html, route('random.index'));
        $challengePos = strpos($html, route('challenges.index'));

        $this->assertNotFalse($randomPos);
        $this->assertNotFalse($challengePos);
        $this->assertGreaterThan($randomPos, $challengePos);
    }

    public function test_challenge_seeder_populates_hackerrank_challenges_across_all_difficulties(): void
    {
        $this->seed(ChallengeSeeder::class);

        $this->assertSame(16, Challenge::count());
        $this->assertSame(6, Challenge::where('difficulty', 'easy')->count());
        $this->assertSame(6, Challenge::where('difficulty', 'medium')->count());
        $this->assertSame(4, Challenge::where('difficulty', 'hard')->count());

        $this->assertDatabaseHas('challenges', ['slug' => 'simple-array-sum', 'is_active' => true]);
        $this->assertDatabaseHas('challenges', ['slug' => 'array-manipulation', 'difficulty' => 'hard', 'is_active' => true]);
        $this->assertDatabaseHas('challenges', ['slug' => 'matrix-layer-rotation', 'difficulty' => 'hard', 'is_active' => true]);
        $this->assertDatabaseHas('challenges', ['slug' => 'the-coin-change-problem', 'difficulty' => 'hard', 'is_active' => true]);

        $response = $this->get(route('challenges.index'));
        $response->assertOk();
        $response->assertSee('Simple Array Sum');
        $response->assertSee('Matrix Layer Rotation');
        $response->assertSee('Rèn luyện tư duy lập trình với các bài toán.');
        $response->assertSee('Python');
        $response->assertSee('PHP');
        $response->assertSee('TypeScript');
        $response->assertDontSee('HackerRank Practice Arena');
        $response->assertDontSee('Tiến độ mở khóa viền Avatar');
        $response->assertDontSee('Cho một mảng số nguyên gồm n phần tử');
    }

    public function test_only_admin_can_manage_challenges(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $admin = User::factory()->create(['role' => 'admin']);

        $payload = [
            'title' => 'Birthday Cake Candles',
            'slug' => 'birthday-cake-candles',
            'difficulty' => 'easy',
            'category' => 'Warmup',
            'language' => 'python',
            'description' => 'Đếm số lượng cây nến cao nhất.',
            'input_format' => 'Dòng 1: n, Dòng 2: mảng số nguyên',
            'output_format' => 'Số nguyên',
            'constraints' => '1 <= n <= 10^5',
            'starter_code' => "function solve(input) {\n  return 0;\n}",
            'is_active' => '1',
            'test_cases' => [
                ['input' => "4\n3 2 1 3", 'output' => '2', 'is_sample' => '1'],
                ['input' => "5\n4 4 4 1 2", 'output' => '3', 'is_sample' => '0'],
            ],
        ];

        // Học viên bị chặn 403
        $this->actingAs($student)->get(route('admin.challenges.index'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.challenges.create'))->assertForbidden();
        $this->actingAs($student)->post(route('admin.challenges.store'), $payload)->assertForbidden();

        // Giảng viên cũng bị chặn 403 (chỉ duy nhất Admin được quản lý)
        $this->actingAs($teacher)->get(route('admin.challenges.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('admin.challenges.create'))->assertForbidden();
        $this->actingAs($teacher)->post(route('admin.challenges.store'), $payload)->assertForbidden();
        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertDontSee('Challenge (Code)');

        // Admin xem được menu và tạo / sửa / xóa được Challenge
        $this->actingAs($admin)
            ->get(route('admin.challenges.index'))
            ->assertOk()
            ->assertSee('Quản Lý Thử Thách Lập Trình');

        $this->actingAs($admin)
            ->get(route('admin.challenges.create'))
            ->assertOk()
            ->assertSee('data-language-picker-trigger="true"', false)
            ->assertSee('JavaScript')
            ->assertSee('Python')
            ->assertSee('C++');

        $this->actingAs($admin)
            ->post(route('admin.challenges.store'), $payload)
            ->assertRedirect(route('admin.challenges.index'));

        $challenge = Challenge::where('slug', 'birthday-cake-candles')->firstOrFail();
        $this->assertSame($admin->id, $challenge->created_by);
        $this->assertSame('python', $challenge->language);
        $this->assertCount(2, $challenge->test_cases);

        $this->actingAs($admin)
            ->put(route('admin.challenges.update', $challenge), array_merge($payload, [
                'title' => 'Birthday Cake Candles Updated',
                'difficulty' => 'medium',
                'language' => 'php',
            ]))
            ->assertRedirect(route('admin.challenges.index'));

        $this->assertDatabaseHas('challenges', [
            'id' => $challenge->id,
            'title' => 'Birthday Cake Candles Updated',
            'difficulty' => 'medium',
            'language' => 'php',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.challenges.destroy', $challenge))
            ->assertRedirect(route('admin.challenges.index'));

        $this->assertDatabaseMissing('challenges', ['id' => $challenge->id]);
    }

    public function test_authenticated_user_can_run_and_submit_hackerrank_challenge(): void
    {
        $this->seed(ChallengeSeeder::class);
        $student = User::factory()->create(['role' => 'student']);
        $challenge = Challenge::where('slug', 'simple-array-sum')->firstOrFail();

        $validCode = <<<'JS'
function solve(input) {
    const lines = input.trim().split('\n');
    const arr = lines[1].trim().split(/\s+/).map(Number);
    return arr.reduce((sum, num) => sum + num, 0);
}
JS;

        $wrongCode = <<<'JS'
function solve(input) {
    return 0;
}
JS;

        // Chạy thử sample (không ghi submission)
        $runRes = $this->actingAs($student)->postJson(route('challenges.run', $challenge->slug), [
            'code' => $validCode,
            'language' => 'javascript',
        ]);

        $runRes->assertOk()
            ->assertJsonPath('is_passed', true)
            ->assertJsonPath('passed_count', 1);

        $this->assertSame(0, ChallengeSubmission::count());

        // Nộp code sai -> Fail, không đánh dấu đã giải
        $failRes = $this->actingAs($student)->postJson(route('challenges.submit', $challenge->slug), [
            'code' => $wrongCode,
            'language' => 'javascript',
        ]);

        $failRes->assertOk()
            ->assertJsonPath('is_passed', false)
            ->assertJsonPath('solved_count', 0);

        // Nộp code đúng -> Pass tất cả test case và ghi nhận solved_count = 1
        $passRes = $this->actingAs($student)->postJson(route('challenges.submit', $challenge->slug), [
            'code' => $validCode,
            'language' => 'javascript',
        ]);

        $passRes->assertOk()
            ->assertJsonPath('is_passed', true)
            ->assertJsonPath('passed_count', 5)
            ->assertJsonPath('total_count', 5)
            ->assertJsonPath('solved_count', 1)
            ->assertJsonPath('glow_unlocked', false);

        $this->assertSame(1, $student->solvedChallengesCount());

        // Nộp lại sau khi đã hoàn thành -> bị chặn 409, không tạo thêm lượt nộp / không tăng lượt Pass
        $subCountBefore = ChallengeSubmission::count();

        $resubmitRes = $this->actingAs($student)->postJson(route('challenges.submit', $challenge->slug), [
            'code' => $validCode,
            'language' => 'javascript',
        ]);

        $resubmitRes->assertStatus(409)
            ->assertJsonPath('already_solved', true);

        $this->assertSame($subCountBefore, ChallengeSubmission::count());
        $this->assertSame(1, ChallengeSubmission::where('challenge_id', $challenge->id)->where('is_passed', true)->count());

        // Chạy thử (Sample) vẫn hoạt động bình thường sau khi hoàn thành
        $this->actingAs($student)->postJson(route('challenges.run', $challenge->slug), [
            'code' => $validCode,
            'language' => 'javascript',
        ])->assertOk()->assertJsonPath('is_passed', true);

        // Trang hiển thị bài toán đánh dấu khóa nút nộp bài
        $this->actingAs($student)
            ->get(route('challenges.show', $challenge->slug))
            ->assertOk()
            ->assertSee('initialIsSolved: true')
            ->assertSee('Đã hoàn thành ✓');
    }

    public function test_python_php_and_typescript_challenges_execute_cleanly(): void
    {
        $this->seed(ChallengeSeeder::class);
        $student = User::factory()->create(['role' => 'student']);

        $pyChallenge = Challenge::where('slug', 'diagonal-difference')->firstOrFail();
        $pyCode = <<<'PY'
def solve(raw_input: str):
    lines = raw_input.strip().splitlines()
    n = int(lines[0].strip())
    m = [list(map(int, lines[i + 1].split())) for i in range(n)]
    d1 = sum(m[i][i] for i in range(n))
    d2 = sum(m[i][n - 1 - i] for i in range(n))
    return abs(d1 - d2)
PY;

        $this->actingAs($student)
            ->postJson(route('challenges.submit', $pyChallenge->slug), [
                'code' => $pyCode,
                'language' => 'python',
            ])
            ->assertOk()
            ->assertJsonPath('is_passed', true);

        $phpChallenge = Challenge::where('slug', 'plus-minus')->firstOrFail();
        $phpCode = <<<'PHP'
<?php
function solve(string $input): string
{
    $lines = explode("\n", trim($input));
    $n = (int) trim($lines[0]);
    $arr = array_map('intval', preg_split('/\s+/', trim($lines[1])));
    $pos = $neg = $zero = 0;
    foreach ($arr as $v) {
        if ($v > 0) $pos++;
        elseif ($v < 0) $neg++;
        else $zero++;
    }
    return number_format($pos / $n, 6, '.', '') . "\n"
        . number_format($neg / $n, 6, '.', '') . "\n"
        . number_format($zero / $n, 6, '.', '');
}
PHP;

        $this->actingAs($student)
            ->postJson(route('challenges.submit', $phpChallenge->slug), [
                'code' => $phpCode,
                'language' => 'php',
            ])
            ->assertOk()
            ->assertJsonPath('is_passed', true);

        $tsChallenge = Challenge::where('slug', 'mini-max-sum')->firstOrFail();
        $tsCode = <<<'TS'
function solve(input: string): string {
    const arr: number[] = input.trim().split(/\s+/).map(Number).sort((a, b) => a - b);
    const minSum: number = arr[0] + arr[1] + arr[2] + arr[3];
    const maxSum: number = arr[1] + arr[2] + arr[3] + arr[4];
    return `${minSum} ${maxSum}`;
}
TS;

        $this->actingAs($student)
            ->postJson(route('challenges.submit', $tsChallenge->slug), [
                'code' => $tsCode,
                'language' => 'typescript',
            ])
            ->assertOk()
            ->assertJsonPath('is_passed', true);
    }

    public function test_hard_hackerrank_challenges_verify_correctly(): void
    {
        $this->seed(ChallengeSeeder::class);
        $student = User::factory()->create(['role' => 'student']);

        // 1. Array Manipulation (Python - Hard)
        $arrayManip = Challenge::where('slug', 'array-manipulation')->firstOrFail();
        $arrayManipCode = <<<'PY'
def solve(raw_input: str):
    lines = raw_input.strip().splitlines()
    n, m = map(int, lines[0].split())
    diff = [0] * (n + 2)
    for i in range(m):
        a, b, k = map(int, lines[i + 1].split())
        diff[a] += k
        diff[b + 1] -= k
    best = cur = 0
    for i in range(1, n + 1):
        cur += diff[i]
        if cur > best:
            best = cur
    return best
PY;
        $this->actingAs($student)
            ->postJson(route('challenges.submit', $arrayManip->slug), ['code' => $arrayManipCode, 'language' => 'python'])
            ->assertOk()
            ->assertJsonPath('is_passed', true);

        // 2. Merging Communities (JavaScript - Hard)
        $merging = Challenge::where('slug', 'merging-communities')->firstOrFail();
        $mergingCode = <<<'JS'
function solve(input) {
    const lines = input.trim().split('\n');
    const [n, q] = lines[0].trim().split(/\s+/).map(Number);
    const parent = Array.from({ length: n + 1 }, (_, i) => i);
    const size = Array(n + 1).fill(1);
    const find = (x) => {
        while (parent[x] !== x) {
            parent[x] = parent[parent[x]];
            x = parent[x];
        }
        return x;
    };
    const out = [];
    for (let k = 1; k <= q; k++) {
        const parts = lines[k].trim().split(/\s+/);
        if (parts[0] === 'M') {
            let a = find(Number(parts[1]));
            let b = find(Number(parts[2]));
            if (a !== b) {
                if (size[a] < size[b]) [a, b] = [b, a];
                parent[b] = a;
                size[a] += size[b];
            }
        } else {
            out.push(size[find(Number(parts[1]))]);
        }
    }
    return out.join('\n');
}
JS;
        $this->actingAs($student)
            ->postJson(route('challenges.submit', $merging->slug), ['code' => $mergingCode, 'language' => 'javascript'])
            ->assertOk()
            ->assertJsonPath('is_passed', true);

        // 3. Matrix Layer Rotation (Python - Hard)
        $matrixRot = Challenge::where('slug', 'matrix-layer-rotation')->firstOrFail();
        $matrixRotCode = <<<'PY'
def solve(raw_input: str):
    lines = raw_input.strip().splitlines()
    m, n, r = map(int, lines[0].split())
    mat = [list(map(int, lines[i + 1].split())) for i in range(m)]
    layers = min(m, n) // 2
    for l in range(layers):
        ring = []
        top, left, bottom, right = l, l, m - 1 - l, n - 1 - l
        for c in range(left, right + 1): ring.append(mat[top][c])
        for row in range(top + 1, bottom): ring.append(mat[row][right])
        for c in range(right, left - 1, -1): ring.append(mat[bottom][c])
        for row in range(bottom - 1, top, -1): ring.append(mat[row][left])
        k = r % len(ring)
        rot = ring[k:] + ring[:k]
        idx = 0
        for c in range(left, right + 1): mat[top][c] = rot[idx]; idx += 1
        for row in range(top + 1, bottom): mat[row][right] = rot[idx]; idx += 1
        for c in range(right, left - 1, -1): mat[bottom][c] = rot[idx]; idx += 1
        for row in range(bottom - 1, top, -1): mat[row][left] = rot[idx]; idx += 1
    return "\n".join(" ".join(map(str, row)) for row in mat)
PY;
        $this->actingAs($student)
            ->postJson(route('challenges.submit', $matrixRot->slug), ['code' => $matrixRotCode, 'language' => 'python'])
            ->assertOk()
            ->assertJsonPath('is_passed', true);

        // 4. The Coin Change Problem (PHP - Hard)
        $coinChange = Challenge::where('slug', 'the-coin-change-problem')->firstOrFail();
        $coinChangeCode = <<<'PHP'
<?php
function solve(string $input): string
{
    $lines = explode("\n", trim($input));
    [$n, $m] = array_map('intval', preg_split('/\s+/', trim($lines[0])));
    $coins = array_map('intval', preg_split('/\s+/', trim($lines[1])));
    $dp = array_fill(0, $n + 1, 0);
    $dp[0] = 1;
    foreach ($coins as $c) {
        for ($i = $c; $i <= $n; $i++) {
            $dp[$i] += $dp[$i - $c];
        }
    }
    return (string) $dp[$n];
}
PHP;
        $this->actingAs($student)
            ->postJson(route('challenges.submit', $coinChange->slug), ['code' => $coinChangeCode, 'language' => 'php'])
            ->assertOk()
            ->assertJsonPath('is_passed', true);
    }

    public function test_php_runner_ignores_apache_httpd_binary_and_uses_php_cli(): void
    {
        $runner = new class extends ChallengeRunnerService
        {
            public function candidatesFor(string $binary, ?string $ini, ?string $binDir): array
            {
                return $this->phpCliCandidates($binary, $ini, $binDir);
            }

            public function validateBinaryName(string $path): bool
            {
                return $this->isPhpCliBinary($path);
            }
        };

        $this->assertFalse($runner->validateBinaryName('D:\\laragon\\bin\\apache\\httpd-2.4.68-260617-Win64-VS18\\bin\\httpd.exe'));
        $this->assertFalse($runner->validateBinaryName('D:\\laragon\\bin\\php\\php-8.3.33\\php-cgi.exe'));
        $this->assertTrue($runner->validateBinaryName('D:\\laragon\\bin\\php\\php-8.3.33\\php.exe'));
        $this->assertTrue($runner->validateBinaryName('/usr/bin/php'));

        $candidates = $runner->candidatesFor(
            'D:\\laragon\\bin\\apache\\httpd-2.4.68-260617-Win64-VS18\\bin\\httpd.exe',
            'D:\\laragon\\bin\\php\\php-8.3.33-Win32-vs16-x64\\php.ini',
            'D:\\laragon\\bin\\apache\\httpd-2.4.68-260617-Win64-VS18\\bin'
        );

        $this->assertNotContains('D:\\laragon\\bin\\apache\\httpd-2.4.68-260617-Win64-VS18\\bin\\httpd.exe', $candidates);
        $this->assertSame(
            'D:\\laragon\\bin\\php\\php-8.3.33-Win32-vs16-x64\\'.(DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php'),
            $candidates[0]
        );
    }

    public function test_dockerfile_includes_nodejs_and_python3_for_challenge_judge(): void
    {
        $dockerfile = file_get_contents(base_path('Dockerfile'));

        $this->assertIsString($dockerfile);
        $this->assertStringContainsString('nodejs', $dockerfile);
        $this->assertStringContainsString('python3', $dockerfile);
    }

    public function test_typescript_mini_max_sum_runs_and_passes_sample_cases(): void
    {
        $this->seed(ChallengeSeeder::class);

        $student = User::factory()->create(['role' => 'student']);
        $miniMax = Challenge::where('slug', 'mini-max-sum')->firstOrFail();

        $tsCode = <<<'TS'
function solve(input: string): string {
    const arr: number[] = input.trim().split(/\s+/).map(Number);
    arr.sort((a, b) => a - b);
    const total = arr.reduce((acc, v) => acc + v, 0);
    return `${total - arr[arr.length - 1]} ${total - arr[0]}`;
}
TS;

        $this->actingAs($student)
            ->postJson(route('challenges.run', $miniMax->slug), [
                'code' => $tsCode,
                'language' => 'typescript',
            ])
            ->assertOk()
            ->assertJsonPath('is_passed', true)
            ->assertJsonPath('passed_count', 2)
            ->assertJsonPath('total_count', 2);
    }
}
