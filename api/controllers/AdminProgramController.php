<?php

namespace app\controllers;

use app\components\BackofficeAccess;
use app\models\Customer;
use app\models\Halqa;
use app\models\HalqaMasjid;
use app\models\Masjid;
use app\models\MasjidCommitteeMember;
use app\models\MasjidDetail;
use app\models\MasjidImage;
use app\models\MasjidTiming;
use app\models\Program;
use app\models\ProgramCustomer;
use app\components\MasjidMedia;
use app\components\ProgramMembership;
use app\components\MasjidSlug;
use app\components\MasjidTimings;
use app\components\TimingBoardReader;
use Yii;
use yii\db\Query;
use yii\web\Controller;
use yii\web\Response;
use yii\web\UploadedFile;
use app\components\AdminCommunityHelpers;

class AdminProgramController extends Controller
{
    use AdminCommunityHelpers;


    private const PROGRAM_TYPES = ['general', 'sehri', 'iftar'];

    private const PROGRAM_STATUSES = ['active', 'inactive', 'completed'];

    private const MASJID_STATUS = [
        'active' => Masjid::STATUS_ACTIVE,
        'inactive' => Masjid::STATUS_INACTIVE,
        'pending' => Masjid::STATUS_PENDING,
    ];


    private const EXPORT_PROFESSIONS = ['employed', 'self_employed', 'student', 'not_working', 'retired', 'not_set'];

