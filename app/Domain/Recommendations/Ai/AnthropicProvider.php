<?php

namespace App\Domain\Recommendations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Claude (Anthropic) through its Messages API, with structured output (JSON
 * schema) so the answer always has the expected shape. Low effort keeps it
 * quick and cheap. Called directly: the PHP SDK alone is 5,600 files, a third
 * of the whole shop, and shared hosting limits the number of files.
 */
class AnthropicProvider implements LlmProvider
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** @return array{type: 'json_schema', schema: array<string, mixed>} */
    public static function outputFormat(): array
    {
        return ['type' => 'json_schema', 'schema' => [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['message', 'products'],
            'properties' => [
                'message' => ['type' => 'string', 'description' => 'A short, friendly answer (at most two sentences) in the language of the shopper.'],
                'products' => [
                    'type' => 'array',
                    'description' => 'The best matching products, best first. Empty if nothing fits.',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['id', 'reason'],
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'The id of a product from the given list. Never an id that is not in the list.'],
                            'reason' => ['type' => 'string', 'description' => 'One short sentence, in the language of the shopper, on why this product fits.'],
                        ],
                    ],
                ],
            ],
        ]];
    }

    public function __construct(private string $apiKey, private string $model = self::DEFAULT_MODEL) {}

    public function key(): string
    {
        return 'anthropic';
    }

    public function pick(string $systemPrompt, string $question, array $candidates, int $limit): AssistantAnswer
    {
        try {
            $response = Http::withHeaders(['x-api-key' => $this->apiKey, 'anthropic-version' => '2023-06-01'])
                ->acceptJson()->timeout(25)
                ->post(self::URL, [
                    'model' => $this->model,
                    'max_tokens' => 4000,
                    'system' => $systemPrompt,
                    'messages' => [['role' => 'user', 'content' => PromptBuilder::userMessage($question, $candidates, $limit)]],
                    'output_config' => ['format' => self::outputFormat(), 'effort' => 'low'],
                ]);
        } catch (ConnectionException) {
            throw new LlmException('Could not reach Anthropic.');
        }

        if (! $response->successful()) {
            throw new LlmException(match ($response->status()) {
                401 => 'The Anthropic API key was rejected.',
                429 => 'Anthropic rate limit reached.',
                default => 'Anthropic error: '.$response->json('error.type', 'HTTP '.$response->status()),
            });
        }

        // A declined request (stop_reason "refusal") or a cut-off answer: use plain search results instead.
        $stop = (string) $response->json('stop_reason');
        if ($stop !== 'end_turn') {
            throw new LlmException('No usable answer (stop reason: '.$stop.').');
        }

        foreach ((array) $response->json('content', []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $data = json_decode((string) $block['text'], true);
                if (is_array($data)) {
                    return AssistantAnswer::fromArray($data);
                }
            }
        }

        throw new LlmException('The answer did not match the expected format.');
    }
}
