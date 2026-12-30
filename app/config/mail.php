<?php

$notifyFrom = [
    'address' => env('NOTIFY_MAIL_FROM_ADDRESS', 'notify@aurily.app'),
    'name' => env('NOTIFY_MAIL_FROM_NAME', env('APP_NAME', 'Aurily')),
];

$agencyMailers = [];
$agencyMailerNames = [];
foreach (explode(',', (string) env('AGENCY_SMTP_COMPANIES', '')) as $company) {
    $slug = trim($company);
    if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
        continue;
    }

    $prefix = 'AGENCY_SMTP_'.strtoupper(str_replace('-', '_', $slug)).'_';
    $host = env($prefix.'HOST');
    $port = filter_var(env($prefix.'PORT', 465), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $username = env($prefix.'USERNAME');
    $password = env($prefix.'PASSWORD');
    $address = env($prefix.'FROM_ADDRESS');
    $scheme = env($prefix.'SCHEME', $port === 465 ? 'smtps' : 'smtp');
    if (blank($host) || $port === false || blank($username) || blank($password)
        || ! filter_var($address, FILTER_VALIDATE_EMAIL) || ! in_array($scheme, ['smtp', 'smtps'], true)) {
        continue;
    }

    $name = 'agency-'.$slug;
    $agencyMailerNames[$slug] = $name;
    $agencyMailers[$name] = [
        'transport' => 'smtp',
        'scheme' => $scheme,
        'host' => $host,
        'port' => $port,
        'username' => $username,
        'password' => $password,
        'timeout' => 15,
        'local_domain' => env($prefix.'EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        'from' => ['address' => $address, 'name' => env($prefix.'FROM_NAME', $address)],
    ];
}

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'notify' => [
            'transport' => env('NOTIFY_MAIL_MAILER', 'smtp'),
            'url' => env('NOTIFY_MAIL_URL'),
            'host' => env('NOTIFY_MAIL_HOST', '127.0.0.1'),
            'port' => env('NOTIFY_MAIL_PORT', 587),
            'encryption' => env('NOTIFY_MAIL_ENCRYPTION', 'tls'),
            'username' => env('NOTIFY_MAIL_USERNAME'),
            'password' => env('NOTIFY_MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('NOTIFY_MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
            'from' => $notifyFrom,
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
        ],

        ...$agencyMailers,
    ],

    'agency_mailers' => $agencyMailerNames,

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', $notifyFrom['address']),
        'name' => env('MAIL_FROM_NAME', $notifyFrom['name']),
    ],

    'notify_from' => $notifyFrom,

    'test_to' => env('MAIL_TEST_TO'),

];
