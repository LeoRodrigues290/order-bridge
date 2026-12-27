<?php

namespace App\Erp;

use App\Enums\DeliveryOutcome;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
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
            $response = $this->http()->post('/orders', $order);
        } catch (ConnectionException $e) {
            return $this->fromConnectionError($e);
        } catch (RequestException $e) {
            // The answer stopped in the middle, but its HTTP status is known.
            return $this->fromResponse($e->response);
        }

        return $this->fromResponse($response);
    }

    /**
     * Asks the ERP if it has the order. Any answer that is not a clear list means "ask again later".
     */
    public function findOrder(string $reference): DeliveryResult
    {
        try {
            $response = $this->http()->get('/orders', ['reference' => $reference]);
        } catch (ConnectionException) {
            return new DeliveryResult(DeliveryOutcome::Unavailable, 'Could not ask the ERP if it has the order.');
        } catch (RequestException $e) {
            $response = $e->response;
        }

        $orders = $response->json();

        if (! $response->ok() || ! is_array($orders) || ! array_is_list($orders)) {
            return new DeliveryResult(
                DeliveryOutcome::Unavailable,
                "Could not ask the ERP if it has the order: HTTP {$response->status()}.",
                $response->status(),
                retryAfter: $this->retryAfter($response),
            );
        }

        // The ERP could ignore the filter and send other orders, so the reference is compared again.
        $ids = collect($orders)->where('reference', $reference)->pluck('id')->filter(fn (mixed $id) => is_string($id))->values();

        return match (true) {
            $orders === [] => new DeliveryResult(DeliveryOutcome::NotFound, 'The ERP does not have the order.', 200),
            $ids->count() === 1 => new DeliveryResult(DeliveryOutcome::Delivered, 'The ERP already had the order.', 200, $ids->first()),
            $ids->count() > 1 => new DeliveryResult(DeliveryOutcome::Repeated, "The ERP has the order {$ids->count()} times: {$ids->implode(', ')}.", 200),
            default => new DeliveryResult(DeliveryOutcome::Unavailable, 'The ERP sent a list without this order.', 200),
        };
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config()->string('erp.url'))
            ->connectTimeout(config()->integer('erp.connect_timeout'))
            ->timeout(config()->integer('erp.timeout'))
            ->withoutRedirecting()
            ->acceptJson();
    }

    private function retryAfter(Response $response): int
    {
        return min(3600, max(0, (int) $response->header('Retry-After')));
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
            retryAfter: $this->retryAfter($response),
        );
    }
}
