<?php
define('LARAVEL_START', microtime(true));
ini_set('display_errors', '0');
require __DIR__.'/../vendor/autoload.php';
(require_once __DIR__.'/../bootstrap/app.php')->handleRequest(Illuminate\Http\Request::capture());
