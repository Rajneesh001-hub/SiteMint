<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Conflict extends Model {protected $guarded=[]; protected function casts():array {return ['candidate_values_json'=>'array','resolution_json'=>'array'];}  }
