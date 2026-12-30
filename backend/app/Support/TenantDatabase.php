<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The names of school databases, in one place so that creating and dropping one can never disagree.
 *
 * A slug changes when a school is renamed, while its database keeps the old name. A name derived from a slug is
 * therefore not proof of ownership: a new school must never be attached to a database that another school owns,
 * or that already holds tables.
 */
class TenantDatabase
{
    /** MySQL allows 64 characters; the rest is left for the "_2" ... "_99" suffix. */
    private const MAX_BASE_LENGTH = 60;

    private const MAX_ATTEMPTS = 99;

    /** The configured prefix. It ends up inside DDL statements, so anything unexpected is refused. */
    public static function prefix(): string
    {
        $prefix = (string) config('tenancy.database_prefix');

        if (! preg_match('/^[a-z0-9_]{2,31}_$/', $prefix)) {
            throw new RuntimeException('TENANT_DB_PREFIX must be lowercase letters, digits or underscores and end with "_".');
        }

        return $prefix;
    }

    public static function baseName(string $slug): string
    {
        return substr(self::prefix().preg_replace('/[^a-z0-9_]/', '_', strtolower($slug)), 0, self::MAX_BASE_LENGTH);
    }

    /** The first name for this school that no other school owns and that holds no data. */
    public static function availableFor(School $school): string
    {
        $base = self::baseName((string) $school->slug);

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $name = $attempt === 1 ? $base : "{$base}_{$attempt}";

            if (! self::isCentral($name) && ! self::ownedByAnother($name, $school) && ! self::holdsTables($name)) {
                return $name;
            }
        }

        throw new RuntimeException("No free database name for school [{$school->slug}].");
    }

    /**
     * Whether purging this school may drop its database: the name must be one this installation would have given
     * this school, must not be the central database and must not belong to any other school.
     */
    public static function mayDrop(School $school, string $database): bool
    {
        $base = self::baseName((string) $school->slug);

        return $base !== self::prefix()
            && preg_match('/^'.preg_quote($base, '/').'(_[0-9]{1,2})?$/D', $database) === 1
            && ! self::isCentral($database)
            && ! self::ownedByAnother($database, $school);
    }

    private static function isCentral(string $name): bool
    {
        return strcasecmp($name, (string) config('database.connections.mysql.database')) === 0;
    }

    private static function ownedByAnother(string $name, School $school): bool
    {
        return School::where('database', $name)->whereKeyNot($school->getKey())->exists();
    }

    private static function holdsTables(string $name): bool
    {
        return DB::connection('mysql')->table('information_schema.TABLES')->where('TABLE_SCHEMA', $name)->exists();
    }
}
