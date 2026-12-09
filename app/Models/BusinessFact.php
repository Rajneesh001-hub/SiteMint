<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BusinessFact extends Model {protected $guarded=[]; protected function casts():array {return ['value_json'=>'array','evidence_json'=>'array','confirmed_at'=>'datetime'];}  }
