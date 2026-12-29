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

class AdminContentController extends Controller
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


    public function actionNotifications()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        return $this->buildNotificationAdminResponse();
    }


    public function actionEmails()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $page = max(1, (int)Yii::$app->request->get('page', 1));
        $perPage = max(1, min(100, (int)Yii::$app->request->get('perPage', 10)));
        $search = trim((string)Yii::$app->request->get('search', ''));
        $templateId = (int)Yii::$app->request->get('templateId', 0);

        $query = Email::find()
            ->alias('email')
            ->select([
                'email.id_email',
                'email.name',
                'email.id_email_template',
                'email.email_content',
                'email.from_name',
                'email.from_email',
                'email.subject',
                'email.cc_email',
                'email.created_at',
                'email.updated_at',
                'templateTitle' => 'template.title',
            ])
            ->leftJoin(EmailTemplates::tableName() . ' template', 'template.id_email_template = email.id_email_template');

        if ($search !== '') {
            $query->andWhere([
                'or',
                ['like', 'email.name', $search],
                ['like', 'email.subject', $search],
                ['like', 'email.from_email', $search],
                ['like', 'email.cc_email', $search],
                ['like', 'email.email_content', $search],
            ]);
        }

        if ($templateId > 0) {
            $query->andWhere(['email.id_email_template' => $templateId]);
        }

        $total = (int)(clone $query)->count();
        $records = $query
            ->orderBy(['email.id_email' => SORT_DESC])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->asArray()
            ->all();

        return [
            'items' => array_map([$this, 'serializeEmailListItem'], $records),
            'summary' => $this->buildEmailSummary(),
            'filterOptions' => [
                'templates' => $this->buildEmailTemplateOptions(),
            ],
            'pagination' => [
                'page' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }


    public function actionEmailDetail()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)Yii::$app->request->get('id', 0);
        $model = Email::findOne(['id_email' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Email record not found.'];
        }

        return $this->serializeEmailDetail($model);
    }


    public function actionSaveEmail()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $id = (int)($payload['id'] ?? 0);
        $model = $id > 0 ? Email::findOne(['id_email' => $id]) : new Email();

        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Email record not found.'];
        }

        $model->name = $this->normalizeNullableString($payload['name'] ?? null);
        $model->id_email_template = $this->normalizeNullableInt($payload['id_email_template'] ?? null);
        $model->from_name = $this->normalizeNullableString($payload['from_name'] ?? null);
        $model->from_email = $this->normalizeNullableString($payload['from_email'] ?? null);
        $model->subject = $this->normalizeNullableString($payload['subject'] ?? null);
        $model->cc_email = $this->normalizeNullableString($payload['cc_email'] ?? null);
        $model->email_content = trim((string)($payload['email_content'] ?? ''));

        if ($model->email_content === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Email content is required.'];
        }

        if ($model->isNewRecord) {
            $model->create_by = (int)$admin->id;
            $model->created_at = date('Y-m-d H:i:s');
        }
        $model->updated_by = (int)$admin->id;

        if (!$model->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($model) ?: 'Unable to save email record.'];
        }

        return $this->actionEmailDetailForId((int)$model->id_email);
    }


    public function actionDeleteEmail()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        if ($id <= 0) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Email id is required.'];
        }

        $model = Email::findOne(['id_email' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Email record not found.'];
        }

        if (!$model->delete()) {
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Unable to delete email record.'];
        }

        return ['message' => 'Email deleted successfully.'];
    }


    public function actionBulkDeleteEmails()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $ids = Yii::$app->request->post('ids', Yii::$app->request->getBodyParam('ids', []));
        if (!is_array($ids) || !$ids) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'At least one email id is required.'];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'At least one valid email id is required.'];
        }

        $deletedCount = (int)Email::deleteAll(['id_email' => $ids]);

        return [
            'message' => 'Selected emails deleted successfully.',
            'deletedCount' => $deletedCount,
        ];
    }


    public function actionEmailTemplates()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $page = max(1, (int)Yii::$app->request->get('page', 1));
        $perPage = max(1, min(100, (int)Yii::$app->request->get('perPage', 10)));
        $search = trim((string)Yii::$app->request->get('search', ''));

        $query = EmailTemplates::find()->alias('template');
        if ($search !== '') {
            $query->andWhere([
                'or',
                ['like', 'template.title', $search],
                ['like', 'template.email_template', $search],
            ]);
        }

        $total = (int)(clone $query)->count();
        $records = $query
            ->orderBy(['template.id_email_template' => SORT_DESC])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->all();

        return [
            'items' => array_map([$this, 'serializeEmailTemplateForAdmin'], $records),
            'summary' => $this->buildEmailTemplateSummary(),
            'pagination' => [
                'page' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }


    public function actionLanguages()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $page = max(1, (int)Yii::$app->request->get('page', 1));
        $perPage = max(1, min(100, (int)Yii::$app->request->get('perPage', 10)));
        $search = trim((string)Yii::$app->request->get('search', ''));

        $query = Language::find()->alias('language');
        if ($search !== '') {
            $query->andWhere([
                'or',
                ['like', 'language.name', $search],
                ['like', 'language.native_name', $search],
                ['like', 'language.code', $search],
            ]);
        }

        $total = (int)(clone $query)->count();
        $records = $query
            ->orderBy(['language.sort_order' => SORT_ASC, 'language.id_language' => SORT_ASC])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->all();

        return [
            'items' => array_map([$this, 'serializeLanguageForAdmin'], $records),
            'summary' => $this->buildLanguageSummary(),
            'pagination' => [
                'page' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }


    public function actionLanguageDetail()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)Yii::$app->request->get('id', 0);
        $model = Language::findOne(['id_language' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Language not found.'];
        }

        return $this->serializeLanguageForAdmin($model);
    }


    public function actionSaveLanguage()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $id = (int)($payload['id'] ?? 0);
        $model = $id > 0 ? Language::findOne(['id_language' => $id]) : new Language();

        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Language not found.'];
        }

        $isNewRecord = $model->getIsNewRecord();
        $name = trim((string)($payload['name'] ?? ''));
        $code = strtolower(trim((string)($payload['code'] ?? '')));

        if ($name === '' || $code === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Language name and code are required.'];
        }

        $duplicateQuery = Language::find()->where(['code' => $code]);
        if (!$isNewRecord) {
            $duplicateQuery->andWhere(['<>', 'id_language', (int)$model->id_language]);
        }
        if ($duplicateQuery->exists()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Language code must be unique.'];
        }

        if ($isNewRecord) {
            $maxId = (int)Language::find()->max('id_language');
            $model->id_language = $maxId + 1;
            $model->created_at = date('Y-m-d H:i:s');
        }

        $model->name = $name;
        $model->native_name = $this->normalizeNullableString($payload['native_name'] ?? null);
        $model->code = $code;
        $model->status = !empty($payload['status']) || $code === Language::FALLBACK_CODE ? 1 : 0;
        if (array_key_exists('is_rtl', $payload)) {
            $model->is_rtl = !empty($payload['is_rtl']) ? 1 : 0;
        }
        $model->sort_order = isset($payload['sort_order']) ? (int)$payload['sort_order'] : (int)$model->id_language;
        $model->updated_at = date('Y-m-d H:i:s');

        if (!$model->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($model) ?: 'Unable to save language.'];
        }

        return $this->actionLanguageDetailForId((int)$model->id_language);
    }


    public function actionToggleLanguageStatus()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        if ($id <= 0) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Language id is required.'];
        }

        $model = Language::findOne(['id_language' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Language not found.'];
        }

        if ((string)$model->code === Language::FALLBACK_CODE) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'English is the app\'s fallback language and can\'t be disabled.'];
        }

        $model->status = (int)$model->status === 1 ? 0 : 1;
        $model->updated_at = date('Y-m-d H:i:s');

        if (!$model->save(false, ['status', 'updated_at'])) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Unable to update language status.'];
        }

        return [
            'message' => sprintf('Language %s successfully.', (int)$model->status === 1 ? 'enabled' : 'disabled'),
            'item' => $this->serializeLanguageForAdmin($model),
        ];
    }


    public function actionDeleteLanguage()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        if ($id <= 0) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Language id is required.'];
        }

        $model = Language::findOne(['id_language' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Language not found.'];
        }

        if ((string)$model->code === Language::FALLBACK_CODE) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'English is the app\'s fallback language and can\'t be deleted.'];
        }

        if ($model->delete() === false) {
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Unable to delete language.'];
        }

        return ['message' => 'Language deleted successfully.'];
    }


    public function actionEmailTemplateDetail()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)Yii::$app->request->get('id', 0);
        $model = EmailTemplates::findOne(['id_email_template' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Email template not found.'];
        }

        return $this->serializeEmailTemplateForAdmin($model);
    }


    public function actionSaveEmailTemplate()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $id = (int)($payload['id'] ?? 0);
        $model = $id > 0 ? EmailTemplates::findOne(['id_email_template' => $id]) : new EmailTemplates();

        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Email template not found.'];
        }

        $model->title = $this->normalizeNullableString($payload['title'] ?? null);
        $model->email_template = trim((string)($payload['email_template'] ?? ''));

        if ($model->title === null || $model->title === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Template title is required.'];
        }

        if ($model->email_template === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Template markup is required.'];
        }

        if ($model->isNewRecord) {
            $model->create_by = (int)$admin->id;
            $model->created_at = date('Y-m-d H:i:s');
        }
        $model->updated_by = (int)$admin->id;

        if (!$model->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($model) ?: 'Unable to save email template.'];
        }

        return $this->actionEmailTemplateDetailForId((int)$model->id_email_template);
    }


    public function actionDeleteEmailTemplate()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        if ($id <= 0) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Email template id is required.'];
        }

        $model = EmailTemplates::findOne(['id_email_template' => $id]);
        if (!$model) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Email template not found.'];
        }

        if (Email::find()->where(['id_email_template' => $id])->exists()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'This template is assigned to one or more email records. Reassign them before deleting the template.'];
        }

        if (!$model->delete()) {
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Unable to delete email template.'];
        }

        return ['message' => 'Email template deleted successfully.'];
    }


    public function actionBulkDeleteEmailTemplates()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $ids = Yii::$app->request->post('ids', Yii::$app->request->getBodyParam('ids', []));
        if (!is_array($ids) || !$ids) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'At least one template id is required.'];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'At least one valid template id is required.'];
        }

        $linkedTemplateIds = (new Query())
            ->select(['id_email_template'])
            ->from(Email::tableName())
            ->where(['id_email_template' => $ids])
            ->andWhere(['not', ['id_email_template' => null]])
            ->column();

        if ($linkedTemplateIds) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'One or more selected templates are still used by email records.'];
        }

        $deletedCount = (int)EmailTemplates::deleteAll(['id_email_template' => $ids]);

        return [
            'message' => 'Selected email templates deleted successfully.',
            'deletedCount' => $deletedCount,
        ];
    }


    public function actionSaveNotification()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $model = $this->loadNotificationBroadcastModel($payload, false);
        if (!$model instanceof NotificationBroadcast) {
            return $model;
        }

        $model->title = trim((string)($payload['title'] ?? ''));
        $model->message = trim((string)($payload['message'] ?? ''));
        $model->audience = $this->normalizeNullableString($payload['audience'] ?? 'all') ?? 'all';
        $model->is_published = 0;
        if ($model->getIsNewRecord()) {
            $model->created_by_customer_id = (int)$admin->id;
        }

        if (!$model->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($model) ?: 'Unable to save notification.'];
        }

        return $this->buildNotificationAdminResponse((int)$model->id);
    }


    public function actionPublishNotification()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $model = $this->loadNotificationBroadcastModel($payload, true);
        if (!$model instanceof NotificationBroadcast) {
            return $model;
        }

        $model->title = trim((string)($payload['title'] ?? ''));
        $model->message = trim((string)($payload['message'] ?? ''));
        $model->audience = $this->normalizeNullableString($payload['audience'] ?? 'all') ?? 'all';
        $model->is_published = 1;
        $model->published_at = date('Y-m-d H:i:s');
        $model->published_by_customer_id = (int)$admin->id;
        if ($model->getIsNewRecord()) {
            $model->created_by_customer_id = (int)$admin->id;
        }

        if (!$model->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($model) ?: 'Unable to publish notification.'];
        }

        $dispatch = $this->dispatchPublishedNotification($model);

        return array_merge(
            $this->buildNotificationAdminResponse((int)$model->id),
            ['publishDispatch' => $dispatch]
        );
    }


    /**
     * NF-013: POST — sends a test push to the signed-in admin's own devices, so the setup can be
     * checked without notifying every user.
     */
    public function actionSendTestNotification()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        $payload = Yii::$app->request->getBodyParams();
        $title = trim((string)($payload['title'] ?? '')) ?: 'SalahTime test notification';
        $message = trim((string)($payload['message'] ?? '')) ?: 'If you can read this, push notifications work on this phone.';
        $result = PushSender::toCustomerResult((int)$admin->id, mb_substr($title, 0, 120), mb_substr($message, 0, 500), ['type' => 'test']);
        $result['success'] = $result['sent'] > 0;
        return $result;
    }


    /**
     * NF-013: GET (public) — published announcements, newest first, for the app's Notifications
     * screen (also for users who turned push notifications off).
     */
    public function actionPublicNotifications()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $rows = NotificationBroadcast::find()
            ->select(['id', 'title', 'message', 'published_at'])
            ->where(['is_published' => 1])
            ->orderBy(['published_at' => SORT_DESC, 'id' => SORT_DESC])
            ->limit(50)
            ->asArray()
            ->all();
        return ['list' => array_map(static function (array $row): array {
            return [
                'id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'message' => (string)$row['message'],
                'publishedAt' => $row['published_at'],
            ];
        }, $rows)];
    }


    public function actionRegisterPushSubscription()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $payload = Yii::$app->request->getBodyParams();
        $installId = trim((string)($payload['installId'] ?? ''));
        if ($installId === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Install id is required.'];
        }

        $subscription = PushSubscription::findOne(['install_id' => $installId]) ?? new PushSubscription();
        $subscription->install_id = $installId;
        $subscription->customer_id = $this->resolveOptionalAuthorizedCustomerId();
        $subscription->platform = $this->normalizeNullableString($payload['platform'] ?? null);
        $subscription->push_token = $this->normalizeNullableString($payload['pushToken'] ?? null);
        $subscription->notifications_enabled = !empty($payload['notificationsEnabled']) ? 1 : 0;
        $subscription->app_version = $this->normalizeNullableString($payload['appVersion'] ?? null);
        $subscription->last_seen_at = date('Y-m-d H:i:s');

        // NF-013: validate what an unauthenticated device may store.
        if (mb_strlen($installId) > 191 || !in_array($subscription->platform, [null, 'android', 'ios', 'web'], true)
            || ($subscription->push_token !== null && (strlen($subscription->push_token) > 500 || !preg_match('/^[A-Za-z0-9_:\-]+$/', $subscription->push_token)))) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Invalid device registration.'];
        }
        $previousToken = $subscription->getOldAttribute('push_token');

        if (!$subscription->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($subscription) ?: 'Unable to register device.'];
        }

        // Announcements go to the topic "all-users": add this device, or take it off when notifications are off.
        $topic = ['ok' => true];
        if ($subscription->push_token && $subscription->notifications_enabled) {
            $topic = FcmClient::subscribeToTopic([$subscription->push_token]);
        } elseif ($previousToken) {
            $topic = FcmClient::unsubscribeFromTopic([$previousToken]);
        }

        return [
            'success' => true,
            'subscriptionId' => (int)$subscription->id,
            'topicSubscribed' => (bool)$topic['ok'],
        ];
    }


    private function actionEmailDetailForId(int $id): array
    {
        $_GET['id'] = $id;
        return $this->actionEmailDetail();
    }


    private function actionEmailTemplateDetailForId(int $id): array
    {
        $_GET['id'] = $id;
        return $this->actionEmailTemplateDetail();
    }


    private function actionLanguageDetailForId(int $id): array
    {
        $_GET['id'] = $id;
        return $this->actionLanguageDetail();
    }
}
