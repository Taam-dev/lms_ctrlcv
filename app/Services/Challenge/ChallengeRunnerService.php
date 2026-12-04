<?php

namespace App\Services\Challenge;

use App\Models\Challenge;

class ChallengeRunnerService
{
    /**
     * Giới hạn thời gian chạy mỗi test case (ms).
     */
    private const int TEST_TIMEOUT_MS = 1000;

    /**
     * Danh sách hàm nguy hiểm cần vô hiệu hóa khi chạy mã PHP thử nghiệm.
     */
    private const string PHP_DISABLED_FUNCTIONS = 'exec,shell_exec,system,passthru,proc_open,popen,pcntl_exec,curl_exec,curl_multi_exec,parse_ini_file,show_source,dl,eval,fopen,file_get_contents,file_put_contents,unlink,rmdir,mkdir,rename,copy';

    /**
     * Kịch bản Node.js thực thi mã JavaScript / TypeScript bên trong sandbox node:vm biệt lập.
     */
    private const string NODE_VM_HARNESS = <<<'JS'
const fs = require('node:fs');
const vm = require('node:vm');
let stripTypeScriptTypes = null;
try {
    ({ stripTypeScriptTypes } = require('node:module'));
} catch (_) {
    stripTypeScriptTypes = null;
}

function fallbackStripTypeScript(code) {
    return String(code)
        .replace(/^\s*(?:export\s+)?interface\s+[A-Za-z_$][\w$]*[\s\S]*?\n\}/gm, '')
        .replace(/^\s*(?:export\s+)?type\s+[A-Za-z_$][\w$]*\s*=\s*[^;]+;/gm, '')
        .replace(/(\bfunction\s+[A-Za-z_$][\w$]*\s*\(([^)]*)\))\s*:\s*[^\{=]+(\{)/g, (_, fnHead, params, brace) => {
            const cleanParams = params.replace(/(\b[A-Za-z_$][\w$]*)\s*\??:\s*[^,)]+/g, '$1');
            return `${fnHead.replace(/\(([^)]*)\)/, `(${cleanParams})`)} ${brace}`;
        })
        .replace(/\b(const|let|var)\s+([A-Za-z_$][\w$]*)\s*:\s*[^=;]+(?==)/g, '$1 $2 ')
        .replace(/\s+as\s+[A-Za-z_$][\w$<>\[\]\s|]*/g, '');
}

function formatArg(val) {
    if (Array.isArray(val)) {
        return val.map((item) => formatArg(item)).join(' ');
    }
    if (val === null) return 'null';
    if (val === undefined) return '';
    return String(val);
}

let payload;
try {
    const rawStdin = fs.readFileSync(0, 'utf8');
    payload = JSON.parse(rawStdin);
} catch (err) {
    process.stdout.write(JSON.stringify({ fatalError: 'Không thể đọc dữ liệu đầu vào trình chấm.' }));
    process.exit(0);
}

let executableCode = String(payload.code || '');
if (payload.language === 'typescript') {
    try {
        executableCode = typeof stripTypeScriptTypes === 'function'
            ? stripTypeScriptTypes(executableCode, { mode: 'strip' })
            : fallbackStripTypeScript(executableCode);
    } catch (tsErr) {
        process.stdout.write(JSON.stringify({ fatalError: tsErr && tsErr.message ? tsErr.message : 'Lỗi biên dịch TypeScript.' }));
        process.exit(0);
    }
}

const cases = Array.isArray(payload.cases) ? payload.cases : [];
const results = [];

