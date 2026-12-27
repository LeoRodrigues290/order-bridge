<?php

return [
    // Any service with an OpenAI-compatible chat API. Without the URL, the AI is off and orders work the same.
    'url' => env('AI_URL'),
    'key' => env('AI_KEY'),
    'model' => env('AI_MODEL'),

    // Optional. Some services and models accept values like "none" or "low", others refuse the option.
    'reasoning_effort' => env('AI_REASONING_EFFORT'),

    // In seconds. Must be shorter than the timeout of the SuggestFix job.
    'timeout' => 120,
];
