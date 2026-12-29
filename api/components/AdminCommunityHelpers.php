<?php

namespace app\components;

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

/** Helpers shared by the controllers split from AdminCommunityController (CR-040). */
trait AdminCommunityHelpers
{

    /** Admin check plus masjid lookup; returns the Masjid or an error array to return as-is. */
    private function adminMasjid(int $id)
    {
        $admin = $this->requireAdmin();
        if (!$admin instanceof Customer) {
            return $admin;
        }
        $masjid = Masjid::findOne(['id' => $id]);
        if (!$masjid) {
            Yii::$app->response->statusCode = 404;
            return ['error' => 'Masjid not found.'];
        }
        return $masjid;
    }


    private function saveMasjid(Masjid $masjid, Customer $admin): array
    {
        $payload = Yii::$app->request->getBodyParams();

        $masjid->name = trim((string)($payload['name'] ?? ''));
        $masjid->address = $this->nullable($payload['address'] ?? null);
        $masjid->area = $this->nullable($payload['area'] ?? null);
        $masjid->city = $this->nullable($payload['city'] ?? null);
        $masjid->state = $this->nullable($payload['state'] ?? null);
        $masjid->pincode = $this->nullable($payload['pincode'] ?? null);
        $masjid->country = $this->nullable($payload['country'] ?? null);
        // Map pin for "near me". Only touched when sent, so older back office builds keep it.
        if (array_key_exists('latitude', $payload) || array_key_exists('longitude', $payload)) {
            $latitude = $this->nullable($payload['latitude'] ?? null);
            $longitude = $this->nullable($payload['longitude'] ?? null);
            if (($latitude === null) !== ($longitude === null)) {
                Yii::$app->response->statusCode = 422;
                return ['error' => 'Enter both latitude and longitude, or leave both empty.'];
            }
            $masjid->latitude = $latitude;
            $masjid->longitude = $longitude;
        }
        $madhab = strtolower(trim((string)($payload['madhab'] ?? '')));
        $masjid->madhab = in_array($madhab, Masjid::MADHABS, true) ? $madhab : null;
        $status = (string)($payload['status'] ?? '');
        if (isset(self::MASJID_STATUS[$status])) {
            $masjid->status = self::MASJID_STATUS[$status];
        }
        $masjid->id_halqa = $this->nullableInt($payload['idHalqa'] ?? null);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$masjid->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 422;
                return ['error' => $this->firstModelError($masjid) ?: 'Please check the masjid details.'];
            }
            MasjidSlug::ensure($masjid);

            $detail = MasjidDetail::findOne(['id_masjid' => $masjid->id]) ?? new MasjidDetail(['id_masjid' => $masjid->id]);
            $detail->email = $this->nullable($payload['email'] ?? null);
            $detail->contact = $this->nullable($payload['contact'] ?? null);
            $detail->location = $this->nullable($payload['location'] ?? null);
            $detail->applyContactFields($payload);
            $facilities = (array)($payload['facilities'] ?? []);
            $detail->wazu_khana = !empty($facilities['wazuKhana']);
            $detail->toilet = !empty($facilities['toilet']);
            $detail->gusl_khana = !empty($facilities['guslKhana']);
            $detail->air_conditioners = !empty($facilities['airConditioners']);
            $detail->chairs = !empty($facilities['chairs']);
            $detail->ladies_jamat = !empty($facilities['ladiesJamat']);
            $detail->stay_nearby = !empty($facilities['stayNearby']);
            if (!$detail->save()) {
                throw new \InvalidArgumentException($this->firstModelError($detail) ?: 'Please check the contact details.');
            }

            if (array_key_exists('timings', $payload)) {
                // Runs inside this transaction; records a restorable version when the times changed.
                $captureUrl = MasjidMedia::ownTimingBoardUrl((int)$masjid->id, $payload['timingCaptureUrl'] ?? null);
                MasjidTimings::save(
                    (int)$masjid->id,
                    array_values((array)$payload['timings']),
                    $captureUrl ? 'capture' : 'admin',
                    (int)$admin->id,
                    $captureUrl
                );
            }

