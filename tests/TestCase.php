<?php
namespace Tests;
abstract class TestCase extends \Illuminate\Foundation\Testing\TestCase {
 public function createApplication() { @class_exists(\Illuminate\Session\FileSessionHandler::class); $app=require __DIR__.'/../bootstrap/app.php'; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED); return $app; }
}
