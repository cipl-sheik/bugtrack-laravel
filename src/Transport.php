<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

final class Transport
{
    private int $lastHttpStatus = 0;

    /** @var callable(string, string, array<string, mixed>, Options): int|null */
    private $sender;

    /**
     * @param callable(string, string, array<string, mixed>, Options): int|null $sender
     */
    public function __construct(?callable $sender = null)
    {
        $this->sender = $sender;
    }

    public function lastHttpStatus(): int
    {
        return $this->lastHttpStatus;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function send(Options $options, array $payload): void
    {
        $dsn = $options->dsn();
        if ($dsn->ingestUrl === '' || $dsn->apiKey === '') {
            $this->lastHttpStatus = 0;

            return;
        }

        if ($this->sender !== null) {
            $this->lastHttpStatus = (int) ($this->sender)($dsn->ingestUrl, $dsn->apiKey, $payload, $options);

            return;
        }

        $this->lastHttpStatus = $this->curlSend($dsn->ingestUrl, $dsn->apiKey, $payload, $options);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function curlSend(string $url, string $key, array $payload, Options $options): int
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) {
            return 0;
        }

        $curl = curl_init();
        if ($curl === false) {
            return 0;
        }

        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => $options->connectTimeoutMs(),
            CURLOPT_TIMEOUT_MS => $options->timeoutMs(),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-BugTrack-Key: '.$key,
            ],
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if (getenv('BUGTRACK_TRACE') === '1') {
            $text = is_string($response) ? $response : '';
            fwrite(STDERR, 'bugtrack http '.$status.' '.$text.PHP_EOL);
        }

        return $status;
    }
}
