# 0003: Ask the ERP before sending an order again

Date: 2026-12-27. Status: accepted.

## Context

The ERP can create an order and the service may never know it. The answer can stop in the middle, arrive after the timeout, or be an HTTP 500 after the work was done. The worker can also die during the request.

If the service sends the order again, the ERP can have it twice. If it does not send it, the order can be lost.

## Options

| Option | Good | Bad |
| --- | --- | --- |
| Wait, then ask the ERP if it has the order | Most cases need no person. | The ERP must have a search by order number. |
| A person checks each case | The service never repeats an order by itself. | A short problem in the ERP can leave many orders waiting. |

## Decision

Wait 30 seconds, then ask the ERP if it has the order.

- If the ERP has it once, the order is delivered.
- If the ERP does not have it, the service sends it again. It sends an order 5 times at most.
- If the ERP has it twice, or if it does not answer 5 questions in a row, the order gets `needs_check` and a person must look.
- Each request is saved before it leaves. If a worker dies, the next one starts with the question. This happens after 90 seconds.

## What we lose

- An order with a lost answer takes at least 30 seconds more.
- If the ERP is so slow that it creates the order after the question, it can still get the order twice. A longer wait makes this less likely, but does not remove it. Only an ERP that refuses a repeated order number can remove it.
- An ERP without this search cannot use this solution.
