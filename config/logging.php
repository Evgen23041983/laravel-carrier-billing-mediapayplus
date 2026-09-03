<?php

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogUdpHandler;
use Monolog\Processor\PsrLogMessageProcessor;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Log Channel
    |--------------------------------------------------------------------------
    |
    | This option defines the default log channel that gets used when writing
    | messages to the logs. The name specified in this option should match
    | one of the channels defined in the "channels" configuration array.
    |
    */

    'default' => env('LOG_CHANNEL', 'stack'),

    /*
    |--------------------------------------------------------------------------
    | Deprecations Log Channel
    |--------------------------------------------------------------------------
    |
    | This option controls the log channel that should be used to log warnings
    | regarding deprecated PHP and library features. This allows you to get
    | your application ready for upcoming major versions of dependencies.
    |
    */

    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace' => env('LOG_DEPRECATIONS_TRACE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Log Channels
    |--------------------------------------------------------------------------
    |
    | Here you may configure the log channels for your application. Laravel
    | utilizes the Monolog PHP logging library, which includes a variety
    | of powerful log handlers and formatters that you're free to use.
    |
    | Available drivers: "single", "daily", "slack", "syslog",
    |                    "errorlog", "monolog", "custom", "stack"
    |
    */

    'channels' => [
        'stack' => [
            'driver' => 'stack',
            'channels' => explode(',', (string) env('LOG_STACK', 'single,telegram')),
            'ignore_exceptions' => false,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => env('LOG_DAILY_DAYS', 14),
            'replace_placeholders' => true,
        ],

        'slack' => [
            'driver' => 'slack',
            'url' => env('LOG_SLACK_WEBHOOK_URL'),
            'username' => env('LOG_SLACK_USERNAME', env('APP_NAME', 'Laravel')),
            'emoji' => env('LOG_SLACK_EMOJI', ':boom:'),
            'level' => env('LOG_LEVEL', 'critical'),
            'replace_placeholders' => true,
        ],

        'papertrail' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => env('LOG_PAPERTRAIL_HANDLER', SyslogUdpHandler::class),
            'handler_with' => [
                'host' => env('PAPERTRAIL_URL'),
                'port' => env('PAPERTRAIL_PORT'),
                'connectionString' => 'tls://'.env('PAPERTRAIL_URL').':'.env('PAPERTRAIL_PORT'),
            ],
            'processors' => [PsrLogMessageProcessor::class],
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'with' => [
                'stream' => 'php://stderr',
            ],
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'processors' => [PsrLogMessageProcessor::class],
        ],

        'syslog' => [
            'driver' => 'syslog',
            'level' => env('LOG_LEVEL', 'debug'),
            'facility' => env('LOG_SYSLOG_FACILITY', LOG_USER),
            'replace_placeholders' => true,
        ],

        'errorlog' => [
            'driver' => 'errorlog',
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],

        'smsAuthorize' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/smsAuthorize.log'),
        ],

        'subscribeDelivery' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/subscribeDelivery.log'),
        ],

        'wapIdentifyUser' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/wapIdentifyUser.log'),
        ],

        'notification' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/notification.log'),
        ],

        'user_flag' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/general/'.date('Y').'/'.date('m').'/userFlag.log'),
        ],

        'checkApiNumber' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/checkApiNumber.log'),
        ],

        'test' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/general/'.date('Y').'/'.date('m').'/test.log'),
        ],

        'test1' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/test1.log'),
        ],

        'insertClickID' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/general/'.date('Y').'/'.date('m').'/insertClickID.log'),
        ],

        'insertClickIdAPI' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/insertClickIdAPI.log'),
        ],

        'post_back' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/postBack.log'),
        ],

        'adminka' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/general/'.date('Y').'/'.date('m').'/adminka.log'),
        ],

        'getOperatorTMT' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/getOperatorTMT.log'),
        ],

        'incomeMSISDNDataFromLanding' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/incomeMSISDNDataFromLanding.log'),
        ],

        'rebill' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/rebill.log'),
        ],

        'rate' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/rate.log'),
        ],

        'mediapayplus' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/mediapayplus.log'),
        ],

        'capa' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/capa.log'),
        ],

        'subscribeDeliveryOt' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/subscribeDeliveryOt.log'),
        ],

        'smsAuthorizeOt' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/smsAuthorizeOt.log'),
        ],

        'notificationOt' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/notificationOt.log'),
        ],

        'post_back_ot' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/postBackOt.log'),
        ],

        'rate_ot' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/rateOt.log'),
        ],

        'capa_ot' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/ot/'.date('Y').'/'.date('m').'/capaOt.log'),
        ],

        'blocked' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/general/'.date('Y').'/'.date('m').'/blocked.log'),
        ],

        'shaving' => [
            'driver' => 'single',
            'path' => storage_path('logs/custom/sub/'.date('Y').'/'.date('m').'/shaving.log'),
        ],

        'telegram' => [
            'driver'  => 'monolog',
            'handler' => \App\Logging\TelegramLogHandler::class,
            'level'   => env('LOG_TELEGRAM_LEVEL', 'error'),
        ],
    ],

];
