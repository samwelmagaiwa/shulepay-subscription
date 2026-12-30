<?php

return [
    // The platform's own domain; school sites are subdomains of it.
    'central_domain' => env('CENTRAL_DOMAIN', 'shulepay.nexoryatech.com'),

    // Every school database is "<prefix><slug>". Two installations sharing one database server must use different
    // prefixes (and grant their database user only its own), or they would reach each other's schools.
    'database_prefix' => env('TENANT_DB_PREFIX', 'tenant_'),
];
