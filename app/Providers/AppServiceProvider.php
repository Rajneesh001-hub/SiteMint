<?php
namespace App\Providers;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
class AppServiceProvider extends ServiceProvider {
 public function boot(): void { Gate::policy(\App\Models\Business::class, \App\Policies\BusinessPolicy::class); }
}
