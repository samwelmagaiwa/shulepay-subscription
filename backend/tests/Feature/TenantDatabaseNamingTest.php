<?php

namespace Tests\Feature;

use App\Models\School;
use App\Support\TenantDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * School database names: the configured prefix, and the rule that no school is ever attached to, or allowed to
 * drop, a database that is not its own.
 */
class TenantDatabaseNamingTest extends TestCase
{
    /** @var array<int, string> */
    private array $databases = [];

    /** @var array<int, int> */
    private array $schools = [];

    protected function tearDown(): void
    {
        foreach ($this->databases as $database) {
            DB::statement("DROP DATABASE IF EXISTS `{$database}`");
        }
        School::whereIn('id', $this->schools)->forceDelete();

        parent::tearDown();
    }

    private function school(string $slug, ?string $database = null): School
    {
        $school = School::create([
            'name' => 'Naming '.$slug, 'slug' => $slug, 'code' => strtoupper(substr(md5($slug.microtime()), 0, 8)),
            'level' => 'primary', 'database' => $database,
        ]);
        $this->schools[] = $school->id;

        return $school;
    }

    private function databaseWithATable(string $name): void
    {
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$name}`");
        DB::statement("CREATE TABLE IF NOT EXISTS `{$name}`.`pupils` (id int)");
        $this->databases[] = $name;
    }

    public function test_the_default_prefix_keeps_existing_names(): void
    {
        $this->assertSame('tenant_st_marys', TenantDatabase::availableFor($this->school('st-marys')));
    }

    public function test_the_prefix_is_configurable(): void
    {
        config(['tenancy.database_prefix' => 'demo_tenant_']);

        $this->assertSame('demo_tenant_naming_demo', TenantDatabase::availableFor($this->school('naming-demo')));
    }

    public function test_an_unsafe_prefix_is_refused(): void
    {
        foreach (['', 'tenant', 'Tenant_', 'x`; DROP DATABASE mysql; --_', 'a b_'] as $prefix) {
            config(['tenancy.database_prefix' => $prefix]);

            try {
                TenantDatabase::prefix();
                $this->fail("Prefix [{$prefix}] was accepted.");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** A renamed school keeps its database; a new school taking the old name must not be joined to it. */
    public function test_a_new_school_is_never_given_another_schools_database(): void
    {
        $this->school('naming-renamed-away', 'tenant_naming_original');

        $this->assertSame('tenant_naming_original_2', TenantDatabase::availableFor($this->school('naming-original')));
    }

    public function test_a_database_that_already_holds_tables_is_never_reused(): void
    {
        $this->databaseWithATable('tenant_naming_leftover');

        $this->assertSame('tenant_naming_leftover_2', TenantDatabase::availableFor($this->school('naming-leftover')));
    }

    public function test_long_slugs_stay_within_the_database_name_limit(): void
    {
        $name = TenantDatabase::availableFor($this->school('naming-'.str_repeat('a', 120)));

        $this->assertLessThanOrEqual(64, strlen($name.'_99'));
    }

    public function test_a_school_may_drop_only_its_own_database(): void
    {
        $school = $this->school('naming-owner', 'tenant_naming_owner');
        $this->school('naming-other', 'tenant_naming_owner_2');

        $this->assertTrue(TenantDatabase::mayDrop($school, 'tenant_naming_owner'));
        $this->assertTrue(TenantDatabase::mayDrop($school, 'tenant_naming_owner_3'));
        $this->assertFalse(TenantDatabase::mayDrop($school, 'tenant_naming_owner_2'), 'owned by another school');
        $this->assertFalse(TenantDatabase::mayDrop($school, 'tenant_someone_else'));
        $this->assertFalse(TenantDatabase::mayDrop($school, (string) config('database.connections.mysql.database')));
        $this->assertFalse(TenantDatabase::mayDrop($school, "tenant_naming_owner\n"));

        config(['tenancy.database_prefix' => 'demo_tenant_']);
        $this->assertFalse(TenantDatabase::mayDrop($school, 'tenant_naming_owner'), 'another installation');
    }
}
