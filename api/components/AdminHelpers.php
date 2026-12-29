<?php

namespace app\components;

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

/** Helpers shared by the controllers split from AdminController (CR-040). */
trait AdminHelpers
{

    /**
     * Real figures for the dashboard cards (registrations by month, roles, cities, support queries, subscribers).
     */
    private function buildDashboardInsights(Customer $admin): array
    {
        $customerTable = Customer::tableName();
        $now = new \DateTimeImmutable('now');
        $currentYear = (int)$now->format('Y');
        $currentMonth = (int)$now->format('n');

        $monthlyRows = (new Query())
            ->select([
                'y' => new Expression('YEAR(date_created)'),
                'm' => new Expression('MONTH(date_created)'),
                'total' => new Expression('COUNT(*)'),
            ])
            ->from($customerTable)
            ->where(['deleted' => 0])
            ->andWhere(['>=', 'date_created', ($currentYear - 1) . '-01-01 00:00:00'])
            ->groupBy([new Expression('YEAR(date_created)'), new Expression('MONTH(date_created)')])
            ->all();
        $byYearMonth = [];
        foreach ($monthlyRows as $row) {
            $byYearMonth[(int)$row['y']][(int)$row['m']] = (int)$row['total'];
        }
        $months = [];
        $ytdCurrent = 0;
        $ytdPrevious = 0;
        for ($m = 1; $m <= 12; $m++) {
            $current = $m <= $currentMonth ? ($byYearMonth[$currentYear][$m] ?? 0) : null;
            $previous = $byYearMonth[$currentYear - 1][$m] ?? 0;
            if ($m <= $currentMonth) {
                $ytdCurrent += (int)$current;
                $ytdPrevious += $previous;
            }
            $months[] = [
                'label' => date('M', mktime(0, 0, 0, $m, 1)),
                'current' => $current,
                'previous' => $previous,
            ];
        }

        $countSince = function (string $since) use ($customerTable): int {
            return (int)(new Query())->from($customerTable)
                ->where(['deleted' => 0])->andWhere(['>=', 'date_created', $since])->count();
        };
        $thisMonthStart = $now->modify('first day of this month')->format('Y-m-d 00:00:00');
        $lastMonthStart = $now->modify('first day of last month')->format('Y-m-d 00:00:00');
        $usersThisMonth = $countSince($thisMonthStart);
        $usersLastMonth = (int)(new Query())->from($customerTable)
            ->where(['deleted' => 0])
            ->andWhere(['>=', 'date_created', $lastMonthStart])
            ->andWhere(['<', 'date_created', $thisMonthStart])
            ->count();

        $verification = (new Query())
            ->select([
                'email' => new Expression('SUM(CASE WHEN email_verified = 1 THEN 1 ELSE 0 END)'),
                'mobile' => new Expression('SUM(CASE WHEN mobile_verified = 1 THEN 1 ELSE 0 END)'),
            ])
            ->from($customerTable)
            ->where(['deleted' => 0])
            ->one();

        $usersByRole = (new Query())
            ->select([
                'label' => new Expression("COALESCE(role.name, 'No role')"),
                'count' => new Expression('COUNT(*)'),
            ])
            ->from($customerTable . ' customer')
            ->leftJoin('{{%role}} role', 'role.id = customer.id_role')
            ->where(['customer.deleted' => 0])
            ->groupBy(new Expression("COALESCE(role.name, 'No role')"))
            ->orderBy(['count' => SORT_DESC])
            ->all();

        $masjidsByCity = (new Query())
            ->select([
                'label' => new Expression("COALESCE(NULLIF(TRIM(city), ''), 'Not set')"),
                'country' => new Expression("MAX(country)"),
                'count' => new Expression('COUNT(*)'),
                'active' => new Expression('SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END)'),
            ])
            ->from(Masjid::tableName())
            ->groupBy(new Expression("COALESCE(NULLIF(TRIM(city), ''), 'Not set')"))
            ->orderBy(['count' => SORT_DESC])
            ->limit(6)
            ->all();

        $db = Yii::$app->db;
        $tableCount = function (string $table, array $where = []) use ($db): ?int {
            if ($db->getTableSchema($table, true) === null) {
                return null;
            }
            return (int)(new Query())->from($table)->where($where)->count('*', $db);
        };

        $activeVersion = AppVersion::find()->where(['is_active' => 1])->orderBy(['version_code' => SORT_DESC])->one();
        $support = BackofficeAccess::userHasAnyRole($admin, ['administrator', 'manager', 'support'])
            ? $this->buildSupportInsights()
            : null;

        return [
            'registrations' => [
                'currentYear' => $currentYear,
                'previousYear' => $currentYear - 1,
                'months' => $months,
                'ytdCurrent' => $ytdCurrent,
                'ytdPrevious' => $ytdPrevious,
                'growthPercent' => $ytdPrevious > 0 ? (int)round((($ytdCurrent - $ytdPrevious) / $ytdPrevious) * 100) : null,
            ],
            'users' => [
                'thisMonth' => $usersThisMonth,
                'lastMonth' => $usersLastMonth,
                'thisWeek' => $countSince($now->modify('-6 days')->format('Y-m-d 00:00:00')),
                'today' => $countSince($now->format('Y-m-d 00:00:00')),
                'emailVerified' => (int)($verification['email'] ?? 0),
                'mobileVerified' => (int)($verification['mobile'] ?? 0),
            ],
            'usersByRole' => array_map([$this, 'normalizeBreakdown'], $usersByRole),
            'masjidsByCity' => array_map(static function (array $row): array {
                return [
                    'label' => (string)$row['label'],
                    'country' => (string)($row['country'] ?? ''),
                    'count' => (int)$row['count'],
                    'active' => (int)$row['active'],
                ];
            }, $masjidsByCity),
            'subscribers' => [
                'push' => $tableCount('{{%push_subscription}}', ['notifications_enabled' => 1]),
                'sehri' => $tableCount('{{%ramadan_sehri_subscription}}'),
            ],
            'appVersion' => $activeVersion ? [
                'id' => (int)$activeVersion->id_app_version,
                'version' => (string)$activeVersion->version,
                'versionCode' => $activeVersion->version_code !== null ? (int)$activeVersion->version_code : null,
                'releaseDate' => $activeVersion->release_date,
                'mandatory' => (bool)$activeVersion->mandatory,
            ] : null,
            // Dashboard cards act on these directly (make a newer build live, switch languages on/off).
            'appVersionNext' => $this->buildNextAppVersion($activeVersion),
            'appAdoption' => $this->buildAppAdoption($activeVersion),
            'languages' => array_map(static function (Language $language): array {
                return [
                    'id' => (int)$language->id_language,
                    'name' => (string)$language->name,
                    'nativeName' => (string)$language->native_name,
                    'code' => (string)$language->code,
                    'isRtl' => (bool)$language->is_rtl,
                    'active' => (int)$language->status === 1,
                    'isFallback' => (string)$language->code === Language::FALLBACK_CODE,
                ];
            }, Language::find()->orderBy(['sort_order' => SORT_ASC, 'name' => SORT_ASC])->all()),
            'support' => $support,
            'activity' => $this->buildRecentActivity($support !== null),
        ];
    }


