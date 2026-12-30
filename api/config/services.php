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

    // Which real AI provider QuestionGenerator/FlashcardGenerator bind to —
    // see AppServiceProvider::register(). 'gemini' or 'groq'; either one
    // falls back to the Template generator internally on any failure, so
    // switching this is the entire swap, nothing else to change.
    'ai_provider' => env('AI_PROVIDER', 'gemini'),

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
    ],

    'groq' => [
        'key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
    ],

    /*
    | Office-format (pptx/docx/etc.) Slides uploads are converted to PDF via
    | the Google Drive API, not on the API's own server — LibreOffice's
    | memory footprint would be too heavy for Render's free container. See
    | ConvertSlideToPdfJob, which uploads the file with a Google-native
    | target mimeType (converting it on upload), exports that to PDF, then
    | deletes the temporary Drive copy. Free "Standard Tier": 5,000
    | requests/day/project, no Cloud Billing account or card required.
    |
    | Authenticates as a real Google account (any Gmail works) via a
    | long-lived OAuth refresh token obtained once outside this app — see
    | docs/DEPLOYMENT.md for the one-time setup. Not a service account:
    | those get zero Drive storage quota of their own and can't own files
    | directly.
    */
    'google_drive' => [
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
    ],

];
