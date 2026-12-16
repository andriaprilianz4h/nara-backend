<?php

return [
    'routing' => [
        'enabled' => env('REPORT_ROUTING_ENABLED', false),
    ],

    'attachments' => [

        'enabled' => env('REPORT_ATTACHMENTS_ENABLED', false),

        'disk' => 'evidence',

        'max_files' => 5,

        'max_size_kb' => 5120,

        'allowed_mimes' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/pdf',
        ],

    ],

];