            if (array_key_exists('committee', $payload)) {
                MasjidCommitteeMember::deleteAll(['id_masjid' => $masjid->id]);
                foreach (array_values((array)$payload['committee']) as $index => $member) {
                    $name = trim((string)($member['name'] ?? ''));
                    $role = trim((string)($member['role'] ?? ''));
                    if ($name === '' || $role === '') {
                        continue;
                    }
                    $row = new MasjidCommitteeMember([
                        'id_masjid' => $masjid->id,
                        'name' => $name,
                        'role' => $role,
                        'phone' => $this->nullable($member['phone'] ?? null),
                        'sort_order' => $index,
                    ]);
                    if (!$row->save()) {
                        throw new \InvalidArgumentException($this->firstModelError($row) ?: 'Please check the committee members.');
                    }
                }
            }

            $transaction->commit();
        } catch (\InvalidArgumentException $exception) {
            $transaction->rollBack();
            Yii::$app->response->statusCode = 422;
            return ['error' => $exception->getMessage()];
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            Yii::error($exception->getMessage(), __METHOD__);
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Unable to save the masjid.'];
        }

        $masjid->refresh();
        return ['message' => 'Masjid saved successfully.', 'item' => $this->serializeMasjidDetail($masjid)];
    }


    private function saveProgram(Program $program): array
    {
        $payload = Yii::$app->request->getBodyParams();

        $type = (string)($payload['programType'] ?? 'general');
        $status = (string)($payload['status'] ?? 'active');
        $startDate = trim((string)($payload['startDate'] ?? ''));
        $endDate = trim((string)($payload['endDate'] ?? ''));

        if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
            Yii::$app->response->statusCode = 422;
            return ['error' => 'End date must be on or after the start date.'];
        }

        $program->name = trim((string)($payload['name'] ?? ''));
        $program->code = trim((string)($payload['code'] ?? ''));
        $program->program_type = in_array($type, self::PROGRAM_TYPES, true) ? $type : 'general';
        $program->status = in_array($status, self::PROGRAM_STATUSES, true) ? $status : 'active';
        $program->start_date = $startDate;
        $program->end_date = $endDate;
        $program->id_halqa = (int)($payload['idHalqa'] ?? $program->id_halqa);
        $program->contact_number = $this->nullable($payload['contactNumber'] ?? null);
        $program->email = $this->nullable($payload['email'] ?? null);
        // CR-024: group link (validated by the model).
        if (array_key_exists('whatsappGroupUrl', $payload)) {
            $program->whatsapp_group_url = $this->nullable($payload['whatsappGroupUrl']);
        }
        $program->description = $this->nullable($payload['description'] ?? null);
        $program->registration_allowed = !empty($payload['registrationAllowed']) ? 1 : 0;
        $program->waitlist_enabled = !empty($payload['waitlistEnabled']) ? 1 : 0;
        $program->max_participants = max(1, (int)($payload['maxParticipants'] ?? 100));

        if (!$program->save()) {
            Yii::$app->response->statusCode = 422;
            return ['error' => $this->firstModelError($program) ?: 'Please check the program details.'];
        }

        $program->refresh();
        return ['message' => 'Program saved successfully.', 'item' => $this->serializeProgramDetail($program)];
    }


    private function serializeMasjidRow(Masjid $masjid, array $timingCounts, array $owners): array
    {
        return [
            'id' => (int)$masjid->id,
            'name' => (string)$masjid->name,
            'area' => (string)($masjid->area ?? ''),
            'city' => (string)($masjid->city ?? ''),
            'state' => (string)($masjid->state ?? ''),
            'pincode' => (string)($masjid->pincode ?? ''),
            'madhab' => $masjid->madhab,
            'status' => $this->masjidStatusName($masjid),
            'isActive' => (int)$masjid->status === Masjid::STATUS_ACTIVE,
            'ownerName' => $owners[(int)$masjid->id_customer] ?? '',
            'timingsCount' => $timingCounts[(int)$masjid->id] ?? 0,
            'updatedAt' => $masjid->updated_at,
        ];
    }


    private function serializeMasjidDetail(Masjid $masjid): array
    {
        $detail = MasjidDetail::findOne(['id_masjid' => $masjid->id]);
        // These tables use id_masjid_timing / id_masjid_committee_member as primary keys.
        $timings = MasjidTiming::find()->where(['id_masjid' => $masjid->id])->orderBy(['sort_order' => SORT_ASC, 'id_masjid_timing' => SORT_ASC])->all();
        $committee = MasjidCommitteeMember::find()->where(['id_masjid' => $masjid->id])->orderBy(['sort_order' => SORT_ASC, 'id_masjid_committee_member' => SORT_ASC])->all();
        $owners = $this->customerNames([(int)$masjid->id_customer]);
        $timingVersion = (new Query())
            ->from('{{%masjid_timing_version}}')
            ->where(['id_masjid' => $masjid->id])
            ->max('version_no');

        return [
            'id' => (int)$masjid->id,
            'name' => (string)$masjid->name,
            'address' => (string)($masjid->address ?? ''),
            'area' => (string)($masjid->area ?? ''),
            'city' => (string)($masjid->city ?? ''),
            'state' => (string)($masjid->state ?? ''),
            'pincode' => (string)($masjid->pincode ?? ''),
            'country' => (string)($masjid->country ?? ''),
            'latitude' => $masjid->latitude !== null ? (float)$masjid->latitude : null,
            'longitude' => $masjid->longitude !== null ? (float)$masjid->longitude : null,
            'madhab' => $masjid->madhab,
            'displayColors' => $masjid->getDisplayColorsArray(),
            // Public page on the website, e.g. /masjid/hyderabad/masjid-e-noor.
            'publicPath' => $masjid->slug ? MasjidSlug::path($masjid) : null,
            'images' => array_map(static fn (MasjidImage $image) => $image->serialize(), MasjidImage::find()
                ->where(['id_masjid' => $masjid->id])
                ->orderBy(['sort_order' => SORT_ASC, 'id_masjid_image' => SORT_ASC])
                ->all()),
            'maxImages' => MasjidMedia::MAX_GALLERY_IMAGES,
            'timingVersion' => $timingVersion !== null ? (int)$timingVersion : null,
            'status' => $this->masjidStatusName($masjid),
            'isActive' => (int)$masjid->status === Masjid::STATUS_ACTIVE,
            'idHalqa' => $masjid->id_halqa !== null ? (int)$masjid->id_halqa : null,
            'ownerName' => $owners[(int)$masjid->id_customer] ?? '',
            'email' => (string)($detail->email ?? ''),
            'contact' => (string)($detail->contact ?? ''),
            'location' => (string)($detail->location ?? ''),
            'contacts' => MasjidDetail::contactPayload($detail, true),
            'facilities' => [
                'wazuKhana' => (bool)($detail->wazu_khana ?? false),
                'toilet' => (bool)($detail->toilet ?? false),
                'guslKhana' => (bool)($detail->gusl_khana ?? false),
                'airConditioners' => (bool)($detail->air_conditioners ?? false),
                'chairs' => (bool)($detail->chairs ?? false),
                'ladiesJamat' => (bool)($detail->ladies_jamat ?? false),
                'stayNearby' => (bool)($detail->stay_nearby ?? false),
            ],
            'timings' => array_map(static function (MasjidTiming $timing): array {
                return [
                    'salah' => (string)$timing->salah,
                    'azan' => (string)($timing->azan_time ?? ''),
                    'jamat' => (string)($timing->jamat_time ?? ''),
                ];
            }, $timings),
            'committee' => array_map(static function (MasjidCommitteeMember $member): array {
                return [
                    'name' => (string)$member->name,
                    'role' => (string)$member->role,
                    'phone' => (string)($member->phone ?? ''),
                ];
            }, $committee),
            'createdAt' => $masjid->created_at,
            'updatedAt' => $masjid->updated_at,
        ];
    }


    private function serializeProgramRow(Program $program, array $memberCounts, array $packetCounts, array $owners, array $halqas): array
    {
        return [
            'id' => (int)$program->id,
            'name' => (string)$program->name,
            'code' => (string)$program->code,
            'programType' => (string)$program->program_type,
            'status' => (string)$program->status,
            'state' => $this->programState($program),
            'startDate' => $program->start_date,
            'endDate' => $program->end_date,
            'ownerName' => $owners[(int)$program->id_customer] ?? '',
            'halqaName' => $halqas[(int)$program->id_halqa] ?? '',
            'memberCount' => $memberCounts[(int)$program->id] ?? 0,
            'packetRecordCount' => $packetCounts[(int)$program->id] ?? 0,
        ];
    }


    private function serializeProgramDetail(Program $program): array
    {
        $ids = [(int)$program->id];
        $owners = $this->customerNames([(int)$program->id_customer]);
        $roleCounts = (new Query())
            ->select(['total' => 'COUNT(*)', 'role']) // column() returns the first column, keyed by role
            ->from(ProgramCustomer::tableName())
            ->where(['id_program' => $program->id])
            ->groupBy('role')
            ->indexBy('role')
            ->column();

        return [
            'id' => (int)$program->id,
            'name' => (string)$program->name,
            'code' => (string)$program->code,
            'programType' => (string)$program->program_type,
            'status' => (string)$program->status,
            'state' => $this->programState($program),
            'startDate' => $program->start_date,
            'endDate' => $program->end_date,
            'idHalqa' => (int)$program->id_halqa,
            'contactNumber' => (string)($program->contact_number ?? ''),
            'email' => (string)($program->email ?? ''),
            'whatsappGroupUrl' => (string)($program->whatsapp_group_url ?? ''),
            'description' => (string)($program->description ?? ''),
            'registrationAllowed' => (int)$program->registration_allowed === 1,
            'waitlistEnabled' => (int)$program->waitlist_enabled === 1,
            'maxParticipants' => (int)$program->max_participants,
            'ownerName' => $owners[(int)$program->id_customer] ?? '',
            'members' => [
                'organizers' => (int)($roleCounts[1] ?? 0),
                'volunteers' => (int)($roleCounts[2] ?? 0),
                'subscribers' => (int)($roleCounts[3] ?? 0),
            ],
            'packetRecordCount' => $this->countBy('bt_subscriber_packets', 'id_program', $ids)[(int)$program->id] ?? 0,
            'createdAt' => $program->created_at,
        ];
    }


    private function masjidStatusName(Masjid $masjid): string
    {
        return array_search((int)$masjid->status, self::MASJID_STATUS, true) ?: 'inactive';
    }


    private function programState(Program $program): string
    {
        if (!empty($program->end_date) && $program->end_date < date('Y-m-d')) {
            return 'ended';
        }

        return $program->status === 'active' ? 'active' : 'inactive';
    }


    /** @return array<int,int> id => count */
    private function countBy(string $table, string $column, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }

        $rows = (new Query())
            ->select([$column, 'total' => 'COUNT(*)'])
            ->from($table)
            ->where([$column => $ids])
            ->groupBy($column)
            ->all();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int)$row[$column]] = (int)$row['total'];
        }
        return $counts;
    }


    /** @return array<int,string> customer id => display name */
    private function customerNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }

        $names = [];
        foreach ((new Query())->select(['id', 'firstname', 'lastname'])->from(Customer::tableName())->where(['id' => $ids])->all() as $row) {
            $names[(int)$row['id']] = trim($row['firstname'] . ' ' . ($row['lastname'] ?? ''));
        }
        return $names;
    }


    /** @return array<int,string> halqa id => name */
    private function halqaNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }

        return array_map('strval', (new Query())->select(['name', 'id'])->from(Halqa::tableName())->where(['id' => $ids])->indexBy('id')->column());
    }


    private function paginate($query): array
    {
        $page = max(1, (int)Yii::$app->request->get('page', 1));
        $perPage = max(1, min(100, (int)Yii::$app->request->get('perPage', 10)));
        $total = (int)(clone $query)->count();

        return [
            'offset' => ($page - 1) * $perPage,
            'perPage' => $perPage,
            'response' => [
                'page' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'totalPages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }


    private function applySearch($query, array $columns): void
    {
        $search = trim((string)Yii::$app->request->get('search', ''));
        if ($search === '') {
            return;
        }

        $parts = ['or'];
        foreach ($columns as $column) {
            $parts[] = ['like', $column, $search];
        }
        $query->andWhere($parts);
    }


    private function applyStatus($query, string $column): void
    {
        $status = trim((string)Yii::$app->request->get('status', ''));
        if ($status === 'active') {
            $query->andWhere([$column => 1]);
        } elseif ($status === 'inactive') {
            $query->andWhere([$column => 0]);
        }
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

        if (!BackofficeAccess::userHasAnyRole($user, ['administrator', 'manager'])) {
            Yii::$app->response->statusCode = 403;
            return ['error' => 'You do not have permission to access this back office resource.'];
        }

        return $user;
    }


    private function nullable($value): ?string
    {
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }


    private function nullableInt($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int)$value;
    }


    private function firstModelError($model): string
    {
        $errors = $model->getFirstErrors();
        return $errors ? (string)reset($errors) : '';
    }
}
