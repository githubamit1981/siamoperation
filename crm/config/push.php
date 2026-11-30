<?php

return [
    // Push is off until the Firebase project and its service-account file are set up on the server.
    'enabled' => (bool) env('PUSH_ENABLED', false),

    'project_id' => env('FCM_PROJECT_ID'),

    // Absolute path to the Firebase service-account JSON, kept outside the web root.
    'credentials' => env('FCM_CREDENTIALS'),
];
