<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\ServiceAgreement;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Agreements\AgreementContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The platform's side of the service agreement (central database only), plus the contract text itself.
 */
class AgreementAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['superadmin', 'admin', 'accountant'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function school(string $name = 'Alpha'): School
    {
        $slug = 'agr-'.substr(md5(uniqid()), 0, 8);

        return School::create(['name' => $name, 'code' => 'A'.rand(100, 999), 'slug' => $slug, 'level' => 'primary', 'email' => "a.{$slug}@test.local"]);
    }

    private function user(string $role, ?School $school = null, ?string $phone = null): User
    {
        $u = User::create([
            'name' => ucfirst($role), 'email' => $role.'.'.uniqid().'@agr-test.local', 'password' => Hash::make('password'),
            'school_id' => $school?->id, 'phone' => $phone, 'is_active' => true,
        ]);
        $u->syncRoles([$role]);

        return $u;
    }

    private function agreement(School $school, array $extra = []): ServiceAgreement
    {
        $owner = $this->user('admin', $school);
        $signedAt = now();
        $reference = $extra['reference'] ?? 'NXT-2026-'.str_pad((string) rand(1, 99999), 5, '0', STR_PAD_LEFT);
        $document = AgreementContract::build([
            'school' => ['name' => $school->name], 'plan' => 'pro', 'months' => 12, 'students' => 100,
            'rate_cents' => 50000, 'amount_cents' => 60000000, 'currency' => 'TZS', 'date' => $signedAt->toDateString(),
            'reference' => $reference, 'signatory' => ['name' => $owner->name, 'role' => 'Owner', 'email' => $owner->email],
        ], 'sw');
        $hash = ServiceAgreement::hashContent($document);

        return ServiceAgreement::create(array_merge([
            'reference' => $reference, 'school_id' => $school->id, 'status' => 'submitted',
            'plan' => 'pro', 'months' => 12, 'student_count' => 100, 'price_per_student_cents' => 50000, 'amount_cents' => 60000000, 'currency' => 'TZS',
            'contract_version' => config('agreements.version'), 'locale' => 'sw',
            'content' => json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'content_hash' => $hash,
            'signature_hash' => ServiceAgreement::sign($hash, $owner->id, $signedAt->toIso8601String(), $reference),
            'signed_by' => $owner->id, 'signer_name' => $owner->name, 'signer_email' => $owner->email, 'signed_at' => $signedAt,
        ], $extra));
    }

    public function test_the_contract_is_complete_in_both_languages_with_no_placeholder_left(): void
    {
        foreach (['sw', 'en'] as $locale) {
            $doc = AgreementContract::build([
                'school' => ['name' => 'Alpha School', 'region' => 'Dar es Salaam'], 'plan' => 'pro', 'months' => 6, 'students' => 250,
                'rate_cents' => 50000, 'amount_cents' => 75000000, 'currency' => 'TZS', 'date' => '2026-12-21', 'reference' => null, 'signatory' => null,
            ], $locale);

            $this->assertSame($locale, $doc['locale']);
            $this->assertSame(['agreement', 'terms', 'privacy'], array_column($doc['parts'], 'key'));
            $this->assertSame('TZS 750,000', $doc['summary'][4]['value']);
            $this->assertSame('PRO', $doc['summary'][0]['value']);
            $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', json_encode($doc, JSON_UNESCAPED_UNICODE));
            $this->assertStringContainsString('Alpha School', json_encode($doc));
        }
    }

    public function test_only_the_superadmin_can_see_and_decide_agreements(): void
    {
        $school = $this->school();
        $a = $this->agreement($school);

        $this->getJson('/api/superadmin/agreements')->assertUnauthorized();
        foreach (['admin', 'accountant'] as $role) {
            $u = $this->user($role, $school);
            $this->actingAs($u)->getJson('/api/superadmin/agreements')->assertForbidden();
            $this->actingAs($u)->getJson("/api/superadmin/agreements/{$a->id}")->assertForbidden();
            $this->actingAs($u)->postJson("/api/superadmin/agreements/{$a->id}/accept")->assertForbidden();
        }
        $this->assertSame('submitted', $a->fresh()->status);

        $admin = $this->user('superadmin');
        $this->actingAs($admin)->getJson('/api/superadmin/agreements')->assertOk()->assertJsonPath('data.0.reference', $a->reference);
        $this->actingAs($admin)->getJson("/api/superadmin/agreements/{$a->id}")->assertOk()
            ->assertJsonPath('data.integrity.content', true)->assertJsonPath('data.integrity.signature', true)
            ->assertJsonPath('data.document.parts.0.key', 'agreement');
    }

    public function test_a_changed_document_or_forged_signature_is_detected(): void
    {
        $school = $this->school();
        $a = $this->agreement($school);
        $admin = $this->user('superadmin');

        $doc = $a->contentDocument();
        $doc['summary'][4]['value'] = 'TZS 1';
        $a->forceFill(['content' => json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)])->save();
        $this->actingAs($admin)->getJson("/api/superadmin/agreements/{$a->id}")->assertJsonPath('data.integrity.content', false);

        $b = $this->agreement($school);
        $b->forceFill(['signature_hash' => hash('sha256', 'forged')])->save();
        $this->actingAs($admin)->getJson("/api/superadmin/agreements/{$b->id}")->assertJsonPath('data.integrity.signature', false);
    }

    public function test_accepting_and_rejecting_follow_the_rules(): void
    {
        config(['sms.enabled' => false]);
        $school = $this->school();
        $admin = $this->user('superadmin');

        $a = $this->agreement($school);
        $this->actingAs($admin)->postJson("/api/superadmin/agreements/{$a->id}/reject")->assertStatus(422); // a reason is required
        $this->actingAs($admin)->postJson("/api/superadmin/agreements/{$a->id}/reject", ['note' => 'Wrong package'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('Wrong package', $a->fresh()->review_note);
        $this->actingAs($admin)->postJson("/api/superadmin/agreements/{$a->id}/accept")->assertStatus(422); // already decided

        $b = $this->agreement($school);
        $this->actingAs($admin)->postJson("/api/superadmin/agreements/{$b->id}/accept", ['note' => 'OK'])->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->assertSame($admin->id, (int) $b->fresh()->reviewed_by);
        $this->actingAs($admin)->postJson("/api/superadmin/agreements/{$b->id}/reject", ['note' => 'late'])->assertStatus(422);
    }

    public function test_activation_needs_an_accepted_agreement_unless_deliberately_overridden(): void
    {
        $school = $this->school();
        $admin = $this->user('superadmin');
        $url = "/api/superadmin/schools/{$school->id}/subscription/activate";
        $body = ['months' => 12, 'amount_cents' => 60000000, 'reference' => 'MPESA-1', 'plan' => 'pro'];

        $this->actingAs($admin)->postJson($url, $body)->assertStatus(422)->assertJsonPath('code', 'AGREEMENT_REQUIRED');
        $this->assertNull(Subscription::where('school_id', $school->id)->first());

        $a = $this->agreement($school); // submitted is not enough
        $this->actingAs($admin)->postJson($url, $body)->assertStatus(422);

        $a->forceFill(['status' => 'accepted'])->save();
        $this->actingAs($admin)->postJson($url, $body)->assertOk();
        $this->assertSame('active', Subscription::where('school_id', $school->id)->value('status'));
        $this->assertSame('active', $a->fresh()->status);
        $this->assertNotNull($a->fresh()->activated_at);

        // A school that predates agreements: the superadmin may knowingly skip it.
        $legacy = $this->school('Legacy');
        $this->actingAs($admin)->postJson("/api/superadmin/schools/{$legacy->id}/subscription/activate", $body + ['skip_agreement' => true])->assertOk();
    }

    public function test_the_subscriptions_list_shows_each_schools_agreement_state(): void
    {
        $school = $this->school('Alpha');
        $this->school('Beta');
        $this->agreement($school, ['status' => 'accepted']);

        $rows = $this->actingAs($this->user('superadmin'))->getJson('/api/superadmin/subscriptions')->assertOk()->json('data');
        $byName = collect($rows)->keyBy('name');
        $this->assertSame('accepted', $byName['Alpha']['agreement_status']);
        $this->assertNull($byName['Beta']['agreement_status']);
    }
}
