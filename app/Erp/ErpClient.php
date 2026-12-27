<?php

namespace App\Erp;

use App\Enums\DeliveryOutcome;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final readonly class ErpClient
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function createOrder(array $payload): DeliveryResult
    {
        $order = ['reference' => $payload['order_id'], ...$payload];
        unset($order['order_id']);

        try {
            $response = Http::baseUrl(config()->string('erp.url'))
                ->connectTimeout(config()->integer('erp.connect_timeout'))
                ->timeout(config()->integer('erp.timeout'))
                ->withoutRedirecting()
                ->acceptJson()
                ->post('/orders', $order);
        } catch (ConnectionException $e) {
            return $this->fromConnectionError($e);
        } catch (RequestException $e) {
            // The answer stopped in the middle, but its HTTP status is known.
            return $this->fromResponse($e->response);
        }

        return $this->fromResponse($response);
    }

    private function fromConnectionError(ConnectionException $e): DeliveryResult
    {
        // Guzzle uses this class only when the connection was never open. This is why composer.json needs Guzzle 8:
        // in version 7, a timeout after the request was sent had the same class.
        return $e->getPrevious() instanceof ConnectException
            ? new DeliveryResult(DeliveryOutcome::Unavailable, 'Could not connect to the ERP.')
            : new DeliveryResult(DeliveryOutcome::Unclear, 'The connection closed before the ERP answered.');
    }

    private function fromResponse(Response $response): DeliveryResult
    {
        $status = $response->status();
        $erpId = $response->json('id');

        if ($response->successful() && is_string($erpId) && $erpId !== '') {
            return new DeliveryResult(DeliveryOutcome::Delivered, 'The ERP created the order.', $status, $erpId);
        }

        $outcome = match (true) {
            in_array($status, [429, 503], true) => DeliveryOutcome::Unavailable,
            $status === 408 => DeliveryOutcome::Unclear,
            $response->clientError() => DeliveryOutcome::Refused,
            // A 500 can happen after the ERP saved the order.
            default => DeliveryOutcome::Unclear,
        };
        $reason = $response->json('message');

        return new DeliveryResult(
            $outcome,
            is_string($reason) && $reason !== '' ? mb_substr($reason, 0, 500) : "The ERP answered HTTP {$status}.",
            $status,
            retryAfter: min(3600, max(0, (int) $response->header('Retry-After'))),
        );
    }
}
