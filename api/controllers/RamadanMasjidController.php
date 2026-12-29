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

class RamadanMasjidController extends \yii\web\Controller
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


    public function actionMasjidUserList()
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return Json::encode(['error' => 'Unauthorized']);
        }

        $masjidId = Yii::$app->request->get('masjidId');
        if (!$masjidId) {
            $request = json_decode(Yii::$app->request->getRawBody(), true);
            $masjidId = $request['masjidId'] ?? null;
        }

        if (!$masjidId) {
            Yii::$app->response->statusCode = 400;
            return Json::encode(['error' => 'Masjid ID is required']);
        }

        $masjid = Masjid::findOne($masjidId);
        if (!$masjid) {
            Yii::$app->response->statusCode = 404;
            return Json::encode(['error' => 'Masjid not found']);
        }

        // NF-012: the owner (and super admin) sees everyone linked to the masjid; a member of this
        // masjid sees only members of their own gender, name + photo.
        $isManager = (int)$masjid->id_customer === (int)$user->id || $this->isSuperAdmin($user);
        $isMember = (string)$user->masjid === (string)(int)$masjid->id;
        if (!$isManager && !$isMember) {
            return $this->fail(403, 'Only members of this masjid can see its members.');
        }

        $query = Customer::find()
            ->where(['masjid' => (string)(int)$masjid->id])
            ->andWhere(['or', ['deleted' => 0], ['deleted' => null]])
            ->orderBy(['firstname' => SORT_ASC, 'lastname' => SORT_ASC])
            ->asArray();
        // CR-023 (owner, 2026-11-19): on the masjid screen everyone — the owner and super admin too — sees only
        // their own gender: brothers see Brothers, sisters see Sisters, there is no "All".
        // The owner still gets contact and work details. (Back-office exports are unchanged.)
        $gender = $this->viewerGender($user);
        if ($gender === null) {
            return $this->fail(409, 'Select your gender to see members.', ['code' => 'gender_required']);
        }
        $query->andWhere(['gender' => $gender]);
        if ($isManager) {
            $query->select(['id', 'firstname', 'lastname', 'gender', 'phone', 'email', 'occupation', 'company_name', 'designation', 'employment_status', 'image', 'pincode']);
        } else {
            $query->select(['id', 'firstname', 'lastname', 'gender', 'image']);
        }
        $users = $query->all();
        $counts = ['m' => 0, 'f' => 0];
        foreach ($users as $u) {
            if (isset($counts[$u['gender']])) {
                $counts[$u['gender']]++;
            }
        }

        Yii::$app->response->statusCode = 200;
        return Json::encode([
            'list' => $users,
            'total' => count($users),
            'counts' => $counts,
            'can_manage' => $isManager,
            'viewer_gender' => $gender,
            'userImagePath' => Yii::$app->params['userImagePath'],
            'imagePath' => Yii::$app->params['userImagePath']
        ]);
    }


    public function actionMasjidList()
    {
        $viewer = $this->getAuthorizedUser();
        $query = Masjid::find()->orderBy(['id' => SORT_DESC]);
        $query->andWhere($viewer
            ? ['or', ['status' => Masjid::STATUS_ACTIVE], ['id_customer' => $viewer->id]]
            : ['status' => Masjid::STATUS_ACTIVE]);

        $pincode = Yii::$app->request->get('pincode');
        if (!empty($pincode)) {
            $query->andWhere(['pincode' => $pincode]);
        }

        // ?ids=1,2,3: just these masjids (the app's favorites), wherever they are.
        $onlyIds = Yii::$app->request->get('ids');
        if (is_string($onlyIds) && $onlyIds !== '') {
            $onlyIds = array_slice(array_unique(array_filter(array_map('intval', explode(',', $onlyIds)))), 0, 100);
            $query->andWhere(['id' => $onlyIds ?: [0]]);
        }

        // "Near me": ?lat=&lng=&radius=<km> keeps only masjids pinned within that distance, nearest
        // first. Masjids without a pinned position can't be placed, so they drop out, except the
        // viewer's own unpinned ones (so an owner can still find theirs and pin it). The viewer's
        // pinned masjids follow the range like any other.
        $origin = $this->readNearbyOrigin();
        if ($origin) {
            [$lat, $lng, $radiusKm] = $origin;
            // Cheap bounding box in SQL; the exact distance is checked below.
            $latDelta = $radiusKm / 111.045;
            $lngDelta = $radiusKm / (111.045 * max(cos(deg2rad($lat)), 0.01));
            $inBox = ['and',
                ['between', 'latitude', $lat - $latDelta, $lat + $latDelta],
                ['between', 'longitude', $lng - $lngDelta, $lng + $lngDelta],
            ];
            $ownUnpinned = ['and',
                ['id_customer' => $viewer ? $viewer->id : 0],
                ['or', ['latitude' => null], ['longitude' => null]],
            ];
            $query->andWhere($viewer ? ['or', $inBox, $ownUnpinned] : $inBox);
        }

        $masjids = $query->all();
        $distances = [];
        if ($origin) {
            foreach ($masjids as $masjid) {
                if ($masjid->latitude !== null && $masjid->longitude !== null) {
                    $distances[(int)$masjid->id] = $this->distanceKm($origin[0], $origin[1], (float)$masjid->latitude, (float)$masjid->longitude);
                }
            }
            $masjids = array_values(array_filter($masjids, function (Masjid $masjid) use ($distances, $origin, $viewer) {
                $distance = $distances[(int)$masjid->id] ?? null;
                if ($distance !== null) {
                    return $distance <= $origin[2];
                }
                return $viewer && (int)$masjid->id_customer === (int)$viewer->id;
            }));
            usort($masjids, static function (Masjid $a, Masjid $b) use ($distances) {
                return ($distances[(int)$a->id] ?? INF) <=> ($distances[(int)$b->id] ?? INF);
            });
        }

        $ids = array_map(static function (Masjid $masjid) {
            return (int)$masjid->id;
        }, $masjids);

        // First slideshow photo per masjid for the list thumbnail, in one query.
        $covers = [];
        $images = MasjidImage::find()
            ->select(['id_masjid', 'thumb_url'])
            ->where(['id_masjid' => $ids])
            ->orderBy(['sort_order' => SORT_ASC, 'id_masjid_image' => SORT_ASC])
            ->asArray()
            ->all();
        foreach ($images as $image) {
            $covers[(int)$image['id_masjid']] = $covers[(int)$image['id_masjid']] ?? $image['thumb_url'];
        }

        // Latest timing change per masjid, for the sitemap's lastmod (timing edits don't touch bt_masjid).
        $timingChanges = (new Query())
            ->select(['changed' => 'MAX(created_at)', 'id_masjid'])
            ->from('{{%masjid_timing_version}}')
            ->where(['id_masjid' => $ids])
            ->groupBy('id_masjid')
            ->indexBy('id_masjid')
            ->column();

        $masjidList = array_map(function (Masjid $masjid) use ($covers, $timingChanges, $distances) {
            return $this->serializeMasjidSummary($masjid) + [
                'distanceKm' => isset($distances[(int)$masjid->id]) ? round($distances[(int)$masjid->id], 2) : null,
                'coverThumbUrl' => $covers[(int)$masjid->id] ?? null,
                'updatedAt' => max((string)$masjid->updated_at, (string)($timingChanges[(int)$masjid->id] ?? '')),
            ];
        }, $masjids);

        Yii::$app->response->statusCode = 200;
        return Json::encode($masjidList);
    }


    public function actionMasjidDetails()
    {
        $id = Yii::$app->request->get('id');
        if (!$id) {
            $request = json_decode(Yii::$app->request->getRawBody(), true);
            $id = $request['id'] ?? null;
        }
        // Public pages look the masjid up by its URL: /masjid/<city>/<slug>.
        $citySlug = (string)Yii::$app->request->get('city', '');
        $slug = (string)Yii::$app->request->get('slug', '');

        if (!$id && ($citySlug === '' || $slug === '')) {
            Yii::$app->response->statusCode = 400;
            return \yii\helpers\Json::encode(['error' => 'Invalid request, missing Masjid ID']);
        }

        $masjid = $id ? Masjid::findOne($id) : MasjidSlug::find($citySlug, $slug);
        $viewer = $this->getAuthorizedUser();
        $isOwner = $masjid && $viewer && (int)$masjid->id_customer === (int)$viewer->id;
        if (!$masjid || ((int)$masjid->status !== Masjid::STATUS_ACTIVE && !$isOwner)) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Masjid not found']);
        }

        Yii::$app->response->statusCode = 200;
        return Json::encode($this->serializeMasjidDetails($masjid, $viewer));
    }


    public function actionSaveMasjid()
    {
        $user = $this->getAuthorizedUser();

        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }

        $data = Yii::$app->request->post();
        if (empty($data)) {
            $data = json_decode(Yii::$app->request->getRawBody(), true);
        }
        $data = is_array($data) ? $data : [];
        $data['facilities'] = $this->decodeArrayField($data['facilities'] ?? []);
        $data['committeeMembers'] = $this->decodeArrayField($data['committeeMembers'] ?? []);
        $data['timings'] = $this->decodeArrayField($data['timings'] ?? []);
        $masjidId = $data['id'] ?? null;
        $masjid = $masjidId ? Masjid::findOne($masjidId) : new Masjid();

        if ($masjidId && !$masjid) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Masjid not found']);
        }

        if ($masjidId && (int)$masjid->id_customer !== (int)$user->id) {
            Yii::$app->response->statusCode = 403;
            return Json::encode(['error' => 'You can edit only your own masjid.']);
        }

        // Assign data
        $masjid->id_customer = $user->id;
        $masjid->id_halqa = $data['id_halqa'] ?? null;
        $masjid->name = $data['name'] ?? null;
        $masjid->address = $data['address'] ?? null;
        $masjid->area = $data['area'] ?? null;
        $masjid->city = $data['city'] ?? null;
        $masjid->state = $data['state'] ?? null;
        $masjid->pincode = $data['pincode'] ?? null;
        $masjid->country = $data['country'] ?? null;
        $madhab = strtolower(trim((string)($data['madhab'] ?? '')));
        $masjid->madhab = in_array($madhab, Masjid::MADHABS, true) ? $madhab : null;
        // Older app versions don't send a position; their saves keep the pinned one.
        if (array_key_exists('latitude', $data) || array_key_exists('longitude', $data)) {
            $latitude = trim((string)($data['latitude'] ?? ''));
            $longitude = trim((string)($data['longitude'] ?? ''));
            $pinned = is_numeric($latitude) && is_numeric($longitude);
            $masjid->latitude = $pinned ? round((float)$latitude, 7) : null;
            $masjid->longitude = $pinned ? round((float)$longitude, 7) : null;
        }
        // Same rule for the display colours: absent keeps them, null clears them.
        if (array_key_exists('displayColors', $data) && $masjid->hasAttribute('display_colors')) {
            $displayColors = Masjid::normalizeDisplayColors($data['displayColors']);
            if ($displayColors === false) {
                Yii::$app->response->statusCode = 422;
                return Json::encode(['error' => 'Display colours must be three colours like #0c2b25.']);
            }
            $masjid->display_colors = $displayColors;
        }
        // Status is controlled by the back office: new masjids wait for approval and an
        // owner's edits keep whatever status the masjid already has.
        $isNewMasjid = $masjid->isNewRecord;
        if ($isNewMasjid) {
            $masjid->status = Masjid::STATUS_PENDING;
        }

        // Check the WhatsApp/Maps links and Imam/Muazzin phones before anything is saved.
        $contactCheck = new MasjidDetail();
        $contactCheck->applyContactFields($data);
        $contactError = $contactCheck->contactFieldsError();
        if ($contactError !== null) {
            Yii::$app->response->statusCode = 422;
            return Json::encode(['error' => $contactError]);
        }

        if ($masjid->save()) {
            MasjidSlug::ensure($masjid);
            $detail = MasjidDetail::findOne(['id_masjid' => $masjid->id]) ?? new MasjidDetail(['id_masjid' => $masjid->id]);
            $uploadedQrFile = UploadedFile::getInstanceByName('qrCodeFile');
            $detail->email = $data['email'] ?? null;
            $detail->contact = $data['contact'] ?? null;
            $detail->applyContactFields($data);
            $detail->location = $data['location'] ?? $data['address'] ?? null;
            $detail->temperature = $data['temperature'] ?? null;
            $detail->qr_code_url = $data['qrCodeUrl'] ?? $detail->qr_code_url;
            if ($uploadedQrFile) {
                $detail->qr_code_url = $this->saveMasjidQrFile($uploadedQrFile, $detail->qr_code_url);
            }
            $detail->qr_approved = $this->toBool($data['qrApproved'] ?? false);
            $detail->qr_approved_by = $data['qrApprovedBy'] ?? null;
            $detail->stay_nearby = $this->toBool($data['stayNearby'] ?? false);
            $detail->ladies_jamat = $this->toBool($data['ladiesJamat'] ?? false);
            $detail->ladies_ramzan_access = $this->toBool($data['ladiesRamzanAccess'] ?? false);
            $detail->wazu_khana = $this->toBool($data['facilities']['wazuKhana'] ?? false);
            $detail->toilet = $this->toBool($data['facilities']['toilet'] ?? false);
            $detail->gusl_khana = $this->toBool($data['facilities']['guslKhana'] ?? false);
            $detail->air_conditioners = $this->toBool($data['facilities']['airConditioners'] ?? false);
            $detail->chairs = $this->toBool($data['facilities']['chairs'] ?? false);
            $detail->save();

            MasjidCommitteeMember::deleteAll(['id_masjid' => $masjid->id]);
            foreach (($data['committeeMembers'] ?? []) as $index => $member) {
                if (empty($member['name']) || empty($member['role'])) {
                    continue;
                }

                $committeeMember = new MasjidCommitteeMember();
                $committeeMember->id_masjid = $masjid->id;
                $committeeMember->name = $member['name'];
                $committeeMember->role = $member['role'];
                $committeeMember->phone = $member['phone'] ?? null;
                $committeeMember->sort_order = $index;
                $committeeMember->save();
            }

            // Saved through MasjidTimings so every change becomes a restorable version. A timing set
            // confirmed from a captured board photo carries that photo's URL.
            $captureUrl = MasjidMedia::ownTimingBoardUrl((int)$masjid->id, $data['timingCaptureUrl'] ?? null);
            MasjidTimings::save(
                (int)$masjid->id,
                $data['timings'] ?? [],
                $captureUrl ? 'capture' : 'manual',
                (int)$user->id,
                $captureUrl
            );

            if ($isNewMasjid) {
                // The back office has to approve it; never let a mail problem fail the save.
                MasjidMailer::notifyAdminOfNewMasjid($masjid, $user);
            }

            Yii::$app->response->statusCode = $masjidId ? 200 : 201;
            return Json::encode($this->serializeMasjidDetails($masjid, $user));
        } else {
            Yii::$app->response->statusCode = 422;
            return \yii\helpers\Json::encode($masjid->getErrors());
        }
    }

    public function actionDeleteMasjid()
    {
        $user = $this->getAuthorizedUser();

        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return \yii\helpers\Json::encode(['error' => 'Unauthorized']);
        }

        $request = Yii::$app->request->post();
        if (!isset($request['id'])) {
            Yii::$app->response->statusCode = 400;
            return \yii\helpers\Json::encode(['error' => 'Invalid request, missing Masjid ID']);
        }

        $masjid = Masjid::findOne($request['id']);
        if (!$masjid) {
            Yii::$app->response->statusCode = 404;
            return \yii\helpers\Json::encode(['error' => 'Masjid not found']);
        }

        if ((int)$masjid->id_customer !== (int)$user->id) {
            Yii::$app->response->statusCode = 403;
            return Json::encode(['error' => 'You can delete only your own masjid.']);
        }

        $deletedId = (int)$masjid->id;
        if ($masjid->delete()) {
            MasjidMedia::deleteMasjidFolders($deletedId);
            Yii::$app->response->statusCode = 200;
            return \yii\helpers\Json::encode(['message' => 'Masjid deleted successfully']);
        } else {
            Yii::$app->response->statusCode = 500;
            return \yii\helpers\Json::encode(['error' => 'Failed to delete Masjid']);
        }
    }


    /**
     * POST multipart {id, image}: stores a timing-board photo and reads its times.
     *
     * Nothing is saved to the masjid here. The app shows the times in the editor for review,
     * then sends them through save-masjid with timingCaptureUrl, which records a "capture"
     * version. If reading fails the photo is still returned so the user can type the times
     * while looking at it.
     */
    public function actionMasjidTimingCapture()
    {
        $allowed = $this->requireTimingContributableMasjid($this->requestParam('id'));
        if (!is_array($allowed)) {
            return $allowed;
        }
        [$masjid] = $allowed;

        $file = UploadedFile::getInstanceByName('image');
        $error = MasjidMedia::validate($file);
        if ($error) {
            Yii::$app->response->statusCode = 422;
            return Json::encode(['error' => $error]);
        }

        MasjidTimings::sweepUnusedBoardPhotos((int)$masjid->id);
        $stored = MasjidMedia::saveTimingBoardImage($file, (int)$masjid->id);

        $result = ['imageUrl' => $stored['url'], 'timings' => [], 'notes' => '', 'readError' => null];
        try {
            $read = TimingBoardReader::read($stored['path'], $stored['mime']);
            $result['timings'] = $read['timings'];
            $result['notes'] = $read['notes'];
        } catch (\RuntimeException $e) {
            $result['readError'] = $e->getMessage();
        }

        Yii::$app->response->statusCode = 200;
        return Json::encode($result);
    }


    /**
     * POST {id, timings, timingCaptureUrl?}: saves a masjid's timings for any signed-in user
     * (approved masjid, or the owner's own). With timingCaptureUrl (a photo of this masjid's board)
     * the version is a "capture"; without it the user typed the times (CR-011) and it is "manual".
     * Only the timings change; the version records who sent it and the owner can restore an earlier one.
     */
    public function actionSaveMasjidTimings()
    {
        $allowed = $this->requireTimingContributableMasjid($this->requestParam('id'));
        if (!is_array($allowed)) {
            return $allowed;
        }
        [$masjid, $user] = $allowed;

        $requestedCapture = trim((string)($this->requestParam('timingCaptureUrl') ?? ''));
        $captureUrl = $requestedCapture !== ''
            ? MasjidMedia::ownTimingBoardUrl((int)$masjid->id, $requestedCapture)
            : null;
        if ($requestedCapture !== '' && !$captureUrl) {
            // A photo was named but it is not this masjid's board photo.
            Yii::$app->response->statusCode = 422;
            return Json::encode(['error' => 'Upload a photo of the timing board first.']);
        }

        $timings = $this->decodeArrayField($this->requestParam('timings') ?? []);
        if (!$timings) {
            Yii::$app->response->statusCode = 422;
            return Json::encode(['error' => 'No timings to save.']);
        }

        MasjidTimings::save((int)$masjid->id, $timings, $captureUrl ? 'capture' : 'manual', (int)$user->id, $captureUrl);

        Yii::$app->response->statusCode = 200;
        return Json::encode($this->serializeMasjidDetails($masjid, $user));
    }


    /** GET ?id=: timing history, newest first. Owner only. */
    public function actionMasjidTimingVersions()
    {
        $owned = $this->requireOwnedMasjid($this->requestParam('id'));
        if (!is_array($owned)) {
            return $owned;
        }
        [$masjid] = $owned;

        Yii::$app->response->statusCode = 200;
        return Json::encode(['versions' => MasjidTimings::versions((int)$masjid->id)]);
    }


    /** POST {id, versionId}: makes an earlier timing version current again. */
    public function actionMasjidTimingRestore()
    {
        $owned = $this->requireOwnedMasjid($this->requestParam('id'));
        if (!is_array($owned)) {
            return $owned;
        }
        [$masjid, $user] = $owned;

        $version = MasjidTimings::restore((int)$masjid->id, (int)$this->requestParam('versionId'), (int)$user->id);
        if (!$version) {
            Yii::$app->response->statusCode = 404;
            return Json::encode(['error' => 'Timing version not found']);
        }

        Yii::$app->response->statusCode = 200;
        return Json::encode($this->serializeMasjidDetails($masjid, $user));
    }


    /** POST multipart {id, image}: adds a photo to the masjid's slideshow. */
    public function actionMasjidImageUpload()
    {
        $owned = $this->requireOwnedMasjid($this->requestParam('id'));
        if (!is_array($owned)) {
            return $owned;
        }
        [$masjid, $user] = $owned;

        $count = (int)MasjidImage::find()->where(['id_masjid' => $masjid->id])->count();
        if ($count >= MasjidMedia::MAX_GALLERY_IMAGES) {
            Yii::$app->response->statusCode = 422;
            return Json::encode(['error' => 'A masjid can have up to ' . MasjidMedia::MAX_GALLERY_IMAGES . ' photos.']);
        }

        $file = UploadedFile::getInstanceByName('image');
        $error = MasjidMedia::validate($file);
        if ($error) {
            Yii::$app->response->statusCode = 422;
            return Json::encode(['error' => $error]);
        }

        $stored = MasjidMedia::saveGalleryImage($file, (int)$masjid->id);
        $image = new MasjidImage($stored);
        $image->id_masjid = (int)$masjid->id;
        $image->id_customer = (int)$user->id;
        $image->sort_order = (int)MasjidImage::find()->where(['id_masjid' => $masjid->id])->max('sort_order') + 1;
        if (!$image->save()) {
            MasjidMedia::deleteByUrl($stored['image_url']);
            MasjidMedia::deleteByUrl($stored['thumb_url']);
            Yii::$app->response->statusCode = 500;
            return Json::encode(['error' => 'Could not save the photo.']);
        }

        Yii::$app->response->statusCode = 201;
        return Json::encode($image->serialize());
    }


    /** POST {id, imageId}: removes a slideshow photo and its files. */
    public function actionMasjidImageDelete()
    {
        $owned = $this->requireOwnedMasjid($this->requestParam('id'));
        if (!is_array($owned)) {
            return $owned;
        }
        [$masjid] = $owned;

        $image = MasjidImage::findOne([
            'id_masjid_image' => (int)$this->requestParam('imageId'),
            'id_masjid' => $masjid->id,
        ]);
        if (!$image) {
            Yii::$app->response->statusCode = 404;
            return Json::encode(['error' => 'Photo not found']);
        }

        MasjidMedia::deleteByUrl($image->image_url);
        MasjidMedia::deleteByUrl($image->thumb_url);
        $image->delete();

        Yii::$app->response->statusCode = 200;
        return Json::encode(['message' => 'Photo removed']);
    }
}
