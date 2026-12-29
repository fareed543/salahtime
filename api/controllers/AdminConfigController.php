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

class AdminConfigController extends Controller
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


    public function actionMenuConfig()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        return $this->readMenuConfig();
    }


    public function actionPublicMenuConfig()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        return $this->readMenuConfig();
    }


    public function actionCalendarAdjustments()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        return [
            'items' => array_map([$this, 'serializeCalendarAdjustment'], HijriCalendarAdjustment::find()
                ->with('country')
                ->orderBy(['hijri_year' => SORT_DESC, 'hijri_month' => SORT_ASC, 'id' => SORT_DESC])
                ->all()),
        ];
    }


    public function actionPublicCalendarAdjustments()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        return [
            'items' => array_map([$this, 'serializeCalendarAdjustment'], HijriCalendarAdjustment::find()
                ->with('country')
                ->where(['is_active' => 1])
                ->orderBy(['hijri_year' => SORT_DESC, 'hijri_month' => SORT_ASC, 'id' => SORT_ASC])
                ->all()),
        ];
    }


    public function actionSaveCalendarAdjustments()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $items = $payload['items'] ?? null;

        if (!is_array($items)) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Invalid calendar adjustment payload.'];
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            HijriCalendarAdjustment::deleteAll();

            foreach ($items as $item) {
                $model = new HijriCalendarAdjustment();
                $month = (int)($item['hijriMonth'] ?? 0);
                $year = (int)($item['hijriYear'] ?? 0);
                $originalStart = (string)($item['originalStartDate'] ?? '');
                $originalEnd = (string)($item['originalEndDate'] ?? '');
                $updatedStart = (string)($item['updatedStartDate'] ?? '');
                $updatedEnd = (string)($item['updatedEndDate'] ?? '');

                $model->title = trim((string)($item['title'] ?? $this->buildHijriAdjustmentTitle($month, $year)));
                // Each country starts its months on its own moon sighting, so every adjustment needs one.
                $countryId = (int)($item['countryId'] ?? 0);
                if ($countryId <= 0) {
                    throw new \RuntimeException('Select the country for ' . ($model->title ?: 'each adjustment') . '.');
                }
                $model->country_id = $countryId;
                $model->hijri_month = $month;
                $model->hijri_year = $year;
                $model->original_start_date = $originalStart;
                $model->original_end_date = $originalEnd;
                $model->updated_start_date = $updatedStart;
                $model->updated_end_date = $updatedEnd;
                $model->start_date = $updatedStart;
                $model->end_date = $updatedEnd;
                $model->adjustment_days = (int)($item['adjustmentDays'] ?? 0);
                $model->notes = trim((string)($item['notes'] ?? ''));
                $model->is_active = !empty($item['isActive']) ? 1 : 0;

                if (!$model->save()) {
                    throw new \RuntimeException($this->firstModelError($model) ?: 'Unable to save calendar adjustment.');
                }
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            Yii::$app->response->statusCode = 422;
            return ['error' => $exception->getMessage()];
        }

        return $this->actionCalendarAdjustments();
    }


    public function actionCalendarSpecialDates()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        return [
            'items' => array_map([$this, 'serializeCalendarSpecialDate'], CalendarSpecialDate::find()
                ->orderBy(['event_date' => SORT_ASC, 'sort_order' => SORT_ASC, 'id' => SORT_ASC])
                ->all()),
        ];
    }


    public function actionAppVersions()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        return $this->buildAppVersionAdminResponse();
    }


    public function actionSaveAppVersion()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $versionValue = trim((string)($payload['version'] ?? ''));
        $id = (int)($payload['id'] ?? 0);

        if ($versionValue === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Version is required.'];
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $model = $id > 0 ? AppVersion::findOne(['id_app_version' => $id]) : new AppVersion();
            if (!$model) {
                throw new \RuntimeException('App version not found.');
            }

            $isNewRecord = $model->getIsNewRecord();
            if ($isNewRecord) {
                AppVersion::updateAll(
                    [
                        'is_active' => 0,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ],
                    ['is_active' => 1]
                );
            }

            $model->version = $versionValue;
            $model->version_code = $this->normalizeNullableInt($payload['versionCode'] ?? null);
            $model->mandatory = !empty($payload['mandatory']) ? 1 : 0;
            $model->title = $this->normalizeNullableString($payload['title'] ?? null);
            $model->message = $this->normalizeNullableString($payload['message'] ?? null);
            $model->features_json = $this->encodeStringList($payload['features'] ?? []);
            $model->bug_fixes_json = $this->encodeStringList($payload['bugFixes'] ?? []);
            $model->apk_url = $this->normalizeNullableString($payload['apkUrl'] ?? null);
            $model->update_url = $this->normalizeNullableString($payload['updateUrl'] ?? null);
            $model->play_store_url = $this->normalizeNullableString($payload['playStoreUrl'] ?? null);
            $model->release_date = $this->normalizeNullableDateTime($payload['releaseDate'] ?? null) ?: date('Y-m-d H:i:s');
            if ($isNewRecord) {
                $model->is_active = 1;
            }
            $model->updated_at = date('Y-m-d H:i:s');

            if (!$model->save()) {
                throw new \RuntimeException($this->firstModelError($model) ?: 'Unable to save app version.');
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            Yii::$app->response->statusCode = 422;
            return ['error' => $exception->getMessage()];
        }

        return $this->buildAppVersionAdminResponse((int)$model->id_app_version);
    }


    public function actionActivateAppVersion()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        if ($id <= 0) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'App version id is required.'];
        }

        $model = AppVersion::findOne(['id_app_version' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'App version not found.'];
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            AppVersion::updateAll(
                [
                    'is_active' => 0,
                    'updated_at' => date('Y-m-d H:i:s'),
                ],
                ['is_active' => 1]
            );

            $model->is_active = 1;
            $model->updated_at = date('Y-m-d H:i:s');

            if (!$model->save(false, ['is_active', 'updated_at'])) {
                throw new \RuntimeException($this->firstModelError($model) ?: 'Unable to activate app version.');
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            Yii::$app->response->statusCode = 422;
            return ['error' => $exception->getMessage()];
        }

        return $this->actionAppVersions();
    }


    public function actionDeleteAppVersion()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        if ($id <= 0) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'App version id is required.'];
        }

        $model = AppVersion::findOne(['id_app_version' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'App version not found.'];
        }

        if ((int)$model->is_active === 1) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Active app version cannot be deleted. Activate another version first.'];
        }

        if ($model->delete() === false) {
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Unable to delete app version.'];
        }

        return $this->actionAppVersions();
    }


    public function actionSaveCalendarSpecialDates()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $items = $payload['items'] ?? null;

        if (!is_array($items)) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Invalid calendar special date payload.'];
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            CalendarSpecialDate::deleteAll();

            foreach ($items as $index => $item) {
                $model = new CalendarSpecialDate();
                $model->title = trim((string)($item['title'] ?? ''));
                $model->event_date = (string)($item['eventDate'] ?? '');
                $model->description = trim((string)($item['description'] ?? ''));
                $model->is_active = !empty($item['isActive']) ? 1 : 0;
                $model->sort_order = isset($item['sortOrder']) ? (int)$item['sortOrder'] : $index;

                if (!$model->save()) {
                    throw new \RuntimeException($this->firstModelError($model) ?: 'Unable to save calendar special date.');
                }
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            Yii::$app->response->statusCode = 422;
            return ['error' => $exception->getMessage()];
        }

        return $this->actionCalendarSpecialDates();
    }


    public function actionSettings()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        return ['sections' => AppSettings::all()];
    }


    public function actionSaveSettings()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $values = $payload['values'] ?? null;
        if (!is_array($values)) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Invalid settings payload.'];
        }

        [$section, $error] = AppSettings::saveSection((string)($payload['section'] ?? ''), $values, $admin);
        if ($error !== null) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $error];
        }

        return ['section' => $section];
    }


    /**
     * POST admin/test-sms { mobile, values: { provider, apiKey, otpTemplate } }
     * Sends a test OTP with the SMS settings as entered on screen (saved or not), so an admin can
     * check the API key and template name before saving. A blank apiKey uses the saved key.
     */
    public function actionTestSms()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $mobile = preg_replace('/\D+/', '', (string)($payload['mobile'] ?? ''));
        if (!preg_match('/^[0-9]{10}$/', $mobile)) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Enter a 10-digit mobile number.'];
        }

        $values = SmsProviderSettings::normalize(
            is_array($payload['values'] ?? null) ? $payload['values'] : [],
            SmsProviderSettings::get()
        );
        if ($values['provider'] !== '2factor') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Choose 2Factor.in to send a test OTP.'];
        }
        // Same checks as saving (key and template format), so nothing malformed reaches 2Factor.
        $invalid = SmsProviderSettings::validate($values);
        if ($invalid !== null) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $invalid];
        }
        if ($values['apiKey'] === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Enter the 2Factor API key.'];
        }

        $otp = (string)random_int(1000, 9999);
        $result = TwoFactorSms::sendOtp($values['apiKey'], $mobile, $otp, $values['otpTemplate']);
        $channel = $values['otpTemplate'] !== '' ? 'sms' : 'voice';

        if (!$result['ok']) {
            Yii::$app->response->statusCode = 422;
            return [
                'ok' => false,
                'error' => '2Factor did not accept the test: ' . ($result['details'] ?: ($result['error'] ?: 'HTTP ' . $result['httpStatus'])),
                'channel' => $channel,
                'providerDetails' => $result['details'],
            ];
        }

        return [
            'ok' => true,
            'channel' => $channel,
            'otp' => $otp,
            'message' => $channel === 'sms'
                ? "2Factor accepted the test. An SMS with code {$otp} should arrive on {$mobile} using template \"{$values['otpTemplate']}\"."
                : "2Factor accepted the test. {$mobile} should get a voice call reading code {$otp} (no template, so 2Factor calls instead of sending an SMS).",
        ];
    }


    /**
     * POST admin/test-ocr { values: { provider, claude: {apiKey, model}, openai: {apiKey, model} } }
     * Checks the selected provider's API key and model as entered on screen (saved or not), without
     * reading a photo, so it costs no tokens. A blank apiKey uses the saved key.
     */
    public function actionTestOcr()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $values = OcrSettings::normalize(
            is_array($payload['values'] ?? null) ? $payload['values'] : [],
            OcrSettings::get()
        );
        $invalid = OcrSettings::validate($values);
        if ($invalid !== null) {
            Yii::$app->response->statusCode = 422;
            return ['ok' => false, 'error' => $invalid];
        }

        $label = OcrSettings::PROVIDERS[$values['provider']];
        $model = $values[$values['provider']]['model'];
        $error = TimingBoardReader::provider($values)->testConnection();
        if ($error !== null) {
            Yii::$app->response->statusCode = 422;
            return ['ok' => false, 'error' => "{$label}: {$error}"];
        }

        return ['ok' => true, 'message' => "{$label} accepted the API key and model \"{$model}\" is available."];
    }


    public function actionSaveMenuConfig()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $sidebarMenu = $this->sanitizeMenuItems($payload['sidebarMenu'] ?? []);
        $shortcutMenu = $this->sanitizeMenuItems($payload['shortcutMenu'] ?? []);

        if ($sidebarMenu === null || $shortcutMenu === null) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Invalid menu configuration payload.'];
        }

        $data = [
            'sidebarMenu' => $sidebarMenu,
            'shortcutMenu' => $shortcutMenu,
            'updatedAt' => gmdate(DATE_ATOM),
            'updatedBy' => [
                'id' => (int)$admin->id,
                'name' => trim(($admin->firstname ?? '') . ' ' . ($admin->lastname ?? '')),
            ],
        ];

        $targetPath = Yii::getAlias(self::MENU_STORAGE_PATH);
        $targetDir = dirname($targetPath);
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        file_put_contents($targetPath, Json::encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $data;
    }
}
