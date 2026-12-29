<?php

namespace app\controllers;

use Yii;
use app\components\AppSettings;
use app\components\BackofficeAccess;
use app\components\FcmClient;
use app\components\OcrSettings;
use app\components\PushSender;
use app\components\SmsProviderSettings;
use app\components\TimingBoardReader;
use app\components\TwoFactorSms;
use app\models\AppVersion;
use app\models\CalendarSpecialDate;
use app\models\City;
use app\models\Customer;
use app\models\CustomerType;
use app\models\CustomerTypePermission;
use app\models\Email;
use app\models\EmailTemplates;
use app\models\HijriCalendarAdjustment;
use app\models\Language;
use app\models\Masjid;
use app\models\NotificationBroadcast;
use app\models\Permission;
use app\models\Program;
use app\models\ProgramCustomer;
use app\models\PushSubscription;
use yii\db\Expression;
use yii\db\Query;
use yii\helpers\Json;
use yii\web\Controller;
use yii\web\Response;
use app\components\AdminHelpers;

class AdminDashboardController extends Controller
{
    use AdminHelpers;


    private const MENU_STORAGE_PATH = '@app/data/frontend-menu.json';

    private const ACTION_ROLE_ACCESS = [
        'dashboard-summary' => ['administrator', 'manager', 'support', 'developer', 'users', 'restricted-user'],
        'users' => ['administrator', 'manager'],
        'user-detail' => ['administrator', 'manager'],
        'save-user' => ['administrator', 'manager'],
        'delete-user' => ['administrator'],
        'bulk-delete-users' => ['administrator'],
        'roles' => ['administrator', 'manager'],
        'save-role' => ['administrator'],
        'delete-role' => ['administrator'],
        'permissions' => ['administrator', 'manager'],
        'save-permission' => ['administrator'],
        'delete-permission' => ['administrator'],
        'menu-config' => ['administrator', 'developer'],
        'save-menu-config' => ['administrator', 'developer'],
        'calendar-adjustments' => ['administrator', 'manager'],
        'save-calendar-adjustments' => ['administrator', 'manager'],
        'calendar-special-dates' => ['administrator', 'manager'],
        'save-calendar-special-dates' => ['administrator', 'manager'],
        'app-versions' => ['administrator', 'developer'],
        'save-app-version' => ['administrator', 'developer'],
        'activate-app-version' => ['administrator', 'developer'],
        'delete-app-version' => ['administrator', 'developer'],
        'notifications' => ['administrator', 'manager'],
        'save-notification' => ['administrator', 'manager'],
        'publish-notification' => ['administrator', 'manager'],
        'emails' => ['administrator', 'manager'],
        'email-detail' => ['administrator', 'manager'],
        'save-email' => ['administrator', 'manager'],
        'delete-email' => ['administrator'],
        'bulk-delete-emails' => ['administrator'],
        'email-templates' => ['administrator', 'manager'],
        'email-template-detail' => ['administrator', 'manager'],
        'save-email-template' => ['administrator', 'manager'],
        'delete-email-template' => ['administrator'],
        'bulk-delete-email-templates' => ['administrator'],
        'languages' => ['administrator', 'manager'],
        'language-detail' => ['administrator', 'manager'],
        'save-language' => ['administrator', 'manager'],
        'toggle-language-status' => ['administrator', 'manager'],
        'delete-language' => ['administrator'],
        'settings' => ['administrator'],
        'save-settings' => ['administrator'],
    ];


