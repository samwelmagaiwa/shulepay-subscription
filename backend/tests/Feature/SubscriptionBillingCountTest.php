<?php

namespace Tests\Feature;

use App\Actions\ProvisionSchool;
use App\Models\School;
use App\Models\Subscription;
use App\Models\SubscriptionPricingTier;
use App\Models\User;
use App\Services\TenancyManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A school pays per pupil, so only pupils still at the school may be counted.
 */
class SubscriptionBillingCountTest extends TestCase
{
    private ?School $school = null;

    private ?User $superadmin = null;

    private array $tiersBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tiersBefore = SubscriptionPricingTier::pluck('is_active', 'id')->all();
        SubscriptionPricingTier::query()->update(['is_active' => false]);
        SubscriptionPricingTier::create(['plan' => 'basic', 'price_per_student_cents' => 30000, 'currency' => 'TZS', 'min_students' => 1, 'label' => 'Basic', 'is_active' => true]);
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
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
            $school->forceDelete();
        }
        $this->superadmin?->forceDelete();
        SubscriptionPricingTier::whereNotIn('id', array_keys($this->tiersBefore))->delete();
        foreach ($this->tiersBefore as $id => $active) {
            SubscriptionPricingTier::whereKey($id)->update(['is_active' => $active]);
        }

        parent::tearDown();
    }

    public function test_deleted_and_departed_pupils_are_not_billed(): void
    {
        $slug = 'test-bill-'.substr(md5(uniqid()), 0, 6);
        $this->school = School::create(['name' => 'Billing Count School', 'code' => 'BC'.rand(10, 99), 'slug' => $slug, 'level' => 'primary', 'email' => "admin.{$slug}@test.local"]);
        app(ProvisionSchool::class)->execute($this->school, trialDays: 30, trialPlan: 'basic');
        Subscription::where('school_id', $this->school->id)->update(['plan' => 'basic']);

        $tenancy = app(TenancyManager::class);
        $tenancy->initialize($this->school->fresh());
        $statuses = ['active', 'active', 'sponsored', 'half_sponsored', 'orphaned', 'transferred', 'graduated', 'inactive', 'expelled'];
        foreach ($statuses as $i => $status) {
            DB::table('students')->insert(['first_name' => "Pupil{$i}", 'last_name' => 'Test', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('students')->insert(['first_name' => 'Removed', 'last_name' => 'Test', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()]);
        $tenancy->end();

        $this->superadmin = User::create(['name' => 'Super', 'email' => "super.{$slug}@test.local", 'password' => Hash::make('Correct-horse-9'), 'is_active' => true]);
        $this->superadmin->syncRoles(['superadmin']);
        $this->actingAs($this->superadmin);
        $base = "/api/superadmin/schools/{$this->school->id}";

        $this->getJson("{$base}/student-count")->assertOk()->assertJsonPath('count', 5);
        $this->postJson("{$base}/subscription/calculate", ['plan' => 'basic', 'months' => 6])->assertOk()
            ->assertJsonPath('data.student_count', 5)
            ->assertJsonPath('data.amount_cents', 5 * 30000 * 6);
        $this->getJson("{$base}/history")->assertOk()
            ->assertJsonPath('data.students', 5)
            ->assertJsonPath('data.rate.cents', 30000);
    }

    public function test_only_the_superadmin_sees_a_schools_billing(): void
    {
        $this->getJson('/api/superadmin/schools/1/history')->assertUnauthorized();
        $this->getJson('/api/superadmin/schools/1/student-count')->assertUnauthorized();
    }
}
