<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Business extends Model {protected $guarded=[]; protected function casts():array {return ['selected_identity_json'=>'array','metadata_json'=>'array'];} public function sources(){return $this->hasMany(Source::class);} public function facts(){return $this->hasMany(BusinessFact::class);} public function conflicts(){return $this->hasMany(Conflict::class);} public function website(){return $this->hasOne(Website::class);} public function media(){return $this->hasMany(Media::class);} }
