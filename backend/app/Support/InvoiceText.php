<?php

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Invoice line wording that the system writes itself ("Ada ya muhula", "Manual
 * Tuition Fee", ...) is stored as plain text in the database, so the language of
 * whoever created the invoice would otherwise be frozen into every receipt. This
 * shows it in the reader's language when a translation is registered for that
 * exact wording (lang/{en,sw}.json); fee names a school typed itself pass through
 * untouched.
 */
final class InvoiceText
{
    public static function line(?string $description): string
    {
        $description = (string) $description;

        return $description !== '' && Lang::has($description) ? __($description) : $description;
    }
}
