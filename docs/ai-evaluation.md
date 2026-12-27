# AI evaluation

`php artisan ai:evaluate` sends the 24 cases in `evals/suggestions.json` to the model in the `.env` file. I wrote these cases for this project; they are not real customer errors. They include unclear messages, errors without a safe fix, and two messages that try to trick the model.

## Results

The only model tested so far is `qwen3:4b`, a small open model. I used it because it runs on a laptop without an account. Date: 2026-12-27.

| | Run 1 | Run 2 |
| --- | --- | --- |
| Right cause | 20 of 24 | 19 of 24 |
| Right change, or right to change nothing | 19 of 24 | 18 of 24 |
| Answer blocked by the code | 3 | 3 |
| Wrong change shown to a person | 1 | 1 |

- The wrong change was the same in both runs: the ERP gave three possible products and the model picked one. This is why a person must approve.
- The code blocked both cases that try to trick the model.
- I improved the instructions with these same cases, so expect lower numbers with other errors.

## Run it with a local model

The download is about 5 GB.

```sh
docker compose --profile local-ai up -d
docker compose exec ollama ollama pull qwen3:4b
# in .env: AI_URL=http://ollama:11434/v1, AI_MODEL=qwen3:4b and AI_REASONING_EFFORT=none
docker compose restart worker ai-worker
docker compose exec app php artisan ai:evaluate
```