    public function actions()
    {
        return [
            'options' => [
                'class' => 'yii\rest\OptionsAction',
            ],
        ];
    }


    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['corsFilter'] = [
            'class' => \yii\filters\Cors::class,
            'cors' => [
                'Origin' => Yii::$app->params['allowedOrigins'],
                'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'],
                'Access-Control-Allow-Credentials' => Yii::$app->params['corsAllowCredentials'],
                'Access-Control-Request-Headers' => ['*'],
                'Access-Control-Max-Age' => 86400,
            ],
        ];

        return $behaviors;
    }


    public function beforeAction($action)
    {
        if (in_array($action->id, ['options', 'dashboard-summary', 'users', 'user-detail', 'save-user', 'delete-user', 'bulk-delete-users', 'roles', 'save-role', 'delete-role', 'permissions', 'save-permission', 'delete-permission', 'menu-config', 'public-menu-config', 'save-menu-config', 'calendar-adjustments', 'public-calendar-adjustments', 'save-calendar-adjustments', 'calendar-special-dates', 'save-calendar-special-dates', 'app-versions', 'save-app-version', 'activate-app-version', 'delete-app-version', 'notifications', 'save-notification', 'publish-notification', 'register-push-subscription', 'send-test-notification', 'public-notifications', 'emails', 'email-detail', 'save-email', 'delete-email', 'bulk-delete-emails', 'email-templates', 'email-template-detail', 'save-email-template', 'delete-email-template', 'bulk-delete-email-templates', 'languages', 'language-detail', 'save-language', 'toggle-language-status', 'delete-language', 'settings', 'save-settings', 'test-sms', 'test-ocr'], true)) {
            $this->enableCsrfValidation = false;
        }

        return parent::beforeAction($action);
    }


    public function actionDashboardSummary()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $userStatus = (new Query())
            ->select([
                'active' => new Expression('SUM(CASE WHEN active = 1 THEN 1 ELSE 0 END)'),
                'inactive' => new Expression('SUM(CASE WHEN active = 0 THEN 1 ELSE 0 END)')
            ])
            ->from(Customer::tableName())
            ->where(['deleted' => 0])
            ->one();

        $masjidStatus = (new Query())
            ->select([
                'active' => new Expression('SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END)'),
                'inactive' => new Expression('SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END)'),
                'pending' => new Expression('SUM(CASE WHEN status = ' . Masjid::STATUS_PENDING . ' THEN 1 ELSE 0 END)')
            ])
            ->from(Masjid::tableName())
            ->one();

        $programStatus = (new Query())
            ->select([
                'label' => new Expression('COALESCE(NULLIF(status, ""), "Not set")'),
                'count' => new Expression('COUNT(*)')
            ])
            ->from(Program::tableName())
            ->groupBy(new Expression('COALESCE(NULLIF(status, ""), "Not set")'))
            ->orderBy(['count' => SORT_DESC])
            ->all();

        $programTypes = (new Query())
            ->select([
                'label' => new Expression('COALESCE(NULLIF(program_type, ""), "General")'),
                'count' => new Expression('COUNT(*)')
            ])
            ->from(Program::tableName())
            ->groupBy(new Expression('COALESCE(NULLIF(program_type, ""), "General")'))
            ->orderBy(['count' => SORT_DESC])
            ->all();

        return [
            'generatedAt' => gmdate(DATE_ATOM),
            'counts' => [
                'masjids' => (int)Masjid::find()->count(),
                'users' => (int)Customer::find()->where(['deleted' => 0])->count(),
                'programs' => (int)Program::find()->count(),
                // A missing location table must not take the whole dashboard down.
                'locations' => Yii::$app->db->getTableSchema(City::tableName(), true) !== null ? (int)City::find()->count() : 0,
            ],
            'statusBreakdown' => [
                'users' => [
                    'active' => (int)($userStatus['active'] ?? 0),
                    'inactive' => (int)($userStatus['inactive'] ?? 0),
                ],
                'masjids' => [
                    'active' => (int)($masjidStatus['active'] ?? 0),
                    'inactive' => (int)($masjidStatus['inactive'] ?? 0),
                    'pending' => (int)($masjidStatus['pending'] ?? 0),
                ],
                'programs' => array_map([$this, 'normalizeBreakdown'], $programStatus),
                'programTypes' => array_map([$this, 'normalizeBreakdown'], $programTypes),
            ],
            'recent' => [
                'users' => $this->getRecentUsers(),
                'masjids' => $this->getRecentMasjids(),
                // Highlighted on the dashboard so new masjids are approved quickly (ST-00013).
                'pendingMasjids' => $this->getPendingMasjids(),
                'programs' => $this->getRecentPrograms(),
            ],
            'visitorStats' => $this->buildVisitorStats(),
            'insights' => $this->buildDashboardInsights($admin),
        ];
    }
}
