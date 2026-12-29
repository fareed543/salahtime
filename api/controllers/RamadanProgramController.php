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

class RamadanProgramController extends \yii\web\Controller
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



    public function actionAllProgramsList()
    {
        $user = $this->getAuthorizedUser();
        
        if ($user) {
            $query = Program::find()
                ->alias('p')
                ->select('p.*')
                ->distinct()
                ->innerJoin('bt_halqa_masjid hm', 'p.id_halqa = hm.id_halqa') // Join with bt_halqa_masjid
                ->innerJoin('bt_masjid m', 'hm.id_masjid = m.id') // Join with bt_masjid
                ->orderBy(['p.id' => SORT_DESC]); // Sort programs by ID
    
            // Check if 'pincode' parameter is provided
            $pincode = Yii::$app->request->get('pincode');
            if (!empty($pincode)) {
                $query->andWhere(['m.pincode' => $pincode]);
            }
    
            $programList = array_map(function (array $program) use ($user) {
                return $this->serializeProgramSummary($program, $user);
            }, $query->asArray()->all());
    
            Yii::$app->response->statusCode = 200;
            return \yii\helpers\Json::encode($programList);
        } else {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }
    }

    
    public function actionProgramList()
    {
        // Organizer 1  
        // Volunteer 2  
        // Subscriber 3  

        $user = $this->getAuthorizedUser();

        $query = Program::find()->alias('p')->select('p.*')->orderBy(['p.id' => SORT_DESC]);

        $programList = array_map(function (array $program) use ($user) {
            return $this->serializeProgramSummary($program, $user);
        }, $query->asArray()->all());

        Yii::$app->response->statusCode = 200;
        return \yii\helpers\Json::encode($programList);
    }



    
    public function actionProgramDetails()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            return $this->fail(401, 'Unauthorized');
        }

        $request = json_decode(Yii::$app->request->getRawBody(), true);

        if (!isset($request['id'])) {
            Yii::$app->response->statusCode = 400;
            return \yii\helpers\Json::encode(['error' => 'Invalid request, missing Program ID']);
        }

        $program = Program::findOne($request['id']);
        if (!$program) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Program not found']);
        }

        $mappedUsers = ProgramCustomer::find()
        ->alias('pc') // Alias for bt_program_customer
        ->select([
            'c.id',
            'c.firstname',
            'c.lastname',
            'pc.role' // Fetch role from ProgramCustomer
        ])
        ->innerJoin('bt_customer c', 'c.id = pc.id_customer')
        ->where(['pc.id_program' => $request['id']])
        ->andWhere(['in', 'pc.role', [1, 2]]) // Ensure the correct alias for 'role'
        ->asArray()
        ->all();

        $currentUserProgramRole = $user ? ProgramCustomer::find()
            ->select('role')
            ->where([
                'id_program' => $request['id'],
                'id_customer' => $user->id
            ])
            ->scalar() : false;

        $canManageMembers = $user && (
            (int)$user->id === 1 ||
            (int)$program->id_customer === (int)$user->id ||
            (int)$currentUserProgramRole === 1
        );
    

        Yii::$app->response->statusCode = 200;
        return \yii\helpers\Json::encode([
            'program' => $this->serializeProgramSummary($program->toArray(), $user),
            'mapped_users' => $mappedUsers,
            'current_user_program_role' => $currentUserProgramRole !== false ? (int)$currentUserProgramRole : null,
            'can_manage_members' => $canManageMembers
        ]);
    }



    public function actionSaveProgram()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }
    
        $data = json_decode(Yii::$app->request->getRawBody(), true);
        $programId = $data['id'] ?? null;
        $program = $programId ? Program::findOne($programId) : new Program();
    
        if ($programId && !$program) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Program not found']);
        }

        if ($programId && (int)$program->id_customer !== (int)$user->id) {
            Yii::$app->response->statusCode = 403;
            return Json::encode(['error' => 'You can edit only your own program.']);
        }
    
        // Assign data to the Program model
        if (!$programId) {
            $program->id_customer = $user->id;
        }
        $program->name = $data['name'] ?? null;
        $program->code = $data['code'] ?? null;
        $programType = $data['program_type'] ?? 'general';
        $program->program_type = in_array($programType, ['general', 'sehri', 'iftar'], true)
            ? $programType
            : 'general';
        // NF-012 rev: the form picks an existing area (id_halqa) or types a new one (area_name + id_city).
        if (empty($data['id_halqa']) && !empty($data['area_name'])) {
            $area = $this->findOrCreateArea((string)$data['area_name'], (int)($data['id_city'] ?? 0), $data['area_lat'] ?? null, $data['area_lng'] ?? null, $user);
            if (!$area instanceof Halqa) {
                return $area;
            }
            $data['id_halqa'] = $area->id;
        }
        if (!empty($data['id_halqa']) && !Halqa::find()->where(['id' => (int)$data['id_halqa']])->exists()) {
            return $this->fail(422, 'Pick the area from the list or type a new one.', ['key' => 'id_halqa']);
        }
        $program->id_halqa = $data['id_halqa'] ?? null;
        $program->start_date = $data['start_date'] ?? null;
        $program->end_date = $data['end_date'] ?? null;
        $program->contact_number = $data['contact_number'] ?? null;
        $program->email = $data['email'] ?? null;
        // CR-024: optional WhatsApp group link (validated by the model).
        if (array_key_exists('whatsapp_group_url', $data)) {
            $link = trim((string)($data['whatsapp_group_url'] ?? ''));
            $program->whatsapp_group_url = $link === '' ? null : $link;
        }
        $program->registration_allowed = (int)($data['registration_allowed'] ?? 1) ? 1 : 0;
        $program->max_participants = $data['max_participants'] ?? 100;
        $program->waitlist_enabled = (int)($data['waitlist_enabled'] ?? 1) ? 1 : 0;
        $program->description = $data['description'] ?? null;
        $program->status = $data['status'] ?? 'active';
        // NF-012: range for "Programs near you" and who may join.
        $program->radius_km = isset($data['radius_km']) && is_numeric($data['radius_km']) ? (int)$data['radius_km'] : ($program->radius_km ?: 10);
        $openTo = $data['open_to'] ?? ($program->open_to ?: 'both');
        $program->open_to = in_array($openTo, ['both', 'm', 'f'], true) ? $openTo : 'both';
    
        $isNewProgram = empty($programId);

        if ($program->save()) {
            if ($isNewProgram) {
                $creatorAssignment = ProgramCustomer::findOne([
                    'id_customer' => $user->id,
                    'id_program' => $program->id
                ]);

                if (!$creatorAssignment) {
                    $creatorAssignment = new ProgramCustomer();
                    $creatorAssignment->id_customer = $user->id;
                    $creatorAssignment->id_program = $program->id;
                    $creatorAssignment->role = 1;
                    $creatorAssignment->created_at = date('Y-m-d H:i:s');

                    if (!$creatorAssignment->save()) {
                        Yii::$app->response->statusCode = 422;
                        return \yii\helpers\Json::encode($creatorAssignment->getErrors());
                    }
                } elseif ((int)$creatorAssignment->role !== 1) {
                    $creatorAssignment->role = 1;
                    if (!$creatorAssignment->save()) {
                        Yii::$app->response->statusCode = 422;
                        return \yii\helpers\Json::encode($creatorAssignment->getErrors());
                    }
                }
            }

            Yii::$app->response->statusCode = $programId ? 200 : 201;
            return \yii\helpers\Json::encode($program);
        } else {
            Yii::$app->response->statusCode = 422;
            return \yii\helpers\Json::encode($program->getErrors());
        }
    }


    public function actionDeleteProgram()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return Json::encode(['error' => 'Unauthorized']);
        }

        $request = Yii::$app->request->post();
        if (empty($request)) {
            $request = json_decode(Yii::$app->request->getRawBody(), true) ?? [];
        }

        $programId = $request['id'] ?? $request['id_program'] ?? null;
        if (!$programId) {
            Yii::$app->response->statusCode = 400;
            return Json::encode(['error' => 'Program ID is required']);
        }

        $program = Program::findOne($programId);
        if (!$program) {
            Yii::$app->response->statusCode = 404;
            return Json::encode(['error' => 'Program not found']);
        }

        $isSuperAdmin = (int)$user->id_customer_type === 1;
        $isOwner = (int)$program->id_customer === (int)$user->id;
        if (!$isOwner && !$isSuperAdmin) {
            Yii::$app->response->statusCode = 403;
            return Json::encode(['error' => 'You can delete only your own program.']);
        }

        $isExpired = !empty($program->end_date) && $program->end_date < date('Y-m-d');
        if ($isExpired && !$isSuperAdmin) {
            Yii::$app->response->statusCode = 403;
            return Json::encode([
                'error' => 'This program has ended and can only be deleted by a super admin.',
                'warning' => true,
            ]);
        }

        ProgramCustomer::deleteAll(['id_program' => $program->id]);

        if ($program->delete()) {
            Yii::$app->response->statusCode = 200;
            return Json::encode(['message' => 'Program deleted successfully']);
        }

        Yii::$app->response->statusCode = 500;
        return Json::encode(['error' => 'Failed to delete program']);
    }

    

    public function actionCheckProgram()
    {
        $registrationCode = Yii::$app->request->get('code'); // Fetch 'code' from query params
    
        if (!$registrationCode) {
            Yii::$app->response->statusCode = 400;
            return \yii\helpers\Json::encode(['error' => 'Invalid request, missing registration code']);
        }
    
        // Fetch the Program and its Halqa
        $program = Program::find()->where(['code' => $registrationCode])->one();
    
        if (!$program) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Program not found']);
        }
    
        // Fetch Halqa using the id_halqa field from the Program table
        $halqa = Halqa::find()->where(['id' => $program->id_halqa])->asArray()->one();
    
        if (!$halqa) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Halqa not found']);
        }
    
        // Fetch Masjids mapped to this Halqa
        $masjids = HalqaMasjid::find()
            ->select(['bt_masjid.id', 'bt_masjid.name'])
            ->innerJoin('bt_masjid', 'bt_masjid.id = bt_halqa_masjid.id_masjid')
            ->where(['bt_halqa_masjid.id_halqa' => $halqa['id']])
            ->asArray()
            ->all();
    
        // Return Program, Halqa, and Masjids
        Yii::$app->response->statusCode = 200;
        return \yii\helpers\Json::encode([
            'program' => ['id' => $program->id, 'name' => $program->name],
            'halqa' => [
                'id' => $halqa['id'],
                'name' => $halqa['name'],
                'masjids' => $masjids,  // List of Masjids inside this Halqa
            ],
        ]);
    }


    /**
     * POST {id_program}: enrol or leave (toggle). Respects open_to (gender), registration_allowed,
     * max_participants and the waitlist.
     */
    public function actionProgramEnrollment()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            return $this->fail(401, 'Unauthorized');
        }

        $request = $this->readJsonBody();
        $program = !empty($request['id_program']) ? Program::findOne((int)$request['id_program']) : null;
        if (!$program) {
            return $this->fail(404, 'Program not found');
        }
        if ($this->isProgramEnded($program)) {
            return $this->fail(422, 'This program is closed for subscription changes');
        }

        $existing = ProgramCustomer::findOne([
            'id_customer' => $user->id,
            'id_program' => $program->id,
            'role' => 3,
        ]);

        if ($existing) {
            if ($existing->delete() === false) {
                return $this->fail(500, 'Failed to unsubscribe');
            }
            $this->promoteFromWaitlist($program);
            return $this->ok([
                'message' => 'Unsubscribed successfully',
                'entrolled' => 0,
                'enrolment_status' => null,
                'subscription_count' => $this->enrolledCount($program),
            ]);
        }

        if (!(int)$program->registration_allowed) {
            return $this->fail(422, 'Registration is closed for this program.');
        }
        $openTo = $program->open_to ?: 'both';
        if ($openTo !== 'both') {
            $gender = $this->viewerGender($user);
            if ($gender === null) {
                return $this->fail(409, 'Select your gender to join this program.', ['code' => 'gender_required']);
            }
            if ($gender !== $openTo) {
                return $this->fail(422, $openTo === 'f' ? 'This program is for sisters only.' : 'This program is for brothers only.');
            }
        }

        $status = $this->newSubscriberStatus($program);
        if ($status === null) {
            return $this->fail(422, 'This program is full.', ['code' => 'program_full']);
        }

        $enrolment = new ProgramCustomer();
        $enrolment->role = 3;
        $enrolment->id_customer = $user->id;
        $enrolment->id_program = $program->id;
        $enrolment->status = $status;
        $enrolment->created_at = date('Y-m-d H:i:s');
        if (!$enrolment->save()) {
            return $this->fail(500, 'Failed to subscribe');
        }

        return $this->ok([
            'message' => $status === 'waitlisted' ? 'Added to the waitlist' : 'Subscribed successfully',
            'entrolled' => 1,
            'enrolment_status' => $status,
            'subscription_count' => $this->enrolledCount($program),
        ]);
    }


    /**
     * GET ?lat&lng: active programs open to the viewer whose halqa has a masjid within the
     * program's radius_km of that point, nearest first. Works without login (guest card).
     */
    public function actionProgramsNear()
    {
        $lat = Yii::$app->request->get('lat');
        $lng = Yii::$app->request->get('lng');
        if (!is_numeric($lat) || !is_numeric($lng) || abs((float)$lat) > 90 || abs((float)$lng) > 180) {
            return $this->fail(400, 'lat and lng are required');
        }
        $lat = (float)$lat;
        $lng = (float)$lng;

        $viewer = $this->getAuthorizedUser();
        $gender = $viewer ? $this->viewerGender($viewer) : null;

        $query = Program::find()
            ->where(['status' => 'active', 'registration_allowed' => 1])
            ->andWhere(['>=', 'end_date', date('Y-m-d')]);
        if ($gender !== null) {
            $query->andWhere(['open_to' => ['both', $gender]]);
        }
        $programs = $query->asArray()->all();
        if (!$programs) {
            return $this->ok(['list' => []]);
        }

        $halqaIds = array_values(array_unique(array_map(function ($p) {
            return (int)$p['id_halqa'];
        }, $programs)));
        // Each area's point nearest to the user: a masjid, else the area's saved location, else its city.
        $points = $this->areaLocations($halqaIds, [$lat, $lng]);
        $masjidNames = (new Query())
            ->select(['hm.id_halqa', 'm.id', 'm.name', 'm.latitude', 'm.longitude'])
            ->from('bt_halqa_masjid hm')
            ->innerJoin('bt_masjid m', 'm.id = hm.id_masjid')
            ->where(['hm.id_halqa' => $halqaIds])
            ->all();
        $areaNames = (new Query())->select(['h.id', 'h.name', 'c.name AS city'])->from('bt_halqa h')
            ->leftJoin('bt_cities c', 'c.id = h.id_city')->where(['h.id' => $halqaIds])->indexBy('id')->all();
        $nearestByHalqa = [];
        foreach ($points as $halqaId => $point) {
            $masjid = null;
            foreach ($masjidNames as $m) {
                if ((int)$m['id_halqa'] === $halqaId && (float)$m['latitude'] === $point[0] && (float)$m['longitude'] === $point[1]) {
                    $masjid = $m;
                    break;
                }
            }
            $area = $areaNames[$halqaId] ?? null;
            $nearestByHalqa[$halqaId] = [
                'distance' => $this->distanceKm($lat, $lng, $point[0], $point[1]),
                'masjid_id' => $masjid ? (int)$masjid['id'] : null,
                // Shown under the program name: the masjid, else "Area, City".
                'masjid_name' => $masjid ? $masjid['name'] : ($area ? trim($area['name'] . ($area['city'] ? ', ' . $area['city'] : '')) : null),
            ];
        }

        $list = [];
        foreach ($programs as $program) {
            $nearest = $nearestByHalqa[(int)$program['id_halqa']] ?? null;
            $radius = max(1, (int)($program['radius_km'] ?? 10));
            if (!$nearest || $nearest['distance'] > $radius) {
                continue;
            }
            $list[] = array_merge($this->serializeProgramSummary($program, $viewer), [
                'distance_km' => round($nearest['distance'], 1),
                'masjid_id' => $nearest['masjid_id'],
                'masjid_name' => $nearest['masjid_name'],
            ]);
        }
        usort($list, function ($a, $b) {
            return $a['distance_km'] <=> $b['distance_km'];
        });

        return $this->ok(['list' => array_slice($list, 0, 10)]);
    }


    /**
     * GET ?id_program[&gender=m|f]: program members. Admin / volunteers see everyone with contact
     * details; an enrolled member sees only members of their own gender (name + photo).
     */
    public function actionProgramMembers()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            return $this->fail(401, 'Unauthorized');
        }
        $program = Program::findOne((int)Yii::$app->request->get('id_program'));
        if (!$program) {
            return $this->fail(404, 'Program not found');
        }

        $role = $this->programRole($program, $user);
        $team = $this->isTeamRole($role);
        if ($role === null) {
            return $this->fail(403, 'Join this program to see its members.');
        }

        $query = (new Query())
            ->select([
                'c.id', 'c.firstname', 'c.lastname', 'c.image', 'c.gender', 'c.phone', 'c.email',
                'c.occupation', 'c.company_name', 'c.designation', 'c.employment_status', 'c.pincode',
                'c.masjid', 'm.name AS masjid_name', 'pc.role', 'pc.status', 'pc.created_at AS joined_at',
            ])
            ->from('bt_program_customer pc')
            ->innerJoin('bt_customer c', 'c.id = pc.id_customer')
            ->leftJoin('bt_masjid m', 'm.id = c.masjid')
            ->where(['pc.id_program' => $program->id])
            ->orderBy(['pc.role' => SORT_ASC, 'c.firstname' => SORT_ASC, 'c.lastname' => SORT_ASC]);

        $gender = null;
        if ($team) {
            $gender = Yii::$app->request->get('gender');
            $gender = in_array($gender, ['m', 'f'], true) ? $gender : null;
            if ($gender !== null) {
                $query->andWhere(['c.gender' => $gender]);
            }
        } else {
            $gender = $this->viewerGender($user);
            if ($gender === null) {
                return $this->fail(409, 'Select your gender to see members.', ['code' => 'gender_required']);
            }
            $query->andWhere(['c.gender' => $gender]);
        }

        $list = [];
        foreach ($query->all() as $row) {
            $id = (int)$row['id'];
            if (isset($list[$id])) {
                continue; // Lowest role wins (admin > volunteer > subscriber).
            }
            if ((int)$row['id'] === (int)$program->id_customer) {
                $row['role'] = 1;
            }
            $list[$id] = $this->memberRow($row, $team);
        }
        // The creator may have no bt_program_customer row (older programs).
        if (!isset($list[(int)$program->id_customer])) {
            $owner = Customer::findOne($program->id_customer);
            // Same gender rule as the list: the team's filter, or the viewer's own gender.
            if ($owner && ($gender === null || $owner->gender === $gender)) {
                $list = [(int)$owner->id => $this->memberRow(array_merge($owner->toArray(), ['role' => 1, 'status' => 'enrolled']), $team)] + $list;
            }
        }

        $list = array_values($list);
        $counts = ['total' => count($list), 'm' => 0, 'f' => 0, 'volunteers' => 0, 'subscribers' => 0, 'waitlisted' => 0];
        foreach ($list as $member) {
            if (in_array($member['gender'], ['m', 'f'], true)) {
                $counts[$member['gender']]++;
            }
            if ($member['role'] === 2) {
                $counts['volunteers']++;
            } elseif ($member['role'] === 3) {
                $member['status'] === 'waitlisted' ? $counts['waitlisted']++ : $counts['subscribers']++;
            }
        }

        return $this->ok([
            'list' => $list,
            'counts' => $counts,
            'viewer_role' => $role,
            'can_manage' => $team,
            'is_admin' => $role === 'admin',
            'program_ended' => $this->isProgramEnded($program),
            'imagePath' => Yii::$app->params['userImagePath'],
        ]);
    }


    /** GET ?id_program&query: team-only search of registered users to add (min 3 characters). */
    public function actionProgramMemberSearch()
    {
        $context = $this->requireProgramTeam(Yii::$app->request->get('id_program'));
        if (!is_array($context)) {
            return $context;
        }
        [$program] = $context;

        $term = trim((string)Yii::$app->request->get('query'));
        if (mb_strlen($term) < 3) {
            return $this->fail(400, 'Type at least 3 characters.');
        }

        $rows = Customer::find()
            ->select(['id', 'firstname', 'lastname', 'image', 'gender', 'phone'])
            ->where(['or', ['like', 'firstname', $term], ['like', 'lastname', $term], ['like', 'phone', $term]])
            ->andWhere(['or', ['deleted' => 0], ['deleted' => null]])
            ->orderBy(['firstname' => SORT_ASC])
            ->limit(15)
            ->asArray()
            ->all();

        $roles = ProgramCustomer::find()
            ->select(['id_customer', 'role'])
            ->where(['id_program' => $program->id, 'id_customer' => array_column($rows, 'id')])
            ->orderBy(['role' => SORT_ASC])
            ->asArray()
            ->all();
        $roleByCustomer = [];
        foreach ($roles as $r) {
            $roleByCustomer[(int)$r['id_customer']] = $roleByCustomer[(int)$r['id_customer']] ?? (int)$r['role'];
        }

        return $this->ok(['list' => array_map(function ($row) use ($roleByCustomer, $program) {
            $id = (int)$row['id'];
            return [
                'id' => $id,
                'firstname' => $row['firstname'],
                'lastname' => $row['lastname'],
                'image' => $row['image'],
                'gender' => $row['gender'] ?: null,
                'phone' => $this->maskPhone($row['phone']),
                'role' => $id === (int)$program->id_customer ? 1 : ($roleByCustomer[$id] ?? null),
            ];
        }, $rows)]);
    }


    /**
     * POST {id_program, id_customer, role}: role 2 volunteer, 3 subscriber, 0 remove from program.
     * Admin and volunteers may add members and make volunteers; only the admin demotes or removes
     * a volunteer. The admin / organisers cannot be changed here.
     */
    public function actionProgramMemberRole()
    {
        $data = $this->readJsonBody();
        $context = $this->requireProgramTeam($data['id_program'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user, $role] = $context;

        if ($this->isProgramEnded($program)) {
            return $this->fail(422, 'This program has ended.');
        }
        $newRole = (int)($data['role'] ?? -1);
        if (!in_array($newRole, [0, 2, 3], true)) {
            return $this->fail(400, 'Role must be 2 (volunteer), 3 (subscriber) or 0 (remove).');
        }
        $target = Customer::findOne((int)($data['id_customer'] ?? 0));
        if (!$target) {
            return $this->fail(404, 'User not found');
        }

        $currentRoles = array_map('intval', ProgramCustomer::find()
            ->select('role')
            ->where(['id_program' => $program->id, 'id_customer' => $target->id])
            ->column());
        if ((int)$target->id === (int)$program->id_customer || in_array(1, $currentRoles, true)) {
            return $this->fail(403, 'The program admin cannot be changed here.');
        }
        // CR-024: only the admin makes someone a volunteer.
        if ($newRole === 2 && $role !== 'admin') {
            return $this->fail(403, 'Only the program admin can add a volunteer.');
        }
        if (in_array(2, $currentRoles, true) && $newRole !== 2 && $role !== 'admin') {
            return $this->fail(403, 'Only the program admin can remove a volunteer.');
        }

        $current = in_array(2, $currentRoles, true) ? 2 : (in_array(3, $currentRoles, true) ? 3 : 0);
        if ($current === $newRole) {
            return $this->ok(['message' => 'No change', 'role' => $newRole]);
        }

        $status = 'enrolled';
        if ($newRole === 3) {
            $status = $this->newSubscriberStatus($program);
            if ($status === null) {
                return $this->fail(422, 'This program is full.', ['code' => 'program_full']);
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            ProgramCustomer::deleteAll(['id_program' => $program->id, 'id_customer' => $target->id, 'role' => [2, 3]]);
            if ($newRole !== 0) {
                $row = new ProgramCustomer();
                $row->id_program = $program->id;
                $row->id_customer = $target->id;
                $row->role = $newRole;
                $row->status = $status;
                $row->added_by = $user->id;
                $row->created_at = date('Y-m-d H:i:s');
                if (!$row->save()) {
                    throw new \RuntimeException(Json::encode($row->getErrors()));
                }
            }
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e->getMessage(), __METHOD__);
            return $this->fail(500, 'Could not update the member.');
        }

        if ($current === 3 && $newRole !== 3) {
            $this->promoteFromWaitlist($program);
        }

        $messages = [0 => 'Removed from the program', 2 => 'Now a volunteer', 3 => $status === 'waitlisted' ? 'Added to the waitlist' : 'Now a subscriber'];
        return $this->ok(['message' => $messages[$newRole], 'role' => $newRole, 'status' => $newRole ? $status : null]);
    }


    /**
     * POST {id_program, firstname, lastname, phone, gender}: team adds someone who is not on the
     * app yet. An existing account with that mobile is enrolled instead. No SMS is sent (NF-012 Q4);
     * the person signs in later through "Forgot password" with their mobile.
     */
    public function actionProgramAddMember()
    {
        $data = $this->readJsonBody();
        $context = $this->requireProgramTeam($data['id_program'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user] = $context;

        if ($this->isProgramEnded($program)) {
            return $this->fail(422, 'This program has ended.');
        }

        $phone = preg_replace('/\D+/', '', (string)($data['phone'] ?? ''));
        $firstname = trim(preg_replace('/\s+/u', ' ', (string)($data['firstname'] ?? '')));
        $lastname = trim(preg_replace('/\s+/u', ' ', (string)($data['lastname'] ?? '')));
        $gender = (string)($data['gender'] ?? '');
        if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
            return $this->fail(422, 'Enter a valid 10-digit mobile number starting with 6-9', ['key' => 'phone']);
        }

        $customer = Customer::find()->where(['username' => $phone])->orWhere(['phone' => $phone])->one();
        $created = false;
        if (!$customer) {
            if (mb_strlen($firstname) < 2 || mb_strlen($firstname) > 50 || !preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'-]*$/u", $firstname)) {
                return $this->fail(422, 'Enter the first name using letters only', ['key' => 'firstname']);
            }
            if ($lastname !== '' && (mb_strlen($lastname) > 50 || !preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'-]*$/u", $lastname))) {
                return $this->fail(422, 'Enter the last name using letters only', ['key' => 'lastname']);
            }
            if (!in_array($gender, ['m', 'f'], true)) {
                return $this->fail(422, 'Select a gender', ['key' => 'gender']);
            }
            $customer = new Customer();
            $customer->firstname = $firstname;
            $customer->lastname = $lastname;
            $customer->phone = $phone;
            $customer->username = $phone;
            $customer->email = '';
            $customer->gender = $gender;
            $customer->gender_confirmed = 1;
            $customer->password = Yii::$app->security->generateRandomString(24);
            $customer->image = 'no-image.jpg';
            $customer->active = 1;
            $customer->email_notification = 0;
            $customer->created_by = $user->id;
            if (!$customer->save()) {
                return $this->fail(422, 'Could not create the member.', ['details' => $customer->getErrors()]);
            }
            $created = true;
        }

        $currentRoles = array_map('intval', ProgramCustomer::find()
            ->select('role')
            ->where(['id_program' => $program->id, 'id_customer' => $customer->id])
            ->column());
        if ($currentRoles || (int)$customer->id === (int)$program->id_customer) {
            return $this->ok(['message' => 'Already a member of this program', 'id_customer' => (int)$customer->id, 'created' => false]);
        }

        $status = $this->newSubscriberStatus($program);
        if ($status === null) {
            return $this->fail(422, 'This program is full.', ['code' => 'program_full']);
        }
        $row = new ProgramCustomer();
        $row->id_program = $program->id;
        $row->id_customer = $customer->id;
        $row->role = 3;
        $row->status = $status;
        $row->added_by = $user->id;
        $row->created_at = date('Y-m-d H:i:s');
        if (!$row->save()) {
            return $this->fail(500, 'Could not add the member.');
        }

        return $this->ok([
            'message' => $status === 'waitlisted' ? 'Added to the waitlist' : 'Member added',
            'id_customer' => (int)$customer->id,
            'created' => $created,
            'status' => $status,
        ], 201);
    }


    /** POST {id_program, id_customer, token} — the team changes a subscriber's token (unique in the program). */
    public function actionProgramMemberToken()
    {
        $data = $this->readJsonBody();
        $context = $this->requireProgramTeam($data['id_program'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program] = $context;
        $token = (int)($data['token'] ?? 0);
        if ($token < 1 || $token > 99999) {
            return $this->fail(422, 'Token must be a number from 1 to 99999.', ['key' => 'token']);
        }
        $row = ProgramCustomer::find()->where(['id_program' => $program->id, 'id_customer' => (int)($data['id_customer'] ?? 0), 'role' => 3])->one();
        if (!$row) {
            return $this->fail(404, 'Not a subscriber of this program.');
        }
        $taken = ProgramCustomer::find()->where(['id_program' => $program->id, 'token' => $token])->andWhere(['<>', 'id', $row->id])->exists();
        if ($taken) {
            return $this->fail(422, 'Token ' . $token . ' is already given to someone else.', ['code' => 'token_taken']);
        }
        $row->updateAttributes(['token' => $token]);
        return $this->ok(['message' => 'Token saved', 'token' => $token]);
    }


    /** GET ?id_program&id_customer: a subscribed member's profile for the team to edit. */
    public function actionProgramMemberProfile()
    {
        $context = $this->requireEditableMember(Yii::$app->request->get('id_program'), Yii::$app->request->get('id_customer'));
        if (!is_array($context)) {
            return $context;
        }
        [, , $target] = $context;

        return $this->ok([
            'profile' => $this->editableProfile($target),
            'history' => $this->profileHistory((int)$target->id),
            'imagePath' => Yii::$app->params['userImagePath'],
        ]);
    }


    /**
     * POST {id_program, id_customer, ...fields}: the team updates a subscribed member's profile.
     * Not mobile, email, password, role or status. Latest save wins; each changed field is logged.
     */
    public function actionSaveProgramMemberProfile()
    {
        $data = $this->readJsonBody();
        $context = $this->requireEditableMember($data['id_program'] ?? null, $data['id_customer'] ?? null);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user, $target] = $context;

        $changes = $this->validatedProfileChanges($target, $data);
        if (isset($changes['error'])) {
            return $this->fail(422, $changes['error'], ['key' => $changes['key']]);
        }
        if (!$changes) {
            return $this->ok(['message' => 'No changes', 'profile' => $this->editableProfile($target)]);
        }

        $now = date('Y-m-d H:i:s');
        $transaction = Yii::$app->db->beginTransaction();
        try {
            foreach ($changes as $field => $value) {
                Yii::$app->db->createCommand()->insert('bt_customer_profile_history', [
                    'id_customer' => $target->id,
                    'changed_by' => $user->id,
                    'id_program' => $program->id,
                    'field' => $field,
                    'old_value' => (string)($target->getAttribute($field) ?? ''),
                    'new_value' => (string)$value,
                    'changed_at' => $now,
                ])->execute();
            }
            $attributes = $changes + ['profile_updated_by' => $user->id, 'profile_updated_at' => $now];
            if (isset($changes['gender'])) {
                $attributes['gender_confirmed'] = 1;
            }
            $target->updateAttributes($attributes);
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e->getMessage(), __METHOD__);
            return $this->fail(500, 'Could not save the profile.');
        }

        return $this->ok([
            'message' => 'Profile updated',
            'profile' => $this->editableProfile($target),
            'history' => $this->profileHistory((int)$target->id),
        ]);
    }
}
