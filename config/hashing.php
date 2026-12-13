<?php

return ['driver' => env('HASH_DRIVER', defined('PASSWORD_ARGON2ID') ? 'argon2id' : 'bcrypt'),
    'bcrypt' => ['rounds' => (int) env('BCRYPT_ROUNDS', 12), 'verify' => true, 'limit' => 72],
    'argon' => ['memory' => 65536, 'threads' => 1, 'time' => 4, 'verify' => true]];
