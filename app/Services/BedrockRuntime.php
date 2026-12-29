<?php

namespace App\Services;

use Aws\BedrockRuntime\BedrockRuntimeClient;
use RuntimeException;

class BedrockRuntime
{
    public function enabled(): bool
    {
        return (bool) config('services.aws.bedrock.enabled');
    }

    public function converseImage(string $imageBytes, string $format, string $prompt): string
    {
        if (! $this->enabled()) {
            throw new RuntimeException('Bedrock is disabled.');
        }

        $result = $this->client()->converse([
            'modelId' => (string) config('services.aws.bedrock.model_id'),
            'messages' => [[
                'role' => 'user',
                'content' => [
                    [
                        'image' => [
                            'format' => $format,
                            'source' => [
                                'bytes' => $imageBytes,
                            ],
                        ],
                    ],
                    ['text' => $prompt],
                ],
            ]],
            'inferenceConfig' => [
                'maxTokens' => 400,
                'temperature' => 0,
            ],
        ]);

        $text = $result['output']['message']['content'][0]['text'] ?? '';

        return is_string($text) ? $text : '';
    }

    private function client(): BedrockRuntimeClient
    {
        return new BedrockRuntimeClient([
            'version' => 'latest',
            'region' => (string) config('services.aws.bedrock.region'),
            'credentials' => [
                'key' => (string) config('filesystems.disks.s3.key'),
                'secret' => (string) config('filesystems.disks.s3.secret'),
            ],
        ]);
    }
}