    /** Newest saved build above the live one that is not live yet, so it can be made live from the dashboard. */
    private function buildNextAppVersion(?AppVersion $live): ?array
    {
        $query = AppVersion::find()->where(['is_active' => 0])->orderBy(['version_code' => SORT_DESC, 'id_app_version' => SORT_DESC]);
        if ($live && $live->version_code !== null) {
            $query->andWhere(['>', 'version_code', (int)$live->version_code]);
        }
        $next = $query->one();
        return $next ? [
            'id' => (int)$next->id_app_version,
            'version' => (string)$next->version,
            'versionCode' => $next->version_code !== null ? (int)$next->version_code : null,
            'releaseDate' => $next->release_date,
            'mandatory' => (bool)$next->mandatory,
        ] : null;
    }


    /**
     * Which app versions active devices run (devices seen in the last 30 days, from push registration),
     * so the admin can see how many still need to update.
     */
    private function buildAppAdoption(?AppVersion $live): array
    {
        $windowDays = 30;
        $since = date('Y-m-d H:i:s', strtotime("-{$windowDays} days"));
        $table = PushSubscription::tableName();
        if (Yii::$app->db->getTableSchema($table, true) === null) {
            return ['windowDays' => $windowDays, 'devices' => 0, 'onLive' => 0, 'byVersion' => [], 'byPlatform' => []];
        }

        $byVersion = (new Query())
            ->select(['label' => new Expression("COALESCE(NULLIF(TRIM(app_version), ''), 'Unknown')"), 'count' => new Expression('COUNT(*)')])
            ->from($table)
            ->where(['>=', 'last_seen_at', $since])
            ->groupBy(new Expression("COALESCE(NULLIF(TRIM(app_version), ''), 'Unknown')"))
            ->orderBy(['count' => SORT_DESC])
            ->all();
        $byPlatform = (new Query())
            ->select(['label' => new Expression("COALESCE(NULLIF(TRIM(platform), ''), 'Unknown')"), 'count' => new Expression('COUNT(*)')])
            ->from($table)
            ->where(['>=', 'last_seen_at', $since])
            ->groupBy(new Expression("COALESCE(NULLIF(TRIM(platform), ''), 'Unknown')"))
            ->orderBy(['count' => SORT_DESC])
            ->all();

        $devices = array_sum(array_map(static fn (array $row): int => (int)$row['count'], $byVersion));
        $liveVersion = $live ? (string)$live->version : null;
        $onLive = 0;
        foreach ($byVersion as $row) {
            if ($liveVersion !== null && (string)$row['label'] === $liveVersion) {
                $onLive = (int)$row['count'];
            }
        }

        return [
            'windowDays' => $windowDays,
            'devices' => $devices,
            'onLive' => $onLive,
            'byVersion' => array_map([$this, 'normalizeBreakdown'], array_slice($byVersion, 0, 5)),
            'byPlatform' => array_map([$this, 'normalizeBreakdown'], $byPlatform),
        ];
    }


    private function buildSupportInsights(): ?array
    {
        $table = '{{%support_ticket}}';
        if (Yii::$app->db->getTableSchema($table, true) === null) {
            return null;
        }

        $byStatus = (new Query())
            ->select(['label' => 'status', 'count' => new Expression('COUNT(*)')])
            ->from($table)
            ->groupBy('status')
            ->all();
        $statusCounts = [];
        foreach ($byStatus as $row) {
            $statusCounts[(string)$row['label']] = (int)$row['count'];
        }

        $recent = (new Query())
            ->select(['id', 'reference', 'category', 'name', 'email', 'status', 'platform', 'created_at'])
            ->from($table)
            ->orderBy(['id' => SORT_DESC])
            ->limit(6)
            ->all();

        return [
            'total' => array_sum($statusCounts),
            'open' => ($statusCounts['new'] ?? 0) + ($statusCounts['in_progress'] ?? 0),
            'byStatus' => $statusCounts,
            'recent' => array_map(static function (array $row): array {
                return [
                    'id' => (int)$row['id'],
                    'reference' => (string)($row['reference'] ?? ''),
                    'category' => (string)$row['category'],
                    'name' => (string)($row['name'] ?? ''),
                    'email' => (string)($row['email'] ?? ''),
                    'status' => (string)$row['status'],
                    'platform' => (string)($row['platform'] ?? ''),
                    'createdAt' => (string)$row['created_at'],
                ];
            }, $recent),
        ];
    }


