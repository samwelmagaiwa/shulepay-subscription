<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\TenancyManager;
use Illuminate\Console\Command;

class TenantMigrate extends Command
{
    protected $signature = 'tenant:migrate {slug? : School slug (omit to migrate all)}  {--fresh : Drop all tables and re-migrate} {--seed : Run seeders after migration}';

    protected $description = 'Run tenant migrations for one or all provisioned schools';

    public function __construct(private TenancyManager $tenancy)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $slug = $this->argument('slug');

        $schools = $slug
            ? School::where('slug', $slug)->where('is_provisioned', true)->get()
            : School::where('is_provisioned', true)->get();

        if ($schools->isEmpty()) {
            $this->warn('No provisioned schools found.');

            return self::SUCCESS;
        }

        foreach ($schools as $school) {
            $this->newLine();
            $this->info("── Migrating: {$school->name} ({$school->database}) ──");

            $this->tenancy->initialize($school);

            $command = $this->option('fresh') ? 'migrate:fresh' : 'migrate';

            $args = [
                '--path'  => 'database/migrations/tenant',
                '--force' => true,
            ];

            if ($this->option('seed')) {
                $args['--seed'] = true;
            }

            $exit = $this->call($command, $args);

            $this->tenancy->end();

            if ($exit !== 0) {
                $this->error("Migration failed for {$school->name}.");

                return self::FAILURE;
            }

            $this->info("✔ Done: {$school->name}");
        }

        return self::SUCCESS;
    }
}
