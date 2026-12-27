# 0002: Keep the queue in MySQL

Date: 2026-12-27. Status: accepted.

## Context

The store must not wait for the ERP, so the service saves the order first and a worker sends it later. The worker needs a queue.

If the service saves the order but the queue does not get the job, the order stays in the database and nobody sends it.

## Options

| Option | Good | Bad |
| --- | --- | --- |
| MySQL, in the same database | The order and the job are saved in one transaction. No new service to run. | Less volume than Redis. |
| Redis | Faster, and common with Laravel. | The process can die between the two saves. It needs a routine to find lost orders. |

## Decision

Use the Laravel database queue, in the same MySQL.

- The order and its job are saved in one transaction. If one of them fails, the store gets an error and can send the order again.
- The queue connection is not an environment option. With another connection, the transaction would not protect the job.
- Each attempt is saved before the request to the ERP. If a worker dies in the middle, the next one sees an attempt without a result and does not send the order again.

## What we lose

- The workers ask the database for new jobs all the time, even when there are none.
- A very large number of orders would need another queue. We did not measure the limit.
- To move the queue out of MySQL, the project would need a table of messages to send and a routine that reads it.
