<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'discord' => [
        'token' => env('DISCORD_BOT_TOKEN'),
        // Application (client) id for the invite link; worked out from the token when not set.
        'client_id' => env('DISCORD_CLIENT_ID'),
        // Servers a game can be played on: key => [label, guild id]. Empty ids are hidden.
        'guilds' => array_filter([
            // lobby = voice channel to drop players in after a game if their original channel can't be used (optional)
            'snypetv' => ['label' => env('DISCORD_GUILD_SNYPETV_LABEL', 'SnYpeTV'), 'id' => env('DISCORD_GUILD_SNYPETV'), 'lobby' => env('DISCORD_LOBBY_SNYPETV')],
            'zeno' => ['label' => env('DISCORD_GUILD_ZENO_LABEL', 'Zeno'), 'id' => env('DISCORD_GUILD_ZENO'), 'lobby' => env('DISCORD_LOBBY_ZENO')],
        ], fn ($g) => filled($g['id'])),
        // Category the bot creates the team voice channels under.
        'category' => env('DISCORD_CATEGORY_NAME', 'Scrims'),
        // Webhooks for announcements (scheduled / check-in open / result). Per server, with a fallback. Optional.
        'webhooks' => [
            'snypetv' => env('DISCORD_WEBHOOK_SNYPETV'),
            'zeno' => env('DISCORD_WEBHOOK_ZENO'),
            'default' => env('DISCORD_ANNOUNCE_WEBHOOK'),
        ],
    ],

    'brass' => [
        'base_url' => env('BRASS_SSO_URL', 'https://accounts.brassdev.com'),
        'client_id' => env('BRASS_SSO_CLIENT_ID'),
        'client_secret' => env('BRASS_SSO_CLIENT_SECRET'),
        'redirect' => preg_replace('#(?<!:)/{2,}#', '/', env('BRASS_SSO_REDIRECT_URI') ?: rtrim((string) env('APP_URL'), '/').'/callback'),
        'scopes' => 'openid profile email',
    ],

];
