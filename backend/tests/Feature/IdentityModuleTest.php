<?php

namespace Tests\Feature;

use App\Actions\ProvisionSchool;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\IdentityCard;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolNotification;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenancyManager;
use App\Support\IdentityPermissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The Identity & ID Card module in a real per-school database: auto-capture from student and staff records,
 * the card life cycle, who may do what, what a QR code reveals, and hostile input.
 */
class IdentityModuleTest extends TestCase
{
    private const ROLES = ['admin', 'accountant', 'headmaster', 'academic_pri', 'teacher_pri', 'parent'];

    private ?School $school = null;

    /** @var array<string, User> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => true]);
        Storage::fake('local');
        Storage::fake('public');
        foreach (self::ROLES as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $slug = 'test-idc-'.substr(md5(uniqid()), 0, 6);
        $this->school = School::create(['name' => 'Identity School', 'code' => 'IDS'.rand(100, 999), 'slug' => $slug, 'level' => 'primary', 'email' => "admin.{$slug}@idc-test.local"]);
        app(ProvisionSchool::class)->execute($this->school, trialDays: 30, trialPlan: 'enterprise');
        Subscription::where('school_id', $this->school->id)->update(['status' => 'active', 'plan' => 'enterprise', 'starts_at' => now()->subDays(40), 'expires_at' => now()->addYear()]);

        $owner = User::create(['name' => 'Owner', 'email' => "owner.{$slug}@idc-test.local", 'password' => Hash::make('password'), 'school_id' => $this->school->id, 'is_active' => true]);
        $owner->syncRoles(['admin']);
        $this->users['admin'] = $owner;

        $this->inSchool(function () {
            foreach (['accountant', 'headmaster', 'academic_pri', 'teacher_pri'] as $role) {
                Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
                $user = User::create(['name' => ucfirst($role), 'email' => $role.'.'.uniqid().'@idc-test.local', 'password' => Hash::make('password'), 'is_active' => true]);
                $user->syncRoles([$role]);
                $this->users[$role] = $user;
            }
            IdentityPermissions::grant();
        });
    }

    protected function tearDown(): void
    {
        $tenancy = app(TenancyManager::class);
        if ($tenancy->isInitialized()) {
            $tenancy->end();
        }
        if ($school = $this->school?->fresh()) {
            if ($school->database) {
                DB::connection('mysql')->statement("DROP DATABASE IF EXISTS `{$school->database}`");
            }
            Subscription::where('school_id', $school->id)->delete();
            User::where('school_id', $school->id)->forceDelete();
            $school->forceDelete();
        }
        User::where('email', 'like', '%@idc-test.local')->forceDelete();

        parent::tearDown();
    }

    private function inSchool(callable $work): mixed
    {
        $tenancy = app(TenancyManager::class);
        $tenancy->initialize($this->school->fresh());
        try {
            return $work();
        } finally {
            $tenancy->end();
        }
    }

    private function call_(string $role, string $method, string $uri, array $data = []): TestResponse
    {
        app('auth')->forgetGuards();
        $request = $this->actingAs($this->users[$role])->withHeaders(['X-School-Slug' => $this->school->slug, 'Accept' => 'application/json']);
        $response = isset($data['photo'])
            ? $request->post('/api/identity/'.$uri, $data)
            : $request->json($method, '/api/identity/'.$uri, $data);
        app(TenancyManager::class)->end();

        return $response;
    }

    private function student(bool $photo = true): int
    {
        return $this->inSchool(function () use ($photo) {
            $path = null;
            if ($photo) {
                $path = UploadedFile::fake()->image('face.jpg', 400, 500)->store('student-photos', 'public');
            }
            $student = Student::create(['first_name' => 'Asha', 'last_name' => 'Juma', 'gender' => 'female', 'date_of_birth' => '2015-03-04', 'blood_group' => 'O+', 'status' => 'active', 'photo' => $path]);
            $year = AcademicYear::firstOrCreate(['name' => '2027'], ['start_date' => now()->subMonth(), 'end_date' => now()->addMonths(10), 'is_current' => true]);
            $class = SchoolClass::firstOrCreate(['name' => 'Standard 4', 'stream' => 'A']);
            $student->enrollments()->create(['school_class_id' => $class->id, 'academic_year_id' => $year->id, 'admission_number' => 'ADM-'.$student->id, 'status' => 'active', 'admitted_at' => now()]);

            return $student->id;
        });
    }

    private function register(int $studentId, string $role = 'admin'): array
    {
        return $this->call_($role, 'POST', 'people', ['category' => 'student', 'student_id' => $studentId])->assertCreated()->json();
    }

    private function step(string $role, string $action, int $cardId, ?string $note = null): TestResponse
    {
        $group = in_array($action, ['submit', 'activate', 'lost'], true) ? 'cards' : 'approvals';

        return $this->call_($role, 'POST', "{$group}/{$action}", ['ids' => [$cardId], 'note' => $note]);
    }

    private function printCard(int $cardId): TestResponse
    {
        return $this->call_('admin', 'POST', 'cards/print', ['ids' => [$cardId]]);
    }

    private function verify(string $path, ?string $token = null): TestResponse
    {
        app('auth')->forgetGuards();
        [, , $slug, $real] = explode('/', $path);
        $response = $this->getJson('/api/id-verify/'.$slug.'/'.($token ?? $real));
        app(TenancyManager::class)->end();

        return $response;
    }

    public function test_the_card_life_cycle_from_registration_to_replacement(): void
    {
        $studentId = $this->student();

        // Auto-capture: nothing but the student's id was sent.
        $identity = $this->register($studentId);
        $this->assertSame('Asha Juma', $identity['full_name']);
        $this->assertSame('ADM-'.$studentId, $identity['number']);
        $this->assertSame('Standard 4 A', $identity['unit']);
        $this->assertSame('O+', $identity['profile']['blood_group']);
        $this->assertStringStartsWith('data:image/', $identity['photo']);
        $card = $identity['card'];
        $this->assertSame('draft', $card['status']);
        foreach (['token_hash', 'token_encrypted', 'photo_path'] as $secret) {
            $this->assertArrayNotHasKey($secret, $card);
        }

        // One identity per person, one open card per identity.
        $this->call_('admin', 'POST', 'people', ['category' => 'student', 'student_id' => $studentId])->assertStatus(422);
        $this->call_('admin', 'POST', "people/{$identity['id']}/cards")->assertStatus(422);

        // A draft cannot be printed, and a preview never carries the QR secret.
        $this->assertSame([], $this->printCard($card['id'])->assertOk()->json('cards'));
        $this->assertNull($this->call_('admin', 'GET', "people/{$identity['id']}/preview")->assertOk()->json('card.verify_path'));

        // A logo saved on the branding page reaches the card by itself, embedded so it also prints.
        $logo = "branding/{$this->school->id}/logo.png";
        Storage::disk('public')->put($logo, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $settings = $this->school->fresh()->settings ?? [];
        $settings['branding']['logo_path'] = $logo;
        $this->school->fresh()->update(['settings' => $settings]);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $this->call_('admin', 'GET', "people/{$identity['id']}/preview")->json('school.logo'));
        Storage::disk('public')->delete($logo);

        $this->assertSame([$card['id']], $this->step('admin', 'submit', $card['id'])->assertOk()->json('done'));
        $this->assertSame([], $this->step('admin', 'activate', $card['id'])->json('done'), 'cannot skip approval');
        $this->step('headmaster', 'approve', $card['id'])->assertOk()->assertJsonPath('done', [$card['id']]);

        $printed = $this->printCard($card['id'])->assertOk();
        $path = $printed->json('cards.0.verify_path');
        $this->assertMatchesRegularExpression('#^/verify/'.$this->school->slug.'/[a-f0-9]{40}$#', $path);
        $this->assertStringContainsString('no-store', $printed->headers->get('Cache-Control'));

        $this->step('admin', 'activate', $card['id'])->assertJsonPath('done', [$card['id']]);
        $this->verify($path)->assertOk()->assertJson(['valid' => true, 'full_name' => 'Asha Juma', 'number' => 'ADM-'.$studentId]);
        $this->verify($path, str_repeat('a', 40))->assertNotFound()->assertJsonMissing(['full_name' => 'Asha Juma']);
        $this->verify($path, "' OR 1=1 --")->assertNotFound();

        // Suspended: invalid and silent about the person; reactivated: valid again.
        $this->call_('admin', 'POST', 'approvals/suspend', ['ids' => [$card['id']]])->assertStatus(422);
        $this->step('admin', 'suspend', $card['id'], 'Disciplinary');
        $this->assertArrayNotHasKey('full_name', $this->verify($path)->assertOk()->assertJsonPath('valid', false)->json());
        $this->step('admin', 'reactivate', $card['id']);
        $this->verify($path)->assertJsonPath('valid', true);

        // Lost, then replaced: the same person, a new card, the old one kept and dead.
        $this->step('accountant', 'lost', $card['id'], 'Lost on the bus')->assertJsonPath('done', [$card['id']]);
        $this->verify($path)->assertJsonPath('valid', false)->assertJsonPath('status', 'lost');
        $new = $this->call_('admin', 'POST', "cards/{$card['id']}/replace", ['reason' => 'lost'])->assertCreated()->json();
        $this->assertNotSame($card['serial_number'], $new['serial_number']);
        $after = $this->call_('admin', 'GET', "people/{$identity['id']}")->json();
        $this->assertCount(2, $after['cards']);
        $this->assertSame('replaced', $after['cards'][1]['status']);
        $this->assertSame(1, $this->inSchool(fn () => DB::table('identities')->count()));
        $this->verify($path)->assertJsonPath('status', 'replaced');
        $this->assertContains('replaced', array_column($after['events'], 'action'));
    }

    public function test_the_card_can_be_previewed_before_registering_without_saving_anything(): void
    {
        $studentId = $this->student();

        $draft = $this->call_('admin', 'GET', "draft?category=student&student_id={$studentId}")->assertOk();
        $this->assertSame('Asha Juma', $draft->json('card.full_name'));
        $this->assertStringStartsWith('data:image/', $draft->json('card.photo'));
        $this->assertNull($draft->json('card.verify_path'));
        $this->assertSame(0, $this->inSchool(fn () => DB::table('identities')->count()));

        // A year that is about to end must not give a card that dies at once.
        $this->inSchool(fn () => AcademicYear::where('is_current', true)->update(['end_date' => now()->addDays(3)->toDateString()]));
        $until = $this->call_('admin', 'GET', "draft?category=student&student_id={$studentId}")->json('card.valid_until');
        $this->assertGreaterThan(now()->addMonths(11)->toDateString(), $until);

        $this->call_('admin', 'GET', 'draft?category=student&student_id=999999')->assertNotFound();
        $this->call_('admin', 'GET', 'draft?category=nobody')->assertStatus(422);
        $this->call_('headmaster', 'GET', "draft?category=student&student_id={$studentId}")->assertStatus(
            in_array('headmaster', array_map(fn ($r) => $r->value ?? $r, UserRole::identityManagers()), true) ? 200 : 403
        );
        $this->call_('teacher_pri', 'GET', "draft?category=student&student_id={$studentId}")->assertForbidden();
    }

    public function test_a_draft_left_past_its_date_gets_a_new_one_when_submitted(): void
    {
        $card = $this->register($this->student())['card'];
        $this->inSchool(fn () => DB::table('identity_cards')->where('id', $card['id'])->update(['valid_until' => now()->subDays(2)->toDateString()]));

        $this->assertSame([$card['id']], $this->step('admin', 'submit', $card['id'])->assertOk()->json('done'));
        $this->assertSame([$card['id']], $this->step('headmaster', 'approve', $card['id'])->json('done'));
        $this->assertGreaterThan(now()->toDateString(), substr((string) $this->inSchool(fn () => DB::table('identity_cards')->where('id', $card['id'])->value('valid_until')), 0, 10));
    }

    public function test_only_the_right_roles_can_look_prepare_and_approve(): void
    {
        $identity = $this->register($this->student());
        $card = $identity['card']['id'];
        $this->step('admin', 'submit', $card);

        foreach (['teacher_pri'] as $outsider) {
            $this->call_($outsider, 'GET', 'people')->assertForbidden();
            $this->call_($outsider, 'GET', "people/{$identity['id']}")->assertForbidden();
            $this->call_($outsider, 'POST', 'cards/print', ['ids' => [$card]])->assertForbidden();
        }

        // The accountant prepares cards but cannot approve them; a head of school approves but does not prepare.
        $this->step('accountant', 'approve', $card)->assertForbidden();
        $this->step('accountant', 'revoke', $card, 'x')->assertForbidden();
        $this->call_('accountant', 'POST', 'templates', [])->assertForbidden();
        $this->call_('headmaster', 'POST', 'people', ['category' => 'security', 'full_name' => 'X'])->assertForbidden();
        $this->call_('headmaster', 'POST', 'cards/print', ['ids' => [$card]])->assertForbidden();
        $this->call_('accountant', 'POST', 'cards/approve', ['ids' => [$card]])->assertNotFound();
        $this->assertSame('pending_approval', $this->inSchool(fn () => IdentityCard::find($card)->status));

        app('auth')->forgetGuards();
        $this->withHeaders(['X-School-Slug' => $this->school->slug])->getJson('/api/identity/people')->assertUnauthorized();
    }

    public function test_what_was_approved_is_what_gets_printed_and_a_leaver_is_no_longer_valid(): void
    {
        $studentId = $this->student();
        $identity = $this->register($studentId);
        $card = $identity['card']['id'];
        $this->step('admin', 'submit', $card);
        $this->step('admin', 'approve', $card);

        // Editing the record afterwards does not change the approved card.
        $this->inSchool(fn () => Student::find($studentId)->update(['first_name' => 'Mallory']));
        $printed = $this->printCard($card)->json('cards.0');
        $this->assertSame('Asha Juma', $printed['full_name']);

        $this->inSchool(fn () => Student::find($studentId)->update(['status' => 'transferred']));
        $this->verify($printed['verify_path'])->assertJson(['valid' => false, 'status' => 'holder_inactive'])->assertJsonMissing(['full_name' => 'Asha Juma']);
        $this->assertSame([], $this->step('admin', 'activate', $card)->json('done'));

        // An expired card is shown as expired and may be followed by a new one.
        $this->inSchool(function () use ($card, $studentId) {
            Student::find($studentId)->update(['status' => 'active']);
            IdentityCard::whereKey($card)->update(['valid_until' => now()->subDay()]);
        });
        $this->verify($printed['verify_path'])->assertJsonPath('status', 'expired');
        $this->assertSame(1, $this->call_('admin', 'GET', 'dashboard')->json('cards.expired'));
        $this->assertSame([], $this->printCard($card)->json('cards'));
        $this->call_('admin', 'POST', "people/{$identity['id']}/cards")->assertCreated();
    }

    public function test_staff_are_captured_from_their_records_and_bulk_work_reports_what_it_skips(): void
    {
        $this->student(photo: false);
        $this->student();
        $this->inSchool(fn () => Employee::create(['staff_number' => 'EMP-1', 'full_name' => 'Juma Mlinzi', 'role' => 'Security Guard', 'basic_salary_cents' => 0, 'hire_date' => now(), 'status' => 'active']));

        $candidates = $this->call_('admin', 'GET', 'candidates?type=staff')->assertOk()->json('data');
        $this->assertSame('security', $candidates[0]['category']);
        $this->assertSame('EMP-1', $candidates[0]['number']);
        $this->assertArrayNotHasKey('basic_salary_cents', $candidates[0]);

        $this->call_('admin', 'POST', 'people/bulk', ['type' => 'student'])->assertOk()->assertJson(['created' => 2, 'remaining' => 0]);
        $this->call_('admin', 'POST', 'people/bulk', ['type' => 'student'])->assertOk()->assertJson(['created' => 0]);
        $this->call_('admin', 'POST', 'people/bulk', ['type' => 'staff'])->assertOk()->assertJson(['created' => 1]);

        $ids = $this->inSchool(fn () => IdentityCard::pluck('id')->all());
        $result = $this->call_('admin', 'POST', 'cards/submit', ['ids' => $ids])->assertOk()->json();
        $this->assertCount(1, $result['done']);
        $this->assertCount(2, $result['skipped'], 'no photo, no card');

        // The directory finds people by name and number, and filters by category and status.
        $this->assertSame(1, $this->call_('admin', 'GET', 'people?search=Mlinzi')->json('meta.total'));
        $this->assertSame(2, $this->call_('admin', 'GET', 'people?category=student&search=ADM')->json('meta.total'));
        $this->assertSame(1, $this->call_('admin', 'GET', 'people?status=pending_approval')->json('meta.total'));
        $this->assertSame(1, $this->call_('admin', 'GET', 'people?category=staff')->json('meta.total'));

        $this->call_('admin', 'GET', 'reports')->assertOk();
        $this->assertGreaterThan(0, $this->call_('headmaster', 'GET', 'audit')->assertOk()->json('meta.total'));
    }

    public function test_hostile_input_is_refused(): void
    {
        // A script pretending to be a picture, and an SVG.
        foreach ([UploadedFile::fake()->createWithContent('x.jpg', '<?php system($_GET["c"]);'), UploadedFile::fake()->createWithContent('x.svg', '<svg onload=alert(1)/>')] as $file) {
            $this->call_('admin', 'POST', 'people', ['category' => 'security', 'full_name' => 'Guard', 'photo' => $file])->assertStatus(422);
        }
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Staff categories need a staff record; a student id must exist.
        $this->call_('admin', 'POST', 'people', ['category' => 'teaching', 'full_name' => 'Fake Teacher'])->assertStatus(422);
        $this->call_('admin', 'POST', 'people', ['category' => 'student', 'student_id' => 999999])->assertStatus(422);

        $guard = $this->call_('admin', 'POST', 'people', ['category' => 'security', 'full_name' => 'Outside Guard', 'photo' => UploadedFile::fake()->image('g.png', 900, 900)])->assertCreated()->json();
        $this->assertStringStartsWith('EXT-', $guard['number']);
        $this->assertStringStartsWith('data:image/jpeg', $guard['photo'], 're-encoded');
        $this->call_('admin', 'POST', "people/{$guard['id']}", ['category' => 'student'])->assertStatus(422);

        // Template colours end up in style attributes.
        $template = $this->call_('admin', 'GET', 'templates')->assertOk()->json('data.0');
        $template['options']['colors']['student'] = 'red;background:url(//evil)';
        $this->call_('admin', 'PUT', "templates/{$template['id']}", $template)->assertStatus(422);
        $template['options']['colors']['student'] = '#112233';
        $template['options']['header_color'] = 'url(//evil)';
        $this->call_('admin', 'PUT', "templates/{$template['id']}", $template)->assertStatus(422);
        $designs = array_column($this->call_('admin', 'GET', 'templates')->json('data'), 'design');
        $this->assertContains('campus', $designs);
        $this->assertContains('prestige', $designs);
        $this->assertContains('horizon', $designs);
        $this->assertContains('academy', $designs);
        $this->assertSame([], array_diff(['spectrum', 'emerald', 'sunset'], $designs));
        $this->call_('admin', 'DELETE', "templates/{$template['id']}")->assertStatus(422);
    }

    public function test_the_academic_office_runs_the_whole_module_without_an_administrator(): void
    {
        $card = $this->register($this->student(), 'academic_pri')['card']['id'];
        $this->step('academic_pri', 'submit', $card)->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'approve', $card)->assertOk()->assertJsonPath('done', [$card]);
        $this->call_('academic_pri', 'POST', 'cards/print', ['ids' => [$card]])->assertOk()->assertJsonCount(1, 'cards');
        $this->step('academic_pri', 'activate', $card)->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'suspend', $card, 'Check')->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'reactivate', $card)->assertJsonPath('done', [$card]);
        $this->step('academic_pri', 'revoke', $card, 'Left school')->assertJsonPath('done', [$card]);

        $template = $this->call_('academic_pri', 'GET', 'templates')->assertOk()->json('data.0');
        $this->call_('academic_pri', 'PUT', "templates/{$template['id']}", $template)->assertOk();

        // The signature stays the head of school's own.
        $this->call_('academic_pri', 'GET', 'signature')->assertForbidden();
        $this->step('academic_pri', 'sign', $card)->assertForbidden();
    }

    public function test_the_access_screen_ticks_match_the_roles_and_can_take_access_away(): void
    {
        $ticks = fn (string $role) => $this->inSchool(fn () => Role::findByName($role, 'web')->permissions->pluck('name')->sort()->values()->all());
        $this->assertSame(['identity.approve', 'identity.manage', 'identity.view'], array_values(array_intersect($ticks('academic_pri'), IdentityPermissions::ALL)));
        $this->assertSame(['identity.manage', 'identity.view'], array_values(array_intersect($ticks('accountant'), IdentityPermissions::ALL)));
        $this->assertSame(['identity.approve', 'identity.view'], array_values(array_intersect($ticks('headmaster'), IdentityPermissions::ALL)));

        $card = $this->register($this->student())['card']['id'];
        $this->step('academic_pri', 'submit', $card);
        $this->inSchool(fn () => Role::findByName('academic_pri', 'web')->revokePermissionTo('identity.approve'));
        $this->inSchool(fn () => $this->school->fresh()->update(['settings' => array_merge($this->school->fresh()->settings ?? [], ['access' => ['enforce' => true, 'seeded' => 4]])]));
        $this->step('academic_pri', 'approve', $card)->assertForbidden();
        $this->call_('academic_pri', 'GET', 'people')->assertOk();
        // The head of school, with approval ticked, can still save a signature and approve.
        $this->call_('headmaster', 'POST', 'signature', ['signature' => $this->signatureSheet()])->assertOk();
        $this->step('headmaster', 'approve', $card)->assertOk()->assertJsonPath('done', [$card]);
    }

    /** A signature written on a sheet of off-white paper, as a phone would photograph it. */
    private function signatureSheet(bool $blank = false): UploadedFile
    {
        $sheet = imagecreatetruecolor(800, 400);
        imagefill($sheet, 0, 0, imagecolorallocate($sheet, 236, 232, 224));
        if (! $blank) {
            imagesetthickness($sheet, 7);
            $ink = imagecolorallocate($sheet, 35, 35, 60);
            imageline($sheet, 200, 260, 300, 140, $ink);
            imageline($sheet, 300, 140, 380, 270, $ink);
            imageline($sheet, 380, 270, 600, 180, $ink);
        }
        ob_start();
        imagejpeg($sheet, null, 90);

        return UploadedFile::fake()->createWithContent('signature.jpg', (string) ob_get_clean());
    }

