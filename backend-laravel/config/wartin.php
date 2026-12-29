<?php

$demo = filter_var(env('WARTIN_DEMO', false), FILTER_VALIDATE_BOOL);
$store = dirname(__DIR__, 2).'/data';
$directory = env('WARTIN_DATA_DIR') ?: ($demo ? $store.'/demo' : $store);

return [
    'demo' => $demo,
    'directory' => $directory,
    'store' => $store,
    'secure_cookie' => filter_var(env('WARTIN_SECURE_COOKIE', false), FILTER_VALIDATE_BOOL),
];
