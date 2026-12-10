<?php
namespace App\Services;

use App\Models\Business;

class FallbackSiteService {
 public function build(Business $business):array {
  $facts=app(FactService::class)->accepted($business);
  $byKey=[];
  foreach($facts as $fact)$byKey[$fact['key']][]=$fact;
  $first=fn(string $key)=>$byKey[$key][0]['value']??'';
  $creative=($business->metadata_json['site_mode']??'business')==='creative';
  $brief=app(DesignBriefService::class)->brief($business);
  if($creative&&preg_match('/grocery|general store|kirana/iu',$brief))return $this->groceryStore($business,$brief);
  $coffee=(bool)preg_match('/coffee|cafe|café|roast|espresso/iu',$brief.' '.($business->name??''));
  $name=trim($first('name')?:($business->name??''));
  if($name==='')$name=$creative?($coffee?'Coffee Website':'Your Website'):'Business Website';
  $name=mb_substr($name,0,150);
  $city=$first('city');
  $description=$first('description');
  $media=array_map('intval',$business->media()->pluck('id')->all());
  $section=function(string $type,string $heading,string $copy='',array $refs=[],array $images=[],array $items=[]):array {
   return ['id'=>$type,'type'=>$type,'variant'=>in_array($type,['products','services','features','portfolio'],true)?'grid':'split','content'=>['heading'=>$heading,'description'=>$copy,'items'=>$items,'buttonText'=>'','buttonLink'=>''],'factRefs'=>$refs,'mediaRefs'=>$images];
  };
  $ids=fn(array $list)=>array_map(fn($f)=>(int)$f['id'],$list);
  $matching=fn(string $prefix)=>array_values(array_filter($facts,fn($f)=>$f['key']===$prefix||str_starts_with($f['key'],$prefix.':')));
  $heroCopy=$description?:($city?('In '.$city):'');
  $sections=[$section('hero',$name,$creative?'':$heroCopy,$creative?[]:$ids(array_merge($byKey['name']??[],$description?($byKey['description']??[]):($byKey['city']??[]))),$media?[$media[0]]:[])];
  if($creative){
   $type=(bool)preg_match('/portfolio|studio|creative|photograph|design/iu',$brief)?'portfolio':((bool)preg_match('/product|shop|store|menu|coffee|food/iu',$brief)?'products':'features');
   $sections[]=$section('about','About');
   $sections[]=$section($type,$type==='portfolio'?'Selected work':($type==='products'?'Explore the collection':'What you can explore'));
   if($media)$sections[]=$section('gallery','Gallery','',[],$media);
   $sections[]=$section('cta','Get in touch');
  }else{
   if($description||$city)$sections[]=$section('about','About '.$name,$description?:('In '.$city),$ids($description?($byKey['description']??[]):($byKey['city']??[])));
   $products=array_merge($matching('product'),$matching('menu'));
   if($products)$sections[]=$section('products','Products','',$ids($products));
   $services=$matching('service');
   if($services)$sections[]=$section('services','Services','',$ids($services));
   if($media)$sections[]=$section('gallery','Gallery','',[],$media);
   if($byKey['hours']??[])$sections[]=$section('hours','Opening hours','',$ids($byKey['hours']));
   $contact=array_merge($byKey['phone']??[],$byKey['email']??[],$byKey['address']??[],$byKey['url']??[]);
   if($contact)$sections[]=$section('contact','Contact','',$ids($contact));
  }
  if(count($sections)===1)$sections[]=$section('about','About '.$name);
  $theme=$coffee?['primaryColor'=>'#6B432B','backgroundColor'=>'#FFF9F0','textColor'=>'#2A1A13','fontFamily'=>'Georgia']:['primaryColor'=>'#375A60','backgroundColor'=>'#F7F5F0','textColor'=>'#162329','fontFamily'=>'Inter'];
  $seoDescription=mb_substr($description?:($city?($name.' in '.$city):$name),0,320);
  $content=['websiteName'=>$name,'theme'=>$theme,'seo'=>['title'=>$name,'description'=>$seoDescription],'sections'=>$sections];
  $content=app(ContentService::class)->prepareGenerated($content,$business);
  return app(ContentService::class)->validate($content,$business);
 }

 private function groceryStore(Business $business,string $brief):array {
  preg_match('/\bnamed\s+["“]([^"”]+)["”]/iu',$brief,$nameMatch);
  preg_match('/Delivering to:\s*([^"”\n.;]+)/iu',$brief,$locationMatch);
  $name=mb_substr(trim($business->name?:($nameMatch[1]??'Neighborhood Grocery')),0,150);
  $location=trim($locationMatch[1]??'Andheri West, Mumbai');
  $location=mb_substr(rtrim($location,' .,;'),0,80);
  $section=fn(string $id,string $type,string $heading,string $description='')=>['id'=>$id,'type'=>$type,'variant'=>$type==='hero'?'split':'grid','content'=>['heading'=>$heading,'description'=>$description,'items'=>[],'buttonText'=>'','buttonLink'=>''],'factRefs'=>[],'mediaRefs'=>[]];
  $content=[
   'template'=>'grocery-store','websiteName'=>$name,
   'theme'=>['primaryColor'=>'#16A34A','backgroundColor'=>'#F8FAF9','textColor'=>'#1E293B','fontFamily'=>'Inter'],
   'seo'=>['title'=>$name.' | Daily essentials delivered','description'=>'Shop grocery staples, fresh produce and everyday essentials. Demo storefront with sample products and prices.'],
   'storefront'=>['location'=>$location,'demo'=>true],
   'sections'=>[
    $section('hero','hero','FRESH & FAST | DAILY ESSENTIALS','Fresh groceries for every day, all in one place.'),
    $section('categories','features','Shop by Category'),
    $section('products','products','Deals of the Day'),
    $section('cta','cta','Daily essentials, made easy.'),
   ],
  ];
  return app(ContentService::class)->validate($content,$business);
 }
}
