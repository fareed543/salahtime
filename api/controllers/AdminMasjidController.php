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

class AdminMasjidController extends Controller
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


    public function actionMasjids()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $query = Masjid::find()->alias('masjid');
        $this->applySearch($query, ['masjid.name', 'masjid.area', 'masjid.city', 'masjid.pincode', 'masjid.address']);
        $status = trim((string)Yii::$app->request->get('status', ''));
        if (isset(self::MASJID_STATUS[$status])) {
            $query->andWhere(['masjid.status' => self::MASJID_STATUS[$status]]);
        }

        $pagination = $this->paginate($query);
        $masjids = $query
            ->orderBy(['masjid.updated_at' => SORT_DESC, 'masjid.id' => SORT_DESC])
            ->offset($pagination['offset'])
            ->limit($pagination['perPage'])
            ->all();

        $ids = array_map(static fn (Masjid $masjid) => (int)$masjid->id, $masjids);
        $timingCounts = $this->countBy('bt_masjid_timing', 'id_masjid', $ids);
        $imageCounts = $this->countBy('bt_masjid_image', 'id_masjid', $ids);
        $owners = $this->customerNames(array_map(static fn (Masjid $masjid) => (int)$masjid->id_customer, $masjids));
        // First gallery photo per masjid, for the card view (one query for the page).
        $covers = [];
        if ($ids) {
            foreach (MasjidImage::find()->where(['id_masjid' => $ids])->orderBy(['sort_order' => SORT_ASC, 'id_masjid_image' => SORT_ASC])->all() as $image) {
                $covers[(int)$image->id_masjid] = $covers[(int)$image->id_masjid] ?? ($image->thumb_url ?: $image->image_url);
            }
        }

        return [
            'items' => array_map(function (Masjid $masjid) use ($timingCounts, $imageCounts, $owners, $covers) {
                return $this->serializeMasjidRow($masjid, $timingCounts, $owners) + [
                    'imagesCount' => $imageCounts[(int)$masjid->id] ?? 0,
                    'coverImageUrl' => $covers[(int)$masjid->id] ?? null,
                ];
            }, $masjids),
            'summary' => [
                'total' => (int)Masjid::find()->count(),
                'active' => (int)Masjid::find()->where(['status' => Masjid::STATUS_ACTIVE])->count(),
                'inactive' => (int)Masjid::find()->where(['status' => Masjid::STATUS_INACTIVE])->count(),
                'pending' => (int)Masjid::find()->where(['status' => Masjid::STATUS_PENDING])->count(),
            ],
            'pagination' => $pagination['response'],
        ];
    }


    public function actionMasjid(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $masjid = Masjid::findOne(['id' => $id]);
        if (!$masjid) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Masjid not found.'];
        }

        if (Yii::$app->request->isDelete) {
            $transaction = Yii::$app->db->beginTransaction();
            try {
                // Area links have no FK cascade; details, timings and committee cascade in the DB.
                HalqaMasjid::deleteAll(['id_masjid' => $masjid->id]);
                if ($masjid->delete() === false) {
                    throw new \RuntimeException('Masjid delete failed.');
                }
                $transaction->commit();
            } catch (\Throwable $exception) {
                $transaction->rollBack();
                Yii::error($exception->getMessage(), __METHOD__);
                Yii::$app->response->statusCode = 500;
                return ['error' => 'Unable to delete the masjid.'];
            }

            MasjidMedia::deleteMasjidFolders($id);
            return ['message' => 'Masjid deleted successfully.'];
        }

        if (Yii::$app->request->isPut) {
            return $this->saveMasjid($masjid, $admin);
        }

        return $this->serializeMasjidDetail($masjid);
    }


    /** Multipart {image}: stores a timing-board photo and returns draft timings read from it. */
    public function actionMasjidTimingCapture(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $masjid = $this->adminMasjid($id);
        if (!$masjid instanceof Masjid) {
            return $masjid;
        }

        $file = UploadedFile::getInstanceByName('image');
        $error = MasjidMedia::validate($file);
        if ($error) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $error];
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
        return $result;
    }


    public function actionMasjidTimingVersions(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $masjid = $this->adminMasjid($id);
        if (!$masjid instanceof Masjid) {
            return $masjid;
        }
        return ['versions' => MasjidTimings::versions((int)$masjid->id)];
    }


    /** {versionId}: makes an earlier timing version current again (recorded as a new version). */
    public function actionMasjidTimingRestore(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        $masjid = $this->adminMasjid($id);
        if (!$masjid instanceof Masjid) {
            return $masjid;
        }

        $versionId = (int)(Yii::$app->request->getBodyParams()['versionId'] ?? 0);
        if (!MasjidTimings::restore((int)$masjid->id, $versionId, (int)$admin->id)) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Timing version not found.'];
        }
        return ['message' => 'Timings restored.', 'item' => $this->serializeMasjidDetail($masjid)];
    }


    /** Multipart {image}: adds a photo to the masjid's slideshow. */
    public function actionMasjidImages(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        $masjid = $this->adminMasjid($id);
        if (!$masjid instanceof Masjid) {
            return $masjid;
        }

        if ((int)MasjidImage::find()->where(['id_masjid' => $masjid->id])->count() >= MasjidMedia::MAX_GALLERY_IMAGES) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'A masjid can have up to ' . MasjidMedia::MAX_GALLERY_IMAGES . ' photos.'];
        }

        $file = UploadedFile::getInstanceByName('image');
        $error = MasjidMedia::validate($file);
        if ($error) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $error];
        }

        $stored = MasjidMedia::saveGalleryImage($file, (int)$masjid->id);
        $image = new MasjidImage($stored);
        $image->id_masjid = (int)$masjid->id;
        $image->id_customer = (int)$admin->id;
        $image->sort_order = (int)MasjidImage::find()->where(['id_masjid' => $masjid->id])->max('sort_order') + 1;
        if (!$image->save()) {
            MasjidMedia::deleteByUrl($stored['image_url']);
            MasjidMedia::deleteByUrl($stored['thumb_url']);
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Unable to save the photo.'];
        }

        Yii::$app->response->statusCode = 201;
        return $image->serialize();
    }


    /** DELETE: removes a slideshow photo; $id is the image id. */
    public function actionMasjidImage(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $image = MasjidImage::findOne(['id_masjid_image' => $id]);
        if (!$image) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Photo not found.'];
        }
        if (!Yii::$app->request->isDelete) {
            Yii::$app->response->statusCode = 405;
            return ['error' => 'Use DELETE to remove a photo.'];
        }

        MasjidMedia::deleteByUrl($image->image_url);
        MasjidMedia::deleteByUrl($image->thumb_url);
        $image->delete();
        return ['message' => 'Photo removed.'];
    }


    public function actionMasjidStatus(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }

        $masjid = Masjid::findOne(['id' => $id]);
        if (!$masjid) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Masjid not found.'];
        }

        $wasPending = (int)$masjid->status === Masjid::STATUS_PENDING;
        $masjid->status = (int)$masjid->status === Masjid::STATUS_ACTIVE ? Masjid::STATUS_INACTIVE : Masjid::STATUS_ACTIVE;
        if (!$masjid->save(false, ['status'])) {
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Unable to update the masjid status.'];
        }

        return [
            'message' => $wasPending ? 'Masjid approved.' : ((int)$masjid->status === Masjid::STATUS_ACTIVE ? 'Masjid activated.' : 'Masjid deactivated.'),
            'status' => $this->masjidStatusName($masjid),
            'isActive' => (int)$masjid->status === Masjid::STATUS_ACTIVE,
        ];
    }
}
