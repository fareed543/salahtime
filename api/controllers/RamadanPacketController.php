<?php

namespace app\controllers;

use Yii;
use app\models\Member;
use DateTime;
use yii\db\Query;
use app\models\Customer;
use app\models\SubscriberPackets;
use app\models\RamadanSehriSubscription;
use app\models\EventMember;
use app\models\Halqa;
use app\models\Masjid;
use app\models\MasjidDetail;
use app\models\MasjidCommitteeMember;
use app\models\MasjidTiming;
use app\models\MasjidImage;
use app\models\HalqaMasjid;
use app\components\MasjidMailer;
use app\components\MasjidMedia;
use app\components\MasjidSlug;
use app\components\MasjidTimings;
use app\components\TimingBoardReader;
use app\components\ProgramMembership;
use app\components\ProgramDistribution;
use app\models\Program;
use app\models\ProgramCustomer;
use yii\helpers\Json;
use yii\web\Controller;
use yii\web\UploadedFile;
use app\components\RamadanHelpers;

class RamadanPacketController extends \yii\web\Controller
{
    use RamadanHelpers;

    

    // =============================================================================================
    // NF-012 Sehri & Iftar programs: roles, members, packets, stats, programs near you.
    // Program roles (bt_program_customer.role): 1 admin / organiser, 2 volunteer, 3 subscriber.
    // The program's creator and a super admin (id_role 1) always act as admin.
    // =============================================================================================

    private const PROFILE_EDITABLE_LIMITS = [
        'address' => 250, 'landmark' => 100, 'occupation' => 100, 'company_name' => 100,
        'designation' => 100, 'notes' => 500,
    ];

    private const EMPLOYMENT_STATUSES = ['employed', 'self_employed', 'student', 'not_working', 'retired'];


    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['corsFilter'] = [
            'class' => \yii\filters\Cors::class,
            'cors' => [
                'Origin' => Yii::$app->params['allowedOrigins'],
                'Access-Control-Request-Method' => ['FETCH', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'],
                'Access-Control-Allow-Credentials' => Yii::$app->params['corsAllowCredentials'],
                'Access-Control-Request-Headers' => ['*'],
                'Access-Control-Max-Age' => 86400,
            ],
        ];
        return $behaviors;
    }


    public function beforeAction($action)
    {
        if (in_array($action->id, [
            'check-program',
            'programs-near',
            'area-suggest',
            'city-search',
            'program-members',
            // NF-025 distribution (Bearer-token API, no browser cookies).
            'program-pass',
            'program-collect',
            'program-day',
            'program-collect-undo',
            'program-member-token',
            'program-member-search',
            'program-member-role',
            'program-add-member',
            'program-member-profile',
            'save-program-member-profile',
            'program-packets',
            'save-packets',
            'program-stats',
            'all-programs-list',
            'program-enrollment',
            'program-list',
            'program-details',
            'save-program',
            'delete-program',

            'masjid-user-list',
            'masjid-list',
            'masjid-details',
            'masjid-details',
            'save-masjid',
            'delete-masjid',
            'masjid-timing-capture',
            'masjid-timing-versions',
            'masjid-timing-restore',
            'masjid-image-upload',
            'masjid-image-delete',
            'halqa-list',
            'halqa-details',
            'save-halqa',
            'delete-halqa',
            'area-list',
            'area-details',
            'save-area',
            'delete-area',
            'set-user-sehri',
            'get-user-sehri',
            'events',
            'event',
            'event-details',
            'delete-event',
            'member-details',
            'member',
            'members-list',
            'delete-member'
        ])) {
            $this->enableCsrfValidation = false;
        }
        return parent::beforeAction($action);
    }


