<?php

return [
    'key_file' => env('WEBPUSH_KEY_FILE', storage_path('app/private/webpush-vapid.json')),
    'subject' => env('WEBPUSH_SUBJECT', 'mailto:'.env('MAIL_FROM_ADDRESS', 'admin@kisantra.com')),
    'connection' => env('WEBPUSH_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync') === 'sync' ? 'database' : env('QUEUE_CONNECTION')),
];