    private const EXPORT_LIMIT = 5000;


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
        $this->enableCsrfValidation = false;
        return parent::beforeAction($action);
    }


    public function actionPrograms()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $today = date('Y-m-d');
        $query = Program::find()->alias('program');
        $this->applySearch($query, ['program.name', 'program.code', 'program.contact_number', 'program.email']);

        $type = trim((string)Yii::$app->request->get('type', ''));
        if (in_array($type, self::PROGRAM_TYPES, true)) {
            $query->andWhere(['program.program_type' => $type]);
        }

        // "Ended" is derived from end_date; it is not a stored status.
        $state = trim((string)Yii::$app->request->get('state', ''));
        if ($state === 'active') {
            $query->andWhere(['program.status' => 'active'])->andWhere(['>=', 'program.end_date', $today]);
        } elseif ($state === 'ended') {
            $query->andWhere(['<', 'program.end_date', $today]);
        } elseif ($state === 'inactive') {
            $query->andWhere(['program.status' => ['inactive', 'completed']])->andWhere(['>=', 'program.end_date', $today]);
        }

        $pagination = $this->paginate($query);
        $programs = $query
            ->orderBy(['program.start_date' => SORT_DESC, 'program.id' => SORT_DESC])
            ->offset($pagination['offset'])
            ->limit($pagination['perPage'])
            ->all();

        $ids = array_map(static fn (Program $program) => (int)$program->id, $programs);
        $memberCounts = $this->countBy('bt_program_customer', 'id_program', $ids);
        $packetCounts = $this->countBy('bt_subscriber_packets', 'id_program', $ids);
        $owners = $this->customerNames(array_map(static fn (Program $program) => (int)$program->id_customer, $programs));
        $halqas = $this->halqaNames(array_map(static fn (Program $program) => (int)$program->id_halqa, $programs));

        return [
            'items' => array_map(function (Program $program) use ($memberCounts, $packetCounts, $owners, $halqas) {
                return $this->serializeProgramRow($program, $memberCounts, $packetCounts, $owners, $halqas);
            }, $programs),
            'summary' => [
                'total' => (int)Program::find()->count(),
                'active' => (int)Program::find()->where(['status' => 'active'])->andWhere(['>=', 'end_date', $today])->count(),
                'ended' => (int)Program::find()->where(['<', 'end_date', $today])->count(),
            ],
            'pagination' => $pagination['response'],
        ];
    }


    public function actionProgram(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $program = Program::findOne(['id' => $id]);
        if (!$program) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Program not found.'];
        }

        if (Yii::$app->request->isDelete) {
            // Back office admins may delete any program, ended or not. Members and packet
            // history go with it, so the confirmation in the UI shows both counts first.
            $transaction = Yii::$app->db->beginTransaction();
            try {
                Yii::$app->db->createCommand()->delete('bt_subscriber_packets', ['id_program' => $program->id])->execute();
                ProgramCustomer::deleteAll(['id_program' => $program->id]);
                if ($program->delete() === false) {
                    throw new \RuntimeException('Program delete failed.');
                }
                $transaction->commit();
            } catch (\Throwable $exception) {
                $transaction->rollBack();
                Yii::error($exception->getMessage(), __METHOD__);
                Yii::$app->response->statusCode = 500;
                return ['error' => 'Unable to delete the program.'];
            }

            return ['message' => 'Program deleted successfully.'];
        }

        if (Yii::$app->request->isPut) {
            return $this->saveProgram($program);
        }

        return $this->serializeProgramDetail($program);
    }


    /**
     * CR-024: GET admin-community/program-members/{id}?search=&role=&gender=
     * Everyone in the program (admin, volunteers, subscribers incl. waitlisted) with counts.
     * search matches first / last / full name and mobile.
     */
    public function actionProgramMembers(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        $program = Program::findOne(['id' => $id]);
        if (!$program) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Program not found.'];
        }

        $query = (new Query())
            ->select(['c.id', 'c.firstname', 'c.lastname', 'c.phone', 'c.gender', 'pc.role', 'pc.status', 'pc.created_at'])
            ->from(['pc' => ProgramCustomer::tableName()])
            ->innerJoin(['c' => Customer::tableName()], 'c.id = pc.id_customer')
            ->where(['pc.id_program' => $program->id]);

        $search = trim((string)Yii::$app->request->get('search', ''));
        if ($search !== '') {
            $digits = preg_replace('/\D+/', '', $search);
            $condition = ['or',
                ['like', 'c.firstname', $search],
                ['like', 'c.lastname', $search],
                ['like', new \yii\db\Expression("CONCAT_WS(' ', c.firstname, c.lastname)"), $search],
            ];
            // Mobile search only when the text is a number (+91, spaces and dashes allowed), not "NF012" in a name.
            if (strlen($digits) >= 3 && preg_match('/^[+\d\s-]+$/', $search)) {
                $condition[] = ['like', 'c.phone', $digits];
            }
            $query->andWhere($condition);
        }
        $gender = (string)Yii::$app->request->get('gender', '');
        if (in_array($gender, ['m', 'f'], true)) {
            $query->andWhere(['c.gender' => $gender]);
        }

        // One row per person: keep the strongest role (1 admin > 2 volunteer > 3 subscriber).
        $people = [];
        foreach ($query->orderBy(['pc.role' => SORT_ASC, 'c.firstname' => SORT_ASC])->all() as $row) {
            $personId = (int)$row['id'];
            if (isset($people[$personId])) {
                continue;
            }
            $role = (int)$row['role'];
            if ($personId === (int)$program->id_customer) {
                $role = 1;
            }
            $people[$personId] = [
                'id' => $personId,
                'name' => trim($row['firstname'] . ' ' . $row['lastname']),
                'phone' => (string)$row['phone'],
                'gender' => (string)$row['gender'],
                'role' => $role,
                'status' => $role === 3 ? ((string)$row['status'] ?: 'enrolled') : 'enrolled',
                'addedAt' => $row['created_at'],
            ];
        }

        $roleFilter = (string)Yii::$app->request->get('role', '');
        $counts = ['total' => count($people), 'admins' => 0, 'volunteers' => 0, 'subscribers' => 0, 'waitlisted' => 0];
        foreach ($people as $person) {
            if ($person['role'] === 1) {
                $counts['admins']++;
            } elseif ($person['role'] === 2) {
                $counts['volunteers']++;
            } elseif ($person['status'] === 'waitlisted') {
                $counts['waitlisted']++;
            } else {
                $counts['subscribers']++;
            }
        }
        $items = array_values(array_filter($people, static function (array $person) use ($roleFilter) {
            switch ($roleFilter) {
                case 'volunteers': return $person['role'] === 2;
                case 'subscribers': return $person['role'] === 3 && $person['status'] !== 'waitlisted';
                case 'waitlist': return $person['status'] === 'waitlisted';
                default: return true;
            }
        }));

        return [
            'items' => $items,
            'counts' => $counts,
            'seatsLeft' => (int)$program->max_participants > 0
                ? max(0, (int)$program->max_participants - ProgramMembership::enrolledCount($program))
                : null,
        ];
    }


    /**
     * CR-024: POST admin-community/program-member-add/{id} {phone, firstname?, lastname?, gender?, force?}
     * Adds a subscriber by mobile (an existing account, or a new one with name + gender).
     * Follows the capacity rule; force = true enrols even when the program is full.
     */
    public function actionProgramMemberAdd(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        if (!Yii::$app->request->isPost) {
            Yii::$app->response->statusCode = 405;
            return ['error' => 'Use POST.'];
        }
        $program = Program::findOne(['id' => $id]);
        if (!$program) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Program not found.'];
        }

        $payload = Yii::$app->request->getBodyParams();
        $found = ProgramMembership::findOrCreateByPhone($payload, (int)$admin->id);
        if (isset($found['error'])) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $found['error'], 'key' => $found['key']];
        }
        [$customer, $created] = $found;

        if (ProgramMembership::roles($program, (int)$customer->id) || (int)$customer->id === (int)$program->id_customer) {
            Yii::$app->response->statusCode = 409;
            return ['error' => 'Already a member of this program.', 'code' => 'already_member'];
        }

        $status = ProgramMembership::newSubscriberStatus($program);
        if ($status === null) {
            if (empty($payload['force'])) {
                Yii::$app->response->statusCode = 422;
                return ['error' => 'This program is full.', 'code' => 'program_full'];
            }
            $status = 'enrolled';
        }

        try {
            ProgramMembership::setRole($program, $customer, 3, $status, (int)$admin->id);
        } catch (\Throwable $exception) {
            Yii::error($exception->getMessage(), __METHOD__);
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Could not add the member.'];
        }

        Yii::$app->response->statusCode = 201;
        return [
            'message' => $status === 'waitlisted' ? 'Added to the waitlist.' : 'Subscriber added.',
            'idCustomer' => (int)$customer->id,
            'created' => $created,
            'status' => $status,
        ];
    }


    /**
     * CR-024: POST admin-community/program-member-role/{id} {idCustomer, role: 2 volunteer | 3 subscriber | 0 remove}
     * The program's own admin (owner / role 1) is not changed here.
     */
    public function actionProgramMemberRole(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        if (!Yii::$app->request->isPost) {
            Yii::$app->response->statusCode = 405;
            return ['error' => 'Use POST.'];
        }
        $program = Program::findOne(['id' => $id]);
        if (!$program) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Program not found.'];
        }

        $payload = Yii::$app->request->getBodyParams();
        $newRole = (int)($payload['role'] ?? -1);
        if (!in_array($newRole, [0, 2, 3], true)) {
            Yii::$app->response->statusCode = 400;
            return ['error' => 'Role must be 2 (volunteer), 3 (subscriber) or 0 (remove).'];
        }
        $target = Customer::findOne((int)($payload['idCustomer'] ?? 0));
        if (!$target) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'User not found.'];
        }
        $roles = ProgramMembership::roles($program, (int)$target->id);
        if ((int)$target->id === (int)$program->id_customer || in_array(1, $roles, true)) {
            Yii::$app->response->statusCode = 403;
            return ['error' => 'The program admin cannot be changed here.'];
        }
        if (!array_intersect($roles, [2, 3])) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'This person is not a member of this program.'];
        }

        $status = 'enrolled';
        if ($newRole === 3 && !in_array(3, $roles, true)) {
            // A volunteer becoming a subscriber takes a seat like anyone else.
            $status = ProgramMembership::newSubscriberStatus($program) ?? 'enrolled';
        } elseif ($newRole === 3) {
            Yii::$app->response->statusCode = 200;
            return ['message' => 'No change.', 'role' => 3];
        }

        try {
            ProgramMembership::setRole($program, $target, $newRole, $status, (int)$admin->id);
        } catch (\Throwable $exception) {
            Yii::error($exception->getMessage(), __METHOD__);
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Could not update the member.'];
        }

        $messages = [0 => 'Removed from the program.', 2 => 'Now a volunteer.', 3 => $status === 'waitlisted' ? 'Moved to the waitlist.' : 'Now a subscriber.'];
        return ['message' => $messages[$newRole], 'role' => $newRole, 'status' => $newRole ? $status : null];
    }


    public function actionHalqaOptions()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        return array_map(static function (array $row): array {
            return ['id' => (int)$row['id'], 'name' => (string)$row['name']];
        }, (new Query())->select(['id', 'name'])->from(Halqa::tableName())->orderBy(['name' => SORT_ASC])->all());
    }


    /** GET admin-community/member-export-options -> masjids that have at least one member, with counts. */
    public function actionMemberExportOptions()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $rows = (new Query())
            ->select(['m.id', 'm.name', 'm.area', 'm.city', 'members' => 'COUNT(c.id)'])
            ->from(['m' => Masjid::tableName()])
            ->innerJoin(['c' => Customer::tableName()], 'c.masjid = CAST(m.id AS CHAR)')
            ->where(['c.deleted' => 0, 'c.active' => 1])
            ->groupBy(['m.id', 'm.name', 'm.area', 'm.city'])
            ->orderBy(['m.name' => SORT_ASC])
            ->all();

        return array_map(static fn (array $r): array => [
            'id' => (int)$r['id'],
            'name' => trim((string)$r['name']),
            'area' => (string)($r['area'] ?? ''),
            'city' => (string)($r['city'] ?? ''),
            'members' => (int)$r['members'],
        ], $rows);
    }


    /**
     * POST admin-community/member-export
     * { masjidIds: int[] (empty = all), genders: ('m'|'f')[] (empty = all), professions: string[] (empty = all), countOnly?: bool }
     * -> { generatedAt, total, masjids: [{ id, name, area, city, members: [...] }] }
     * Members = active users whose profile masjid is the masjid; masjids with no match are left out.
     */
    public function actionMemberExport()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        if (!Yii::$app->request->isPost) {
            Yii::$app->response->statusCode = 405;
            return ['error' => 'Use POST.'];
        }

        $body = Yii::$app->request->getBodyParams();
        $masjidIds = array_values(array_filter(array_map('intval', (array)($body['masjidIds'] ?? [])), static fn (int $id) => $id > 0));
        $genders = array_values(array_intersect(['m', 'f'], (array)($body['genders'] ?? [])));
        $professions = array_values(array_intersect(self::EXPORT_PROFESSIONS, (array)($body['professions'] ?? [])));

        $professionSql = "CASE
            WHEN c.employment_status IS NOT NULL AND c.employment_status <> '' THEN c.employment_status
            WHEN LOWER(TRIM(c.occupation)) = 'professional' THEN 'employed'
            WHEN LOWER(TRIM(c.occupation)) = 'student' THEN 'student'
            ELSE 'not_set' END";

        $query = (new Query())
            ->from(['c' => Customer::tableName()])
            ->innerJoin(['m' => Masjid::tableName()], 'c.masjid = CAST(m.id AS CHAR)')
            ->where(['c.deleted' => 0, 'c.active' => 1]);
        if ($masjidIds) {
            $query->andWhere(['m.id' => $masjidIds]);
        }
        if (count($genders) === 1) {
            // One gender chosen: users without a gender are left out. Both (or none) chosen: everyone.
            $query->andWhere(['c.gender' => $genders[0]]);
        }
        if ($professions) {
            $query->andWhere(['in', new \yii\db\Expression($professionSql), $professions]);
        }

        $countQuery = clone $query;
        $total = (int)$countQuery->count('c.id');
        $masjidCount = (int)(clone $query)->select('COUNT(DISTINCT m.id)')->scalar();
        if (!empty($body['countOnly'])) {
            return ['total' => $total, 'masjidCount' => $masjidCount];
        }
        if ($total > self::EXPORT_LIMIT) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'Too many members (' . $total . '). Narrow the filters to ' . self::EXPORT_LIMIT . ' or fewer.'];
        }

        $rows = $query
            ->select([
                'masjidId' => 'm.id', 'masjidName' => 'm.name', 'm.area', 'm.city',
                'c.firstname', 'c.lastname', 'c.gender', 'c.phone', 'c.occupation', 'c.designation',
                'c.company_name', 'c.college_name', 'profession' => new \yii\db\Expression($professionSql),
            ])
            ->orderBy(['m.name' => SORT_ASC, 'm.id' => SORT_ASC, 'c.firstname' => SORT_ASC, 'c.lastname' => SORT_ASC])
            ->all();

        $clean = static function ($value): string {
            $text = trim((string)$value);
            return in_array(strtolower($text), ['null', 'undefined'], true) ? '' : $text;
        };

        $masjids = [];
        foreach ($rows as $r) {
            $id = (int)$r['masjidId'];
            if (!isset($masjids[$id])) {
                $masjids[$id] = [
                    'id' => $id,
                    'name' => $clean($r['masjidName']),
                    'area' => $clean($r['area']),
                    'city' => $clean($r['city']),
                    'members' => [],
                ];
            }
            $occupation = $clean($r['occupation']);
            if (in_array(strtolower($occupation), ['professional', 'student'], true)) {
                $occupation = ''; // old signup category, not a job title
            }
            $title = $occupation !== '' ? $occupation : $clean($r['designation']);
            $org = $r['profession'] === 'student' ? $clean($r['college_name']) : $clean($r['company_name']);
            $masjids[$id]['members'][] = [
                'name' => trim($clean($r['firstname']) . ' ' . $clean($r['lastname'])),
                'gender' => in_array($r['gender'], ['m', 'f'], true) ? $r['gender'] : '',
                'phone' => $clean($r['phone']),
                'profession' => (string)$r['profession'],
                'occupation' => implode(' · ', array_filter([$title, $org])),
            ];
        }

        Yii::info([
            'event' => 'member-export',
            'admin' => (int)$admin->id,
            'masjidIds' => $masjidIds ?: 'all',
            'genders' => $genders ?: 'all',
            'professions' => $professions ?: 'all',
            'total' => $total,
        ], 'backoffice.export');

        return [
            'generatedAt' => date('Y-m-d H:i:s'),
            'total' => $total,
            'masjids' => array_values($masjids),
        ];
    }
}