    private function stored(callable $read): mixed
    {
        return $this->inSchool($read);
    }

    public function test_a_head_of_school_signs_cards_and_each_side_is_told(): void
    {
        $notices = fn (string $type, string $role) => $this->stored(fn () => SchoolNotification::where('type', $type)->where('recipient_role', $role)->count());
        $signatureOf = fn (int $id) => $this->stored(fn () => IdentityCard::findOrFail($id)->snapshot['signature'] ?? null);
        $new = fn () => $this->register($this->student())['card']['id'];

        // Only a head of school has a signature here.
        foreach (['admin', 'academic_pri', 'accountant'] as $who) {
            $this->call_($who, 'GET', 'signature')->assertForbidden();
            $this->call_($who, 'POST', 'signature', ['signature' => $this->signatureSheet()])->assertForbidden();
        }
        $this->call_('headmaster', 'GET', 'signature')->assertOk()->assertJsonPath('signature', null);
        $this->call_('headmaster', 'POST', 'signature', ['signature' => $this->signatureSheet(blank: true)])->assertStatus(422)->assertJsonValidationErrors('signature');

        // Submitting tells the head of school. Approved before a signature is saved: no signature on the card.
        $early = $new();
        $this->step('academic_pri', 'submit', $early)->assertJsonPath('done', [$early]);
        $this->assertSame(1, $notices('identity_pending', 'headmaster'));
        $this->step('headmaster', 'approve', $early)->assertJsonPath('done', [$early]);
        $this->assertNull($signatureOf($early));
        $this->assertSame(1, $notices('identity_approved', 'academic_pri'), 'the academic office is told');
        $this->step('headmaster', 'sign', $early)->assertJsonPath('done', [])->assertJsonPath('skipped.0.reason', __('messages.identity_no_signature'));

        // The paper is removed: what is kept is ink on a clear background.
        $saved = $this->call_('headmaster', 'POST', 'signature', ['signature' => $this->signatureSheet()])->assertOk()->json('signature');
        $this->assertStringStartsWith('data:image/png;base64,', $saved);
        $image = imagecreatefromstring(base64_decode(substr($saved, 22)));
        $this->assertLessThanOrEqual(600, imagesx($image));
        $alphas = [];
        for ($x = 0; $x < imagesx($image); $x++) {
            for ($y = 0; $y < imagesy($image); $y++) {
                $alphas[] = (imagecolorat($image, $x, $y) >> 24) & 127;
            }
        }
        $this->assertSame(127, max($alphas), 'paper is transparent');
        $this->assertLessThan(20, min($alphas), 'ink is solid');

        // An earlier card can now be signed, once; managers cannot do it for the head.
        $this->call_('academic_pri', 'POST', 'approvals/sign', ['ids' => [$early]])->assertForbidden();
        $this->step('admin', 'sign', $early)->assertForbidden();
        $this->step('headmaster', 'sign', $early)->assertJsonPath('done', [$early]);
        $this->step('headmaster', 'sign', $early)->assertJsonPath('skipped.0.reason', __('messages.identity_already_signed'));
        $printed = $this->printCard($early)->assertOk();
        $this->assertStringStartsWith('data:image/png', $printed->json('cards.0.signature'));

        // From now on approving signs; somebody else approving never puts the head's signature on a card.
        $signed = $new();
        $this->step('academic_pri', 'submit', $signed);
        $this->step('headmaster', 'approve', $signed);
        $this->assertNotNull($signatureOf($signed));
        $unsigned = $new();
        $this->step('academic_pri', 'submit', $unsigned);
        $this->step('admin', 'approve', $unsigned);
        $this->assertNull($signatureOf($unsigned));
        $this->assertNull($this->printCard($unsigned)->json('cards.0.signature'));

        // Removing the saved signature leaves signed cards as they were.
        $this->call_('headmaster', 'DELETE', 'signature')->assertOk()->assertJsonPath('signature', null);
        $this->assertStringStartsWith('data:image/png', $this->printCard($signed)->json('cards.0.signature'));
    }
}
