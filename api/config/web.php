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
                    // CR-040 Phase 2b: AdminController split into AdminDashboard, AdminUser, AdminConfig, AdminContent.
                    'admin/dashboard-summary/<id:\d+>' => 'admin-dashboard/dashboard-summary',
                    'admin/dashboard-summary' => 'admin-dashboard/dashboard-summary',
                    'admin/users/<id:\d+>' => 'admin-user/users',
                    'admin/users' => 'admin-user/users',
                    'admin/user-detail/<id:\d+>' => 'admin-user/user-detail',
                    'admin/user-detail' => 'admin-user/user-detail',
                    'admin/user-detail-for-id/<id:\d+>' => 'admin-user/user-detail-for-id',
                    'admin/user-detail-for-id' => 'admin-user/user-detail-for-id',
                    'admin/save-user/<id:\d+>' => 'admin-user/save-user',
                    'admin/save-user' => 'admin-user/save-user',
                    'admin/delete-user/<id:\d+>' => 'admin-user/delete-user',
                    'admin/delete-user' => 'admin-user/delete-user',
                    'admin/bulk-delete-users/<id:\d+>' => 'admin-user/bulk-delete-users',
                    'admin/bulk-delete-users' => 'admin-user/bulk-delete-users',
                    'admin/roles/<id:\d+>' => 'admin-user/roles',
                    'admin/roles' => 'admin-user/roles',
                    'admin/save-role/<id:\d+>' => 'admin-user/save-role',
                    'admin/save-role' => 'admin-user/save-role',
                    'admin/delete-role/<id:\d+>' => 'admin-user/delete-role',
                    'admin/delete-role' => 'admin-user/delete-role',
                    'admin/permissions/<id:\d+>' => 'admin-user/permissions',
                    'admin/permissions' => 'admin-user/permissions',
                    'admin/save-permission/<id:\d+>' => 'admin-user/save-permission',
                    'admin/save-permission' => 'admin-user/save-permission',
                    'admin/delete-permission/<id:\d+>' => 'admin-user/delete-permission',
                    'admin/delete-permission' => 'admin-user/delete-permission',
                    'admin/menu-config/<id:\d+>' => 'admin-config/menu-config',
                    'admin/menu-config' => 'admin-config/menu-config',
                    'admin/public-menu-config/<id:\d+>' => 'admin-config/public-menu-config',
                    'admin/public-menu-config' => 'admin-config/public-menu-config',
                    'admin/save-menu-config/<id:\d+>' => 'admin-config/save-menu-config',
                    'admin/save-menu-config' => 'admin-config/save-menu-config',
                    'admin/calendar-adjustments/<id:\d+>' => 'admin-config/calendar-adjustments',
                    'admin/calendar-adjustments' => 'admin-config/calendar-adjustments',
                    'admin/public-calendar-adjustments/<id:\d+>' => 'admin-config/public-calendar-adjustments',
                    'admin/public-calendar-adjustments' => 'admin-config/public-calendar-adjustments',
                    'admin/save-calendar-adjustments/<id:\d+>' => 'admin-config/save-calendar-adjustments',
                    'admin/save-calendar-adjustments' => 'admin-config/save-calendar-adjustments',
                    'admin/calendar-special-dates/<id:\d+>' => 'admin-config/calendar-special-dates',
                    'admin/calendar-special-dates' => 'admin-config/calendar-special-dates',
                    'admin/save-calendar-special-dates/<id:\d+>' => 'admin-config/save-calendar-special-dates',
                    'admin/save-calendar-special-dates' => 'admin-config/save-calendar-special-dates',
                    'admin/app-versions/<id:\d+>' => 'admin-config/app-versions',
                    'admin/app-versions' => 'admin-config/app-versions',
                    'admin/save-app-version/<id:\d+>' => 'admin-config/save-app-version',
                    'admin/save-app-version' => 'admin-config/save-app-version',
                    'admin/activate-app-version/<id:\d+>' => 'admin-config/activate-app-version',
                    'admin/activate-app-version' => 'admin-config/activate-app-version',
                    'admin/delete-app-version/<id:\d+>' => 'admin-config/delete-app-version',
                    'admin/delete-app-version' => 'admin-config/delete-app-version',
                    'admin/settings/<id:\d+>' => 'admin-config/settings',
                    'admin/settings' => 'admin-config/settings',
                    'admin/save-settings/<id:\d+>' => 'admin-config/save-settings',
                    'admin/save-settings' => 'admin-config/save-settings',
                    'admin/test-sms/<id:\d+>' => 'admin-config/test-sms',
                    'admin/test-sms' => 'admin-config/test-sms',
                    'admin/test-ocr/<id:\d+>' => 'admin-config/test-ocr',
                    'admin/test-ocr' => 'admin-config/test-ocr',
                    'admin/emails/<id:\d+>' => 'admin-content/emails',
                    'admin/emails' => 'admin-content/emails',
                    'admin/email-detail/<id:\d+>' => 'admin-content/email-detail',
                    'admin/email-detail' => 'admin-content/email-detail',
                    'admin/email-detail-for-id/<id:\d+>' => 'admin-content/email-detail-for-id',
                    'admin/email-detail-for-id' => 'admin-content/email-detail-for-id',
                    'admin/save-email/<id:\d+>' => 'admin-content/save-email',
                    'admin/save-email' => 'admin-content/save-email',
                    'admin/delete-email/<id:\d+>' => 'admin-content/delete-email',
                    'admin/delete-email' => 'admin-content/delete-email',
                    'admin/bulk-delete-emails/<id:\d+>' => 'admin-content/bulk-delete-emails',
                    'admin/bulk-delete-emails' => 'admin-content/bulk-delete-emails',
                    'admin/email-templates/<id:\d+>' => 'admin-content/email-templates',
                    'admin/email-templates' => 'admin-content/email-templates',
                    'admin/email-template-detail/<id:\d+>' => 'admin-content/email-template-detail',
                    'admin/email-template-detail' => 'admin-content/email-template-detail',
                    'admin/email-template-detail-for-id/<id:\d+>' => 'admin-content/email-template-detail-for-id',
                    'admin/email-template-detail-for-id' => 'admin-content/email-template-detail-for-id',
                    'admin/save-email-template/<id:\d+>' => 'admin-content/save-email-template',
                    'admin/save-email-template' => 'admin-content/save-email-template',
                    'admin/delete-email-template/<id:\d+>' => 'admin-content/delete-email-template',
                    'admin/delete-email-template' => 'admin-content/delete-email-template',
                    'admin/bulk-delete-email-templates/<id:\d+>' => 'admin-content/bulk-delete-email-templates',
                    'admin/bulk-delete-email-templates' => 'admin-content/bulk-delete-email-templates',
                    'admin/languages/<id:\d+>' => 'admin-content/languages',
                    'admin/languages' => 'admin-content/languages',
                    'admin/language-detail/<id:\d+>' => 'admin-content/language-detail',
                    'admin/language-detail' => 'admin-content/language-detail',
                    'admin/language-detail-for-id/<id:\d+>' => 'admin-content/language-detail-for-id',
                    'admin/language-detail-for-id' => 'admin-content/language-detail-for-id',
                    'admin/save-language/<id:\d+>' => 'admin-content/save-language',
                    'admin/save-language' => 'admin-content/save-language',
                    'admin/toggle-language-status/<id:\d+>' => 'admin-content/toggle-language-status',
                    'admin/toggle-language-status' => 'admin-content/toggle-language-status',
                    'admin/delete-language/<id:\d+>' => 'admin-content/delete-language',
                    'admin/delete-language' => 'admin-content/delete-language',
                    'admin/notifications/<id:\d+>' => 'admin-content/notifications',
                    'admin/notifications' => 'admin-content/notifications',
                    'admin/save-notification/<id:\d+>' => 'admin-content/save-notification',
                    'admin/save-notification' => 'admin-content/save-notification',
                    'admin/publish-notification/<id:\d+>' => 'admin-content/publish-notification',
                    'admin/publish-notification' => 'admin-content/publish-notification',
                    'admin/send-test-notification/<id:\d+>' => 'admin-content/send-test-notification',
                    'admin/send-test-notification' => 'admin-content/send-test-notification',
                    'admin/public-notifications/<id:\d+>' => 'admin-content/public-notifications',
                    'admin/public-notifications' => 'admin-content/public-notifications',
                    'admin/register-push-subscription/<id:\d+>' => 'admin-content/register-push-subscription',
                    'admin/register-push-subscription' => 'admin-content/register-push-subscription',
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
