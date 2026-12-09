<?php
namespace App\Services;
use App\Models\{Business,BusinessFact};
class FactService {
 public function normalize(string $key,string $value):string {
  $value=trim(mb_strtolower($value));
  if(str_contains($key,'phone'))return preg_replace('/\D/','',$value);
  if(str_contains($key,'url'))return rtrim(preg_replace('~^https?://(www\.)?~','',$value),'/');
  return preg_replace('/\s+/u',' ',$value);
 }
 public function add(Business $business,string $key,string $value,array $evidence,string $status='EXTRACTED'):void {
  if(!$value||strlen($value)>4000)return;
  $normalized=$this->normalize($key,$value);
  $exists=$business->facts()->where('fact_key',$key)->where('normalized_value',$normalized)->first();
  if($exists){$exists->update(['evidence_json'=>array_merge($exists->evidence_json,[$evidence])]);return;}
  $business->facts()->create(['fact_key'=>$key,'value_json'=>['value'=>$value],'normalized_value'=>$normalized,'evidence_json'=>[$evidence],'status'=>$status,'confirmed_at'=>$status==='CONFIRMED'?now():null]);
 }
 public function detect(Business $business):void {
  $business->conflicts()->where('status','OPEN')->delete();
  foreach($business->facts()->whereNotIn('status',['REJECTED'])->get()->groupBy('fact_key') as $key=>$facts){
   if($facts->pluck('normalized_value')->unique()->count()<2)continue;
   $facts->each->update(['status'=>'CONFLICTING']);
   $business->conflicts()->create(['fact_key'=>$key,'candidate_values_json'=>$facts->map(fn($f)=>['id'=>$f->id,'value'=>$f->value_json['value'],'evidence'=>$f->evidence_json])->values()->all(),'question'=>'Which '.$key.' should appear on your website?']);
  }
 }
 public function accepted(Business $b):array{return $b->facts()->where('status','CONFIRMED')->get()->reject(fn($f)=>app(DesignBriefService::class)->isContaminatedFact($b,$f->fact_key,(string)($f->value_json['value']??'')))->map(fn($f)=>['id'=>$f->id,'key'=>$f->fact_key,'value'=>$f->value_json['value']])->values()->all();}
}