for (let i = 0; i < cases.length; i++) {
    const tc = cases[i] || {};
    const rawInput = String(tc.input ?? '');
    const lines = rawInput.replace(/\r\n/g, '\n').split('\n');
    let lineIndex = 0;
    const outputs = [];
    const startNs = process.hrtime.bigint();
    let errorMsg = null;

    const sandbox = {
        input: rawInput,
        lines: lines.slice(),
        readLine: () => (lineIndex < lines.length ? lines[lineIndex++] : ''),
        print: (...args) => {
            outputs.push(args.map((a) => formatArg(a)).join(' '));
        },
        console: {
            log: (...args) => {
                outputs.push(args.map((a) => formatArg(a)).join(' '));
            },
            error: (...args) => {
                outputs.push(args.map((a) => formatArg(a)).join(' '));
            },
        },
        fs: {
            readFileSync: () => rawInput,
        },
        __rawInput: rawInput,
        __outputs: outputs,
        Array,
        BigInt,
        Boolean,
        Date,
        Infinity,
        JSON,
        Map,
        Math,
        NaN,
        Number,
        Object,
        parseFloat,
        parseInt,
        RegExp,
        Set,
        String,
        isFinite,
        isNaN,
        undefined,
    };

    try {
        const context = vm.createContext(sandbox, {
            codeGeneration: { strings: false, wasm: false },
        });
        vm.runInContext(executableCode, context, { timeout: 1000 });
        vm.runInContext(
            'if (typeof solve === "function" && __outputs.length === 0) { const __ret = solve(__rawInput); if (__ret !== undefined && __ret !== null) { __outputs.push(Array.isArray(__ret) ? __ret.map((x) => String(x)).join(" ") : String(__ret)); } }',
            context,
            { timeout: 1000 }
        );
    } catch (err) {
        errorMsg = err && err.message ? String(err.message) : 'Lỗi thực thi';
    }

    const elapsedMs = Math.max(1, Number((process.hrtime.bigint() - startNs) / 1000000n));
    results.push({
        actual: outputs.join('\n'),
        error: errorMsg,
        time_ms: elapsedMs,
    });
}

process.stdout.write(JSON.stringify({ results }));
JS;

    /**
     * Kịch bản Python thực thi mã người dùng cho từng test case.
     */
    private const string PYTHON_HARNESS = <<<'PY'
import io
import json
import sys
import time
import contextlib

try:
    payload = json.load(sys.stdin)
except Exception:
    print(json.dumps({"fatalError": "Không thể đọc dữ liệu đầu vào trình chấm Python."}))
    sys.exit(0)

user_code = str(payload.get("code", ""))
cases = payload.get("cases", []) or []

try:
    compiled = compile(user_code, "<challenge>", "exec")
except SyntaxError as exc:
    print(json.dumps({"fatalError": f"SyntaxError: {exc.msg} (line {exc.lineno})"}))
    sys.exit(0)

results = []
for tc in cases:
    raw_input = str((tc or {}).get("input", ""))
    stdout_buf = io.StringIO()
    stdin_buf = io.StringIO(raw_input)
    ns = {"__name__": "__main__"}
    start = time.perf_counter()
    error_msg = None

    old_stdin = sys.stdin
    try:
        sys.stdin = stdin_buf
        with contextlib.redirect_stdout(stdout_buf):
            exec(compiled, ns)
            if not stdout_buf.getvalue().strip() and "solve" in ns and callable(ns["solve"]):
                ret = ns["solve"](raw_input)
                if ret is not None:
                    print(ret)
    except Exception as exc:
        error_msg = f"{type(exc).__name__}: {exc}"
    finally:
        sys.stdin = old_stdin

    elapsed_ms = max(1, int((time.perf_counter() - start) * 1000))
    results.append({
        "actual": stdout_buf.getvalue(),
        "error": error_msg,
        "time_ms": elapsed_ms,
    })

print(json.dumps({"results": results}))
PY;

    /**
     * Kịch bản PHP thực thi mã người dùng qua hàm solve($input) hoặc output trực tiếp.
     */
    private const string PHP_HARNESS = <<<'PHP'
$rawStdin = stream_get_contents(STDIN);
$payload = json_decode($rawStdin ?: '', true);
if (!is_array($payload)) {
    echo json_encode(['fatalError' => 'Không thể đọc dữ liệu đầu vào trình chấm PHP.']);
    exit(0);
}

$code = (string) ($payload['code'] ?? '');
$code = preg_replace('/^\s*<\?(?:php)?/i', '', $code, 1) ?? $code;
$code = preg_replace('/\?>\s*$/', '', $code, 1) ?? $code;

