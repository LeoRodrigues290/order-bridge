# order-bridge

[![CI](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml/badge.svg)](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml)

A service that receives orders from a store and sends each one to an ERP exactly once. When a delivery fails, a person can see the reason and send it again.

**Status: in development.** Today the service receives orders and sends them to a simulated ERP. When the result of a request is not clear, it stops and does not solve the case by itself yet. See the [plan](#plan).

## Run it

You need Docker.

```sh
docker compose up -d --wait
```

The first start installs the dependencies and creates the `.env` file. The app runs at `http://localhost:8000`. Use `APP_PORT` to change the port. `/up` returns 200 when the app and the database work.

## Send an order

The store calls `POST /api/webhooks/orders`. This command acts as the store and sends a signed order:

```sh
docker compose exec app php artisan demo:send-order A-1001               # 201, saved
docker compose exec app php artisan demo:send-order A-1001               # 200, same order again
docker compose exec app php artisan demo:send-order A-1001 --price=9990  # 409, different content
```

| Answer | Meaning |
| --- | --- |
| 201 | The order is new and was saved. |
| 200 | The same order arrived again. Nothing changed. |
| 401 | The signature is wrong, or the request is more than 5 minutes old. |
| 409 | The order number exists with different content. The first version was kept. [Why](docs/decisions/0001-changed-orders.md) |
| 422 | The data is not valid. |

### Signature

The store sends two headers:

- `X-Webhook-Timestamp`: the current Unix time, in seconds.
- `X-Webhook-Signature`: HMAC-SHA256, in hexadecimal, of `{timestamp}.{raw body}`. The key is `STORE_WEBHOOK_SECRET`, from the `.env` file.

## Delivery to the ERP

A worker sends each order to a simulated ERP. This ERP does not check for repeated orders, like many real ones. See the result with:

```sh
docker compose exec app php artisan orders:list
```

| Status | Meaning |
| --- | --- |
| `pending` | Waiting for the first attempt or for the next one. |
| `delivered` | The ERP created the order. |
| `failed` | The ERP refused the order, or was not available in 5 attempts. The order is not in the ERP. |
| `needs_check` | The answer was lost, so the ERP may have the order. The service does not send it again. |

The service tries again only when the ERP did not take the order: no connection, HTTP 429 or HTTP 503. It waits 5 seconds, 30 seconds, 2 minutes and 10 minutes, or longer if the ERP asks for it with `Retry-After`.

Make the ERP fail and look at the result:

```sh
docker compose exec app php artisan demo:break-erp 503
docker compose exec app php artisan demo:send-order A-1002             # delivered on the second attempt

docker compose exec app php artisan demo:send-order A-1003 --total=1   # refused: wrong total

docker compose exec app php artisan demo:break-erp 500
docker compose exec app php artisan demo:send-order A-1004             # needs a check
```

The queue is in MySQL, in the same transaction as the order. [Why](docs/decisions/0002-queue-in-mysql.md)

## Limits

- There is one store and one secret.
- Fields that the service does not know are ignored. A change in one of them is not a conflict.
- The service does not check if the total is the sum of the items. The ERP does.
- The simulated ERP has no login.
- An order with `failed` or `needs_check` needs manual work. The panel is not ready yet.

## Check the code

```sh
docker compose exec app composer test
docker compose exec app composer lint
docker compose exec app composer analyse
```

The tests use a real MySQL, in a separate database. The concurrency tests start real PHP processes: 8 that send the same order at the same time, and 4 workers on one queue.

## Plan

- [x] Project base
- [x] Receive orders with a signed webhook, without duplicates
- [x] Queue and delivery to a simulated ERP, with retries
- [ ] Tests that break the ERP on purpose
- [ ] Login, roles and audit log
- [ ] Failure panel, with a button to send again
- [ ] AI that suggests the cause and a fix, with human approval
- [ ] Deploy to AWS

The store and the ERP are simulated. There is no customer data in this repository.

## License

[MIT](LICENSE)