    /**
     * Newest users, masjids, programs (and queries, when allowed) as one timeline with real timestamps.
     */
    private function buildRecentActivity(bool $includeSupport): array
    {
        $items = [];
        foreach (Customer::find()->select(['id', 'firstname', 'lastname', 'email', 'phone', 'date_created'])
                     ->where(['deleted' => 0])->orderBy(['id' => SORT_DESC])->limit(6)->asArray()->all() as $row) {
            $items[] = [
                'type' => 'user',
                'title' => trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? '')) ?: 'New user',
                'subtitle' => 'Registered',
                'at' => (string)$row['date_created'],
                'link' => '/users/' . (int)$row['id'],
            ];
        }
        foreach (Masjid::find()->select(['id', 'name', 'city', 'created_at'])
                     ->orderBy(['id' => SORT_DESC])->limit(4)->asArray()->all() as $row) {
            $items[] = [
                'type' => 'masjid',
                'title' => (string)($row['name'] ?? 'Masjid'),
                'subtitle' => 'Masjid added' . (!empty($row['city']) ? ' · ' . $row['city'] : ''),
                'at' => (string)$row['created_at'],
                'link' => '/community/masjids/' . (int)$row['id'],
            ];
        }
        foreach (Program::find()->select(['id', 'name', 'program_type', 'created_at'])
                     ->orderBy(['id' => SORT_DESC])->limit(4)->asArray()->all() as $row) {
            $items[] = [
                'type' => 'program',
                'title' => (string)($row['name'] ?? 'Program'),
                'subtitle' => ucfirst((string)($row['program_type'] ?: 'general')) . ' program',
                'at' => (string)$row['created_at'],
                'link' => '/community/programs/' . (int)$row['id'],
            ];
        }
        if ($includeSupport && Yii::$app->db->getTableSchema('{{%support_ticket}}', true) !== null) {
            foreach ((new Query())->select(['id', 'category', 'name', 'created_at'])->from('{{%support_ticket}}')
                         ->orderBy(['id' => SORT_DESC])->limit(4)->all() as $row) {
                $items[] = [
                    'type' => 'query',
                    'title' => ($row['name'] ?: 'Anonymous') . ' reported an issue',
                    'subtitle' => ucfirst(str_replace('_', ' ', (string)$row['category'])),
                    'at' => (string)$row['created_at'],
                    'link' => '/support-desk/' . (int)$row['id'],
                ];
            }
        }

        usort($items, static function (array $a, array $b): int {
            return strcmp($b['at'], $a['at']);
        });
        return array_slice($items, 0, 6);
    }


    private function requireAdmin()
    {
        $headers = Yii::$app->request->headers;
        if (!$headers->has('Authorization')) {
            Yii::$app->response->statusCode = 401;
            return ['error' => 'Authorization header missing.'];
        }

        $token = str_replace('Bearer ', '', (string)$headers->get('Authorization'));
        $user = Customer::find()->where(['authKey' => $token, 'deleted' => 0])->one();

        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return ['error' => 'Unauthorized'];
        }

        $actionId = Yii::$app->requestedAction ? Yii::$app->requestedAction->id : '';
        $allowedRoles = self::ACTION_ROLE_ACCESS[$actionId] ?? ['administrator'];

        if (!BackofficeAccess::userHasAnyRole($user, $allowedRoles)) {
            Yii::$app->response->statusCode = 403;
            return ['error' => 'You do not have permission to access this back office resource.'];
        }

        return $user;
    }


    private function buildUserRoleMap(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$userIds) {
            return [];
        }

        $customerRoleColumn = Customer::roleColumnName();
        $roleKeyColumn = CustomerType::roleColumnName();

        $rows = (new Query())
            ->select([
                'customer_id' => 'customer.id',
                'role_id' => 'role.' . $roleKeyColumn,
                'role_name' => 'role.name',
                'role_code' => 'role.code',
            ])
            ->from(Customer::tableName() . ' customer')
            ->innerJoin(CustomerType::tableName() . ' role', 'role.' . $roleKeyColumn . ' = customer.' . $customerRoleColumn)
            ->where(['customer.id' => $userIds, 'role.status' => 1])
            ->orderBy(['role.name' => SORT_ASC])
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['customer_id']][] = [
                'id' => (int)$row['role_id'],
                'name' => (string)$row['role_name'],
                'code' => (string)$row['role_code'],
            ];
        }

        return $map;
    }


    private function buildRolePermissionMap(array $roleIds): array
    {
        $roleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds))));
        if (!$roleIds) {
            return [];
        }

        $roleForeignKeyColumn = CustomerTypePermission::roleForeignKeyColumnName();

        $rows = (new Query())
            ->select([
                'role_id' => 'rolePermission.' . $roleForeignKeyColumn,
                'permission_id' => 'permission.id',
                'permission_name' => 'permission.name',
                'permission_code' => 'permission.code',
            ])
            ->from(CustomerTypePermission::tableName() . ' rolePermission')
            ->innerJoin(Permission::tableName() . ' permission', 'permission.id = rolePermission.permission_id')
            ->where(['rolePermission.' . $roleForeignKeyColumn => $roleIds, 'permission.status' => 1])
            ->orderBy(['permission.name' => SORT_ASC])
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['role_id']][] = [
                'id' => (int)$row['permission_id'],
                'name' => (string)$row['permission_name'],
                'code' => (string)$row['permission_code'],
            ];
        }

        return $map;
    }


    private function buildPermissionRoleMap(array $permissionIds): array
    {
        $permissionIds = array_values(array_unique(array_filter(array_map('intval', $permissionIds))));
        if (!$permissionIds) {
            return [];
        }

        $roleKeyColumn = CustomerType::roleColumnName();
        $roleForeignKeyColumn = CustomerTypePermission::roleForeignKeyColumnName();

        $rows = (new Query())
            ->select([
                'permission_id' => 'rolePermission.permission_id',
                'role_id' => 'role.' . $roleKeyColumn,
                'role_name' => 'role.name',
                'role_code' => 'role.code',
            ])
            ->from(CustomerTypePermission::tableName() . ' rolePermission')
            ->innerJoin(CustomerType::tableName() . ' role', 'role.' . $roleKeyColumn . ' = rolePermission.' . $roleForeignKeyColumn)
            ->where(['rolePermission.permission_id' => $permissionIds, 'role.status' => 1])
            ->orderBy(['role.name' => SORT_ASC])
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['permission_id']][] = [
                'id' => (int)$row['role_id'],
                'name' => (string)$row['role_name'],
                'code' => (string)$row['role_code'],
            ];
        }

        return $map;
    }


    private function buildRoleUserPreviewMap(array $roleIds): array
    {
        $roleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds))));
        if (!$roleIds) {
            return [];
        }

        $customerRoleColumn = Customer::roleColumnName();

        $rows = (new Query())
            ->select([
                'role_id' => 'customer.' . $customerRoleColumn,
                'customer_id' => 'customer.id',
                'firstname' => 'customer.firstname',
                'lastname' => 'customer.lastname',
                'email' => 'customer.email',
            ])
            ->from(Customer::tableName() . ' customer')
            ->where(['customer.' . $customerRoleColumn => $roleIds, 'customer.deleted' => 0])
            ->orderBy(['customer.id' => SORT_DESC])
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $roleId = (int)$row['role_id'];
            if (!isset($map[$roleId])) {
                $map[$roleId] = [];
            }
            if (count($map[$roleId]) >= 4) {
                continue;
            }

            $name = trim(((string)$row['firstname']) . ' ' . ((string)$row['lastname']));
            $map[$roleId][] = [
                'id' => (int)$row['customer_id'],
                'name' => $name !== '' ? $name : ((string)$row['email'] ?: 'User'),
                'initials' => $this->buildInitials($name !== '' ? $name : (string)$row['email']),
            ];
        }

        return $map;
    }


    private function buildInitials(string $value): string
    {
        $parts = preg_split('/\s+/', trim($value)) ?: [];
        $initials = '';
        foreach (array_slice(array_filter($parts), 0, 2) as $part) {
            $initials .= strtoupper(substr($part, 0, 1));
        }

        return $initials ?: 'U';
    }


    private function serializeRoleOption(CustomerType $role): array
    {
        return [
            'id' => (int)$role->id_customer_type,
            'label' => (string)$role->name,
            'code' => (string)($role->code ?: BackofficeAccess::normalizeRoleName((string)$role->name)),
        ];
    }


    private function serializePermissionOption(Permission $permission): array
    {
        return [
            'id' => (int)$permission->id,
            'label' => (string)$permission->name,
            'code' => (string)$permission->code,
            'groupKey' => (string)($permission->group_key ?? ''),
        ];
    }


    private function getRecentUsers(): array
    {
        $records = Customer::find()
            ->select(['id', 'firstname', 'lastname', 'email', 'phone', 'date_created', 'active'])
            ->where(['deleted' => 0])
            ->orderBy(['id' => SORT_DESC])
            ->limit(5)
            ->asArray()
            ->all();

        return array_map(static function (array $user): array {
            return [
                'id' => (int)$user['id'],
                'title' => trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? '')) ?: 'Unnamed user',
                'subtitle' => $user['email'] ?: ($user['phone'] ?: 'No contact provided'),
                'meta' => ((int)($user['active'] ?? 0) === 1 ? 'Active' : 'Inactive') . ' • ' . ($user['date_created'] ?? 'Recently created'),
            ];
        }, $records);
    }


    private function getRecentMasjids(): array
    {
        $records = Masjid::find()
            ->select(['id', 'name', 'city', 'area', 'created_at', 'status'])
            ->orderBy(['id' => SORT_DESC])
            ->limit(5)
            ->asArray()
            ->all();

        return array_map(static function (array $masjid): array {
            $location = trim(($masjid['area'] ?? '') . ', ' . ($masjid['city'] ?? ''), ', ');
            return [
                'id' => (int)$masjid['id'],
                'title' => $masjid['name'] ?? 'Unnamed masjid',
                'subtitle' => $location ?: 'Location not added',
                'meta' => self::masjidStatusLabel((int)($masjid['status'] ?? 0)) . ' • ' . ($masjid['created_at'] ?? 'Recently added'),
            ];
        }, $records);
    }


    /** Oldest first, so the longest-waiting masjid is approved first. */
    private function getPendingMasjids(): array
    {
        $records = Masjid::find()
            ->select(['id', 'name', 'city', 'area', 'state', 'created_at'])
            ->where(['status' => Masjid::STATUS_PENDING])
            ->orderBy(['created_at' => SORT_ASC, 'id' => SORT_ASC])
            ->limit(5)
            ->asArray()
            ->all();

        return array_map(static function (array $masjid): array {
            return [
                'id' => (int)$masjid['id'],
                'name' => (string)($masjid['name'] ?? 'Unnamed masjid'),
                'location' => trim(implode(', ', array_filter([$masjid['area'] ?? '', $masjid['city'] ?? '', $masjid['state'] ?? '']))) ?: 'Location not added',
                'submittedAt' => (string)($masjid['created_at'] ?? ''),
            ];
        }, $records);
    }


    private static function masjidStatusLabel(int $status): string
    {
        if ($status === Masjid::STATUS_ACTIVE) {
            return 'Active';
        }
        return $status === Masjid::STATUS_PENDING ? 'Waiting for approval' : 'Inactive';
    }


    private function getRecentPrograms(): array
    {
        $records = Program::find()
            ->select(['id', 'name', 'program_type', 'status', 'start_date', 'created_at'])
            ->orderBy(['id' => SORT_DESC])
            ->limit(5)
            ->asArray()
            ->all();

        return array_map(static function (array $program): array {
            return [
                'id' => (int)$program['id'],
                'title' => $program['name'] ?? 'Untitled program',
                'subtitle' => ucfirst($program['program_type'] ?: 'general') . ' program',
                'meta' => ($program['status'] ?: 'Not set') . ' • Starts ' . ($program['start_date'] ?: $program['created_at'] ?: 'soon'),
            ];
        }, $records);
    }


    private function normalizeBreakdown(array $row): array
    {
        return [
            'label' => (string)($row['label'] ?? 'Unknown'),
            'count' => (int)($row['count'] ?? 0),
        ];
    }


    private function buildVisitorStats(): array
    {
        return [
            'total' => (int)Customer::find()->where(['deleted' => 0])->count(),
            'daily' => $this->buildVisitorPeriodStats('hour', 24),
            'weekly' => $this->buildVisitorPeriodStats('day', 7),
            'monthly' => $this->buildVisitorPeriodStats('day', 30),
            'yearly' => $this->buildVisitorPeriodStats('month', 12),
        ];
    }


    private function buildVisitorPeriodStats(string $granularity, int $bucketCount): array
    {
        $now = new \DateTimeImmutable('now');
        $buckets = [];

        switch ($granularity) {
            case 'hour':
                $start = $now->setTime((int)$now->format('H'), 0, 0)->modify('-' . ($bucketCount - 1) . ' hours');
                for ($i = 0; $i < $bucketCount; $i++) {
                    $bucketStart = $start->modify('+' . $i . ' hours');
                    $key = $bucketStart->format('Y-m-d H:00:00');
                    $buckets[$key] = [
                        'key' => $key,
                        'label' => $bucketStart->format('ga'),
                        'shortLabel' => $bucketStart->format('H:00'),
                        'value' => 0,
                    ];
                }
                $queryStart = $start->format('Y-m-d H:i:s');
                $groupExpression = new Expression("DATE_FORMAT(date_created, '%Y-%m-%d %H:00:00')");
                break;
            case 'month':
                $start = $now->modify('first day of this month')->setTime(0, 0, 0)->modify('-' . ($bucketCount - 1) . ' months');
                for ($i = 0; $i < $bucketCount; $i++) {
                    $bucketStart = $start->modify('+' . $i . ' months');
                    $key = $bucketStart->format('Y-m-01 00:00:00');
                    $buckets[$key] = [
                        'key' => $key,
                        'label' => $bucketStart->format('M Y'),
                        'shortLabel' => $bucketStart->format('M'),
                        'value' => 0,
                    ];
                }
                $queryStart = $start->format('Y-m-d H:i:s');
                $groupExpression = new Expression("DATE_FORMAT(date_created, '%Y-%m-01 00:00:00')");
                break;
            case 'day':
            default:
                $start = $now->setTime(0, 0, 0)->modify('-' . ($bucketCount - 1) . ' days');
                for ($i = 0; $i < $bucketCount; $i++) {
                    $bucketStart = $start->modify('+' . $i . ' days');
                    $key = $bucketStart->format('Y-m-d 00:00:00');
                    $buckets[$key] = [
                        'key' => $key,
                        'label' => $bucketStart->format('d M'),
                        'shortLabel' => $bucketStart->format('D'),
                        'value' => 0,
                    ];
                }
                $queryStart = $start->format('Y-m-d H:i:s');
                $groupExpression = new Expression("DATE_FORMAT(date_created, '%Y-%m-%d 00:00:00')");
                break;
        }

        $rows = (new Query())
            ->select([
                'bucket' => $groupExpression,
                'count' => new Expression('COUNT(*)'),
            ])
            ->from(Customer::tableName())
            ->where(['deleted' => 0])
            ->andWhere(['>=', 'date_created', $queryStart])
            ->groupBy(['bucket'])
            ->orderBy(['bucket' => SORT_ASC])
            ->all();

        foreach ($rows as $row) {
            $bucketKey = (string)($row['bucket'] ?? '');
            if (!isset($buckets[$bucketKey])) {
                continue;
            }

            $buckets[$bucketKey]['value'] = (int)($row['count'] ?? 0);
        }

        $points = array_values($buckets);
        $values = array_column($points, 'value');
        $total = array_sum($values);
        $peakValue = $values ? max($values) : 0;
        $peakIndex = $values ? array_search($peakValue, $values, true) : false;
        $peakLabel = $peakIndex !== false && isset($points[$peakIndex]) ? $points[$peakIndex]['label'] : '';

        return [
            'total' => (int)$total,
            'average' => $bucketCount > 0 ? round($total / $bucketCount, 1) : 0,
            'peak' => [
                'label' => $peakLabel,
                'value' => (int)$peakValue,
            ],
            'points' => $points,
        ];
    }


    private function serializeCalendarAdjustment(HijriCalendarAdjustment $adjustment): array
    {
        return [
            'id' => (int)$adjustment->id,
            'title' => (string)$adjustment->title,
            'hijriYear' => (int)($adjustment->hijri_year ?? 0),
            'hijriMonth' => (int)($adjustment->hijri_month ?? 0),
            'originalStartDate' => (string)($adjustment->original_start_date ?? ''),
            'originalEndDate' => (string)($adjustment->original_end_date ?? ''),
            'updatedStartDate' => (string)($adjustment->updated_start_date ?: $adjustment->start_date ?: ''),
            'updatedEndDate' => (string)($adjustment->updated_end_date ?: $adjustment->end_date ?: ''),
            'startDate' => (string)$adjustment->start_date,
            'endDate' => (string)$adjustment->end_date,
            'adjustmentDays' => (int)$adjustment->adjustment_days,
            'notes' => (string)($adjustment->notes ?? ''),
            'isActive' => ((int)$adjustment->is_active) === 1,
            'createdAt' => (string)($adjustment->created_at ?? ''),
            'updatedAt' => (string)($adjustment->updated_at ?? ''),
        ] + $adjustment->countryFields();
    }


    private function serializeCalendarSpecialDate(CalendarSpecialDate $specialDate): array
    {
        return [
            'id' => (int)$specialDate->id,
            'title' => (string)$specialDate->title,
            'eventDate' => (string)$specialDate->event_date,
            'description' => (string)($specialDate->description ?? ''),
            'isActive' => ((int)($specialDate->is_active ?? 0) === 1),
            'sortOrder' => (int)($specialDate->sort_order ?? 0),
            'createdAt' => (string)($specialDate->created_at ?? ''),
            'updatedAt' => (string)($specialDate->updated_at ?? ''),
        ];
    }


    private function serializeAppVersionForAdmin(AppVersion $version): array
    {
        return [
            'id' => (int)$version->id_app_version,
            'version' => (string)$version->version,
            'versionCode' => $version->version_code === null ? null : (int)$version->version_code,
            'mandatory' => ((int)($version->mandatory ?? 0)) === 1,
            'title' => (string)($version->title ?? ''),
            'message' => (string)($version->message ?? ''),
            'features' => $this->decodeJsonList($version->features_json),
            'bugFixes' => $this->decodeJsonList($version->bug_fixes_json),
            'apkUrl' => (string)($version->apk_url ?? ''),
            'updateUrl' => (string)($version->update_url ?? ''),
            'playStoreUrl' => (string)($version->play_store_url ?? ''),
            'releaseDate' => (string)($version->release_date ?? ''),
            'isActive' => ((int)($version->is_active ?? 0)) === 1,
            'createdAt' => (string)($version->created_at ?? ''),
            'updatedAt' => (string)($version->updated_at ?? ''),
        ];
    }


    private function buildAppVersionAdminResponse(?int $selectedId = null): array
    {
        $versions = AppVersion::find()
            ->orderBy([
                'is_active' => SORT_DESC,
                'version_code' => SORT_DESC,
                'release_date' => SORT_DESC,
                'id_app_version' => SORT_DESC,
            ])
            ->all();

        $activeVersion = null;
        $selectedVersion = null;
        foreach ($versions as $version) {
            if ($activeVersion === null && (int)$version->is_active === 1) {
                $activeVersion = $version;
            }

            if ($selectedId !== null && (int)$version->id_app_version === $selectedId) {
                $selectedVersion = $version;
            }
        }

        return [
            'current' => $activeVersion ? $this->serializeAppVersionForAdmin($activeVersion) : null,
            'selected' => $selectedVersion ? $this->serializeAppVersionForAdmin($selectedVersion) : ($activeVersion ? $this->serializeAppVersionForAdmin($activeVersion) : null),
            'items' => array_map([$this, 'serializeAppVersionForAdmin'], $versions),
        ];
    }


    private function serializeNotificationForAdmin(NotificationBroadcast $notification): array
    {
        return [
            'id' => (int)$notification->id,
            'title' => (string)$notification->title,
            'message' => (string)$notification->message,
            'audience' => (string)($notification->audience ?? 'all'),
            'isPublished' => ((int)($notification->is_published ?? 0)) === 1,
            'publishedAt' => (string)($notification->published_at ?? ''),
            'createdAt' => (string)($notification->created_at ?? ''),
            'updatedAt' => (string)($notification->updated_at ?? ''),
            'createdByCustomerId' => $notification->created_by_customer_id === null ? null : (int)$notification->created_by_customer_id,
            'publishedByCustomerId' => $notification->published_by_customer_id === null ? null : (int)$notification->published_by_customer_id,
        ];
    }


    private function buildNotificationAdminResponse(?int $selectedId = null): array
    {
        $items = NotificationBroadcast::find()
            ->orderBy([
                'is_published' => SORT_DESC,
                'published_at' => SORT_DESC,
                'updated_at' => SORT_DESC,
                'id' => SORT_DESC,
            ])
            ->all();

        $selected = null;
        if ($selectedId !== null) {
            foreach ($items as $item) {
                if ((int)$item->id === $selectedId) {
                    $selected = $item;
                    break;
                }
            }
        }

        return [
            'current' => $selected ? $this->serializeNotificationForAdmin($selected) : null,
            'items' => array_map([$this, 'serializeNotificationForAdmin'], $items),
        ];
    }


    private function serializeEmailListItem(array $email): array
    {
        $content = trim(strip_tags((string)($email['email_content'] ?? '')));
        return [
            'id' => (int)($email['id_email'] ?? 0),
            'name' => (string)($email['name'] ?? ''),
            'subject' => (string)($email['subject'] ?? ''),
            'fromName' => (string)($email['from_name'] ?? ''),
            'fromEmail' => (string)($email['from_email'] ?? ''),
            'ccEmail' => (string)($email['cc_email'] ?? ''),
            'templateId' => isset($email['id_email_template']) ? (int)$email['id_email_template'] : null,
            'templateTitle' => (string)($email['templateTitle'] ?? ''),
            'contentPreview' => mb_substr($content, 0, 140),
            'createdAt' => (string)($email['created_at'] ?? ''),
            'updatedAt' => (string)($email['updated_at'] ?? ''),
        ];
    }


    private function serializeEmailDetail(Email $email): array
    {
        $template = $email->id_email_template ? EmailTemplates::findOne(['id_email_template' => $email->id_email_template]) : null;

        return [
            'id' => (int)$email->id_email,
            'name' => (string)($email->name ?? ''),
            'id_email_template' => $email->id_email_template === null ? null : (int)$email->id_email_template,
            'email_content' => (string)($email->email_content ?? ''),
            'from_name' => (string)($email->from_name ?? ''),
            'from_email' => (string)($email->from_email ?? ''),
            'subject' => (string)($email->subject ?? ''),
            'cc_email' => (string)($email->cc_email ?? ''),
            'templateTitle' => $template ? (string)$template->title : '',
            'templateOptions' => $this->buildEmailTemplateOptions(),
            'createdAt' => (string)($email->created_at ?? ''),
            'updatedAt' => (string)($email->updated_at ?? ''),
        ];
    }


    private function buildEmailSummary(): array
    {
        $totalEmails = (int)Email::find()->count();
        $templatedEmails = (int)Email::find()->where(['not', ['id_email_template' => null]])->count();
        $withoutTemplate = max(0, $totalEmails - $templatedEmails);
        $configuredSenders = (int)(new Query())
            ->from(Email::tableName())
            ->where(['not', ['from_email' => null]])
            ->andWhere(['<>', 'from_email', ''])
            ->count('DISTINCT from_email');

        return [
            'totalEmails' => $totalEmails,
            'templatedEmails' => $templatedEmails,
            'withoutTemplate' => $withoutTemplate,
            'configuredSenders' => $configuredSenders,
        ];
    }


    private function buildEmailTemplateSummary(): array
    {
        $totalTemplates = (int)EmailTemplates::find()->count();
        $templatesInUse = (int)(new Query())
            ->from(Email::tableName())
            ->where(['not', ['id_email_template' => null]])
            ->count('DISTINCT id_email_template');

        return [
            'totalTemplates' => $totalTemplates,
            'templatesInUse' => $templatesInUse,
            'availableTemplates' => max(0, $totalTemplates - $templatesInUse),
            'linkedEmails' => (int)Email::find()->where(['not', ['id_email_template' => null]])->count(),
        ];
    }


    private function buildLanguageSummary(): array
    {
        $total = (int)Language::find()->count();
        $enabled = (int)Language::find()->where(['status' => 1])->count();

        return [
            'totalLanguages' => $total,
            'enabledLanguages' => $enabled,
            'disabledLanguages' => max(0, $total - $enabled),
            'rtlLanguages' => (int)Language::find()->where(['is_rtl' => 1])->count(),
        ];
    }


    private function buildEmailTemplateOptions(): array
    {
        return array_map(static function (EmailTemplates $template): array {
            return [
                'id' => (int)$template->id_email_template,
                'label' => (string)($template->title ?? 'Untitled template'),
            ];
        }, EmailTemplates::find()->orderBy(['title' => SORT_ASC, 'id_email_template' => SORT_ASC])->all());
    }


    private function serializeEmailTemplateForAdmin(EmailTemplates $template): array
    {
        $linkedEmailCount = (int)Email::find()->where(['id_email_template' => (int)$template->id_email_template])->count();
        $markup = (string)($template->email_template ?? '');
        $preview = trim(strip_tags(str_replace(['template_email_content', 'template_subject_content', 'template_button_content'], ' ', $markup)));

        return [
            'id' => (int)$template->id_email_template,
            'title' => (string)($template->title ?? ''),
            'email_template' => $markup,
            'linkedEmailCount' => $linkedEmailCount,
            'preview' => mb_substr($preview, 0, 180),
            'createdAt' => (string)($template->created_at ?? ''),
            'updatedAt' => (string)($template->updated_at ?? ''),
        ];
    }


    private function serializeLanguageForAdmin(Language $language): array
    {
        return [
            'id' => (int)$language->id_language,
            'name' => (string)$language->name,
            'nativeName' => (string)($language->native_name ?? ''),
            'code' => (string)$language->code,
            'rtl' => (int)($language->is_rtl ?? 0) === 1,
            'status' => (int)$language->status === 1,
            'sortOrder' => (int)$language->sort_order,
            'hasAppTranslation' => in_array((string)$language->code, Language::APP_TRANSLATIONS, true),
            'createdAt' => (string)($language->created_at ?? ''),
            'updatedAt' => (string)($language->updated_at ?? ''),
        ];
    }


    private function loadNotificationBroadcastModel(array $payload, bool $allowCreate)
    {
        $id = (int)($payload['id'] ?? 0);
        if ($id > 0) {
            $model = NotificationBroadcast::findOne(['id' => $id]);
            if (!$model) {
                Yii::$app->response->statusCode = 404;
                return ['error' => 'Notification record not found.'];
            }

            return $model;
        }

        if (!$allowCreate) {
            return new NotificationBroadcast();
        }

        return new NotificationBroadcast();
    }


    private function resolveOptionalAuthorizedCustomerId(): ?int
    {
        $headers = Yii::$app->request->headers;
        if (!$headers->has('Authorization')) {
            return null;
        }

        $token = str_replace('Bearer ', '', (string)$headers->get('Authorization'));
        if ($token === '') {
            return null;
        }

        $user = Customer::find()->where(['authKey' => $token, 'deleted' => 0])->one();
        return $user ? (int)$user->id : null;
    }


    /**
     * NF-013: one FCM HTTP v1 message to the topic every app install subscribes to.
     * @return array{attempted: bool, success?: bool, reason?: string, deviceCount: int}
     */
    private function dispatchPublishedNotification(NotificationBroadcast $notification): array
    {
        $deviceCount = (int)PushSubscription::find()
            ->where(['notifications_enabled' => 1])
            ->andWhere(['not', ['push_token' => null]])
            ->andWhere(['<>', 'push_token', ''])
            ->count();
        if (!FcmClient::isConfigured()) {
            Yii::warning('Announcement ' . $notification->id . ' not pushed: Firebase is not configured.', __METHOD__);
            return ['attempted' => false, 'reason' => 'Firebase is not configured on this server.', 'deviceCount' => $deviceCount];
        }
        $send = FcmClient::send(
            ['topic' => FcmClient::TOPIC_ALL],
            (string)$notification->title,
            (string)$notification->message,
            ['type' => 'announcement', 'notificationId' => (string)$notification->id]
        );
        return [
            'attempted' => true,
            'success' => (bool)$send['ok'],
            'reason' => $send['ok'] ? null : ($send['error'] ?? 'Unknown error'),
            'deviceCount' => $deviceCount,
        ];
    }


    /** Legacy FCM broadcast (Google shut the legacy API down); kept only for reference until NF-013 is released. */
    private function dispatchPublishedNotificationLegacy(NotificationBroadcast $notification): array
    {
        $tokens = PushSubscription::find()
            ->select(['push_token'])
            ->where(['notifications_enabled' => 1])
            ->andWhere(['not', ['push_token' => null]])
            ->andWhere(['<>', 'push_token', ''])
            ->column();

        $tokens = array_values(array_unique(array_filter(array_map('strval', $tokens))));
        $serverKey = (string)(Yii::$app->params['fcmServerKey'] ?? '');

        if ($serverKey === '') {
            return [
                'attempted' => false,
                'reason' => 'FCM server key is not configured.',
                'tokenCount' => count($tokens),
            ];
        }

        if (!$tokens) {
            return [
                'attempted' => false,
                'reason' => 'No device tokens are registered yet.',
                'tokenCount' => 0,
            ];
        }

        $payload = Json::encode([
            'registration_ids' => $tokens,
            'notification' => [
                'title' => (string)$notification->title,
                'body' => (string)$notification->message,
                'sound' => 'default',
            ],
            'data' => [
                'notificationId' => (string)$notification->id,
                'audience' => (string)($notification->audience ?? 'all'),
                'publishedAt' => (string)($notification->published_at ?? ''),
            ],
            'priority' => 'high',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (!function_exists('curl_init')) {
            Yii::warning('Push notification publish skipped because cURL is unavailable.', __METHOD__);
            return [
                'attempted' => false,
                'reason' => 'cURL is unavailable on the server.',
                'tokenCount' => count($tokens),
            ];
        }

        $ch = curl_init('https://fcm.googleapis.com/fcm/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: key=' . $serverKey,
                'Content-Type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => $payload,
        ]);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false || $curlError !== '') {
            Yii::warning('Push notification publish failed: ' . $curlError, __METHOD__);
            return [
                'attempted' => true,
                'success' => false,
                'httpCode' => $httpCode,
                'reason' => $curlError !== '' ? $curlError : 'Unknown cURL error.',
                'tokenCount' => count($tokens),
            ];
        }

        $decoded = Json::decode($responseBody, true);

        return [
            'attempted' => true,
            'success' => $httpCode >= 200 && $httpCode < 300,
            'httpCode' => $httpCode,
            'tokenCount' => count($tokens),
            'response' => is_array($decoded) ? $decoded : $responseBody,
        ];
    }


    private function firstModelError($model): string
    {
        $errors = $model->getFirstErrors();
        if (!$errors) {
            return '';
        }

        return (string)reset($errors);
    }


    private function normalizeNullableString($value): ?string
    {
        $normalized = trim((string)$value);
        return $normalized === '' ? null : $normalized;
    }


    private function normalizeNullableInt($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int)$value;
    }


    private function normalizeNullableDateTime($value): ?string
    {
        $normalized = trim((string)$value);
        return $normalized === '' ? null : $normalized;
    }


    private function encodeStringList($items): ?string
    {
        if (!is_array($items)) {
            return null;
        }

        $normalized = array_values(array_filter(array_map(static function ($item): string {
            return trim((string)$item);
        }, $items), static function (string $item): bool {
            return $item !== '';
        }));

        return $normalized ? Json::encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
    }


    private function decodeJsonList(?string $value): array
    {
        if (!$value) {
            return [];
        }

        $decoded = Json::decode($value, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }


    private function buildHijriAdjustmentTitle(int $month, int $year): string
    {
        $months = [
            1 => 'Muharram',
            2 => 'Safar',
            3 => 'Rabi al-Awwal',
            4 => 'Rabi al-Thani',
            5 => 'Jumada al-Awwal',
            6 => 'Jumada al-Thani',
            7 => 'Rajab',
            8 => "Sha'ban",
            9 => 'Ramadan',
            10 => 'Shawwal',
            11 => 'Dhu al-Qadah',
            12 => 'Dhu al-Hijjah',
        ];

        $label = $months[$month] ?? 'Hijri Month';
        return trim($label . ' ' . ($year > 0 ? $year : ''));
    }


    private function readMenuConfig(): array
    {
        $targetPath = Yii::getAlias(self::MENU_STORAGE_PATH);
        if (!file_exists($targetPath)) {
            return [
                'sidebarMenu' => [],
                'shortcutMenu' => [],
                'updatedAt' => null,
                'updatedBy' => null,
            ];
        }

        $decoded = Json::decode(file_get_contents($targetPath), true);
        if (!is_array($decoded)) {
            return [
                'sidebarMenu' => [],
                'shortcutMenu' => [],
                'updatedAt' => null,
                'updatedBy' => null,
            ];
        }

        return [
            'sidebarMenu' => $decoded['sidebarMenu'] ?? [],
            'shortcutMenu' => $decoded['shortcutMenu'] ?? [],
            'updatedAt' => $decoded['updatedAt'] ?? null,
            'updatedBy' => $decoded['updatedBy'] ?? null,
        ];
    }


    private function sanitizeMenuItems($items): ?array
    {
        if (!is_array($items)) {
            return null;
        }

        $sanitized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                return null;
            }

            $sanitizedItem = [
                'id' => isset($item['id']) ? (int)$item['id'] : null,
                'code' => isset($item['code']) ? trim((string)$item['code']) : '',
                'labelKey' => trim((string)($item['labelKey'] ?? '')),
                'icon' => trim((string)($item['icon'] ?? '')),
                'route' => trim((string)($item['route'] ?? '')),
                'enabled' => (bool)($item['enabled'] ?? false),
                'sortOrder' => isset($item['sortOrder']) ? (int)$item['sortOrder'] : 0,
                'exact' => (bool)($item['exact'] ?? false),
                'requiresAuth' => (bool)($item['requiresAuth'] ?? false),
            ];

            if ($sanitizedItem['labelKey'] === '' || $sanitizedItem['route'] === '') {
                return null;
            }

            $sanitized[] = $sanitizedItem;
        }

        return $sanitized;
    }
}
