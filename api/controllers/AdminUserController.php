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

class AdminUserController extends Controller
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


    public function actionUsers()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $customerRoleColumn = Customer::roleColumnName();
        $roleKeyColumn = CustomerType::roleColumnName();

        $page = max(1, (int)Yii::$app->request->get('page', 1));
        $perPage = max(1, min(100, (int)Yii::$app->request->get('perPage', 10)));
        $search = trim((string)Yii::$app->request->get('search', ''));
        $customerTypeId = (int)Yii::$app->request->get('customerTypeId', 0);
        $gender = trim((string)Yii::$app->request->get('gender', ''));
        $status = trim((string)Yii::$app->request->get('status', ''));
        $roleId = (int)Yii::$app->request->get('roleId', 0);

        $query = Customer::find()
            ->alias('customer')
            ->select([
                'customer.id',
                'customer.firstname',
                'customer.lastname',
                'customer.username',
                'customer.gender',
                'customer.email',
                'customer.phone',
                'customer.active',
                'customer.email_verified',
                'customer.mobile_verified',
                'customer.date_created',
                'customerRoleId' => 'customer.' . $customerRoleColumn,
                'customerTypeName' => 'customerType.name',
            ])
            ->leftJoin(
                CustomerType::tableName() . ' customerType',
                'customerType.' . $roleKeyColumn . ' = customer.' . $customerRoleColumn
            )
            ->andWhere(['customer.deleted' => 0]);

        if ($search !== '') {
            $query->andWhere([
                'or',
                ['like', 'customer.firstname', $search],
                ['like', 'customer.lastname', $search],
                ['like', 'customer.email', $search],
                ['like', 'customer.phone', $search],
                // CR-023: a full name ("First Last") also matches.
                ['like', new \yii\db\Expression("CONCAT_WS(' ', customer.firstname, customer.lastname)"), $search],
            ]);
        }

        if ($customerTypeId > 0) {
            $query->andWhere(['customer.' . $customerRoleColumn => $customerTypeId]);
        }

        if (in_array($gender, ['m', 'f'], true)) {
            $query->andWhere(['customer.gender' => $gender]);
        }

        if ($status === 'active') {
            $query->andWhere(['customer.active' => 1]);
        } elseif ($status === 'inactive') {
            $query->andWhere(['customer.active' => 0]);
        }

        if ($roleId > 0) {
            $query->andWhere(['customer.' . $customerRoleColumn => $roleId]);
        }

        $total = (clone $query)->count();
        $records = $query
            ->orderBy(['customer.id' => SORT_DESC])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->asArray()
            ->all();

        $roleMap = $this->buildUserRoleMap(array_column($records, 'id'));

        return [
            'items' => array_map(function (array $user) use ($roleMap): array {
                $userRoles = $roleMap[(int)$user['id']] ?? [];
                $roleLabels = array_map(static function (array $role): string {
                    return (string)($role['name'] ?? '');
                }, $userRoles);

                return [
                    'id' => (int)$user['id'],
                    'fullName' => trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? '')) ?: 'Unnamed user',
                    'firstName' => (string)($user['firstname'] ?? ''),
                    'lastName' => (string)($user['lastname'] ?? ''),
                    'email' => (string)($user['email'] ?? ''),
                    'phone' => (string)($user['phone'] ?? ''),
                    'createdAt' => (string)($user['date_created'] ?? ''),
                    'customerType' => (string)($user['customerTypeName'] ?? 'Unknown'),
                    'customerTypeId' => (int)($user['customerRoleId'] ?? 0),
                    'roleName' => (string)($user['customerTypeName'] ?? 'Unknown'),
                    'roleId' => (int)($user['customerRoleId'] ?? 0),
                    'gender' => (string)($user['gender'] ?? ''),
                    'statusLabel' => ((int)($user['active'] ?? 0) === 1 ? 'Active' : 'Inactive'),
                    'active' => ((int)($user['active'] ?? 0) === 1),
                    'emailVerified' => ((int)($user['email_verified'] ?? 0) === 1),
                    'mobileVerified' => ((int)($user['mobile_verified'] ?? 0) === 1),
                    'roles' => $userRoles,
                    'roleNames' => $roleLabels,
                    'displayRole' => $roleLabels ? implode(', ', $roleLabels) : (string)($user['customerTypeName'] ?? 'Unknown'),
                ];
            }, $records),
            'summary' => [
                'totalUsers' => (int)Customer::find()->where(['deleted' => 0])->count(),
                'activeUsers' => (int)Customer::find()->where(['active' => 1, 'deleted' => 0])->count(),
                'inactiveUsers' => (int)Customer::find()->where(['active' => 0, 'deleted' => 0])->count(),
                'adminUsers' => (int)Customer::find()->where([$customerRoleColumn => 1, 'deleted' => 0])->count(),
            ],
            'filterOptions' => [
                'customerTypes' => array_map(static function (CustomerType $type): array {
                    return [
                        'label' => (string)($type->name ?? 'Unknown'),
                        'value' => (int)$type->id_customer_type,
                    ];
                }, CustomerType::find()->orderBy(['name' => SORT_ASC])->all()),
                'roles' => array_map([$this, 'serializeRoleOption'], CustomerType::find()->where(['status' => 1])->orderBy(['name' => SORT_ASC])->all()),
                'genders' => [
                    ['label' => 'Male', 'value' => 'm'],
                    ['label' => 'Female', 'value' => 'f'],
                ],
                'statuses' => [
                    ['label' => 'Active', 'value' => 'active'],
                    ['label' => 'Inactive', 'value' => 'inactive'],
                ],
            ],
            'pagination' => [
                'page' => $page,
                'perPage' => $perPage,
                'total' => (int)$total,
                'totalPages' => max(1, (int)ceil(((int)$total) / $perPage)),
            ],
        ];
    }


    public function actionUserDetail()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $customerRoleColumn = Customer::roleColumnName();

        $id = (int)Yii::$app->request->get('id', 0);
        $user = Customer::find()
            ->select(['*', 'customerRoleId' => $customerRoleColumn])
            ->where(['id' => $id, 'deleted' => 0])
            ->asArray()
            ->one();

        if (!$user) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'User not found.'];
        }

        return [
            'id' => (int)$user['id'],
            'firstname' => (string)($user['firstname'] ?? ''),
            'lastname' => (string)($user['lastname'] ?? ''),
            'username' => (string)($user['username'] ?? ''),
            'gender' => (string)($user['gender'] ?? 'm'),
            'email' => (string)($user['email'] ?? ''),
            'phone' => (string)($user['phone'] ?? ''),
            'password' => '',
            'roleId' => (int)($user['customerRoleId'] ?? 3),
            'id_customer_type' => (int)($user['customerRoleId'] ?? 3),
            'id_user_role' => (int)($user['customerRoleId'] ?? 3),
            'designation' => (string)($user['designation'] ?? ''),
            'occupation' => (string)($user['occupation'] ?? ''),
            'company_name' => (string)($user['company_name'] ?? ''),
            'college_name' => (string)($user['college_name'] ?? ''),
            'address' => (string)($user['address'] ?? ''),
            'street' => (string)($user['street'] ?? ''),
            'landmark' => (string)($user['landmark'] ?? ''),
            'masjid' => (string)($user['masjid'] ?? ''),
            'pincode' => (string)($user['pincode'] ?? ''),
            'notes' => (string)($user['notes'] ?? ''),
            'active' => ((int)($user['active'] ?? 0) === 1),
            'mobile_verified' => ((int)($user['mobile_verified'] ?? 0) === 1),
            'email_verified' => ((int)($user['email_verified'] ?? 0) === 1),
            'offline_access' => ((int)($user['offline_access'] ?? 0) === 1),
            'email_notification' => ((int)($user['email_notification'] ?? 0) === 1),
            'createdAt' => (string)($user['date_created'] ?? ''),
            'updatedAt' => (string)($user['date_updated'] ?? ''),
            'roleId' => (int)($user['customerRoleId'] ?? 0),
            'roleIds' => (int)($user['customerRoleId'] ?? 0) > 0 ? [(int)$user['customerRoleId']] : [],
            'roles' => $this->buildUserRoleMap([(int)$user['id']])[(int)$user['id']] ?? [],
            'roleOptions' => array_map([$this, 'serializeRoleOption'], CustomerType::find()->where(['status' => 1])->orderBy(['name' => SORT_ASC])->all()),
        ];
    }


    public function actionSaveUser()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $userId = (int)($payload['id'] ?? 0);
        $isNew = $userId <= 0;

        $user = $isNew
            ? new Customer()
            : Customer::find()->where(['id' => $userId, 'deleted' => 0])->one();

        if (!$user) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'User not found.'];
        }

        $user->firstname = trim((string)($payload['firstname'] ?? ''));
        $user->lastname = trim((string)($payload['lastname'] ?? ''));
        $user->username = trim((string)($payload['username'] ?? '')) ?: trim((string)($payload['phone'] ?? ''));
        $user->gender = trim((string)($payload['gender'] ?? 'm')) ?: 'm';
        $user->email = $this->normalizeNullableString($payload['email']) ?? '';
        $user->phone = trim((string)($payload['phone'] ?? ''));
        $roleId = (int)($payload['roleId'] ?? 0);
        if ($roleId <= 0) {
            $roleIds = array_values(array_unique(array_filter(array_map('intval', (array)($payload['roleIds'] ?? [])))));
            $roleId = $roleIds[0] ?? (int)($payload['id_user_role'] ?? $payload['id_customer_type'] ?? 3);
        }
        $user->id_customer_type = $roleId > 0 ? $roleId : 3;
        $user->designation = (string)($payload['designation'] ?? '');
        $user->occupation = (string)($payload['occupation'] ?? '');
        $user->company_name = (string)($payload['company_name'] ?? '');
        $user->college_name = (string)($payload['college_name'] ?? '');
        $user->address = (string)($payload['address'] ?? '');
        $user->street = (string)($payload['street'] ?? '');
        $user->landmark = (string)($payload['landmark'] ?? '');
        $user->masjid = (string)($payload['masjid'] ?? '');
        $user->pincode = (string)($payload['pincode'] ?? '');
        $user->notes = (string)($payload['notes'] ?? '');
        $user->active = !empty($payload['active']) ? 1 : 0;
        $user->mobile_verified = !empty($payload['mobile_verified']) ? 1 : 0;
        $user->email_verified = !empty($payload['email_verified']) ? 1 : 0;
        $user->offline_access = !empty($payload['offline_access']) ? 1 : 0;
        $user->email_notification = !empty($payload['email_notification']) ? 1 : 0;

        $password = trim((string)($payload['password'] ?? ''));
        if ($isNew && $password === '') {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Password is required for new users.'];
        }

        if (!$isNew && $password === '') {
            $user->password = $user->getOldAttribute('password');
        } elseif (!$isNew) {
            $user->password = Yii::$app->security->generatePasswordHash($password);
        } else {
            $user->password = $password;
        }

        if (!$user->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($user) ?: 'Unable to save user.'];
        }

        return $this->actionUserDetailForId((int)$user->id);
    }


    public function actionDeleteUser()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        if ($id <= 0) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'User id is required.'];
        }

        if ((int)$admin->id === $id) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'You cannot delete your own admin account.'];
        }

        $customer = Customer::find()->where(['id' => $id, 'deleted' => 0])->one();
        if (!$customer) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'User not found.'];
        }

        $customer->deleted = 1;
        $customer->active = 0;
        if (!$customer->save(false, ['deleted', 'active', 'date_updated'])) {
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Failed to delete user.'];
        }

        return ['message' => 'User deleted successfully.'];
    }


    public function actionBulkDeleteUsers()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $ids = Yii::$app->request->post('ids', Yii::$app->request->getBodyParam('ids', []));
        if (!is_array($ids) || !$ids) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'At least one user id is required.'];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $id): bool {
            return $id > 0;
        })));

        if (!$ids) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'At least one valid user id is required.'];
        }

        if (in_array((int)$admin->id, $ids, true)) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'You cannot delete your own admin account.'];
        }

        $customers = Customer::find()
            ->where(['id' => $ids, 'deleted' => 0])
            ->all();

        if (!$customers) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'No users found for deletion.'];
        }

        $deletedCount = 0;
        foreach ($customers as $customer) {
            $customer->deleted = 1;
            $customer->active = 0;

            if (!$customer->save(false, ['deleted', 'active', 'date_updated'])) {
                Yii::$app->response->statusCode = 500;
                return ['error' => 'Failed to delete selected users.'];
            }

            $deletedCount++;
        }

        return [
            'message' => $deletedCount === 1
                ? '1 user deleted successfully.'
                : $deletedCount . ' users deleted successfully.',
            'deletedCount' => $deletedCount,
        ];
    }


    public function actionRoles()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $roles = CustomerType::find()->orderBy(['name' => SORT_ASC])->all();
        $permissions = Permission::find()->where(['status' => 1])->orderBy(['name' => SORT_ASC])->all();
        $rolePermissionMap = $this->buildRolePermissionMap(array_map(static function (CustomerType $role): int {
            return (int)$role->id_customer_type;
        }, $roles));
        $roleUserMap = $this->buildRoleUserPreviewMap(array_map(static function (CustomerType $role): int {
            return (int)$role->id_customer_type;
        }, $roles));

        return [
            'items' => array_map(function (CustomerType $role) use ($rolePermissionMap, $roleUserMap): array {
                $roleId = (int)$role->id_customer_type;
                $assignedUsers = $roleUserMap[$roleId] ?? [];
                $assignedPermissions = $rolePermissionMap[$roleId] ?? [];

                return [
                    'id' => $roleId,
                    'name' => (string)$role->name,
                    'code' => (string)($role->code ?: BackofficeAccess::normalizeRoleName((string)$role->name)),
                    'description' => (string)($role->description ?? ''),
                    'status' => ((int)$role->status) === 1,
                    'isSystem' => ((int)($role->is_system ?? 0)) === 1,
                    'userCount' => count($assignedUsers),
                    'permissionCount' => count($assignedPermissions),
                    'users' => $assignedUsers,
                    'permissions' => $assignedPermissions,
                ];
            }, $roles),
            'permissionOptions' => array_map([$this, 'serializePermissionOption'], $permissions),
        ];
    }


    public function actionSaveRole()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $roleId = (int)($payload['id'] ?? 0);
        $roleKeyColumn = CustomerType::roleColumnName();
        $roleForeignKeyColumn = CustomerTypePermission::roleForeignKeyColumnName();
        $role = $roleId > 0 ? CustomerType::findOne([$roleKeyColumn => $roleId]) : new CustomerType();
        if (!$role) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Role not found.'];
        }

        $role->name = trim((string)($payload['name'] ?? ''));
        $role->code = BackofficeAccess::normalizeRoleName((string)($payload['code'] ?? $payload['name'] ?? ''));
        $role->description = trim((string)($payload['description'] ?? ''));
        $role->status = !empty($payload['status']) ? 1 : 0;
        if ($role->isNewRecord) {
            $role->is_system = 0;
        }

        if (!$role->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($role) ?: 'Unable to save role.'];
        }

        $permissionIds = array_values(array_unique(array_filter(array_map('intval', (array)($payload['permissionIds'] ?? [])))));
        CustomerTypePermission::deleteAll([$roleForeignKeyColumn => (int)$role->id_customer_type]);
        foreach ($permissionIds as $permissionId) {
            $rolePermission = new CustomerTypePermission();
            $rolePermission->setRoleId((int)$role->id_customer_type);
            $rolePermission->permission_id = $permissionId;
            $rolePermission->save(false);
        }

        return $this->actionRoles();
    }


    public function actionDeleteRole()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        $roleKeyColumn = CustomerType::roleColumnName();
        $roleForeignKeyColumn = CustomerTypePermission::roleForeignKeyColumnName();
        $customerRoleColumn = Customer::roleColumnName();
        $role = CustomerType::findOne([$roleKeyColumn => $id]);
        if (!$role) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Role not found.'];
        }

        if ((int)$role->is_system === 1) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'System roles cannot be deleted.'];
        }

        if (Customer::find()->where([$customerRoleColumn => $id, 'deleted' => 0])->exists()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'This role is still assigned to users. Reassign them before deleting the role.'];
        }

        CustomerTypePermission::deleteAll([$roleForeignKeyColumn => $id]);
        $role->delete();
        return ['message' => 'Role deleted successfully.'];
    }


    public function actionPermissions()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $permissions = Permission::find()->orderBy(['name' => SORT_ASC])->all();
        $permissionRoleMap = $this->buildPermissionRoleMap(array_map(static function (Permission $permission): int {
            return (int)$permission->id;
        }, $permissions));

        return [
            'items' => array_map(function (Permission $permission) use ($permissionRoleMap): array {
                return [
                    'id' => (int)$permission->id,
                    'name' => (string)$permission->name,
                    'code' => (string)$permission->code,
                    'groupKey' => (string)($permission->group_key ?? ''),
                    'description' => (string)($permission->description ?? ''),
                    'status' => ((int)$permission->status) === 1,
                    'isSystem' => ((int)$permission->is_system) === 1,
                    'createdAt' => (string)($permission->created_at ?? ''),
                'assignedRoles' => $permissionRoleMap[(int)$permission->id] ?? [],
                ];
            }, $permissions),
        ];
    }


    public function actionSavePermission()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $payload = Yii::$app->request->getBodyParams();
        $permissionId = (int)($payload['id'] ?? 0);
        $permission = $permissionId > 0 ? Permission::findOne(['id' => $permissionId]) : new Permission();
        if (!$permission) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Permission not found.'];
        }

        $permission->name = trim((string)($payload['name'] ?? ''));
        $permission->code = trim((string)($payload['code'] ?? '')) ?: strtolower(str_replace(' ', '.', trim((string)($payload['name'] ?? ''))));
        $permission->group_key = trim((string)($payload['groupKey'] ?? ''));
        $permission->description = trim((string)($payload['description'] ?? ''));
        $permission->status = !empty($payload['status']) ? 1 : 0;

        if (!$permission->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($permission) ?: 'Unable to save permission.'];
        }

        return $this->actionPermissions();
    }


    public function actionDeletePermission()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $id = (int)(Yii::$app->request->post('id', Yii::$app->request->getBodyParam('id', 0)));
        $permission = Permission::findOne(['id' => $id]);
        if (!$permission) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Permission not found.'];
        }

        if ((int)$permission->is_system === 1) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'System permissions cannot be deleted.'];
        }

        $permission->delete();
        return ['message' => 'Permission deleted successfully.'];
    }


    private function actionUserDetailForId(int $id): array
    {
        $_GET['id'] = $id;
        return $this->actionUserDetail();
    }
}
