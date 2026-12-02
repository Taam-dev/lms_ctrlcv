<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiClientManager
{
    /**
     * Danh sách các mục tiêu AI theo thứ tự ưu tiên (Primary -> Backup 1 -> Backup 2...).
     *
     * @var array<int, array{id: string, name: string, base_url: string, api_key: ?string, model: string, is_backup: bool}>
     */
    protected array $targets = [];

    protected int $timeout;

    protected int $connectTimeout;

    protected float $temperature;

    protected int $maxTokens;

    protected int $cooldownSeconds;

    protected bool $autoTrackModels;

    public function __construct(
        protected ?AiModelTracker $modelTracker = null
    ) {
        $this->modelTracker = $modelTracker ?? app(AiModelTracker::class);
        $this->timeout = (int) config('ai_chat.timeout', 30);
        $this->connectTimeout = (int) config('ai_chat.connect_timeout', 5);
        $this->temperature = (float) config('ai_chat.temperature', 0.6);
        $this->maxTokens = (int) config('ai_chat.max_tokens', 1200);
        $this->cooldownSeconds = (int) config('ai_chat.cooldown_seconds', 300);
        $this->autoTrackModels = (bool) config('ai_chat.auto_track_models', true);

        $this->buildTargetQueue();
    }

    /**
     * Khởi tạo hàng đợi các mục tiêu API theo thứ tự ưu tiên Failover (Primary -> Backup).
     * Các API hết token đang trong thời gian hạ nhiệt (cooldown) sẽ được xếp sau cùng.
     */
    public function buildTargetQueue(): void
    {
        $rawTargets = [];

        // 1. Shorthand AI_API_KEYS (xoay vòng nhiều key dự phòng)
        $shorthandKeys = config('ai_chat.api_keys', []);
        $shorthandUrl = config('ai_chat.api_url') ?: config('ai_chat.providers.0.base_url');
        $shorthandModel = config('ai_chat.api_model') ?: config('ai_chat.providers.0.model', 'auto');

        if (! empty($shorthandKeys) && ! empty($shorthandUrl)) {
            foreach ($shorthandKeys as $idx => $key) {
                $num = $idx + 1;
                $rawTargets[] = [
                    'id' => "shorthand_{$num}",
                    'name' => "API Key #{$num}",
                    'base_url' => rtrim($shorthandUrl, '/'),
                    'api_key' => $key,
                    'model' => $shorthandModel ?: 'auto',
                    'is_backup' => $idx > 0,
                ];
            }
        }

        // 2. Danh sách các Provider cấu hình riêng (Provider 1 Chính, Provider 2 Backup, Provider 3 Backup)
        $configuredProviders = config('ai_chat.providers', []);
        foreach ($configuredProviders as $idx => $p) {
            $id = $p['id'] ?? ('provider_'.($idx + 1));
            $url = rtrim($p['base_url'] ?? $p['url'] ?? '', '/');
            $key = trim($p['api_key'] ?? $p['key'] ?? '');
            $model = trim($p['model'] ?? 'auto');
            $isBackup = ($idx > 0) || ! empty($p['is_backup']);

            if (! empty($url) && ! empty($key)) {
                // Kiểm tra xem key có chứa danh sách nhiều key ngăn cách bằng dấu phẩy không
                if (str_contains($key, ',')) {
                    $subKeys = array_values(array_filter(array_map('trim', explode(',', $key))));
                    foreach ($subKeys as $kIdx => $subKey) {
                        $rawTargets[] = [
                            'id' => "{$id}_key_".($kIdx + 1),
                            'name' => ($p['name'] ?? 'Provider '.($idx + 1)).' (Key '.($kIdx + 1).')',
                            'base_url' => $url,
                            'api_key' => $subKey,
                            'model' => $model ?: 'auto',
                            'is_backup' => $isBackup || ($kIdx > 0),
                        ];
                    }
                } else {
                    $rawTargets[] = [
                        'id' => $id,
                        'name' => $p['name'] ?? ($idx === 0 ? 'Provider 1 (Chính)' : 'Provider '.($idx + 1).' (Backup)'),
                        'base_url' => $url,
                        'api_key' => $key,
                        'model' => $model ?: 'auto',
                        'is_backup' => $isBackup,
                    ];
                }
            }
        }

        if (empty($rawTargets)) {
            $this->targets = [];

            return;
        }

        // Phân loại: Các API sẵn sàng xếp trước, các API đang trong cooldown (vừa hết token) xếp sau
        $readyTargets = [];
        $cooldownTargets = [];

        foreach ($rawTargets as $target) {
            if ($this->isTargetInCooldown($target['id'])) {
                $cooldownTargets[] = $target;
            } else {
                $readyTargets[] = $target;
            }
        }

        // Nếu tất cả API đều trong cooldown, cho phép thử lại toàn bộ để tránh treo hệ thống
        if (empty($readyTargets)) {
            $this->targets = $rawTargets;
        } else {
            $this->targets = array_merge($readyTargets, $cooldownTargets);
        }
    }

    /**
     * Gửi yêu cầu trò chuyện qua AI Provider, tự động track model mới nhất, hỗ trợ Tool Calling và failover sang API backup.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  null|callable(string, array<string, mixed>): array<string, mixed>  $toolExecutor
     * @return array{success: bool, content: ?string, error: ?string, model: string, provider: ?string, provider_id: string}
     */
    public function chat(array $messages, array $tools = [], ?callable $toolExecutor = null): array
    {
        $this->buildTargetQueue();

        if (empty($this->targets)) {
            return [
                'success' => false,
                'content' => null,
                'error' => 'Chưa cấu hình API Provider AI nào trong hệ thống (Vui lòng kiểm tra AI_PROVIDER_1_URL và KEY).',
                'model' => 'none',
                'provider' => null,
                'provider_id' => 'none',
            ];
        }

        $lastError = 'Chưa thể kết nối tới các dịch vụ AI Provider.';

        foreach ($this->targets as $target) {
            $targetId = $target['id'];
            $targetName = $target['name'];
            $baseUrl = $target['base_url'];
            $apiKey = $target['api_key'];

            $resolvedModel = $this->resolveActiveModel($baseUrl, $apiKey, $target['model']);
            $endpoint = $this->resolveChatEndpoint($baseUrl);

            try {
                $attempt = $this->executeTargetWithTools(
                    $endpoint,
                    $baseUrl,
                    $apiKey,
                    $resolvedModel,
                    $messages,
                    $tools,
                    $toolExecutor
                );

                if ($attempt['success']) {
                    $this->clearTargetCooldown($targetId);

                    return [
                        'success' => true,
                        'content' => $attempt['content'],
                        'error' => null,
                        'model' => $attempt['model'],
                        'provider' => $targetName,
                        'provider_id' => $targetId,
                    ];
                }

                $status = (int) ($attempt['status'] ?? 0);
                $body = (string) ($attempt['error'] ?? '');
                $lastError = "{$targetName} (HTTP {$status}): {$body}";

                if ($this->isExhaustionError($status, $body)) {
                    $this->markTargetExhausted($targetId, "Hết token / Quota exceeded (HTTP {$status})");
                    Log::warning("[AI Failover] API Provider [{$targetName}] đã hết token hoặc chạm quota ({$status}). Tự động chuyển sang API backup tiếp theo... Chi tiết: {$body}");
                } else {
                    if ($status === 404) {
                        $this->modelTracker->clearCache($baseUrl, $apiKey);
                    }
                    Log::warning("[AI Failover] API Provider [{$targetName}] lỗi HTTP {$status}. Chuyển sang API backup tiếp theo... Chi tiết: {$body}");
                }
            } catch (Throwable $e) {
                $lastError = "{$targetName} exception: ".$e->getMessage();
                Log::warning("[AI Failover] API Provider [{$targetName}] gặp sự cố kết nối: ".$e->getMessage().'. Đang chuyển sang API backup tiếp theo...');
            }
        }

        return [
            'success' => false,
            'content' => null,
            'error' => "Tất cả các API provider chính và backup đều không khả dụng hoặc đã hết token: {$lastError}",
            'model' => 'failover_exhausted',
            'provider' => null,
            'provider_id' => 'none',
        ];
    }

    /**
     * Thực thi gọi Chat Completions trên một target kèm vòng lặp Tool Calling an toàn.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  null|callable(string, array<string, mixed>): array<string, mixed>  $toolExecutor
     * @return array{success: bool, content: ?string, model: string, status: int, error: ?string}
     */
    protected function executeTargetWithTools(
        string $endpoint,
        string $baseUrl,
        ?string $apiKey,
        string $resolvedModel,
        array $messages,
        array $tools,
        ?callable $toolExecutor
    ): array {
        $isReasoningModel = (bool) preg_match('/(gpt-oss|deepseek-r1|qwen3|\bo1\b|\bo3\b)/i', $resolvedModel);

        if ($isReasoningModel) {
            $effectiveMaxTokens = max($this->maxTokens, 2048);
        } elseif (str_contains($baseUrl, 'groq.com')) {
            $effectiveMaxTokens = min(max($this->maxTokens, 1024), 1500);
        } else {
            $effectiveMaxTokens = max($this->maxTokens, 1200);
        }

        $request = Http::timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            ->acceptJson()
            ->asJson();

        if (! empty($apiKey)) {
            $request = $request->withToken($apiKey);
        }

        $conversation = $messages;
        $useTools = ! empty($tools) && $toolExecutor !== null;
        $maxRounds = $useTools ? 3 : 1;

        for ($round = 0; $round < $maxRounds; $round++) {
            $payload = [
                'model' => $resolvedModel,
                'messages' => $conversation,
                'temperature' => $this->temperature,
                'max_tokens' => $effectiveMaxTokens,
                'stream' => false,
            ];

            if (str_contains(strtolower($resolvedModel), 'gpt-oss')) {
                $payload['reasoning_effort'] = 'low';
            }

            if ($useTools && $round < $maxRounds - 1) {
                $payload['tools'] = $tools;
                $payload['tool_choice'] = 'auto';
            }

            $response = $request->post($endpoint, $payload);

            // Nếu Provider/Model không hỗ trợ Function Calling hoặc lỗi tool_use_failed -> thử lại chế độ chat thường không kèm tools
            if (! $response->successful() && isset($payload['tools']) && in_array($response->status(), [400, 422], true)) {
                $errLower = mb_strtolower((string) ($response->json('error.message') ?? $response->body()));
                if (str_contains($errLower, 'tool') || str_contains($errLower, 'function')) {
                    unset($payload['tools'], $payload['tool_choice']);
                    $useTools = false;
                    $response = $request->post($endpoint, $payload);
                }
            }

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'content' => null,
                    'model' => $resolvedModel,
                    'status' => $response->status(),
                    'error' => (string) ($response->json('error.message') ?? $response->body()),
                ];
            }

            $assistantMessage = $response->json('choices.0.message');
            $toolCalls = is_array($assistantMessage) ? ($assistantMessage['tool_calls'] ?? []) : [];

            if ($useTools && is_array($toolCalls) && ! empty($toolCalls) && $round < $maxRounds - 1) {
                $conversation[] = [
                    'role' => 'assistant',
                    'content' => $assistantMessage['content'] ?? null,
                    'tool_calls' => $toolCalls,
                ];

                foreach (array_slice($toolCalls, 0, 5) as $idx => $toolCall) {
                    $fnName = (string) ($toolCall['function']['name'] ?? '');
                    $rawArgs = $toolCall['function']['arguments'] ?? '{}';
                    $decodedArgs = is_array($rawArgs) ? $rawArgs : (json_decode((string) $rawArgs, true) ?: []);

                    try {
                        $toolResult = $toolExecutor($fnName, is_array($decodedArgs) ? $decodedArgs : []);
                    } catch (Throwable $e) {
                        $toolResult = ['error' => 'Lỗi truy vấn dữ liệu: '.$e->getMessage()];
                    }

                    $conversation[] = [
                        'role' => 'tool',
                        'tool_call_id' => (string) ($toolCall['id'] ?? 'call_'.$idx),
                        'content' => (string) json_encode($toolResult, JSON_UNESCAPED_UNICODE),
                    ];
                }

                continue;
            }

            // Nếu bị cắt cụt giữa chừng (finish_reason === 'length'), thử lại 1 lần với max_tokens cao hơn
            if ($response->json('choices.0.finish_reason') === 'length') {
                $retryPayload = $payload;
                $retryPayload['max_tokens'] = max($effectiveMaxTokens * 2, 3072);
                unset($retryPayload['tools'], $retryPayload['tool_choice']);

                $retryResponse = $request->post($endpoint, $retryPayload);
                if ($retryResponse->successful() && ! empty($retryResponse->json('choices.0.message.content'))) {
                    $response = $retryResponse;
                }
            }

            $content = $response->json('choices.0.message.content');
            if (! empty($content)) {
                return [
                    'success' => true,
                    'content' => trim((string) $content),
                    'model' => (string) ($response->json('model') ?? $resolvedModel),
                    'status' => $response->status(),
                    'error' => null,
                ];
            }

            return [
                'success' => false,
                'content' => null,
                'model' => $resolvedModel,
                'status' => $response->status(),
                'error' => 'Model trả về nội dung rỗng.',
            ];
        }

        return [
            'success' => false,
            'content' => null,
            'model' => $resolvedModel,
            'status' => 200,
            'error' => 'Vượt quá số vòng gọi tool cho phép.',
        ];
    }

    /**
     * Kiểm tra trạng thái sức khỏe, track model và kết nối của các Provider AI.
     *
     * @return array{online: bool, model: string, base_url: string, provider: string, message: string, active_models?: array<string>}
     */
    public function ping(): array
    {
        $this->buildTargetQueue();

        if (empty($this->targets)) {
            return [
                'online' => false,
                'model' => 'none',
                'base_url' => '',
                'provider' => 'None',
                'message' => 'Chưa cấu hình API Provider AI nào.',
            ];
        }

        foreach ($this->targets as $target) {
            $summary = $this->modelTracker->getProviderSummary(
                $target['base_url'],
                $target['api_key'],
                $target['model']
            );

            if ($summary['online']) {
                return [
                    'online' => true,
                    'model' => $summary['selected_model'],
                    'base_url' => $target['base_url'],
                    'provider' => $target['name'],
                    'message' => "Máy chủ AI Provider [{$target['name']}] đang hoạt động (Đã track {$summary['model_count']} models).",
                    'active_models' => $summary['active_models'],
                ];
            }
        }

        return [
            'online' => false,
            'model' => $this->targets[0]['model'] ?? 'unknown',
            'base_url' => $this->targets[0]['base_url'] ?? '',
            'provider' => $this->targets[0]['name'] ?? 'Provider',
            'message' => 'Không thể kết nối đến các máy chủ AI Provider đã cấu hình.',
        ];
    }

    /**
     * Tự động xác định model đang hoạt động và mới nhất từ API.
     */
    public function resolveActiveModel(string $baseUrl, ?string $apiKey, string $configuredModel): string
    {
        if (! $this->autoTrackModels && ! empty($configuredModel) && strtolower($configuredModel) !== 'auto') {
            return $configuredModel;
        }

        return $this->modelTracker->pickBestActiveModel($baseUrl, $apiKey, $configuredModel);
    }

    /**
     * Kiểm tra xem phản hồi có phải là tín hiệu hết token / hết hạn mức (Quota / Rate Limit) hay không.
     */
    public function isExhaustionError(int $status, string $body): bool
    {
        if (in_array($status, [429, 402, 403], true)) {
            return true;
        }

        $lowerBody = mb_strtolower($body);
        $exhaustionKeywords = [
            'quota',
            'tokens',
            'rate_limit',
            'rate limit',
            'credit',
            'balance',
            'insufficient_quota',
            'exceeded',
            'overloaded',
            'exhausted',
            'billing',
        ];

        foreach ($exhaustionKeywords as $kw) {
            if (str_contains($lowerBody, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kiểm tra xem một Target có đang trong thời gian hạ nhiệt do hết token hay không.
     */
    public function isTargetInCooldown(string $targetId): bool
    {
        return Cache::has("ai_provider_cooldown_{$targetId}");
    }

    /**
     * Đánh dấu Target bị hết token vào bộ nhớ đệm (Cooldown) để ưu tiên dùng ngay API backup.
     */
    public function markTargetExhausted(string $targetId, string $reason): void
    {
        Cache::put("ai_provider_cooldown_{$targetId}", [
            'until' => now()->addSeconds($this->cooldownSeconds)->timestamp,
            'reason' => $reason,
        ], $this->cooldownSeconds);
    }

    /**
     * Xóa trạng thái cooldown của Target khi khôi phục thành công.
     */
    public function clearTargetCooldown(string $targetId): void
    {
        Cache::forget("ai_provider_cooldown_{$targetId}");
    }

    public function resetAllCooldowns(): void
    {
        foreach ($this->targets as $target) {
            $this->clearTargetCooldown($target['id']);
        }
    }

    public function getTargets(): array
    {
        return $this->targets;
    }

    public function getModelTracker(): AiModelTracker
    {
        return $this->modelTracker;
    }

    /**
     * Chuẩn hóa URL chat completions endpoint.
     */
    protected function resolveChatEndpoint(string $cleanUrl): string
    {
        if (str_ends_with($cleanUrl, '/chat/completions')) {
            return $cleanUrl;
        }

        return $cleanUrl.'/chat/completions';
    }
}
