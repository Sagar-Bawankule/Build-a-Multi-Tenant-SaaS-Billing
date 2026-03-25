<?php

declare(strict_types=1);

class WebhookService
{
    private const MAX_RETRIES = 5;

    public array $logs = [];

    private string $secret;

    public function __construct(string $signingSecret)
    {
        if (strlen($signingSecret) < 16) {
            throw new InvalidArgumentException('Signing secret must be at least 16 characters.');
        }

        $this->secret = $signingSecret;
    }

    public function buildSignature(array $payload): string
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($body === false) {
            throw new RuntimeException('Failed to JSON-encode webhook payload.');
        }

        return hash_hmac('sha256', $body, $this->secret);
    }

    public function validateTargetUrl(string $url): void
    {
        if (!str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('Webhook URL must use HTTPS.');
        }

        $host = parse_url($url, PHP_URL_HOST);

        if ($host === false || $host === null) {
            throw new InvalidArgumentException('Could not parse webhook URL host.');
        }

        $blockedPatterns = [
            'localhost',
            '127.',
            '10.',
            '192.168.',
            '172.16.',
            '172.17.',
            '172.18.',
            '172.19.',
            '172.2',
            '172.3',
            '::1',
        ];

        foreach ($blockedPatterns as $pattern) {
            if (str_contains($host, $pattern)) {
                throw new InvalidArgumentException("Webhook URL points to a private/localhost address: {$host}");
            }
        }
    }

    public function dispatch(string $targetUrl, array $payload): bool
    {
        $this->validateTargetUrl($targetUrl);

        $signature = $this->buildSignature($payload);
        $body      = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $validEvents = ['subscription.created', 'invoice.paid', 'invoice.failed', 'trial.ending'];
        if (isset($payload['event']) && !in_array($payload['event'], $validEvents)) {
            throw new InvalidArgumentException("Invalid webhook event: {$payload['event']}");
        }

        for ($attempt = 1; $attempt <= self::MAX_RETRIES; $attempt++) {
            $result = $this->sendPost($targetUrl, (string) $body, $signature);

            $this->logs[] = [
                'attempt'  => $attempt,
                'url'      => $targetUrl,
                'event'    => $payload['event'] ?? 'unknown',
                'status'   => $result['statusCode'],
                'response' => $result['response'],
                'success'  => $result['success'],
            ];

            if ($result['success']) {
                return true;
            }
        }

        return false;
    }

    private function sendPost(string $url, string $body, string $signature): array
    {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => implode("\r\n", [
                    'Content-Type: application/json',
                    'X-Billing-Signature: ' . $signature,
                    'User-Agent: BillingApp/1.0',
                ]),
                'content' => $body,
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $ctx);

        if ($response === false) {
            return ['success' => false, 'statusCode' => 0, 'response' => 'Network error'];
        }

        // Accept any 2xx response code.
        $statusLine = $http_response_header[0] ?? '';
        preg_match('#HTTP/\S+\s+(\d{3})#', $statusLine, $matches);
        $statusCode = (int) ($matches[1] ?? 0);

        $success = $statusCode >= 200 && $statusCode < 300;
        return ['success' => $success, 'statusCode' => $statusCode, 'response' => $response];
    }
}
