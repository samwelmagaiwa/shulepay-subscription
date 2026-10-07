<?php

/*
 * Barua pepe za akaunti (emails/*.blade.php). Funguo ziwe sawa na lang/en/mail.php.
 * Zinatumwa wakati wa kuhudumia ombi la msimamizi, kwa hiyo huenda kwa lugha
 * aliyochagua kwenye kibadilishaji cha EN / SW.
 */
return [
    'tagline' => 'Mfumo wa Usimamizi wa Fedha za Shule',
    'email' => 'Barua pepe',
    'login_email' => 'Barua pepe ya Kuingia',
    'password' => 'Nenosiri',
    'temp_password' => 'Nenosiri la Muda',
    'role' => 'Wadhifa',
    'login_cta' => 'Ingia ShulePay →',
    'change_password' => 'Badilisha nenosiri lako mara tu baada ya kuingia kwa mara ya kwanza.',
    'team' => 'Timu ya ShulePay',
    'automatic' => 'Barua pepe hii imetumwa kiotomatiki. Tafadhali usijibu.',

    'admin' => [
        'subject' => 'ShulePay – Akaunti Yako ya Msimamizi Iko Tayari',
        'title' => 'Akaunti Yako ya Msimamizi Iko Tayari ✅',
        'intro' => 'Habari, akaunti yako ya msimamizi imeundwa kwenye <strong>ShulePay</strong>. Tumia taarifa zilizo hapa chini kuingia.',
        'existing_password' => 'Tumia nenosiri lako la sasa. Ukilisahau, tumia kiungo cha "Umesahau nenosiri" kwenye ukurasa wa kuingia.',
        'help' => 'Unahitaji msaada? Tuandikie kupitia :email',
    ],

    'user' => [
        'subject' => 'ShulePay – Akaunti Yako Iko Tayari',
        'title' => 'Akaunti Yako Iko Tayari ✅',
        'intro' => 'Habari <strong>:name</strong>, akaunti yako imeundwa na msimamizi wa <strong>:school</strong>. Tumia taarifa zilizo hapa chini kuingia.',
        'help' => 'Unahitaji msaada? Wasiliana na msimamizi wa shule yako au tuandikie kupitia :email',
    ],

    'roles' => [
        'accountant' => 'Mhasibu',
        'head_teacher' => 'Mwalimu Mkuu',
        'headmaster' => 'Mkurugenzi',
        'academic_pri' => 'Msimamizi Masomo (Msingi)',
        'academic_sec' => 'Msimamizi Masomo (Sekondari)',
        'teacher_pri' => 'Mwalimu wa Darasa (Msingi)',
        'teacher_sec' => 'Mwalimu wa Darasa (Sekondari)',
    ],
];
