# order-bridge

[![CI](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml/badge.svg)](https://github.com/LeoRodrigues290/order-bridge/actions/workflows/ci.yml)

A service that receives orders from a store and sends each one to an ERP exactly once. When a delivery fails, a person can see the reason and send it again.

**Status: in development.** Today the repository has only the project base: Docker, database, health check, tests and CI. The features below are planned and do not work yet.

## Run it

You need Docker.

```sh
docker compose up -d --wait
```

The first start installs the dependencies and creates the `.env` file. The app runs at `http://localhost:8000`. Use `APP_PORT` to change the port. `/up` returns 200 when the app and the database work.

## Check the code

```sh
docker compose exec app composer test
docker compose exec app composer lint
docker compose exec app composer analyse
```

The tests use a real MySQL, in a separate database.

## Plan

- [x] Project base
- [ ] Receive orders with a signed webhook, without duplicates
- [ ] Queue and delivery to a simulated ERP, with retries
- [ ] Tests that break the ERP on purpose
- [ ] Login, roles and audit log
- [ ] Failure panel, with a button to send again
- [ ] AI that suggests the cause and a fix, with human approval
- [ ] Deploy to AWS

The store and the ERP are simulated. There is no customer data in this repository.

## License

[MIT](LICENSE)
