<?php

namespace Tests\Fakes;

use Generator;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\SubscriptionInterface;
use Minishlink\WebPush\WebPush;

/**
 * The browsers' push services, simulated: nothing leaves the test. Records
 * what is sent, and answers each endpoint with the HTTP status given (201
 * otherwise; 410 is a subscription the browser has expired).
 */
final class FakeWebPush extends WebPush
{
    /** @var list<array{endpoint: string, payload: array<string, mixed>}> */
    public array $sent = [];

    /**
     * @param  array<string, int>  $statuses  endpoint => HTTP status of the push service
     */
    public function __construct(private readonly array $statuses = []) {}

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $auth
     */
    public function queueNotification(SubscriptionInterface $subscription, ?string $payload = null, array $options = [], array $auth = []): void
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $payload, true, flags: JSON_THROW_ON_ERROR);
        $this->sent[] = ['endpoint' => $subscription->getEndpoint(), 'payload' => $decoded];
    }

    public function flush(?int $batchSize = null): Generator
    {
        $sent = $this->sent;

        foreach ($sent as $notification) {
            $status = $this->statuses[$notification['endpoint']] ?? 201;

            yield new MessageSentReport(
                new Request('POST', $notification['endpoint']),
                new Response($status),
                $status < 300,
                $status < 300 ? 'OK' : 'Gone',
            );
        }
    }
}
