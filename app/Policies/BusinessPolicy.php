<?php
namespace App\Policies;
use App\Models\{User,Business};
class BusinessPolicy { public function update(User $user, Business $business): bool { return $user->id === $business->user_id; } }
