<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Website extends Model {protected $guarded=[]; protected function casts():array {return ['draft_content_json'=>'array','published_content_json'=>'array','published_at'=>'datetime'];} public function business(){return $this->belongsTo(Business::class);} }
