<?php

namespace Tests\Feature;

use App\Actions\ProvisionSchool;
use App\Models\School;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenancyManager;
use App\Support\PrivateFiles;
use App\Support\StudentPhoto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A pupil's photograph, from the phone that took it to the file that is kept.
 */
class StudentPhotoTest extends TestCase
{
    use DatabaseTransactions;

    private const DISK = 'local';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(self::DISK);
        Storage::fake('public');
    }

    public function test_a_large_picture_is_stored_small(): void
    {
        $path = StudentPhoto::store(UploadedFile::fake()->image('phone.jpg', 3000, 2000));

        [$width, $height, $type] = getimagesizefromstring(Storage::disk(self::DISK)->get($path));
        $this->assertSame([1200, 800, IMAGETYPE_JPEG], [$width, $height, $type]);
        $this->assertStringStartsWith('student-photos/', $path);
    }

    public function test_the_picture_is_turned_upright_and_the_cameras_notes_are_dropped(): void
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(40, 20));
        $jpeg = (string) ob_get_clean();
        // EXIF segment saying "rotate a quarter turn", as a phone held upright writes it.
        $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $stored = Storage::disk(self::DISK)->get(StudentPhoto::store(UploadedFile::fake()->createWithContent('phone.jpg', $jpeg)));

        [$width, $height] = getimagesizefromstring($stored);
        $this->assertSame([20, 40], [$width, $height]);
        $this->assertStringNotContainsString('Exif', $stored);
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        StudentPhoto::store(UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'));
    }

    public function test_a_photo_is_saved_replaced_and_removed_on_the_student(): void
    {
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->syncRoles(['superadmin']);
        $this->actingAs($user);
        $student = Student::create(['first_name' => 'Asha', 'last_name' => 'Juma', 'status' => 'active']);
        $save = fn (array $data) => $this->post("/api/students/{$student->id}/full", $data + ['_method' => 'PUT'], ['Accept' => 'application/json']);

        $save(['photo' => UploadedFile::fake()->image('one.jpg', 2400, 3200)])->assertOk();
        $first = $student->fresh()->photo;
        Storage::disk(self::DISK)->assertExists($first);

        // Saving other details leaves the photo alone.
        $save(['first_name' => 'Aisha'])->assertOk();
        $this->assertSame($first, $student->fresh()->photo);

        $save(['photo' => UploadedFile::fake()->image('two.png', 600, 800)])->assertOk();
        $second = $student->fresh()->photo;
        $this->assertNotSame($first, $second);
        Storage::disk(self::DISK)->assertMissing($first);

        $save(['remove_photo' => 1])->assertOk();
        $this->assertNull($student->fresh()->photo);
        Storage::disk(self::DISK)->assertMissing($second);

        // Over 2 MB or not a photo: refused, with a message that says why.
        $save(['photo' => UploadedFile::fake()->create('huge.jpg', 2049, 'image/jpeg')])
            ->assertStatus(422)->assertJsonPath('errors.photo.0', __('messages.photo_too_large'));
        $save(['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])
            ->assertStatus(422)->assertJsonPath('errors.photo.0', __('messages.photo_wrong_type'));
        $this->assertNull($student->fresh()->photo);
    }

    public function test_a_photo_opens_only_for_the_signed_in_person_the_link_was_made_for(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $other = User::factory()->create(['is_active' => true]);
        $token = $user->createToken('t')->plainTextToken;
        $others = $other->createToken('t')->plainTextToken;
        $path = StudentPhoto::store(UploadedFile::fake()->image('kid.jpg', 300, 400));
        Storage::disk('public')->assertMissing($path);

        $this->assertNull(PrivateFiles::url($path), 'no address is handed to a visitor');
        $this->actingAs($user);
        $url = PrivateFiles::url($path);
        $this->assertStringStartsWith('/api/private-file?', $url);
        auth()->forgetGuards();

        $open = fn (string $address, ?string $cookie) => ($cookie ? $this->withUnencryptedCookie('shulepay_session', $cookie) : $this)
            ->get($address, ['Accept' => 'application/json']);

        $open($url, null)->assertStatus(401);
        $open($url, $others)->assertStatus(401);
        $open($url.'x', $token)->assertStatus(403);
        $open(str_replace('by='.$user->id, 'by='.$other->id, $url), $others)->assertStatus(403);
        $open($url, $token)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->travel(61)->minutes();
        $open($url, $token)->assertStatus(403);
    }

    public function test_a_schools_own_account_opens_its_pupils_photo(): void
    {
        $slug = 'test-photo-'.substr(md5(uniqid()), 0, 6);
        $school = School::create(['name' => 'Photo School', 'code' => 'PH'.rand(10, 99), 'slug' => $slug, 'level' => 'primary', 'email' => "admin.{$slug}@test.local"]);
        $tenancy = app(TenancyManager::class);

        try {
            app(ProvisionSchool::class)->execute($school, trialDays: 30, trialPlan: 'basic');
            $tenancy->initialize($school->fresh());
            $id = User::create(['name' => 'Staff', 'email' => "staff.{$slug}@test.local", 'password' => Hash::make('Correct-horse-9'), 'is_active' => true])->id;
            $staff = User::findOrFail($id);
            $token = $staff->createToken('t')->plainTextToken;
            $path = StudentPhoto::store(UploadedFile::fake()->image('kid.jpg', 300, 400));
            $this->actingAs($staff);
            $url = PrivateFiles::url($path);
            $tenancy->end();
            auth()->forgetGuards();

            $this->assertStringContainsString('own=1', $url);
            $this->get($url, ['Accept' => 'application/json'])->assertStatus(401);
            $this->withUnencryptedCookie('shulepay_session', $token)->get($url, ['Accept' => 'application/json'])->assertOk();
        } finally {
            if ($tenancy->isInitialized()) {
                $tenancy->end();
            }
            if ($database = $school->fresh()?->database) {
                DB::connection('mysql')->statement("DROP DATABASE IF EXISTS `{$database}`");
            }
            Subscription::where('school_id', $school->id)->delete();
            $school->forceDelete();
        }
    }

    public function test_earlier_public_uploads_are_moved_to_the_private_disk(): void
    {
        Storage::disk('public')->put('student-photos/old.jpg', 'jpeg-bytes');
        Storage::disk('public')->put('logos/school.png', 'logo-bytes');

        $this->assertSame([], PrivateFiles::moveFromPublic());

        Storage::disk(self::DISK)->assertExists('student-photos/old.jpg');
        Storage::disk('public')->assertMissing('student-photos/old.jpg');
        Storage::disk('public')->assertExists('logos/school.png');
        $this->assertSame([], PrivateFiles::moveFromPublic());
    }

    public function test_supplier_files_and_asset_photos_are_private_too(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $token = $user->createToken('t')->plainTextToken;
        $bill = PrivateFiles::store(UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf'), 'supplier-bills');
        Storage::disk(self::DISK)->assertExists($bill);
        Storage::disk('public')->assertMissing($bill);

        $this->assertNull(PrivateFiles::url($bill));
        $this->actingAs($user);
        $this->assertNull(PrivateFiles::url('logos/school.png'));
        $this->assertNull(PrivateFiles::url('assets/../../.env'));
        $url = PrivateFiles::url($bill);
        auth()->forgetGuards();

        $this->get($url, ['Accept' => 'application/json'])->assertStatus(401);
        $this->withUnencryptedCookie('shulepay_session', $token)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        Storage::disk('public')->put('supplier-documents/old.pdf', '%PDF-1.4');
        Storage::disk('public')->put('assets/old.jpg', 'jpeg-bytes');
        $this->assertSame([], PrivateFiles::moveFromPublic());
        Storage::disk(self::DISK)->assertExists('supplier-documents/old.pdf');
        Storage::disk('public')->assertMissing('assets/old.jpg');
    }
}
