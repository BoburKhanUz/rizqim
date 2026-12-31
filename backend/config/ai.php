<?php

/*
 * The service that reads pictures (the Claude API), once for every feature that asks it (App\Domain\Ai\PictureQuestion;
 * today: the menu from photos, config menu.photo). Without a key or a model those features are off. What one feature may
 * spend and how long it may wait is its own configuration.
 */
return [
    'api_key' => env('AI_API_KEY'),
    // The exact model, no default
    'model' => env('AI_MODEL'),
    // Another address of the same API (a proxy); empty: the official one
    'base_url' => env('AI_BASE_URL') ?: 'https://api.anthropic.com',
    'connect_timeout' => 10,
];
