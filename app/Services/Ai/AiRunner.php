<?php

namespace App\Services\Ai;

use App\Ai\Agents\KeyCheck;
use App\Models\AiService;
use App\Models\AiUsage;
use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Ai\Ai;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

/**
 * Runs an agent with the agency's own provider, model and key, and writes down
 * what it cost. Every call to a language model goes through here.
 */
class AiRunner
{
    /** Providers an agency can bring a key for. */
    public const VENDORS = [
        'anthropic' => 'Anthropic (Claude)', 'openai' => 'OpenAI', 'gemini' => 'Google Gemini', 'groq' => 'Groq',
        'mistral' => 'Mistral', 'deepseek' => 'DeepSeek', 'xai' => 'xAI', 'openrouter' => 'OpenRouter',
    ];

    public function service(string $key): ?AiService
    {
        return AiService::query()->where('key', $key)->first();
    }

    public function skipped(string $key): bool
    {
        return ! $this->service($key)?->enabled;
    }

    public function isLive(string $key): bool
    {
        $service = $this->service($key);

        return $service !== null && $service->isLive() && isset(self::VENDORS[$service->vendor]);
    }

    /** @throws AiUnavailable */
    public function run(string $serviceKey, Agent $agent, string $prompt, string $purpose, ?Lead $lead = null): AgentResponse
    {
        $service = $this->service($serviceKey);
        if ($service === null || ! $service->isLive()) {
            throw new AiUnavailable('No AI provider is connected.');
        }

        try {
            $response = $agent->prompt($prompt, provider: [$this->provider($service)]);
        } catch (Throwable $e) {
            $service->update(['last_error' => $this->explain($service, $e), 'checked_at' => now()]);
            throw new AiUnavailable('The AI provider did not answer.', previous: $e);
        }

        if ($service->last_error !== null) {
            $service->update(['last_error' => null, 'checked_at' => now()]);
        }
        $this->record($service, $purpose, 1, $response->usage->inputTokens, $response->usage->outputTokens, $lead);

        return $response;
    }

    /**
     * Ask the provider for one word, to see that the key and the model work.
     *
     * @throws AiUnavailable
     */
    public function check(AiService $service): void
    {
        try {
            (new KeyCheck)->prompt('Answer with the word OK.', provider: [$this->provider($service)]);
        } catch (Throwable $e) {
            throw new AiUnavailable($this->explain($service, $e), previous: $e);
        }
    }

    /** Count use of a paid service. Cost is the agency's own rate for it. */
    public function record(AiService $service, string $purpose, float $units, int $input = 0, int $output = 0, ?Lead $lead = null, ?bool $isPaid = null): void
    {
        if (! $service->enabled) {
            return;
        }

        $isPaid ??= $service->isLive();

        AiUsage::query()->create([
            'service' => $service->key, 'purpose' => $purpose, 'vendor' => $isPaid ? $service->vendor : 'sandbox',
            'model' => $isPaid ? $service->model : 'sandbox', 'lead_id' => $lead?->id, 'user_id' => Auth::id(), 'units' => $units,
            'input_tokens' => $input, 'output_tokens' => $output, 'cost' => $isPaid ? round($units * $service->rate, 4) : 0,
        ]);
    }

    public function repliesThisMonth(): int
    {
        return AiUsage::query()->where('service', 'chat')->where('created_at', '>=', agency()->now()->startOfMonth()->utc())->count();
    }

    public function isOverLimit(): bool
    {
        $limit = agency()->limit('ai_replies');

        return $limit !== null && $this->repliesThisMonth() >= $limit;
    }

    /** What went wrong, in words the agency can act on. */
    private function explain(AiService $service, Throwable $e): string
    {
        $vendor = self::VENDORS[$service->vendor] ?? 'The AI provider';
        $status = $e instanceof RequestException ? $e->response->status() : null;

        return match (true) {
            $e instanceof InvalidApiKeyException, $status === 401, $status === 403 => "{$vendor} did not accept this key. Copy it again from their website.",
            $e instanceof InsufficientCreditsException, $status === 402 => "Your {$vendor} account has no credit left. Add credit on their website.",
            $e instanceof RateLimitedException, $status === 429 => "Your {$vendor} account has reached its limit for now. Try again later or raise the limit on their website.",
            $status === 404 => "{$vendor} does not know the model {$service->model}. Check the name on their website.",
            $e instanceof ProviderConnectionException, $e instanceof ProviderOverloadedException, $e instanceof ConnectionException, $status >= 500 => "{$vendor} could not be reached. Try again in a few minutes.",
            default => "{$vendor} refused the request: ".Str::limit($e instanceof RequestException ? (string) ($e->response->json('error.message') ?? $e->getMessage()) : $e->getMessage(), 180),
        };
    }

    private function provider(AiService $service): Provider
    {
        return Ai::build(['driver' => $service->vendor, 'key' => $service->api_key, 'models' => ['text' => ['default' => $service->model]]]);
    }
}
