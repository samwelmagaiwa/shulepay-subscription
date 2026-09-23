<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TenancyManager
{
    private ?School $school = null;

    /**
     * Initialize tenancy for the given school.
     * Configures the 'tenant' connection to point at the school's database,
     * then makes it the default so all models automatically use it.
     */
    public function initialize(School $school): void
    {
        $this->school = $school;

        // Dynamically configure the tenant connection
        config([
            'database.connections.tenant.driver' => 'mysql',
            'database.connections.tenant.host' => env('DB_HOST', '127.0.0.1'),
            'database.connections.tenant.port' => env('DB_PORT', '3306'),
            'database.connections.tenant.database' => $school->database,
            'database.connections.tenant.username' => env('DB_USERNAME'),
            'database.connections.tenant.password' => env('DB_PASSWORD'),
            'database.connections.tenant.charset' => 'utf8mb4',
            'database.connections.tenant.collation' => 'utf8mb4_unicode_ci',
            'database.connections.tenant.prefix' => '',
            'database.connections.tenant.strict' => true,
            'database.connections.tenant.engine' => null,
        ]);

        // Purge any cached connection for this name, then switch default
        DB::purge('tenant');
        DB::setDefaultConnection('tenant');

        // Reset cached auth guard instances so Sanctum re-resolves the token
        // against the tenant DB on the next auth check (not the central DB).
        Auth::forgetGuards();

        // Mark tenancy as active in the container
        app()->instance('tenancy.initialized', true);
        app()->instance('tenancy.school', $school);

        // Also set as active_school for backward-compat with SetActiveSchool/BelongsToSchool
        app()->instance('active_school', $school);
    }

    public function end(): void
    {
        DB::setDefaultConnection(config('database.default_central', 'mysql'));
        DB::purge('tenant');

        $this->school = null;

        if (app()->bound('tenancy.initialized')) {
            app()->forgetInstance('tenancy.initialized');
        }
        if (app()->bound('tenancy.school')) {
            app()->forgetInstance('tenancy.school');
        }
        if (app()->bound('active_school')) {
            app()->forgetInstance('active_school');
        }
    }

    public function isInitialized(): bool
    {
        return app()->bound('tenancy.initialized');
    }

    public function school(): ?School
    {
        return $this->school;
    }
}
