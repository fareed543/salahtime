<?php

namespace app\components;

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

/** Helpers shared by the controllers split from HttpRamadanController (CR-040). */
trait RamadanHelpers
{

    public function __construct($id, $module, $config = [])
    {
        parent::__construct($id, $module, $config);
        $headers = Yii::$app->request->headers;
    }

    
    private function getAuthorizedUser()
    {
        $headers = Yii::$app->request->headers;
        if ($headers->has('Authorization')) {
            $authorizationHeader = $headers->get('Authorization');
            $token = str_replace('Bearer ', '', $authorizationHeader);
            return Customer::find()->where(['authKey' => $token])->one();
        }
        return null;
    }


    // ---- NF-012 helpers -------------------------------------------------------------------------

    /** Trims and collapses spaces so "Gandhi  Nagar " and "Gandhi Nagar" are the same area. */
    private function normalizeAreaName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name));
    }


    /**
     * The area with this name in this city (names compare case-insensitively), created when missing.
     * A new area remembers the creator's location so "Programs near you" can place it.
     * @return Halqa|string the area, or a JSON error
     */
    private function findOrCreateArea(string $name, int $cityId, $lat, $lng, Customer $user)
    {
        $name = $this->normalizeAreaName($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            return $this->fail(422, 'Enter an area name of 2 to 100 characters.', ['key' => 'area_name']);
        }
        $city = (new Query())->select(['c.id', 'c.name', 'co.name AS country'])->from('bt_cities c')
            ->leftJoin('bt_countries co', 'co.id = c.country_id')->where(['c.id' => $cityId])->one();
        if (!$city) {
            return $this->fail(422, 'Pick the city from the list.', ['key' => 'id_city']);
        }
        $existing = Halqa::find()->where(['id_city' => $cityId, 'name' => $name])->one();
        if ($existing) {
            return $existing;
        }
        $area = new Halqa();
        $area->name = $name;
        $area->id_city = $cityId;
        $area->city = $city['name'];
        $area->country = $city['country'];
        $area->id_customer = $user->id;
        $area->status = 1;
        if (is_numeric($lat) && is_numeric($lng) && abs((float)$lat) <= 90 && abs((float)$lng) <= 180) {
            $area->latitude = round((float)$lat, 7);
            $area->longitude = round((float)$lng, 7);
        }
        try {
            if ($area->save()) {
                return $area;
            }
        } catch (\yii\db\IntegrityException $e) {
            // Someone created the same area at the same moment: use theirs.
            $existing = Halqa::find()->where(['id_city' => $cityId, 'name' => $name])->one();
            if ($existing) {
                return $existing;
            }
        }
        return $this->fail(422, 'Could not save the area.', ['details' => $area->getErrors()]);
    }


    /**
     * Where each area is, for distances: its masjid nearest to $origin (or its first masjid), else
     * the location saved when the area was created, else its city centre.
     * @return array<int, array{0: float, 1: float}>
     */
    private function areaLocations(array $areaIds, ?array $origin): array
    {
        $areaIds = array_map('intval', $areaIds);
        if (!$areaIds) {
            return [];
        }
        $result = [];
        $masjids = (new Query())
            ->select(['hm.id_halqa', 'm.latitude', 'm.longitude'])
            ->from('bt_halqa_masjid hm')
            ->innerJoin('bt_masjid m', 'm.id = hm.id_masjid')
            ->where(['hm.id_halqa' => $areaIds])
            ->andWhere(['not', ['m.latitude' => null]])
            ->andWhere(['not', ['m.longitude' => null]])
            ->all();
        $best = [];
        foreach ($masjids as $m) {
            $id = (int)$m['id_halqa'];
            $point = [(float)$m['latitude'], (float)$m['longitude']];
            $d = $origin ? $this->distanceKm($origin[0], $origin[1], $point[0], $point[1]) : 0;
            if (!isset($best[$id]) || $d < $best[$id]) {
                $best[$id] = $d;
                $result[$id] = $point;
            }
        }
        $areas = (new Query())
            ->select(['h.id', 'h.latitude', 'h.longitude', 'c.latitude AS city_lat', 'c.longitude AS city_lng'])
            ->from('bt_halqa h')
            ->leftJoin('bt_cities c', 'c.id = h.id_city')
            ->where(['h.id' => $areaIds])
            ->all();
        foreach ($areas as $a) {
            $id = (int)$a['id'];
            if (isset($result[$id])) {
                continue;
            }
            if ($a['latitude'] !== null && $a['longitude'] !== null) {
                $result[$id] = [(float)$a['latitude'], (float)$a['longitude']];
            } elseif ($a['city_lat'] !== null && $a['city_lng'] !== null) {
                $result[$id] = [(float)$a['city_lat'], (float)$a['city_lng']];
            }
        }
        return $result;
    }


    /** The city nearest to a point (within about 110 km), for the program form's default city. */
    private function nearestCity(float $lat, float $lng): ?array
    {
        $rows = (new Query())
            ->select(['c.id', 'c.name', 'c.latitude', 'c.longitude', 'co.name AS country'])
            ->from('bt_cities c')
            ->leftJoin('bt_countries co', 'co.id = c.country_id')
            ->where(['c.is_active' => 1])
            ->andWhere(['between', 'c.latitude', $lat - 1, $lat + 1])
            ->andWhere(['between', 'c.longitude', $lng - 1, $lng + 1])
            ->all();
        $best = null;
        $bestDistance = INF;
        foreach ($rows as $row) {
            $d = $this->distanceKm($lat, $lng, (float)$row['latitude'], (float)$row['longitude']);
            if ($d < $bestDistance) {
                $bestDistance = $d;
                $best = ['id' => (int)$row['id'], 'name' => $row['name'], 'country' => $row['country']];
            }
        }
        return $best;
    }


    private function fail(int $status, string $error, array $extra = []): string
    {
        Yii::$app->response->statusCode = $status;
        return Json::encode(array_merge(['error' => $error], $extra));
    }


    private function ok(array $body, int $status = 200): string
    {
        Yii::$app->response->statusCode = $status;
        return Json::encode($body);
    }


    private function readJsonBody(): array
    {
        $data = json_decode(Yii::$app->request->getRawBody(), true);
        return is_array($data) ? $data : [];
    }


    private function readDate($value): ?string
    {
        $value = (string)$value;
        $parsed = DateTime::createFromFormat('Y-m-d', $value);
        return ($parsed && $parsed->format('Y-m-d') === $value) ? $value : null;
    }


    private function isSuperAdmin(?Customer $user): bool
    {
        return $user !== null && (int)$user->id_role === 1;
    }


    private function viewerGender(Customer $user): ?string
    {
        return in_array($user->gender, ['m', 'f'], true) ? $user->gender : null;
    }


    private function isProgramEnded(Program $program): bool
    {
        return !empty($program->end_date) && $program->end_date < date('Y-m-d');
    }


    /** 'admin' | 'volunteer' | 'subscriber' | null for this user in this program. */
    private function programRole(Program $program, Customer $user): ?string
    {
        if ($this->isSuperAdmin($user) || (int)$program->id_customer === (int)$user->id) {
            return 'admin';
        }
        $roles = array_map('intval', ProgramCustomer::find()
            ->select('role')
            ->where(['id_program' => $program->id, 'id_customer' => $user->id])
            ->column());
        if (in_array(1, $roles, true)) {
            return 'admin';
        }
        if (in_array(2, $roles, true)) {
            return 'volunteer';
        }
        return in_array(3, $roles, true) ? 'subscriber' : null;
    }


    private function isTeamRole(?string $role): bool
    {
        return $role === 'admin' || $role === 'volunteer';
    }


    /** @return array{0: Program, 1: Customer, 2: string}|string [program, user, role] or a JSON error. */
    private function requireProgramTeam($programId)
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            return $this->fail(401, 'Unauthorized');
        }
        $program = $programId ? Program::findOne((int)$programId) : null;
        if (!$program) {
            return $this->fail(404, 'Program not found');
        }
        $role = $this->programRole($program, $user);
        if (!$this->isTeamRole($role)) {
            return $this->fail(403, 'Only the program admin and volunteers can do this.');
        }
        return [$program, $user, $role];
    }


    /**
     * Team member + a target who is a subscriber / volunteer of this running program (NF-012 Q12).
     * @return array{0: Program, 1: Customer, 2: Customer}|string
     */
    private function requireEditableMember($programId, $customerId)
    {
        $context = $this->requireProgramTeam($programId);
        if (!is_array($context)) {
            return $context;
        }
        [$program, $user, $viewerRole] = $context;
        if ($this->isProgramEnded($program)) {
            return $this->fail(403, 'This program has ended; member profiles can no longer be edited here.');
        }
        $target = $customerId ? Customer::findOne((int)$customerId) : null;
        if (!$target) {
            return $this->fail(404, 'User not found');
        }
        $roles = array_map('intval', ProgramCustomer::find()
            ->select('role')
            ->where(['id_program' => $program->id, 'id_customer' => $target->id])
            ->column());
        if ((int)$target->id === (int)$program->id_customer || in_array(1, $roles, true)) {
            return $this->fail(403, 'The program admin edits their own profile.');
        }
        if (!array_intersect($roles, [2, 3])) {
            return $this->fail(403, 'This person is not a member of this program.');
        }
        // CR-024 (PRG-R23): a volunteer edits subscribers only; volunteers are edited by the admin or themselves.
        if ($viewerRole !== 'admin' && in_array(2, $roles, true)) {
            return $this->fail(403, "Only the program admin can edit a volunteer's profile.");
        }
        return [$program, $user, $target];
    }


    // CR-024: capacity and waitlist rules live in ProgramMembership (shared with the back office).
    private function enrolledCount(Program $program): int
    {
        return ProgramMembership::enrolledCount($program);
    }


    /** 'enrolled', 'waitlisted', or null when full with no waitlist. */
    private function newSubscriberStatus(Program $program): ?string
    {
        return ProgramMembership::newSubscriberStatus($program);
    }


    /** Moves the earliest waitlisted subscribers up while seats are free. */
    private function promoteFromWaitlist(Program $program): void
    {
        ProgramMembership::promoteFromWaitlist($program);
    }


    private function isPacketDateEditable(Program $program, string $date): bool
    {
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        return $date >= (string)$program->start_date && $date <= (string)$program->end_date && $date <= $tomorrow;
    }


    private function maskPhone($phone): string
    {
        $phone = (string)$phone;
        return strlen($phone) > 4 ? str_repeat('x', strlen($phone) - 4) . substr($phone, -4) : '';
    }


    /** Team sees contact and employment details; others only name, photo and role. */
    private function memberRow(array $c, bool $full): array
    {
        $row = [
            'id' => (int)$c['id'],
            'firstname' => $c['firstname'] ?? '',
            'lastname' => $c['lastname'] ?? '',
            'image' => $c['image'] ?? null,
            'gender' => in_array($c['gender'] ?? null, ['m', 'f'], true) ? $c['gender'] : null,
            'role' => (int)($c['role'] ?? 3),
            'status' => $c['status'] ?? 'enrolled',
        ];
        if ($full) {
            $row += [
                'phone' => $c['phone'] ?? '',
                'email' => $c['email'] ?? '',
                'occupation' => $c['occupation'] ?? '',
                'company_name' => $c['company_name'] ?? '',
                'designation' => $c['designation'] ?? '',
                'employment_status' => $c['employment_status'] ?? null,
                'pincode' => $c['pincode'] ?? '',
                'masjid_name' => $c['masjid_name'] ?? null,
                'joined_at' => $c['joined_at'] ?? null,
            ];
        }
        return $row;
    }


    private function editableProfile(Customer $c): array
    {
        $masjidId = ctype_digit((string)$c->masjid) ? (int)$c->masjid : null;
        $masjid = $masjidId ? Masjid::findOne($masjidId) : null;
        $updatedBy = $c->profile_updated_by ? Customer::findOne($c->profile_updated_by) : null;
        return [
            'id' => (int)$c->id,
            'firstname' => $c->firstname,
            'lastname' => $c->lastname,
            'gender' => in_array($c->gender, ['m', 'f'], true) ? $c->gender : '',
            'phone' => $c->phone,
            'email' => $c->email,
            'image' => $c->image,
            'pincode' => $c->pincode,
            'address' => $c->address,
            'landmark' => $c->landmark,
            'masjid_id' => $masjid ? (int)$masjid->id : null,
            'masjid_name' => $masjid ? $masjid->name : null,
            'masjid_text' => $masjid ? null : ((string)$c->masjid !== '' ? (string)$c->masjid : null),
            'employment_status' => $c->employment_status,
            'occupation' => $c->occupation,
            'company_name' => $c->company_name,
            'designation' => $c->designation,
            'notes' => $c->notes,
            'profile_updated_by_name' => $updatedBy ? trim($updatedBy->firstname . ' ' . $updatedBy->lastname) : null,
            'profile_updated_at' => $c->profile_updated_at,
        ];
    }


    private function profileHistory(int $customerId): array
    {
        return (new Query())
            ->select(['h.field', 'h.old_value', 'h.new_value', 'h.changed_at', 'p.name AS program_name', "TRIM(CONCAT(c.firstname, ' ', COALESCE(c.lastname, ''))) AS changed_by_name"])
            ->from('bt_customer_profile_history h')
            ->leftJoin('bt_customer c', 'c.id = h.changed_by')
            ->leftJoin('bt_program p', 'p.id = h.id_program')
            ->where(['h.id_customer' => $customerId])
            ->orderBy(['h.changed_at' => SORT_DESC, 'h.id' => SORT_DESC])
            ->limit(30)
            ->all();
    }


    /**
     * Validates the fields a program team may change and returns only those that differ.
     * @return array field => new value, or ['error' => msg, 'key' => field]
     */
    private function validatedProfileChanges(Customer $target, array $data): array
    {
        $namePattern = "/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'-]*$/u";
        $clean = [];
        foreach (['firstname', 'lastname', 'gender', 'pincode', 'address', 'landmark', 'masjid_id', 'employment_status', 'occupation', 'company_name', 'designation', 'notes'] as $field) {
            if (array_key_exists($field, $data)) {
                $clean[$field] = is_string($data[$field]) ? trim(preg_replace('/[ \t]+/u', ' ', $data[$field])) : $data[$field];
            }
        }

        if (array_key_exists('firstname', $clean)) {
            $v = (string)$clean['firstname'];
            if (mb_strlen($v) < 2 || mb_strlen($v) > 50 || !preg_match($namePattern, $v)) {
                return ['error' => 'Enter the first name using letters only', 'key' => 'firstname'];
            }
        }
        if (array_key_exists('lastname', $clean)) {
            $v = (string)$clean['lastname'];
            if ($v !== '' && (mb_strlen($v) > 50 || !preg_match($namePattern, $v))) {
                return ['error' => 'Enter the last name using letters only', 'key' => 'lastname'];
            }
        }
        if (array_key_exists('gender', $clean) && !in_array($clean['gender'], ['m', 'f'], true)) {
            return ['error' => 'Select a gender', 'key' => 'gender'];
        }
        if (array_key_exists('pincode', $clean) && $clean['pincode'] !== '' && !preg_match('/^[1-9][0-9]{5}$/', (string)$clean['pincode'])) {
            return ['error' => 'Enter a valid 6-digit pincode', 'key' => 'pincode'];
        }
        if (array_key_exists('employment_status', $clean) && $clean['employment_status'] !== '' && $clean['employment_status'] !== null
            && !in_array($clean['employment_status'], self::EMPLOYMENT_STATUSES, true)) {
            return ['error' => 'Select a valid employment status', 'key' => 'employment_status'];
        }
        foreach (self::PROFILE_EDITABLE_LIMITS as $field => $max) {
            if (array_key_exists($field, $clean) && mb_strlen((string)$clean[$field]) > $max) {
                return ['error' => "Keep this under $max characters", 'key' => $field];
            }
        }

        $changes = [];
        if (array_key_exists('masjid_id', $clean)) {
            $masjidId = $clean['masjid_id'];
            if ($masjidId !== null && $masjidId !== '') {
                if (!ctype_digit((string)$masjidId) || !Masjid::find()->where(['id' => (int)$masjidId])->exists()) {
                    return ['error' => 'Pick a masjid from the list', 'key' => 'masjid_id'];
                }
                $masjidId = (string)(int)$masjidId;
            } else {
                $masjidId = (string)$target->masjid;
            }
            if ($masjidId !== (string)$target->masjid) {
                $changes['masjid'] = $masjidId;
            }
            unset($clean['masjid_id']);
        }
        if (array_key_exists('employment_status', $clean) && $clean['employment_status'] === '') {
            $clean['employment_status'] = null;
        }
        foreach ($clean as $field => $value) {
            if ((string)($target->getAttribute($field) ?? '') !== (string)($value ?? '')) {
                $changes[$field] = $value;
            }
        }
        return $changes;
    }


    private function serializeMasjidSummary(Masjid $masjid): array
    {
        MasjidSlug::ensure($masjid);
        $detail = MasjidDetail::findOne(['id_masjid' => $masjid->id]);
        $timings = MasjidTiming::find()
            ->where(['id_masjid' => $masjid->id])
            ->orderBy(['sort_order' => SORT_ASC, 'id_masjid_timing' => SORT_ASC])
            ->asArray()
            ->all();

        $payload = [
            'id' => $masjid->id,
            'name' => $masjid->name,
            'address' => $masjid->address,
            'area' => $masjid->area,
            'city' => $masjid->city,
            'state' => $masjid->state,
            'pincode' => $masjid->pincode,
            'country' => $masjid->country,
            'latitude' => $masjid->latitude !== null ? (float)$masjid->latitude : null,
            'longitude' => $masjid->longitude !== null ? (float)$masjid->longitude : null,
            'contact' => $detail->contact ?? null,
            'email' => $detail->email ?? null,
            'created_by' => $masjid->id_customer,
            'status' => (int)$masjid->status,
            'madhab' => $masjid->madhab,
            'citySlug' => $masjid->city_slug,
            'slug' => $masjid->slug,
            'publicPath' => MasjidSlug::path($masjid),
            'timings' => array_map(static function (array $timing): array {
                return [
                    'salah' => $timing['salah'] ?? '',
                    'azan' => $timing['azan'] ?? $timing['azan_time'] ?? '',
                    'jamat' => $timing['jamat'] ?? $timing['jamat_time'] ?? '',
                ];
            }, $timings),
        ];

        return $payload;
    }


    /**
     * [lat, lng, radiusKm] from the list request's ?lat=&lng=&radius=, or null when any is missing
     * or out of range (then the list isn't filtered by distance).
     */
    private function readNearbyOrigin(): ?array
    {
        $request = Yii::$app->request;
        $lat = $request->get('lat');
        $lng = $request->get('lng');
        $radius = $request->get('radius');
        if (!is_numeric($lat) || !is_numeric($lng) || !is_numeric($radius)) {
            return null;
        }

        $lat = (float)$lat;
        $lng = (float)$lng;
        $radius = (float)$radius;
        if (abs($lat) > 90 || abs($lng) > 180 || $radius <= 0 || $radius > 500) {
            return null;
        }

        return [$lat, $lng, $radius];
    }


    /** Great-circle (haversine) distance in kilometres. */
    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }


    private function decodeArrayField($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }


    private function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }


    private function saveMasjidQrFile(UploadedFile $file, ?string $existingUrl = null): string
    {
        $uploadDir = Yii::getAlias('@webroot') . '/masjid-qr/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        if (!empty($existingUrl) && strpos($existingUrl, '/masjid-qr/') !== false) {
            $existingPath = $uploadDir . basename((string)parse_url($existingUrl, PHP_URL_PATH));
            if ($existingPath && file_exists($existingPath)) {
                @unlink($existingPath);
            }
        }

        $fileName = time() . '_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $file->baseName) . '.' . $file->extension;
        $file->saveAs($uploadDir . $fileName);

        return rtrim(Yii::$app->request->hostInfo . Yii::$app->request->baseUrl, '/') . '/masjid-qr/' . $fileName;
    }


    private function serializeMasjidDetails(Masjid $masjid, ?Customer $viewer): array
    {
        MasjidSlug::ensure($masjid);
        $detail = MasjidDetail::findOne(['id_masjid' => $masjid->id]);
        $committee = MasjidCommitteeMember::find()
            ->where(['id_masjid' => $masjid->id])
            ->orderBy(['sort_order' => SORT_ASC, 'id_masjid_committee_member' => SORT_ASC])
            ->asArray()
            ->all();
        $timings = MasjidTiming::find()
            ->where(['id_masjid' => $masjid->id])
            ->orderBy(['sort_order' => SORT_ASC, 'id_masjid_timing' => SORT_ASC])
            ->asArray()
            ->all();

        $isOwner = $viewer && ((int)$viewer->id === (int)$masjid->id_customer);
        $images = MasjidImage::find()
            ->where(['id_masjid' => $masjid->id])
            ->orderBy(['sort_order' => SORT_ASC, 'id_masjid_image' => SORT_ASC])
            ->all();
        $timingVersion = (new Query())
            ->from('{{%masjid_timing_version}}')
            ->where(['id_masjid' => $masjid->id])
            ->max('version_no');

        return [
            'id' => $masjid->id,
            'name' => $masjid->name,
            'address' => $masjid->address,
            'area' => $masjid->area,
            'city' => $masjid->city,
            'state' => $masjid->state,
            'pincode' => $masjid->pincode,
            'country' => $masjid->country,
            'latitude' => $masjid->latitude !== null ? (float)$masjid->latitude : null,
            'longitude' => $masjid->longitude !== null ? (float)$masjid->longitude : null,
            'madhab' => $masjid->madhab,
            // Owner-set colours for the masjid display screens; null = built-in themes.
            'displayColors' => $masjid->getDisplayColorsArray(),
            'citySlug' => $masjid->city_slug,
            'slug' => $masjid->slug,
            'publicPath' => MasjidSlug::path($masjid),
            'images' => array_map(static function (MasjidImage $image): array {
                return $image->serialize();
            }, $images),
            'timingVersion' => $timingVersion !== null ? (int)$timingVersion : null,
            'status' => (int)$masjid->status,
            'created_by' => $masjid->id_customer,
            'email' => $detail->email ?? null,
            'contact' => $detail->contact ?? null,
            'location' => $detail->location ?? $masjid->address,
        ] + MasjidDetail::contactPayload($detail, $viewer !== null) + [
            'temperature' => $detail ? $detail->temperature : null,
            'qrCodeUrl' => $detail->qr_code_url ?? null,
            'qrApproved' => (bool)($detail->qr_approved ?? false),
            'qrApprovedBy' => $detail->qr_approved_by ?? null,
            'stayNearby' => (bool)($detail->stay_nearby ?? false),
            // Public facility info, shown in the app's "Access & Stay" card to every viewer.
            'ladiesJamat' => (bool)($detail->ladies_jamat ?? false),
            'ladiesRamzanAccess' => (bool)($detail->ladies_ramzan_access ?? false),
            'facilities' => [
                'wazuKhana' => (bool)($detail->wazu_khana ?? false),
                'toilet' => (bool)($detail->toilet ?? false),
                'guslKhana' => (bool)($detail->gusl_khana ?? false),
                'airConditioners' => (bool)($detail->air_conditioners ?? false),
                'chairs' => (bool)($detail->chairs ?? false),
            ],
            'committeeMembers' => array_map(function (array $member) {
                return [
                    'name' => $member['name'],
                    'role' => $member['role'],
                    'phone' => $member['phone'],
                ];
            }, $committee),
            'timings' => array_map(function (array $timing) {
                return [
                    'salah' => $timing['salah'],
                    'azan' => $timing['azan_time'],
                    'jamat' => $timing['jamat_time'],
                ];
            }, $timings),
            // Shown as "Last updated" on the masjid display screen.
            'timingsUpdatedAt' => $timings ? max(array_column($timings, 'updated_at')) : null,
            'canEdit' => (bool)$isOwner,
            'canDelete' => (bool)$isOwner,
            // Any signed-in user may send board-photo timings for an approved masjid.
            'canUploadTimings' => $viewer && ($isOwner || (int)$masjid->status === Masjid::STATUS_ACTIVE),
            'maxImages' => MasjidMedia::MAX_GALLERY_IMAGES,
        ];
    }


    /**
     * Loads the masjid named by the request's id and checks the caller owns it.
     * Returns [Masjid, Customer] or a JSON error string to return as-is.
     */
    private function requireOwnedMasjid($id)
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return Json::encode(['error' => 'Unauthorized']);
        }
        $masjid = $id ? Masjid::findOne((int)$id) : null;
        if (!$masjid) {
            Yii::$app->response->statusCode = 404;
            return Json::encode(['error' => 'Masjid not found']);
        }
        if ((int)$masjid->id_customer !== (int)$user->id) {
            Yii::$app->response->statusCode = 403;
            return Json::encode(['error' => 'You can edit only your own masjid.']);
        }
        return [$masjid, $user];
    }


    /**
     * Like requireOwnedMasjid, but any signed-in user may contribute timings to an approved
     * masjid. A masjid still waiting for approval stays owner-only.
     */
    private function requireTimingContributableMasjid($id)
    {
        $user = $this->getAuthorizedUser();
        if (!$user) {
            Yii::$app->response->statusCode = 401;
            return Json::encode(['error' => 'Unauthorized']);
        }
        $masjid = $id ? Masjid::findOne((int)$id) : null;
        $isOwner = $masjid && (int)$masjid->id_customer === (int)$user->id;
        if (!$masjid || (!$isOwner && (int)$masjid->status !== Masjid::STATUS_ACTIVE)) {
            Yii::$app->response->statusCode = 404;
            return Json::encode(['error' => 'Masjid not found']);
        }
        return [$masjid, $user];
    }


    private function requestParam(string $name)
    {
        $value = Yii::$app->request->post($name, Yii::$app->request->get($name));
        if ($value === null) {
            $body = json_decode(Yii::$app->request->getRawBody(), true);
            $value = is_array($body) ? ($body[$name] ?? null) : null;
        }
        return $value;
    }


    private function serializeProgramSummary(array $program, ?Customer $viewer): array
    {
        $programId = $program['id'] ?? null;
        $subscriptionRow = ($programId && $viewer) ? ProgramCustomer::find()
            ->where([
                'id_program' => $programId,
                'id_customer' => $viewer->id,
                'role' => 3
            ])
            ->one() : null;
        $currentUserSubscription = $subscriptionRow !== null;

        $currentUserProgramRole = ($programId && $viewer) ? ProgramCustomer::find()
            ->select('role')
            ->where([
                'id_program' => $programId,
                'id_customer' => $viewer->id
            ])
            ->orderBy(['role' => SORT_ASC])
            ->scalar() : false;

        $subscriptionCount = $programId ? (int)ProgramCustomer::find()
            ->where(['id_program' => $programId, 'role' => 3, 'status' => 'enrolled'])
            ->count() : 0;
        $maxParticipants = (int)($program['max_participants'] ?? 0);

        $isOwner = $viewer && (int)($program['id_customer'] ?? 0) === (int)$viewer->id;
        $isSuperAdmin = $viewer && (int)$viewer->id_customer_type === 1;
        $area = !empty($program['id_halqa']) ? (new Query())->select(['h.name', 'h.id_city', 'c.name AS city'])->from('bt_halqa h')
            ->leftJoin('bt_cities c', 'c.id = h.id_city')->where(['h.id' => (int)$program['id_halqa']])->one() : null;
        $canViewSubscriptions = (bool)($isSuperAdmin || $isOwner || in_array((int)$currentUserProgramRole, [1, 2], true));
        $endDate = $program['end_date'] ?? null;
        $isExpired = !empty($endDate) && $endDate < date('Y-m-d');
        $status = strtolower((string)($program['status'] ?? 'active'));
        $isActive = $status === 'active' && !$isExpired;
        $canDelete = (bool)($isSuperAdmin || ($isOwner && !$isExpired));
        // CR-024: the group link goes only to the team and enrolled subscribers.
        $isEnrolled = $subscriptionRow && ($subscriptionRow->status ?: 'enrolled') === 'enrolled';
        $whatsapp = ($canViewSubscriptions || $isEnrolled) ? ($program['whatsapp_group_url'] ?? null) : null;

        return array_merge($program, [
            'whatsapp_group_url' => $whatsapp ?: null,
            'id_program' => $programId,
            'created_by' => $program['id_customer'] ?? null,
            'area_name' => $area['name'] ?? null,
            'area_city' => $area['city'] ?? null,
            'area_id_city' => isset($area['id_city']) ? (int)$area['id_city'] : null,
            'entrolled' => $currentUserSubscription ? 1 : 0,
            'is_subscribed' => $currentUserSubscription,
            'subscription_count' => $subscriptionCount,
            'current_user_program_role' => $currentUserProgramRole !== false ? (int)$currentUserProgramRole : null,
            'is_mine' => (bool)($isOwner || $currentUserSubscription || in_array((int)$currentUserProgramRole, [1, 2], true)),
            'enrolment_status' => $subscriptionRow ? ($subscriptionRow->status ?: 'enrolled') : null,
            'seats_left' => $maxParticipants > 0 ? max(0, $maxParticipants - $subscriptionCount) : null,
            'viewer_role' => ($isSuperAdmin || $isOwner || (int)$currentUserProgramRole === 1) ? 'admin'
                : ((int)$currentUserProgramRole === 2 ? 'volunteer' : ($currentUserSubscription ? 'subscriber' : null)),
            'canViewSubscriptions' => $canViewSubscriptions,
            'can_view_subscriptions' => $canViewSubscriptions,
            'is_active' => $isActive,
            'is_expired' => $isExpired,
            'canEdit' => (bool)$isOwner,
            'can_edit' => (bool)$isOwner,
            'canDelete' => $canDelete,
            'can_delete' => $canDelete,
            'delete_warning' => $isExpired && !$isSuperAdmin
                ? 'This program has ended and can only be deleted by a super admin.'
                : null,
        ]);
    }


    private function canViewProgramSubscriptions(int $programId, Customer $viewer): bool
    {
        if ((int)$viewer->id_customer_type === 1) {
            return true;
        }

        $program = Program::findOne($programId);
        if (!$program) {
            return false;
        }

        if ((int)$program->id_customer === (int)$viewer->id) {
            return true;
        }

        return ProgramCustomer::find()
            ->where([
                'id_program' => $programId,
                'id_customer' => $viewer->id,
            ])
            ->andWhere(['in', 'role', [1, 2]])
            ->exists();
    }


    private function getSubscriptionVisibleProgramIds(Customer $viewer): array
    {
        if ((int)$viewer->id_customer_type === 1) {
            return array_map('intval', Program::find()->select('id')->column());
        }

        $ownedProgramIds = Program::find()
            ->select('id')
            ->where(['id_customer' => $viewer->id])
            ->column();

        $assignedProgramIds = ProgramCustomer::find()
            ->select('id_program')
            ->where(['id_customer' => $viewer->id])
            ->andWhere(['in', 'role', [1, 2]])
            ->column();

        return array_values(array_unique(array_map('intval', array_merge($ownedProgramIds, $assignedProgramIds))));
    }
}
