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
                    // CR-040 Phase 2: AdminCommunityController split into AdminMasjid and AdminProgram.
                    'admin-community/masjids/<id:\d+>' => 'admin-masjid/masjids',
                    'admin-community/masjids' => 'admin-masjid/masjids',
                    'admin-community/masjid/<id:\d+>' => 'admin-masjid/masjid',
                    'admin-community/masjid' => 'admin-masjid/masjid',
                    'admin-community/masjid-timing-capture/<id:\d+>' => 'admin-masjid/masjid-timing-capture',
                    'admin-community/masjid-timing-capture' => 'admin-masjid/masjid-timing-capture',
                    'admin-community/masjid-timing-versions/<id:\d+>' => 'admin-masjid/masjid-timing-versions',
                    'admin-community/masjid-timing-versions' => 'admin-masjid/masjid-timing-versions',
                    'admin-community/masjid-timing-restore/<id:\d+>' => 'admin-masjid/masjid-timing-restore',
                    'admin-community/masjid-timing-restore' => 'admin-masjid/masjid-timing-restore',
                    'admin-community/masjid-images/<id:\d+>' => 'admin-masjid/masjid-images',
                    'admin-community/masjid-images' => 'admin-masjid/masjid-images',
                    'admin-community/masjid-image/<id:\d+>' => 'admin-masjid/masjid-image',
                    'admin-community/masjid-image' => 'admin-masjid/masjid-image',
                    'admin-community/masjid-status/<id:\d+>' => 'admin-masjid/masjid-status',
                    'admin-community/masjid-status' => 'admin-masjid/masjid-status',
                    'admin-community/programs/<id:\d+>' => 'admin-program/programs',
                    'admin-community/programs' => 'admin-program/programs',
                    'admin-community/program/<id:\d+>' => 'admin-program/program',
                    'admin-community/program' => 'admin-program/program',
                    'admin-community/program-members/<id:\d+>' => 'admin-program/program-members',
                    'admin-community/program-members' => 'admin-program/program-members',
                    'admin-community/program-member-add/<id:\d+>' => 'admin-program/program-member-add',
                    'admin-community/program-member-add' => 'admin-program/program-member-add',
                    'admin-community/program-member-role/<id:\d+>' => 'admin-program/program-member-role',
                    'admin-community/program-member-role' => 'admin-program/program-member-role',
                    'admin-community/halqa-options/<id:\d+>' => 'admin-program/halqa-options',
                    'admin-community/halqa-options' => 'admin-program/halqa-options',
                    'admin-community/member-export-options/<id:\d+>' => 'admin-program/member-export-options',
                    'admin-community/member-export-options' => 'admin-program/member-export-options',
                    'admin-community/member-export/<id:\d+>' => 'admin-program/member-export',
                    'admin-community/member-export' => 'admin-program/member-export',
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
