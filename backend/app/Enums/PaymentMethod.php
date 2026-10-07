<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Mpesa = 'mpesa';
    case Bank = 'bank';
    case Cheque = 'cheque';
    case Sponsor = 'sponsor';

    public function label(): string
    {
        // Follows the request's language (EN / SW switch) — see SetLocale middleware.
        return __('enums.payment_method.'.$this->value);
    }
}
