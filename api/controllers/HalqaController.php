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

class HalqaController extends \yii\web\Controller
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



    public function actionSaveHalqa()
    {
        $user = $this->getAuthorizedUser();

        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }
        
        $data = json_decode(Yii::$app->request->getRawBody(), true);
        $halqaId = $data['id'];
        $selectedMasjids = $data['masjids'] ?? [];
        $halqa = $halqaId ? Halqa::findOne($halqaId) : new Halqa();

        if ($halqaId && !$halqa) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Halqa not found']);
        }

        // Assign data
        $halqa->id_customer = $user->id; 
        $halqa->name = $data['name'];
        $halqa->address = $data['address'];
        $halqa->description = $data['description'];
        $halqa->city = $data['city'];
        $halqa->state = $data['state'];
        $halqa->country = $data['country'];
        $halqa->status = $data['status'];
        
        if ($halqa->save()) {
            if (!empty($selectedMasjids)) {
                // Delete previous associations if updating
                if ($halqaId) {
                    HalqaMasjid::deleteAll(['id_halqa' => $halqa->id]);
                }

                // Insert new associations
                foreach ($selectedMasjids as $masjidId) {
                    $halqaMasjid = new HalqaMasjid();
                    $halqaMasjid->id_halqa = $halqa->id;
                    $halqaMasjid->id_masjid = $masjidId;
                    $halqaMasjid->save();
                }
            }

            // Update cache after successful save
            $cacheKey = "halqa_details_{$user->id}_{$halqa->id}";
            Yii::$app->cache->set($cacheKey, [
                'halqa' => $halqa,
                'masjids' => $selectedMasjids
            ], 43200);

            // Invalidate halqa list cache
            $halqaListCacheKey = "halqa_list_{$user->id}";
            Yii::$app->cache->delete($halqaListCacheKey);

            Yii::$app->response->statusCode = $halqaId ? 200 : 201;
            return \yii\helpers\Json::encode($halqa);
        } else {
            Yii::$app->response->statusCode = 422;
            return \yii\helpers\Json::encode($halqa->getErrors());
        }
    }


    public function actionSaveArea()
    {
        return $this->actionSaveHalqa();
    }


    public function actionHalqaDetails()
    {
        $cache = Yii::$app->cache;
        $user = $this->getAuthorizedUser();
        
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }

        $headers = Yii::$app->request->headers;
        if ($headers->has('Authorization')) {
            $authorizationHeader = $headers->get('Authorization');
            $token = str_replace('Bearer ', '', $authorizationHeader);
            $user = Customer::find()->where(['authKey' => $token])->one();

            if (!$user) {
                Yii::$app->response->statusCode = 401;
                return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
            }

            $data = json_decode(Yii::$app->request->getRawBody(), true);
            $id = $data['id'];
            
            // Generate a cache key specific to user_id and halqa_id
            $cacheKey = "halqa_details_{$user->id}_{$id}";
            $cachedResponse = $cache->get($cacheKey);
            
            if ($cachedResponse === false) {
                // Get List of Masjids Created by User
                $masjids = Masjid::find()->where(['id_customer' => $user->id])->asArray()->all();

                $halqa = Halqa::findOne($id);

                if (!$halqa) {
                    Yii::$app->response->statusCode = 404;
                    return \yii\helpers\Json::encode(['error' => 'Halqa not found']);
                }

                // Fetch Masjids already associated with this Halqa
                $associatedMasjids = HalqaMasjid::find()
                    ->where(['id_halqa' => $halqa->id])
                    ->select('id_masjid')
                    ->column();

                // Add `selected` field to indicate association
                foreach ($masjids as &$masjid) {
                    $masjid['selected'] = in_array($masjid['id'], $associatedMasjids);
                }

                $cachedResponse = [
                    'halqa' => $halqa,
                    'masjids' => $masjids,
                ];
                
                // Store the result in cache for 12 hours (43200 seconds)
                $cache->set($cacheKey, $cachedResponse, 43200);
            }

            Yii::$app->response->statusCode = 200;
            return \yii\helpers\Json::encode($cachedResponse);
        }

        Yii::$app->response->statusCode = 401;
        return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
    }


    public function actionAreaDetails()
    {
        return $this->actionHalqaDetails();
    }


    public function actionHalqaList()
    {
        $cache = Yii::$app->cache;
        $user = $this->getAuthorizedUser();
        
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }

        // Generate a cache key specific to user_id
        $cacheKey = "halqa_list_{$user->id}";
        $halqas = $cache->get($cacheKey);

        if ($halqas === false) {
            // Fetch Halqa List if not in cache
            $halqas = Halqa::find()
                ->where(['id_customer' => $user->id])
                ->orderBy(['id' => SORT_DESC])
                ->asArray()
                ->all();
            
            // Store the result in cache for 12 hours (43200 seconds)
            $cache->set($cacheKey, $halqas, 43200);
        }

        Yii::$app->response->statusCode = 200;
        return \yii\helpers\Json::encode([
            'halqas' => $halqas
        ]);
    }


    public function actionAreaList()
    {
        return $this->actionHalqaList();
    }


    public function actionDeleteHalqa()
    {
        $user = $this->getAuthorizedUser();

        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }

        $request = Yii::$app->request->post();
        if (!isset($request['id'])) {
            Yii::$app->response->statusCode = 400;
            return \yii\helpers\Json::encode(['error' => 'Invalid request, missing Halqa ID']);
        }

        $halqa = Halqa::findOne($request['id']);
        if (!$halqa) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Halqa not found']);
        }

        if ($halqa->delete()) {

            // Invalidate halqa list cache
            $halqaListCacheKey = "halqa_list_{$user->id}";
            Yii::$app->cache->delete($halqaListCacheKey);

            Yii::$app->response->statusCode = 200;
            return \yii\helpers\Json::encode(['message' => 'Halqa deleted successfully']);
        } else {
            Yii::$app->response->statusCode = 500;
            return \yii\helpers\Json::encode(['error' => 'Failed to delete Halqa']);
        }
    }


    public function actionDeleteArea()
    {
        return $this->actionDeleteHalqa();
    }


    /**
     * GET ?lat&lng[&q][&id_city]: area type-ahead for the program form (NF-012 rev). Areas are shared;
     * the response carries the city nearest to lat/lng (the form's default) and areas sorted by distance
     * from the user. With q, only areas whose name contains q (in id_city when given).
     */
    public function actionAreaSuggest()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            return $this->fail(401, 'Unauthorized');
        }
        $request = Yii::$app->request;
        $lat = is_numeric($request->get('lat')) ? (float)$request->get('lat') : null;
        $lng = is_numeric($request->get('lng')) ? (float)$request->get('lng') : null;
        $origin = ($lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180) ? [$lat, $lng] : null;
        $term = $this->normalizeAreaName((string)$request->get('q'));
        $cityId = ctype_digit((string)$request->get('id_city')) ? (int)$request->get('id_city') : null;

        $query = (new Query())
            ->select(['h.id', 'h.name', 'h.id_city', 'h.latitude', 'h.longitude', 'c.name AS city_name', 'c.latitude AS city_lat', 'c.longitude AS city_lng'])
            ->from('bt_halqa h')
            ->leftJoin('bt_cities c', 'c.id = h.id_city')
            ->where(['h.status' => 1]);
        if ($term !== '') {
            $query->andWhere(['like', 'h.name', $term]);
        }
        if ($cityId) {
            $query->andWhere(['h.id_city' => $cityId]);
        }
        $areas = $query->limit(300)->all();

        $locations = $this->areaLocations(array_column($areas, 'id'), $origin);
        $list = [];
        foreach ($areas as $area) {
            $id = (int)$area['id'];
            $distance = null;
            if ($origin && isset($locations[$id])) {
                $distance = round($this->distanceKm($origin[0], $origin[1], $locations[$id][0], $locations[$id][1]), 1);
            }
            // Without a typed name, suggest only areas around the user.
            if ($term === '' && !$cityId && ($distance === null || $distance > 25)) {
                continue;
            }
            $list[] = [
                'id' => $id,
                'name' => $area['name'],
                'id_city' => $area['id_city'] !== null ? (int)$area['id_city'] : null,
                'city_name' => $area['city_name'],
                'distance_km' => $distance,
                'masjid_count' => (int)HalqaMasjid::find()->where(['id_halqa' => $id])->count(),
            ];
        }
        usort($list, function ($a, $b) {
            return ($a['distance_km'] ?? INF) <=> ($b['distance_km'] ?? INF) ?: strcasecmp($a['name'], $b['name']);
        });

        return $this->ok([
            'city' => $origin ? $this->nearestCity($origin[0], $origin[1]) : null,
            'list' => array_slice($list, 0, 15),
        ]);
    }


    /** GET ?q: cities for the program form's city field (min 2 characters). */
    public function actionCitySearch()
    {
        if (!$this->getAuthorizedUser()) {
            return $this->fail(401, 'Unauthorized');
        }
        $term = trim((string)Yii::$app->request->get('q'));
        if (mb_strlen($term) < 2) {
            return $this->ok(['list' => []]);
        }
        $rows = (new Query())
            ->select(['c.id', 'c.name', 'co.name AS country'])
            ->from('bt_cities c')
            ->leftJoin('bt_countries co', 'co.id = c.country_id')
            ->where(['c.is_active' => 1])
            ->andWhere(['like', 'c.name', $term . '%', false])
            ->orderBy(['c.population' => SORT_DESC])
            ->limit(10)
            ->all();
        return $this->ok(['list' => array_map(function ($r) {
            return ['id' => (int)$r['id'], 'name' => $r['name'], 'country' => $r['country']];
        }, $rows)]);
    }
}
