# order-bridge

[![CI](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml/badge.svg)](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml)

A service that receives orders from a store and sends them to an ERP without losing or repeating them. When a delivery fails, a person can see the reason and send it again.

**Status: in development.** Today the service receives orders and sends them to a simulated ERP. If an answer is lost, it asks the ERP before it sends the order again. See the [plan](#plan).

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
| `pending` | Waiting for the next step. |
| `delivered` | The ERP created the order. |
| `failed` | The ERP refused the order, or did not take it in 5 attempts. The order is not in the ERP. |
| `needs_check` | The service could not find out if the ERP has the order, or the ERP has it twice. A person must look. |

If the ERP did not take the order (no connection, HTTP 429 or HTTP 503), the service tries again. It waits 5 seconds, 30 seconds, 2 minutes and 10 minutes, or longer if the ERP asks for it with `Retry-After`.

If the answer was lost (timeout, HTTP 500, worker killed), the ERP may have the order. The service waits 30 seconds and asks the ERP. It sends the order again only if the ERP does not have it. [Why](docs/decisions/0003-lost-erp-answer.md)

Make the ERP fail and look at the result:

```sh
docker compose exec app php artisan demo:break-erp 503
docker compose exec app php artisan demo:send-order A-1002             # delivered on the second attempt

docker compose exec app php artisan demo:send-order A-1003 --total=1   # refused: wrong total

docker compose exec app php artisan demo:break-erp lost                 # creates the order, then answers HTTP 500
docker compose exec app php artisan demo:send-order A-1004             # delivered after 30 seconds, once
```

The queue is in MySQL, in the same transaction as the order. [Why](docs/decisions/0002-queue-in-mysql.md)

## AI suggestions (optional)

When the ERP refuses an order, an AI model can explain the cause and suggest a change. A person must approve it. **It is off by default**, and orders work the same without it or when it is down.

Connect the AI that you use. Set these values in the `.env` file, then run `docker compose restart worker ai-worker`:

```sh
AI_URL=    # any service with an OpenAI-compatible chat API
AI_KEY=
AI_MODEL=
```

What the code does not leave to the model:

- The customer name and email are never sent to the AI.
- The model can change only the total, the currency and the product codes.
- The code calculates a new total from the items. A new product code or currency must be in the ERP message, and the change must fit the cause.
- The original order is kept. Only the version sent to the ERP changes.

`docker compose exec app php artisan ai:evaluate` measures the model that you connect, with 24 cases. See [docs/ai-evaluation.md](docs/ai-evaluation.md).

## Limits

- There is one store and one secret.
- Fields that the service does not know are ignored. A change in one of them is not a conflict.
- The service does not check if the total is the sum of the items. The ERP does.
- The simulated ERP has no login.
- If the ERP creates an order after the service asked for it, the order can still be repeated. See [decision 0003](docs/decisions/0003-lost-erp-answer.md).
- The AI was tested only with one small open model. See [the results](docs/ai-evaluation.md).
- The service does not save who approved a suggestion. This comes with the login.
- An order with `failed` or `needs_check` needs manual work. The panel is not ready yet.

## Check the code

```sh
docker compose exec app composer test
docker compose exec app composer lint
docker compose exec app composer analyse
```

The tests use a real MySQL, in a separate database. The concurrency tests start real PHP processes: 8 that send the same order at the same time, and 4 workers on one queue. The failure tests break a real copy of the simulated ERP, kill a worker during a request, and send orders through a random storm of failures.

## Plan

- [x] Project base
- [x] Receive orders with a signed webhook, without duplicates
- [x] Queue and delivery to a simulated ERP, with retries
- [x] Tests that break the ERP on purpose
- [ ] Login, roles and audit log
- [ ] Failure panel, with a button to send again
- [x] AI that suggests the cause and a fix, with human approval
- [ ] Deploy to AWS

The store and the ERP are simulated. There is no customer data in this repository.

## License

[MIT](LICENSE)
