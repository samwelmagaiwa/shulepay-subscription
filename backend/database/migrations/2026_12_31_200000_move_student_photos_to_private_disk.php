<?php

use App\Support\StudentPhoto;
use Illuminate\Database\Migrations\Migration;

/** Pupils' photographs uploaded before this were reachable by anybody who had their link. */
return new class extends Migration
{
    public function up(): void
    {
        $failed = StudentPhoto::moveFromPublic();

        // Stay unrecorded, so the next start tries again.
        if ($failed !== []) {
            throw new RuntimeException('Student photos still public: '.implode(', ', $failed));
        }
    }

    public function down(): void
    {
        // Putting children's photographs back on the public disk is never wanted.
    }
};
