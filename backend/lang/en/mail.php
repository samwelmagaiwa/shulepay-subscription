<?php

/*
 * Account e-mails (emails/*.blade.php). Keep the keys identical in lang/sw/mail.php.
 * They are sent while handling the admin's request, so they go out in the language
 * the admin has selected with the EN / SW switch.
 */
return [
    'tagline' => 'School Financial Management System',
    'email' => 'Email',
    'login_email' => 'Login Email',
    'password' => 'Password',
    'temp_password' => 'Temp Password',
    'role' => 'Role',
    'login_cta' => 'Log in to ShulePay →',
    'change_password' => 'Change your password immediately after first login.',
    'team' => 'The ShulePay Team',
    'automatic' => 'This email was sent automatically. Please do not reply.',

    'admin' => [
        'subject' => 'ShulePay – Your Admin Account is Ready',
        'title' => 'Your Admin Account is Ready ✅',
        'intro' => 'Hello, your administrator account has been created on <strong>ShulePay</strong>. Use the credentials below to log in.',
        'existing_password' => 'Use your existing password. If you forgot it, use the "Forgot password" link on the login page.',
        'help' => 'Need help? Email us at :email',
    ],

    'user' => [
        'subject' => 'ShulePay – Your Account is Ready',
        'title' => 'Your Account is Ready ✅',
        'intro' => 'Hello <strong>:name</strong>, your account has been created by the administrator of <strong>:school</strong>. Use the credentials below to log in.',
        'help' => 'Need help? Contact your school administrator or email us at :email',
    ],

    'roles' => [
        'accountant' => 'Accountant',
        'head_teacher' => 'Head Teacher',
        'headmaster' => 'Headmaster / Headmistress',
        'academic_pri' => 'Academic Coordinator',
        'academic_sec' => 'Academic Coordinator',
        'teacher_pri' => 'Class Teacher',
        'teacher_sec' => 'Class Teacher',
    ],
];
