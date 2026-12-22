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
        'model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
    ],

    /*
    | Office-format (pptx/docx/etc.) Slides uploads are converted to PDF by
    | a GitHub Actions workflow on this repo, not on the API's own server —
    | LibreOffice's memory footprint would be too heavy for Render's free
    | container. See ConvertSlideToPdfJob (triggers the workflow) and
    | SlideConversionCallbackController (receives its result).
    |
    | github_token needs the "repo" scope (classic PAT) or
    | "Actions: write" (fine-grained PAT) on this one repository — nothing
    | broader. callback_secret must match the CONVERSION_CALLBACK_SECRET
    | repo secret configured in GitHub Actions settings; it's how the
    | callback route tells a real workflow run apart from anyone else on
    | the internet, since this repo (and therefore its Action run logs)
    | is public.
    */
    'github_actions' => [
        'token' => env('GITHUB_ACTIONS_TOKEN'),
        'repo' => env('GITHUB_ACTIONS_REPO', 'bobby3J/clinova'),
        'workflow' => env('GITHUB_ACTIONS_WORKFLOW', 'convert-slide.yml'),
        'ref' => env('GITHUB_ACTIONS_REF', 'main'),
        'callback_secret' => env('CONVERSION_CALLBACK_SECRET'),
    ],

];
