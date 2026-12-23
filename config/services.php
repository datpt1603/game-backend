<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'telegram' => [
        'init_data_ttl' => (int) env('TELEGRAM_INIT_DATA_TTL', 3600),
        'mobile_only' => filter_var(env('TELEGRAM_MOBILE_ONLY', true), FILTER_VALIDATE_BOOLEAN),
        'games' => [
            'coffee' => [
                'bot_token' => env('TELEGRAM_COFFEE_BOT_TOKEN'),
                'bot_username' => env('TELEGRAM_COFFEE_BOT_USERNAME'),
                'adsgram_secret' => env('ADS_COFFEE_SECRET'),
                'adsgram_reward_block_id' => env('ADSGRAM_COFFEE_REWARD_BLOCK_ID'),
                'adsgram_speedup_block_id' => env('ADSGRAM_COFFEE_SPEEDUP_BLOCK_ID'),
                'adsgram_harvest_block_id' => env('ADSGRAM_COFFEE_HARVEST_BLOCK_ID'),
                'require_ad_on_harvest' => env('ADSGRAM_COFFEE_REQUIRE_HARVEST', true),
                'community_chat_id' => env('TELEGRAM_COFFEE_COMMUNITY_CHAT_ID'),
                'payout_channel_id' => env('TELEGRAM_COFFEE_PAYOUT_CHANNEL_ID'),
            ],
            'chicken' => [
                'bot_token' => env('TELEGRAM_CHICKEN_BOT_TOKEN'),
                'bot_username' => env('TELEGRAM_CHICKEN_BOT_USERNAME'),
                'adsgram_secret' => env('ADS_CHICKEN_SECRET'),
                'adsgram_reward_block_id' => env('ADSGRAM_CHICKEN_REWARD_BLOCK_ID'),
                'adsgram_speedup_block_id' => env('ADSGRAM_CHICKEN_SPEEDUP_BLOCK_ID'),
                'adsgram_harvest_block_id' => env('ADSGRAM_CHICKEN_HARVEST_BLOCK_ID'),
                'require_ad_on_harvest' => env('ADSGRAM_CHICKEN_REQUIRE_HARVEST', false),
                'community_chat_id' => env('TELEGRAM_CHICKEN_COMMUNITY_CHAT_ID'),
                'payout_channel_id' => env('TELEGRAM_CHICKEN_PAYOUT_CHANNEL_ID'),
            ],
        ],
    ],

    'turnstile' => [
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

];
