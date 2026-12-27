# order-bridge

[![CI](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml/badge.svg)](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml)

A service that receives orders from a store and sends each one to an ERP exactly once. When a delivery fails, a person can see the reason and send it again.

**Status: in development.** Today the service receives and saves orders. It does not send them to an ERP yet. See the [plan](#plan).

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

### Limits

- There is one store and one secret.
- Fields that the service does not know are ignored. A change in one of them is not a conflict.
- The service does not check if the total is the sum of the items.

## Check the code

```sh
docker compose exec app composer test
docker compose exec app composer lint
docker compose exec app composer analyse
```

The tests use a real MySQL, in a separate database. The concurrency tests start 8 PHP processes that send the same order at the same time.

## Plan

- [x] Project base
- [x] Receive orders with a signed webhook, without duplicates
- [ ] Queue and delivery to a simulated ERP, with retries
- [ ] Tests that break the ERP on purpose
- [ ] Login, roles and audit log
- [ ] Failure panel, with a button to send again
- [ ] AI that suggests the cause and a fix, with human approval
- [ ] Deploy to AWS

The store and the ERP are simulated. There is no customer data in this repository.

## License

[MIT](LICENSE)
