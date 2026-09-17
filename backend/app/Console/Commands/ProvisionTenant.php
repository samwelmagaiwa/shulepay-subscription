<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Models\Subscription;
use App\Services\TenancyManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProvisionTenant extends Command
{
    protected $signature = 'tenant:provision {slug : School slug} {--trial-days=14 : Trial period in days}';

    protected $description = 'Create a tenant database for a school and run tenant migrations';

    public function __construct(private TenancyManager $tenancy)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $slug = $this->argument('slug');

        $school = School::where('slug', $slug)->first();

        if (! $school) {
            $this->error("School with slug '{$slug}' not found.");

            return self::FAILURE;
        }

        if ($school->is_provisioned) {
            $this->warn("School '{$school->name}' is already provisioned (DB: {$school->database}).");

            return self::SUCCESS;
        }

        $dbName = 'tenant_'.preg_replace('/[^a-z0-9_]/', '_', strtolower($slug));

        $this->info("Provisioning tenant for: {$school->name}");
        $this->info("Database: {$dbName}");

        // 1. Create the database
        $this->line('  Creating database...');
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        // 2. Grant the DB user access to the new database
        $dbUser = env('DB_USERNAME');
        $dbPass = env('DB_PASSWORD');
        $host   = '%';
        DB::statement("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'{$host}'");
        DB::statement('FLUSH PRIVILEGES');

        // 3. Update school record
        $school->update([
            'database'       => $dbName,
            'is_provisioned' => true,
        ]);

        // 4. Initialize tenancy so migrations run on tenant DB
        $this->tenancy->initialize($school);

        // 5. Run tenant migrations
        $this->line('  Running tenant migrations...');
        $exitCode = $this->call('migrate', [
            '--path'  => 'database/migrations/tenant',
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            $this->error('Migrations failed.');

            return self::FAILURE;
        }

        // 6. Seed roles and permissions in tenant DB
        $this->line('  Seeding roles and permissions...');
        $this->call('db:seed', ['--class' => 'TenantRolesPermissionsSeeder', '--force' => true]);

        // 7. Create trial subscription in central DB
        $this->tenancy->end();

        Subscription::updateOrCreate(
            ['school_id' => $school->id],
            [
                'plan'          => 'trial',
                'status'        => 'trial',
                'trial_ends_at' => now()->addDays((int) $this->option('trial-days')),
            ]
        );

        $this->newLine();
        $this->info("✔ Tenant provisioned successfully!");
        $this->table(
            ['Field', 'Value'],
            [
                ['School', $school->name],
                ['Slug', $school->slug],
                ['Database', $dbName],
                ['URL', "https://{$slug}.".env('CENTRAL_DOMAIN', 'shulepay.nexoryatech.com')],
                ['Trial ends', now()->addDays((int) $this->option('trial-days'))->toDateString()],
            ]
        );

        return self::SUCCESS;
    }
}
