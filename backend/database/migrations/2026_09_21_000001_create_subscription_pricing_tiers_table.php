<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->create('subscription_pricing_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('plan', 20);                          // basic | pro | enterprise
            $table->unsignedInteger('min_students');             // inclusive lower bound
            $table->unsignedInteger('max_students')->nullable(); // inclusive upper bound; null = unlimited
            $table->unsignedBigInteger('price_per_student_cents'); // e.g. 20000 = TZS 200.00
            $table->string('currency', 3)->default('TZS');
            $table->string('label', 80)->nullable();             // human-readable e.g. "Basic 1–499"
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['plan', 'is_active']);
            $table->index(['plan', 'min_students', 'max_students']);
        });

        // Seed default tiers
        // Plan boundaries: Basic=1–499, Pro=500–999, Enterprise=1000+
        // Each plan has a single default tier matching its range.
        // Superadmin can add more tiers (sub-ranges) or adjust rates at any time.
        $now = now();
        $tiers = [
            // ── Basic: schools with 1–499 students ────────────────────────
            ['plan' => 'basic', 'min_students' => 1, 'max_students' => 499, 'price_per_student_cents' => 20000, 'label' => 'Basic (1–499)', 'currency' => 'TZS'],

            // ── Pro: schools with 500–999 students ────────────────────────
            ['plan' => 'pro', 'min_students' => 500, 'max_students' => 999, 'price_per_student_cents' => 17000, 'label' => 'Pro (500–999)', 'currency' => 'TZS'],

            // ── Enterprise: schools with 1000+ students ───────────────────
            ['plan' => 'enterprise', 'min_students' => 1000, 'max_students' => null, 'price_per_student_cents' => 14000, 'label' => 'Enterprise (1000+)', 'currency' => 'TZS'],
        ];

        foreach ($tiers as &$tier) {
            $tier['is_active'] = true;
            $tier['created_at'] = $now;
            $tier['updated_at'] = $now;
        }

        DB::connection('mysql')
            ->table('subscription_pricing_tiers')
            ->insert($tiers);
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('subscription_pricing_tiers');
    }
};
