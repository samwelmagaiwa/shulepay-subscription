<?php

namespace App\Services\Sms;

use App\Support\Tenant;

/**
 * The gateway the container hands out. It looks at the school that is active at the
 * moment of sending, so every existing SmsService call keeps working unchanged and a
 * command looping over many schools sends each school's messages from its own account.
 */
final class SchoolAwareGateway implements SmsGatewayInterface
{
    public function send(string $to, string $message): bool
    {
        return SmsGateways::forSchool(Tenant::school())->send($to, $message);
    }
}
