<?php

return [
    'sms' => [
        'provider_url' => env('SMS_PROVIDER_URL', 'http://sms-provider:8080/api/send'),
        'api_key' => env('SMS_PROVIDER_API_KEY', 'test-key'),
    ],
    'email' => [
        'provider_url' => env('EMAIL_PROVIDER_URL', 'http://email-provider:8080/api/send'),
        'api_key' => env('EMAIL_PROVIDER_API_KEY', 'test-key'),
    ],
    'rabbitmq' => [
        'queues' => [
            'transactional' => env('RABBITMQ_QUEUE_TRANSACTIONAL', 'notifications.transactional'),
            'marketing' => env('RABBITMQ_QUEUE_MARKETING', 'notifications.marketing'),
        ],
        'exchange' => env('RABBITMQ_EXCHANGE', 'notifications'),
    ],
];
