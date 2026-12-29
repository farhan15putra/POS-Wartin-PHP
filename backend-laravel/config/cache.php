<?php

$wartin = require __DIR__.'/wartin.php';

return [
    'default' => 'file',
    'stores' => ['file' => ['driver' => 'file', 'path' => $wartin['directory'].'/laravel-cache']],
];