    /**
     * GET ?id_program — an enrolled subscriber's pass for today: QR text, token, today's packets,
     * today's receipt (when collected) and the last 7 collections.
     */
    public function actionProgramPass()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            return $this->fail(401, 'Unauthorized');
        }
        $program = Program::findOne((int)Yii::$app->request->get('id_program'));
        if (!$program) {
            return $this->fail(404, 'Program not found');
        }
        $row = ProgramCustomer::find()->where(['id_program' => $program->id, 'id_customer' => $user->id, 'role' => 3])->one();
        if (!$row) {
            return $this->fail(403, 'You are not a subscriber of this program.', ['code' => 'not_member']);
        }
        if (($row->status ?: 'enrolled') !== 'enrolled') {
            return $this->fail(403, 'You are on the waitlist.', ['code' => 'waitlisted']);
        }

        $today = ProgramDistribution::today();
        $isDay = ProgramDistribution::isProgramDay($program, $today);
        return $this->ok([
            'program' => ['id' => (int)$program->id, 'name' => (string)$program->name],
            'member' => ['name' => trim($user->firstname . ' ' . $user->lastname), 'token' => ProgramDistribution::ensureToken($program, (int)$user->id)],
            'date' => $today,
            'is_program_day' => $isDay,
            'pass' => $isDay ? ProgramDistribution::pass((int)$program->id, (int)$user->id, $today) : null,
            'packets_today' => ProgramDistribution::packetsPerPerson($program, $today)['packets'],
            'collected' => ProgramDistribution::collection((int)$program->id, (int)$user->id, $today),
            'history' => ProgramDistribution::history((int)$program->id, (int)$user->id),
        ]);
    }


    /**
     * POST {id_program, pass} (scan) or {id_program, id_customer} (Mark collected) — team only.
     * 200 recorded · 409 already collected today (with when / by whom) · 422 invalid pass, with a reason code.
     */
    public function actionProgramCollect()
    {
        $data = $this->readJsonBody();
        $context = $this->requireProgramTeam($data['id_program'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user] = $context;

        $today = ProgramDistribution::today();
        if (!ProgramDistribution::isProgramDay($program, $today)) {
            return $this->fail(422, 'Today is not a day of this program.', ['code' => 'not_program_day']);
        }

        $method = 'manual';
        $customerId = (int)($data['id_customer'] ?? 0);
        if (!empty($data['pass'])) {
            $method = 'scan';
            $pass = ProgramDistribution::readPass((string)$data['pass']);
            if (!$pass) {
                return $this->fail(422, 'This is not a SalahTime pass.', ['code' => 'bad_pass']);
            }
            if ($pass['program'] !== (int)$program->id) {
                return $this->fail(422, 'This pass is for another program.', ['code' => 'other_program']);
            }
            if ($pass['date'] !== $today) {
                return $this->fail(422, 'This is not today\'s pass.', ['code' => 'not_today', 'pass_date' => $pass['date']]);
            }
            $customerId = $pass['customer'];
        }

        $member = $customerId ? Customer::findOne($customerId) : null;
        $row = $member ? ProgramCustomer::find()->where(['id_program' => $program->id, 'id_customer' => $member->id, 'role' => 3])->one() : null;
        if (!$member || !$row) {
            return $this->fail(422, 'Not a subscriber of this program.', ['code' => 'not_member']);
        }
        if (($row->status ?: 'enrolled') !== 'enrolled') {
            return $this->fail(422, 'This subscriber is on the waitlist.', ['code' => 'waitlisted']);
        }

        $memberInfo = [
            'id' => (int)$member->id,
            'name' => trim($member->firstname . ' ' . $member->lastname),
            'gender' => (string)$member->gender,
            'image' => $member->image && $member->image !== 'no-image.jpg' ? Yii::$app->params['userImagePath'] . $member->image : null,
            'token' => ProgramDistribution::ensureToken($program, (int)$member->id),
        ];
        $result = ProgramDistribution::collect($program, $member, (int)$user->id, $method);
        if (!$result['ok']) {
            return $this->fail(409, 'Already collected today.', ['code' => 'duplicate', 'member' => $memberInfo, 'collected' => $result['duplicate']]);
        }
        return $this->ok(['message' => 'Collected', 'member' => $memberInfo, 'collected' => $result['collection']]);
    }


    /** GET ?id_program[&date] — packets per person for the day. POST {id_program, packets_per_person[, date]} — team sets it. */
    public function actionProgramDay()
    {
        $isPost = Yii::$app->request->isPost;
        $data = $isPost ? $this->readJsonBody() : Yii::$app->request->get();
        $context = $this->requireProgramTeam($data['id_program'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user, $role] = $context;

        $date = (string)($data['date'] ?? ProgramDistribution::today());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->fail(400, 'Invalid date.');
        }
        if ($isPost) {
            if ($date !== ProgramDistribution::today() && $role !== 'admin') {
                return $this->fail(403, 'Only the program admin can change another day.');
            }
            if ($date < (string)$program->start_date || $date > (string)$program->end_date) {
                return $this->fail(422, 'That date is outside the program.');
            }
            $packets = (int)($data['packets_per_person'] ?? 0);
            if ($packets < 1 || $packets > 99) {
                return $this->fail(422, 'Packets per person must be 1 to 99.', ['key' => 'packets_per_person']);
            }
            ProgramDistribution::setPacketsPerPerson($program, $date, $packets, (int)$user->id);
        }
        $value = ProgramDistribution::packetsPerPerson($program, $date);
        return $this->ok(['date' => $date, 'packets_per_person' => $value['packets'], 'set' => $value['set']]);
    }


    /** POST {id_program, id_customer, reason[, date]} — undo a collection (team: today; admin: any program day). */
    public function actionProgramCollectUndo()
    {
        $data = $this->readJsonBody();
        $context = $this->requireProgramTeam($data['id_program'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user, $role] = $context;
        $date = (string)($data['date'] ?? ProgramDistribution::today());
        if ($date !== ProgramDistribution::today() && $role !== 'admin') {
            return $this->fail(403, 'Only the program admin can undo another day.');
        }
        $reason = trim((string)($data['reason'] ?? ''));
        if (mb_strlen($reason) < 3) {
            return $this->fail(422, 'Give a reason.', ['key' => 'reason']);
        }
        if (!ProgramDistribution::undo($program, (int)($data['id_customer'] ?? 0), $date, $reason, (int)$user->id)) {
            return $this->fail(404, 'Nothing was collected that day.');
        }
        return $this->ok(['message' => 'Undone']);
    }


    /** GET ?id_program&date=Y-m-d[&gender]: subscribers with that day's packets (team only). */
    public function actionProgramPackets()
    {
        $context = $this->requireProgramTeam(Yii::$app->request->get('id_program'));
        if (!is_array($context)) {
            return $context;
        }
        [$program, , $role] = $context;

        $date = $this->readDate(Yii::$app->request->get('date')) ?? date('Y-m-d');
        $query = (new Query())
            ->select([
                'c.id', 'c.firstname', 'c.lastname', 'c.image', 'c.gender', 'c.phone',
                'sp.packets', 'sp.token', 'sp.updated_at', 'r.firstname AS recorded_by_name',
                // NF-025: the subscriber's own token, and when / how today's packets were collected.
                'pc.token AS member_token', 'sp.collected_at', 'sp.method',
            ])
            ->from('bt_program_customer pc')
            ->innerJoin('bt_customer c', 'c.id = pc.id_customer')
            ->leftJoin('bt_subscriber_packets sp', 'sp.id_program = pc.id_program AND sp.id_customer = pc.id_customer AND sp.date = :d', [':d' => $date])
            ->leftJoin('bt_customer r', 'r.id = sp.recorded_by')
            ->where(['pc.id_program' => $program->id, 'pc.role' => 3, 'pc.status' => 'enrolled'])
            ->orderBy(['c.firstname' => SORT_ASC, 'c.lastname' => SORT_ASC]);
        $gender = Yii::$app->request->get('gender');
        if (in_array($gender, ['m', 'f'], true)) {
            $query->andWhere(['c.gender' => $gender]);
        }

        $list = [];
        $totalPackets = 0;
        $entered = 0;
        foreach ($query->all() as $row) {
            $hasEntry = $row['packets'] !== null;
            $totalPackets += (int)$row['packets'];
            $entered += $hasEntry ? 1 : 0;
            $list[] = [
                'id' => (int)$row['id'],
                'firstname' => $row['firstname'],
                'lastname' => $row['lastname'],
                'image' => $row['image'],
                'gender' => $row['gender'] ?: null,
                'phone' => $row['phone'],
                'packets' => $hasEntry ? (int)$row['packets'] : null,
                'token' => $row['member_token'] !== null ? (int)$row['member_token'] : ($row['token'] !== null ? (int)$row['token'] : null),
                'recorded_by_name' => $row['recorded_by_name'],
                'updated_at' => $row['updated_at'],
                'collected_at' => $hasEntry ? ($row['collected_at'] ?: $row['updated_at']) : null,
                'method' => $hasEntry ? ($row['method'] ?: 'manual') : null,
            ];
        }

        return $this->ok([
            'date' => $date,
            'list' => $list,
            'totals' => ['members' => count($list), 'entered' => $entered, 'packets' => $totalPackets],
            'editable' => $this->isPacketDateEditable($program, $date),
            'viewer_role' => $role,
            // NF-025: today's packets per person and whether scanning is open today.
            'packets_per_person' => ProgramDistribution::packetsPerPerson($program, $date)['packets'],
            'packets_per_person_set' => ProgramDistribution::packetsPerPerson($program, $date)['set'],
            'is_today' => $date === ProgramDistribution::today(),
            'can_collect' => $date === ProgramDistribution::today() && ProgramDistribution::isProgramDay($program),
            'imagePath' => Yii::$app->params['userImagePath'],
        ]);
    }


    /**
     * POST {id_program, date, entries: [{id_customer, packets, token?}]}: team saves the day's
     * packets. One row per program + member + day; saving again corrects it.
     */
    public function actionSavePackets()
    {
        $data = $this->readJsonBody();
        $context = $this->requireProgramTeam($data['id_program'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user] = $context;

        $date = $this->readDate($data['date'] ?? null);
        if ($date === null) {
            return $this->fail(400, 'A valid date is required.');
        }
        if (!$this->isPacketDateEditable($program, $date)) {
            return $this->fail(422, 'Packets can be entered only for days of the program, up to tomorrow.');
        }
        $entries = is_array($data['entries'] ?? null) ? $data['entries'] : [];
        if (!$entries || count($entries) > 1000) {
            return $this->fail(400, 'No packets to save.');
        }

        $subscriberIds = array_map('intval', ProgramCustomer::find()
            ->select('id_customer')
            ->where(['id_program' => $program->id, 'role' => 3, 'status' => 'enrolled'])
            ->column());
        $subscriberIds = array_flip($subscriberIds);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $saved = 0;
            foreach ($entries as $entry) {
                $customerId = (int)($entry['id_customer'] ?? 0);
                if (!isset($subscriberIds[$customerId])) {
                    throw new \InvalidArgumentException('Member ' . $customerId . ' is not a subscriber of this program.');
                }
                $packets = $entry['packets'] ?? null;
                if (!is_numeric($packets) || (float)$packets != (int)$packets || (int)$packets < 0 || (int)$packets > 999) {
                    throw new \InvalidArgumentException('Packets must be a whole number from 0 to 999.');
                }
                $token = $entry['token'] ?? null;
                if ($token !== null && $token !== '' && (!is_numeric($token) || (int)$token < 0)) {
                    throw new \InvalidArgumentException('Token must be a number.');
                }

                $row = SubscriberPackets::findOne(['id_program' => $program->id, 'id_customer' => $customerId, 'date' => $date]);
                if (!$row) {
                    $row = new SubscriberPackets();
                    $row->id_program = $program->id;
                    $row->id_customer = $customerId;
                    $row->date = $date;
                    $row->created_at = date('Y-m-d H:i:s');
                }
                $row->packets = (int)$packets;
                $row->token = ($token === null || $token === '') ? null : (int)$token;
                $row->recorded_by = $user->id;
                $row->updated_at = date('Y-m-d H:i:s');
                if (!$row->save()) {
                    throw new \RuntimeException(Json::encode($row->getErrors()));
                }
                $saved++;
            }
            $transaction->commit();
        } catch (\InvalidArgumentException $e) {
            $transaction->rollBack();
            return $this->fail(422, $e->getMessage());
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e->getMessage(), __METHOD__);
            return $this->fail(500, 'Could not save the packets.');
        }

        $totals = (new Query())
            ->select(['COUNT(*) AS entered', 'COALESCE(SUM(packets), 0) AS packets'])
            ->from(SubscriberPackets::tableName())
            ->where(['id_program' => $program->id, 'date' => $date])
            ->one();

        return $this->ok([
            'message' => 'Saved',
            'saved' => $saved,
            'date' => $date,
            'totals' => ['entered' => (int)$totals['entered'], 'packets' => (int)$totals['packets']],
        ]);
    }


    /** GET ?id_program: program dashboard numbers (team only). */
    public function actionProgramStats()
    {
        $context = $this->requireProgramTeam(Yii::$app->request->get('id_program'));
        if (!is_array($context)) {
            return $context;
        }
        [$program] = $context;
        $today = date('Y-m-d');

        $roleCounts = (new Query())
            ->select(['pc.role', 'pc.status', 'c.gender', 'COUNT(DISTINCT pc.id_customer) AS n'])
            ->from('bt_program_customer pc')
            ->innerJoin('bt_customer c', 'c.id = pc.id_customer')
            ->where(['pc.id_program' => $program->id])
            ->groupBy(['pc.role', 'pc.status', 'c.gender'])
            ->all();
        $counts = ['subscribers' => 0, 'waitlisted' => 0, 'volunteers' => 0, 'brothers' => 0, 'sisters' => 0];
        foreach ($roleCounts as $r) {
            $n = (int)$r['n'];
            if ((int)$r['role'] === 2) {
                $counts['volunteers'] += $n;
            } elseif ((int)$r['role'] === 3) {
                if ($r['status'] === 'waitlisted') {
                    $counts['waitlisted'] += $n;
                    continue;
                }
                $counts['subscribers'] += $n;
                if ($r['gender'] === 'f') {
                    $counts['sisters'] += $n;
                } else {
                    $counts['brothers'] += $n;
                }
            }
        }

        $perDay = (new Query())
            ->select(['date', 'SUM(packets) AS packets', 'COUNT(*) AS members'])
            ->from(SubscriberPackets::tableName())
            ->where(['id_program' => $program->id])
            ->groupBy(['date'])
            ->orderBy(['date' => SORT_ASC])
            ->all();
        $packetsTotal = 0;
        $packetsToday = 0;
        foreach ($perDay as &$day) {
            $day['packets'] = (int)$day['packets'];
            $day['members'] = (int)$day['members'];
            $packetsTotal += $day['packets'];
            if ($day['date'] === $today) {
                $packetsToday = $day['packets'];
            }
        }
        unset($day);

        $noPacketsToday = (new Query())
            ->select(['c.id', 'c.firstname', 'c.lastname', 'c.phone', 'c.gender'])
            ->from('bt_program_customer pc')
            ->innerJoin('bt_customer c', 'c.id = pc.id_customer')
            ->leftJoin('bt_subscriber_packets sp', 'sp.id_program = pc.id_program AND sp.id_customer = pc.id_customer AND sp.date = :d', [':d' => $today])
            ->where(['pc.id_program' => $program->id, 'pc.role' => 3, 'pc.status' => 'enrolled', 'sp.id' => null])
            ->orderBy(['c.firstname' => SORT_ASC])
            ->limit(100)
            ->all();

        $start = strtotime((string)$program->start_date);
        $end = strtotime((string)$program->end_date);
        $daysTotal = ($start && $end) ? (int)round(($end - $start) / 86400) + 1 : null;
        $daysLeft = $end ? max(0, (int)round(($end - strtotime($today)) / 86400) + ($program->end_date >= $today ? 1 : 0)) : null;

        return $this->ok([
            'counts' => $counts,
            'packets_today' => $packetsToday,
            'packets_total' => $packetsTotal,
            'days_total' => $daysTotal,
            'days_left' => $daysLeft,
            'per_day' => $perDay,
            'no_packets_today' => array_map(function ($c) {
                return ['id' => (int)$c['id'], 'firstname' => $c['firstname'], 'lastname' => $c['lastname'], 'phone' => $c['phone'], 'gender' => $c['gender'] ?: null];
            }, $noPacketsToday),
            'today' => $today,
            'is_ended' => $this->isProgramEnded($program),
        ]);
    }
}
