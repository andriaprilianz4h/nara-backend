<?php

$schools = ['127.0.0.1' => env('NARA_SCHOOL_ID', 1)];
if (in_array(env('APP_ENV'), ['local', 'testing'], true)) {
    $schools['localhost'] = $schools['127.0.0.1'];
    $schools['192.168.1.8'] = $schools['127.0.0.1'];
}

return ['recovery_contacts' => env('NARA_RECOVERY_CONTACTS', ''), 'schools' => $schools, 'login_limit' => (int) env('NARA_LOGIN_LIMIT', 5), 'ip_limit' => (int) env('NARA_IP_LIMIT', 30)];
