# 0001: Refuse an order that comes back with different content

Date: 2026-12-27. Status: accepted.

## Context

The store can send the same order more than once, for example after a timeout. If the content is the same, the service ignores the second one.

But the same order number can also arrive with different content, for example a new total. This can be a real change, or an error in the store. The service cannot know which one.

## Options

| Option | Good | Bad |
| --- | --- | --- |
| Refuse it with HTTP 409 and keep the first version | The ERP never gets two versions of one order. The store knows at once. | A real change needs manual work. |
| Update the order and send it to the ERP again | A real change needs no manual work. | The ERP may have already sent an invoice. Two updates can also arrive in the wrong order. |
| Ignore the new content and answer 200 | Simple. | The store thinks that the change was accepted. |

## Decision

Refuse it with HTTP 409 and keep the first version.

- The service saves a hash of the order content. The position of the fields and of the items does not change the hash.
- A unique index on the order number decides which request is first. This also works when two requests arrive at the same time.
- The service writes a warning in the log, with the order number only.

## What we lose

- A person must make a real change by hand, in the store and in the ERP.
- A store that sends the order again until it gets a 2xx answer will keep trying. It must treat 409 as final.
- The refused version is not saved. Only the log shows that it existed.
