<?php

use App\Support\PrivateFiles;
use Illuminate\Database\Migrations\Migration;

/** Supplier bills and documents and asset photos uploaded before this were reachable by anybody with their link. */
return new class extends Migration
{
    public function up(): void
    {
        $failed = PrivateFiles::moveFromPublic();

        // Stay unrecorded, so the next start tries again.
        if ($failed !== []) {
            throw new RuntimeException('Uploads still public: '.implode(', ', $failed));
        }
    }

    public function down(): void
    {
        // Putting these back on the public disk is never wanted.
    }
};
