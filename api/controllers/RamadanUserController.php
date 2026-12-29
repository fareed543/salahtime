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

class RamadanUserController extends \yii\web\Controller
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


    public function actionUsers()
    {
        $cache = Yii::$app->cache;
        $headers = Yii::$app->request->headers;

        if (!$headers->has('Authorization')) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }

        $authorizationHeader = $headers->get('Authorization');
        $token = str_replace('Bearer ', '', $authorizationHeader);
        $user = Customer::find()->where(['authKey' => $token])->one();

        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }

        $programId = Yii::$app->request->get('programId');
        $programKey = $programId ?: 'all';

        if (!empty($programId) && !$this->canViewProgramSubscriptions((int)$programId, $user)) {
            Yii::$app->response->statusCode = 403;
            return \yii\helpers\Json::encode(['error' => 'You do not have permission to view this subscription list']);
        }

        $allowedProgramIds = [];
        if (empty($programId)) {
            $allowedProgramIds = $this->getSubscriptionVisibleProgramIds($user);
            if (empty($allowedProgramIds)) {
                Yii::$app->response->statusCode = 200;
                return \yii\helpers\Json::encode([
                    'list' => [],
                    'userImagePath' => Yii::$app->params['userImagePath'],
                    'imagePath' => Yii::$app->params['userImagePath']
                ]);
            }
        }

        $cacheKey = "users_list_v2_{$user->id}_{$programKey}";
        $users = $cache->get($cacheKey);

        if ($users === false) {
            $query = Customer::find()
                ->select([
                    'bt_customer.*',
                    'bt_masjid.name AS masjid',
                    'bt_program_customer.created_at AS subscription_date',
                    'bt_program_customer.id_program AS id_program'
                ])
                ->innerJoin('bt_program_customer', 'bt_program_customer.id_customer = bt_customer.id')
                ->leftJoin('bt_masjid', 'bt_masjid.id = bt_customer.masjid')
                ->orderBy(['bt_customer.id' => SORT_DESC])
                ->asArray();

            if (!empty($programId)) {
                $query->where(['bt_program_customer.id_program' => $programId]);
            } else {
                $query->where(['bt_program_customer.id_program' => $allowedProgramIds]);
            }

            $users = $query->all();
            $cache->set($cacheKey, $users, 60); // NF-012: was ~12 h, new enrolments did not show
        }

        $response = [
            'list' => $users,
            'userImagePath' => Yii::$app->params['userImagePath'],
            'imagePath' => Yii::$app->params['userImagePath']
        ];

        Yii::$app->response->statusCode = 200;
        return \yii\helpers\Json::encode($response);
    }

    
    


    public function actionGetUserSehri($id_customer)
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return Json::encode(['status' => 'error', 'message' => 'Unauthorized']);
        }

        // Fetch saved records for the given customer
        $savedObservations = RamadanSehriSubscription::find()
            ->where(['id_customer' => $id_customer])
            ->asArray()
            ->all();

        if (!$savedObservations) {
            return Json::encode([
                'status' => 'error',
                'message' => 'No records found for this customer'
            ]);
        }

        // Format response to match expected structure
        $formattedData = [];
        foreach ($savedObservations as $record) {
            $formattedData[] = [
                'date' => date('d-M-Y', strtotime($record['date'])), // Convert to expected format
                'observed' => $record['opt']
            ];
        }

        return Json::encode([
            'status' => 'success',
            'data' => $formattedData
        ]);
    }



    public function actionSetUserSehri()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return Json::encode(['status' => 'error', 'message' => 'Unauthorized']);
        }

        $requestData = json_decode(Yii::$app->request->getRawBody(), true);

        if (!isset($requestData['setSehriObj']['id_customer']) || !isset($requestData['setSehriObj']['days'])) {
            return Json::encode(['status' => 'error', 'message' => 'Missing required fields']);
        }

        $savedObservations = [];

        foreach ($requestData['setSehriObj']['days'] as $observation) {
            $idCustomer = $requestData['setSehriObj']['id_customer'];
            $date = date('Y-m-d', strtotime($observation['date']));
            $opt = $observation['observed'];

            // Check if record already exists
            $model = RamadanSehriSubscription::findOne(['id_customer' => $idCustomer, 'date' => $date]);

            if (!$model) {
                $model = new RamadanSehriSubscription();
                $model->id_customer = $idCustomer;
                $model->date = $date;
            }

            // Update the observed value
            $model->opt = $opt;

            if (!$model->save()) {
                return Json::encode([
                    'status' => 'error',
                    'message' => 'Failed to save data',
                    'errors' => $model->errors
                ]);
            }

            $savedObservations[] = [
                'date' => $model->date,
                'observed' => $model->opt,
            ];
        }

        return Json::encode([
            'status' => 'success',
            'message' => 'Observations saved successfully',
            'data' => $savedObservations,
        ]);
    }



    public function actionUserMasjidList()
    {

        $user = $this->getAuthorizedUser();
        if ($user) {
            $halqaList = Masjid::find()
                ->where(['id_customer' => $user->id])
                ->orderBy(['id' => SORT_DESC])
                ->all();
            Yii::$app->response->statusCode = 200;
            return \yii\helpers\Json::encode($halqaList);
        } else {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }
    }
}
