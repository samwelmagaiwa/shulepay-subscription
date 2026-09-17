<?php

namespace App\Actions;

use App\Models\School;
use App\Models\Subscription;
use App\Services\TenancyManager;
use Database\Seeders\TenantRolesPermissionsSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Provisions a tenant database for a school:
 *   1. Creates an isolated MySQL database
 *   2. Grants the application user access to it
 *   3. Runs tenant-scoped migrations
 *   4. Seeds default roles and permissions
 *   5. Creates a trial subscription in the central database
 *
 * Intentionally not coupled to HTTP or CLI — call from a Job, a Command, or a test.
 */
final class ProvisionSchool
{
    public function __construct(private readonly TenancyManager $tenancy) {}

    /**
     * @throws \RuntimeException if the school is already provisioned
     */
    public function execute(School $school, int $trialDays = 14): ProvisionSchoolResult
    {
        if ($school->is_provisioned) {
            throw new \RuntimeException("School [{$school->slug}] is already provisioned.");
        }

        $dbName = $this->buildDatabaseName($school->slug);

        DB::transaction(function () use ($school, $dbName, $trialDays) {
            $this->createDatabase($dbName);
            $this->grantAccess($dbName);

            $school->update([
                'database' => $dbName,
                'is_provisioned' => true,
            ]);

            $this->runTenantMigrations($school);
            $this->seedTenantRoles();

            $this->tenancy->end();

            $this->createTrialSubscription($school, $trialDays);
        });

        $school->refresh();

        return new ProvisionSchoolResult(
            school: $school,
            database: $dbName,
            trialDays: $trialDays,
        );
    }

    private function buildDatabaseName(string $slug): string
    {
        $safe = preg_replace('/[^a-z0-9_]/', '_', strtolower($slug));

        return "tenant_{$safe}";
    }

    private function createDatabase(string $dbName): void
    {
        DB::statement(
            "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }

    private function grantAccess(string $dbName): void
    {
        $user = config('database.connections.mysql.username');

        DB::statement("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$user}'@'%'");
        DB::statement('FLUSH PRIVILEGES');
    }

    private function runTenantMigrations(School $school): void
    {
        $this->tenancy->initialize($school);

        \Artisan::call('migrate', [
            '--path' => 'database/migrations/tenant',
            '--force' => true,
        ]);
    }

    private function seedTenantRoles(): void
    {
        \Artisan::call('db:seed', [
            '--class' => TenantRolesPermissionsSeeder::class,
            '--force' => true,
        ]);
    }

    private function createTrialSubscription(School $school, int $trialDays): void
    {
        Subscription::updateOrCreate(
            ['school_id' => $school->id],
            [
                'plan' => 'trial',
                'status' => 'trial',
                'trial_ends_at' => now()->addDays($trialDays),
            ]
        );
    }
}
