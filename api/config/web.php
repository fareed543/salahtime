<?php

require __DIR__ . '/../vendor/autoload.php';
use Dotenv\Dotenv;
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$environment = $_ENV['YII_ENV'] ?? 'local';
$paramsFile = __DIR__ . '/params-local.php';
if ($environment === 'prod') {
    $paramsFile = __DIR__ . '/params-prod.php';
} elseif ($environment === 'dev') {
    $paramsFile = __DIR__ . '/params-dev.php';
}
$params = require $paramsFile;

$db = require __DIR__ . '/db.php';
use \yii\web\Request;
$baseUrl = str_replace('/web', '', (new Request)->getBaseUrl());

$mailer = [
    'class' => 'yii\swiftmailer\Mailer',
    'useFileTransport' => true,
];

$config = [
    'name' => 'Wallet Plus',
    'id' => 'basic',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'timeZone' => 'Asia/Kolkata',
    //    Enable for HTTPS
    //    'on beforeRequest' => function ($event) {
    //        if(!Yii::$app->request->isSecureConnection){
    //            $url = Yii::$app->request->getAbsoluteUrl();
    //            $url = str_replace('http:', 'https:', $url);
    //            Yii::$app->getResponse()->redirect($url);
    //            Yii::$app->end();
    //        }
    //    },
    
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'components' => [
        'request' => [
            // !!! insert a secret key in the following (if it is empty) - this is required by cookie validation
            'cookieValidationKey' => 'ibe1aX7XjGmKEiO09cqEsvIkluQlIo1_',
            'baseUrl' => $baseUrl,
            'parsers' => [
                'application/json' => 'yii\web\JsonParser',
            ],
        ],
        'cache' => [
            'class' => 'yii\caching\FileCache',
        ],
        'user' => [
            'identityClass' => 'app\models\Customer',
            'enableAutoLogin' => false,
            'enableSession' => false,
        ],
        'mailer' => $mailer,
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => $db,
        /*
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
            ],
        ],
        */
        'urlManager' => [
            'class' => 'yii\web\UrlManager',
            // Disable index.php
            'showScriptName' => false,
            // Disable r= routes
            'enablePrettyUrl' => true,
            'rules' => array(
                    // Phase 1 aliases: old controller URLs keep working after the rename (CR-040).
                    'http-app-version/<action:[\w-]+>/<id:\d+>' => 'app-version/<action>',
                    'http-app-version/<action:[\w-]+>' => 'app-version/<action>',
                    'http-app-version/<id:\d+>' => 'app-version/view',
                    'http-language/<action:[\w-]+>/<id:\d+>' => 'language/<action>',
                    'http-language/<action:[\w-]+>' => 'language/<action>',
                    'http-language/<id:\d+>' => 'language/view',
                    'http-menu/<action:[\w-]+>/<id:\d+>' => 'menu/<action>',
                    'http-menu/<action:[\w-]+>' => 'menu/<action>',
                    'http-menu/<id:\d+>' => 'menu/view',
                    'http-sunnah/<action:[\w-]+>/<id:\d+>' => 'sunnah/<action>',
                    'http-sunnah/<action:[\w-]+>' => 'sunnah/<action>',
                    'http-sunnah/<id:\d+>' => 'sunnah/view',
                    'http-support/<action:[\w-]+>/<id:\d+>' => 'support/<action>',
                    'http-support/<action:[\w-]+>' => 'support/<action>',
                    'http-support/<id:\d+>' => 'support/view',
                    'http-card/<action:[\w-]+>/<id:\d+>' => 'customer-card/<action>',
                    'http-card/<action:[\w-]+>' => 'customer-card/<action>',
                    'http-card/<id:\d+>' => 'customer-card/view',
                    'http-blog/<action:[\w-]+>/<id:\d+>' => 'blog/<action>',
                    'http-blog/<action:[\w-]+>' => 'blog/<action>',
                    'http-blog/<id:\d+>' => 'blog/view',
                    'http-calendar/<action:[\w-]+>/<id:\d+>' => 'calendar/<action>',
                    'http-calendar/<action:[\w-]+>' => 'calendar/<action>',
                    'http-calendar/<id:\d+>' => 'calendar/view',
                    'http-location/<action:[\w-]+>/<id:\d+>' => 'location/<action>',
                    'http-location/<action:[\w-]+>' => 'location/<action>',
                    'http-location/<id:\d+>' => 'location/view',
                    'http-category/<action:[\w-]+>/<id:\d+>' => 'category/<action>',
                    'http-category/<action:[\w-]+>' => 'category/<action>',
                    'http-category/<id:\d+>' => 'category/view',
                    'http-event/<action:[\w-]+>/<id:\d+>' => 'event/<action>',
                    'http-event/<action:[\w-]+>' => 'event/<action>',
                    'http-event/<id:\d+>' => 'event/view',
                    'admin-locations/<action:[\w-]+>/<id:\d+>' => 'admin-location/<action>',
                    'admin-locations/<action:[\w-]+>' => 'admin-location/<action>',
                    'admin-locations/<id:\d+>' => 'admin-location/view',
                    '<controller:[\w-]+>/<id:\d+>' => '<controller>/view',
                    '<controller:[\w-]+>/<action:[\w-]+>/<id:\d+>' => '<controller>/<action>',
                    '<controller:[\w-]+>/<action:[\w-]+>' => '<controller>/<action>',
            ),
        ],
        'formatter' => [
            'dateFormat' => 'php:d/m/Y',
            'datetimeFormat' => 'php:d/m/Y H:i:s',
            'timeFormat' => 'php:H:i:s',
            'decimalSeparator' => '.',
            'thousandSeparator' => ',',
            'currencyCode' => 'INR',
        ],
    ],
    'params' => $params,
];

// Debug and gii only on a local machine. The server's index.php defines YII_ENV 'dev',
// so YII_ENV_DEV is true there too, and the debug log target writes every request
// body (passwords, API keys) to runtime/debug. Gate on .env instead.
if (YII_ENV_DEV && $environment === 'local') {
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => 'yii\debug\Module',
        'allowedIPs' => ['127.0.0.1', '::1'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => 'yii\gii\Module',
        'allowedIPs' => ['127.0.0.1', '::1'],
    ];
}

return $config;