$cases = is_array($payload['cases'] ?? null) ? $payload['cases'] : [];
$results = [];

foreach ($cases as $index => $tc) {
    $rawInput = (string) ($tc['input'] ?? '');
    $startNs = hrtime(true);
    $errorMsg = null;
    ob_start();
    try {
        if ($index === 0) {
            eval($code);
        }
        if (ob_get_length() === 0 && function_exists('solve')) {
            $ret = solve($rawInput);
            if ($ret !== null) {
                echo is_array($ret) ? implode(' ', array_map('strval', $ret)) : (string) $ret;
            }
        }
    } catch (Throwable $e) {
        $errorMsg = get_class($e) . ': ' . $e->getMessage();
    }
    $captured = ob_get_clean();
    $actual = is_string($captured) ? $captured : '';
    $elapsedMs = max(1, (int) ((hrtime(true) - $startNs) / 1_000_000));
    $results[] = [
        'actual' => $actual,
        'error' => $errorMsg,
        'time_ms' => $elapsedMs,
    ];
}

echo json_encode(['results' => $results]);
PHP;

    /**
     * Chạy thử nghiệm code với các sample test case hoặc toàn bộ test case khi nộp bài.
     *
     * @param  bool  $onlySamples  true nếu chỉ chạy test mẫu (Run Code), false nếu chấm toàn bộ (Submit)
     * @return array{
     *     passed_count: int,
     *     total_count: int,
     *     is_passed: bool,
     *     execution_time_ms: int,
     *     error: ?string,
     *     results: array<int, array<string, mixed>>
     * }
     */
    public function evaluate(Challenge $challenge, string $code, ?string $language = null, bool $onlySamples = false): array
    {
        $langKey = strtolower(trim($language ?: $challenge->language ?: 'javascript'));
        $meta = Challenge::LANGUAGES[$langKey] ?? null;

        if ($meta === null) {
            return $this->errorResult('Ngôn ngữ lập trình không hợp lệ.');
        }

        $trimmedCode = trim($code);
        if ($trimmedCode === '') {
            return $this->errorResult('Mã nguồn không được để trống.');
        }

        $cases = $onlySamples
            ? $challenge->sampleTestCases()
            : array_values(array_filter($challenge->test_cases ?? [], 'is_array'));

        if (empty($cases)) {
            return $this->errorResult('Thử thách chưa có test case để chấm.');
        }

        $payload = json_encode([
            'language' => $langKey,
            'code' => $code,
            'cases' => array_map(fn (array $case): array => [
                'input' => (string) ($case['input'] ?? ''),
            ], $cases),
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return $this->errorResult('Không thể mã hóa dữ liệu gửi trình chấm.');
        }

        $command = $this->resolveRuntimeCommand($langKey);
        if ($command === null) {
            return $this->errorResult(
                "Ngôn ngữ {$meta['name']} chưa có trình biên dịch cài trên máy chủ. Hiện hỗ trợ chấm trực tiếp: JavaScript, Python, PHP, TypeScript."
            );
        }

        $execution = $this->runProcess($command, $payload, count($cases));

        if (! empty($execution['fatalError'])) {
            return $this->errorResult((string) $execution['fatalError']);
        }

        $rawResults = $execution['results'] ?? [];
        $evaluatedResults = [];
        $passedCount = 0;
        $totalTimeMs = 0;

        foreach ($cases as $index => $case) {
            $raw = $rawResults[$index] ?? [];
            $expected = $this->normalizeOutput((string) ($case['output'] ?? ''));
            $actual = $this->normalizeOutput((string) ($raw['actual'] ?? ''));
            $caseError = isset($raw['error']) && $raw['error'] !== '' ? (string) $raw['error'] : null;
            $timeMs = max(1, (int) ($raw['time_ms'] ?? 1));
            $isPassed = $caseError === null && $actual === $expected;

            if ($isPassed) {
                $passedCount++;
            }

            $totalTimeMs += $timeMs;
            $isSample = ! empty($case['is_sample']);

            $evaluatedResults[] = [
                'case_number' => $index + 1,
                'is_sample' => $isSample,
                'passed' => $isPassed,
                'input' => $isSample ? (string) ($case['input'] ?? '') : null,
                'expected' => $isSample ? $expected : null,
                'actual' => $isSample ? $actual : ($isPassed ? 'Chính xác' : 'Sai kết quả'),
                'error' => $caseError,
                'time_ms' => $timeMs,
            ];
        }

        $totalCount = count($cases);

        return [
            'passed_count' => $passedCount,
            'total_count' => $totalCount,
            'is_passed' => $totalCount > 0 && $passedCount === $totalCount,
            'execution_time_ms' => $totalTimeMs,
            'error' => null,
            'results' => $evaluatedResults,
        ];
    }

    /**
     * Xác định lệnh thực thi phù hợp cho từng ngôn ngữ lập trình được hỗ trợ.
     *
     * @return array<int, string>|null
     */
    protected function resolveRuntimeCommand(string $language): ?array
    {
        if (in_array($language, ['javascript', 'typescript'], true)) {
            $nodeBinary = $this->resolveBinary('CHALLENGE_NODE_BINARY', [
                'D:\\laragon\\bin\\nodejs\\node-v22\\node.exe',
                'C:\\Program Files\\nodejs\\node.exe',
                '/usr/bin/node',
                '/usr/local/bin/node',
            ], 'D:\\laragon\\bin\\nodejs\\node*\\node.exe', 'node');

            return $nodeBinary !== null ? [$nodeBinary, '-e', self::NODE_VM_HARNESS] : null;
        }

        if ($language === 'python') {
            $pythonBinary = $this->resolveBinary('CHALLENGE_PYTHON_BINARY', [
                'D:\\laragon\\bin\\python\\python-3.13\\python.exe',
                '/usr/bin/python3',
                '/usr/local/bin/python3',
                '/usr/bin/python',
            ], 'D:\\laragon\\bin\\python\\python*\\python.exe', ['python3', 'python']);

            return $pythonBinary !== null ? [$pythonBinary, '-c', self::PYTHON_HARNESS] : null;
        }

        if ($language === 'php') {
            $phpCandidates = $this->phpCliCandidates();
            $phpBinary = $this->resolveBinary('CHALLENGE_PHP_BINARY', $phpCandidates, 'D:\\laragon\\bin\\php\\php*\\php.exe', 'php');

            return $phpBinary !== null
                ? [$phpBinary, '-d', 'disable_functions='.self::PHP_DISABLED_FUNCTIONS, '-r', self::PHP_HARNESS]
                : null;
        }

        return null;
    }

    /**
     * Thực thi tiến trình con an toàn qua proc_open với giới hạn thời gian.
     *
     * @param  array<int, string>  $command
     * @return array<string, mixed>
     */
    protected function runProcess(array $command, string $payload, int $caseCount): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            return ['fatalError' => 'Không thể khởi tạo tiến trình chấm bài.'];
        }

        fwrite($pipes[0], $payload);
        fclose($pipes[0]);

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + max(3.5, ($caseCount * (self::TEST_TIMEOUT_MS / 1000)) + 2.5);

        while (true) {
            $stdout .= stream_get_contents($pipes[1]) ?: '';
            $stderr .= stream_get_contents($pipes[2]) ?: '';
            $status = proc_get_status($process);

            if (! $status['running']) {
                $stdout .= stream_get_contents($pipes[1]) ?: '';
                $stderr .= stream_get_contents($pipes[2]) ?: '';
                break;
            }

            if (microtime(true) >= $deadline) {
                proc_terminate($process);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);

                return ['fatalError' => 'Chương trình chạy quá thời gian giới hạn (Time Limit Exceeded).'];
            }

            usleep(10000);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $decoded = json_decode(trim($stdout), true);
        if (! is_array($decoded)) {
            $errText = trim($stderr) ?: 'Lỗi cú pháp hoặc trình chấm không phản hồi hợp lệ.';

            return ['fatalError' => $errText];
        }

        return $decoded;
    }

    /**
     * Chuẩn hóa chuỗi output để so sánh công bằng.
     */
    protected function normalizeOutput(string $text): string
    {
        $normalized = str_replace("\r\n", "\n", $text);
        $lines = array_map(fn (string $line): string => rtrim($line), explode("\n", $normalized));

        return trim(implode("\n", $lines));
    }

    /**
     * Xây dựng danh sách ứng viên PHP CLI hợp lệ (bỏ qua tiến trình web server như httpd.exe / php-fpm).
     *
     * @return array<int, string>
     */
    protected function phpCliCandidates(?string $currentBinary = null, ?string $iniPath = null, ?string $binDir = null): array
    {
        $binaryName = DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php';
        $candidates = [];

        $runtimeBinary = $currentBinary ?? PHP_BINARY;
        if (is_string($runtimeBinary) && $runtimeBinary !== '' && $this->isPhpCliBinary($runtimeBinary)) {
            $candidates[] = $runtimeBinary;
        }

        $loadedIni = $iniPath ?? php_ini_loaded_file();
        if (is_string($loadedIni) && $loadedIni !== '') {
            $candidates[] = dirname($loadedIni).DIRECTORY_SEPARATOR.$binaryName;
        }

        $runtimeBinDir = $binDir ?? PHP_BINDIR;
        if (is_string($runtimeBinDir) && $runtimeBinDir !== '') {
            $candidates[] = rtrim($runtimeBinDir, '\\/').DIRECTORY_SEPARATOR.$binaryName;
        }

        return array_values(array_unique(array_merge($candidates, [
            'D:\\laragon\\bin\\php\\php-8.3.33-Win32-vs16-x64\\php.exe',
            'C:\\laragon\\bin\\php\\php-8.3.33-Win32-vs16-x64\\php.exe',
            '/usr/bin/php',
            '/usr/local/bin/php',
        ])));
    }

    /**
     * Kiểm tra đường dẫn có phải file thực thi PHP CLI hợp lệ hay không (tránh httpd.exe, apache2, php-fpm).
     */
    protected function isPhpCliBinary(string $path): bool
    {
        $base = strtolower(basename($path));

        return in_array($base, ['php', 'php.exe'], true);
    }

    /**
     * Tìm đường dẫn file thực thi khả dụng trên Windows (Laragon) hoặc Linux.
     *
     * @param  array<int, string>  $fixedCandidates
     * @param  string|array<int, string>  $systemCommand
     */
    protected function resolveBinary(string $envKey, array $fixedCandidates, string $globPattern, string|array $systemCommand): ?string
    {
        $configured = env($envKey);
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $globMatches = glob($globPattern) ?: [];
        $candidates = array_merge($fixedCandidates, array_reverse($globMatches));
        $primaryCmd = is_array($systemCommand) ? ($systemCommand[0] ?? '') : $systemCommand;

        foreach ($candidates as $path) {
            if (! is_string($path) || $path === '' || ! is_file($path)) {
                continue;
            }
            if ($primaryCmd === 'php' && ! $this->isPhpCliBinary($path)) {
                continue;
            }

            return $path;
        }

        $commands = is_array($systemCommand) ? $systemCommand : [$systemCommand];
        foreach ($commands as $cmd) {
            $finder = DIRECTORY_SEPARATOR === '\\' ? 'where '.$cmd : 'which '.$cmd;
            $output = @shell_exec($finder.' 2>&1');
            if (is_string($output)) {
                $firstLine = trim(strtok($output, "\r\n") ?: '');
                if ($firstLine !== '' && is_file($firstLine)) {
                    if ($cmd !== 'php' || $this->isPhpCliBinary($firstLine)) {
                        return $firstLine;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Trả về cấu trúc lỗi thống nhất.
     *
     * @return array<string, mixed>
     */
    protected function errorResult(string $message): array
    {
        return [
            'passed_count' => 0,
            'total_count' => 0,
            'is_passed' => false,
            'execution_time_ms' => 0,
            'error' => $message,
            'results' => [],
        ];
    }
}
