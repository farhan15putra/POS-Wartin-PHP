<?php

$wartin = require __DIR__.'/wartin.php';

return [
    'default' => 'sqlite',
    'connections' => ['sqlite' => [
        'driver' => 'sqlite',
        'database' => $wartin['directory'].'/wartin.sqlite',
        'foreign_key_constraints' => true,
        'busy_timeout' => 5000,
        'transaction_mode' => 'IMMEDIATE',
    ]],
];
