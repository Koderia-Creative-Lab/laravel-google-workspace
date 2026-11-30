<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Service Account Credentials Path
    |--------------------------------------------------------------------------
    | Absolute path to your Google Cloud Service Account JSON key file.
    */
    'credentials_path' => env('GOOGLE_SERVICE_ACCOUNT_JSON', storage_path('app/google/service-account.json')),

    /*
    |--------------------------------------------------------------------------
    | Domain-Wide Delegation Subject (Admin Email)
    |--------------------------------------------------------------------------
    | The Google Workspace Super Admin email to impersonate for API calls.
    */
    'subject' => env('GOOGLE_CLIENT_SUBJECT'),

    /*
    |--------------------------------------------------------------------------
    | OAuth Scopes
    |--------------------------------------------------------------------------
    | Scopes requested when authenticating the Service Account. Only include
    | scopes that you have authorized in Google Workspace Admin Console.
    */
    'scopes' => [
        'https://www.googleapis.com/auth/admin.directory.user',
        'https://www.googleapis.com/auth/admin.directory.group',
        'https://www.googleapis.com/auth/admin.directory.orgunit',
        'https://www.googleapis.com/auth/classroom.courses',
        'https://www.googleapis.com/auth/classroom.rosters',
        'https://www.googleapis.com/auth/classroom.coursework.students',
        'https://www.googleapis.com/auth/classroom.announcements',
        'https://www.googleapis.com/auth/calendar',
        'https://www.googleapis.com/auth/drive',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Timezone & SSL CA Bundle
    |--------------------------------------------------------------------------
    */
    'timezone'       => env('GOOGLE_WORKSPACE_TIMEZONE', env('APP_TIMEZONE', 'UTC')),
    'ca_bundle_path' => env('GOOGLE_CA_BUNDLE_PATH'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Timeouts & Logging
    |--------------------------------------------------------------------------
    */
    'timeout'         => (int) env('GOOGLE_WORKSPACE_TIMEOUT', 20),
    'connect_timeout' => (int) env('GOOGLE_WORKSPACE_CONNECT_TIMEOUT', 10),
    'logging'         => (bool) env('GOOGLE_WORKSPACE_LOGGING', true),
];
