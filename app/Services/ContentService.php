<?php
namespace App\Services;
use App\Models\Business;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
class ContentService {
 public const TYPES=['hero','about','services','products','gallery','hours','contact','cta','features','portfolio','faq','team','pricing','blog'];
 public function validate(array $data,Business $b,?string $checkedSectionId=null):array {
  if(isset($data['files'])){
   if(!is_array($data['files']))throw ValidationException::withMessages(['files'=>'Website files must be an object.']);
   $data['files']=app(CodeSiteService::class)->validate($data['files']);
  }
  if(isset($data['sections'])&&is_array($data['sections'])){
   foreach($data['sections'] as &$section){
    if(is_array($section['content']??null))$section['content']['description']=$section['content']['description']??'';
    $section['factRefs']=$section['factRefs']??[];
    $section['mediaRefs']=$section['mediaRefs']??[];
    $section['variant']=$section['variant']??'split';
   }
   unset($section);
  }
  Validator::make($data,['template'=>'nullable|in:grocery-store','storefront'=>'nullable|array','storefront.location'=>'nullable|string|max:80','storefront.products'=>'nullable|array|min:1|max:20','storefront.products.*.id'=>'required|string|max:80','storefront.products.*.name'=>'required|string|max:120','storefront.products.*.category'=>'required|in:Staples,Dairy & Breakfast,Fruits & Vegetables,Snacks & Beverages,Household Supplies,Personal Care','storefront.products.*.size'=>'required|string|max:60','storefront.products.*.rating'=>'required|numeric|between:0,5','storefront.products.*.price'=>'required|numeric|min:0|max:999999','storefront.products.*.mrp'=>'required|numeric|min:0|max:999999','storefront.products.*.image'=>'required|integer|between:0,11','websiteName'=>'required|string|max:150','theme'=>'required|array','theme.primaryColor'=>['required','regex:/^#[0-9a-fA-F]{6}$/'],'theme.backgroundColor'=>['required','regex:/^#[0-9a-fA-F]{6}$/'],'theme.textColor'=>['required','regex:/^#[0-9a-fA-F]{6}$/'],'theme.fontFamily'=>'required|in:Inter,Georgia,Arial','design'=>'nullable|array','design.style'=>'nullable|in:editorial,minimal,bold','design.heroLayout'=>'nullable|in:split,immersive,centered','design.radius'=>'nullable|in:sharp,soft,pill','seo.title'=>'required|string|max:160','seo.description'=>'required|string|max:320','sections'=>'required|array|min:1|max:15','sections.*.id'=>'required|string|distinct|regex:/^[a-zA-Z0-9-]+$/|max:50','sections.*.type'=>'required|in:'.implode(',',self::TYPES),'sections.*.variant'=>'required|in:split,centered,grid','sections.*.content'=>'required|array','sections.*.content.heading'=>'required|string|max:200','sections.*.content.description'=>'present|string|max:3000','sections.*.content.items'=>'nullable|array|max:8','sections.*.content.items.*.title'=>'required|string|max:120','sections.*.content.items.*.description'=>'nullable|string|max:700','sections.*.content.buttonText'=>'nullable|string|max:60','sections.*.content.buttonLink'=>['nullable','string','regex:/^(#[a-zA-Z0-9-]+|https:\/\/[^\s]+|mailto:[^\s]+|tel:\+?[0-9 ()-]+)$/'],'sections.*.factRefs'=>'present|array','sections.*.factRefs.*'=>'integer','sections.*.mediaRefs'=>'present|array','sections.*.mediaRefs.*'=>'integer'])->validate();
  $facts=array_column(app(FactService::class)->accepted($b),'id');$media=$b->media()->pluck('id')->all();
  foreach($data['sections'] as $s){
   if($checkedSectionId!==null&&$s['id']!==$checkedSectionId)continue;
   $link=$s['content']['buttonLink']??'';
   if(str_starts_with($link,'#')&&!in_array(substr($link,1),array_column($data['sections'],'id'),true))throw ValidationException::withMessages(['content'=>'A button links to a missing section. Choose an existing section or remove the button link.']);
   if(array_diff($s['factRefs'],$facts)||array_diff($s['mediaRefs'],$media))throw ValidationException::withMessages(['content'=>'Content refers to unconfirmed facts or unavailable media.']);
   if(app(DesignBriefService::class)->isDesignInstruction($s['content']['heading'])||app(DesignBriefService::class)->isDesignInstruction($s['content']['description']))throw ValidationException::withMessages(['content'=>'Website copy contains design instructions. Regenerate this section using confirmed business facts.']);
  }
  return $data;
 }
 public function applyDesignPreferences(array $content,Business $business):array {
  $brief=mb_strtolower(app(DesignBriefService::class)->brief($business));
  if(str_contains($brief,'brown')&&str_contains($brief,'cream')){
   $content['theme']['primaryColor']='#6B432B';
   $content['theme']['backgroundColor']='#FFF9F0';
   $content['theme']['textColor']='#2A1A13';
   $content['theme']['fontFamily']='Georgia';
  }
  return $content;
 }
 public function prepareGenerated(array $content,Business $business):array {
  $content=$this->applyDesignPreferences($content,$business);
  $theme=is_array($content['theme']??null)?$content['theme']:[];
  $font=(string)($theme['fontFamily']??'');
  if(!in_array($font,['Inter','Georgia','Arial'],true)){
   $theme['fontFamily']=preg_match('/serif|garamond|baskerville|playfair|merriweather|cormorant|georgia/i',$font)?'Georgia':'Inter';
  }
  foreach(['primaryColor'=>'#6366F1','backgroundColor'=>'#FFFFFF','textColor'=>'#0F172A'] as $key=>$fallback){
   $color=(string)($theme[$key]??'');
   if(preg_match('/^#[0-9a-fA-F]{3}$/',$color))$color='#'.$color[1].$color[1].$color[2].$color[2].$color[3].$color[3];
   $theme[$key]=preg_match('/^#[0-9a-fA-F]{6}$/',$color)?strtoupper($color):$fallback;
  }
  $content['theme']=$theme;
  $brief=app(DesignBriefService::class)->brief($business);
  $coffee=(bool)preg_match('/coffee|cafe|café|roast|espresso/iu',$brief.' '.($business->name??'').' '.($content['websiteName']??''));
  $inputDesign=is_array($content['design']??null)?$content['design']:[];
  $content['design']=[
   'style'=>in_array($inputDesign['style']??null,['editorial','minimal','bold'],true)?$inputDesign['style']:($coffee?'editorial':'minimal'),
   'heroLayout'=>in_array($inputDesign['heroLayout']??null,['split','immersive','centered'],true)?$inputDesign['heroLayout']:($coffee?'immersive':'split'),
   'radius'=>in_array($inputDesign['radius']??null,['sharp','soft','pill'],true)?$inputDesign['radius']:'soft',
  ];
  $approvedMedia=$business->media()->pluck('id')->all();
  $ids=array_column($content['sections']??[],'id');
  if(!isset($content['sections'])||!is_array($content['sections']))return $content;
  foreach($content['sections'] as &$section){
   $section['variant']=$section['variant']??'split';
   $section['factRefs']=$section['factRefs']??[];
   $section['mediaRefs']=$section['mediaRefs']??[];
   if(!$section['mediaRefs']&&$approvedMedia){
    if(($section['type']??null)==='hero')$section['mediaRefs']=[(int)$approvedMedia[0]];
    if(($section['type']??null)==='gallery')$section['mediaRefs']=array_map('intval',$approvedMedia);
   }
   if(is_array($section['content']??null))$section['content']['description']=$section['content']['description']??'';
   $link=$section['content']['buttonLink']??'';
   if(str_starts_with($link,'#')&&!in_array(substr($link,1),$ids,true)){
    $section['content']['buttonText']='';
    $section['content']['buttonLink']='';
   }
  }
  unset($section);
  return $content;
 }
 public function requiredSections(Business $business):array {
  if(($business->metadata_json['site_mode']??'business')==='creative')return [];
  $keys=array_column(app(FactService::class)->accepted($business),'key');
  $has=fn(string $key)=>in_array($key,$keys,true);
  $hasPrefix=fn(string $prefix)=>count(array_filter($keys,fn($key)=>str_starts_with($key,$prefix)))>0;
  $required=['hero'];
  if($has('description')||$has('city'))$required[]='about';
  if($hasPrefix('product')||$hasPrefix('menu'))$required[]='products';
  if($hasPrefix('service'))$required[]='services';
  if($business->media()->exists())$required[]='gallery';
  if($has('hours'))$required[]='hours';
  if($has('phone')||$has('email')||$has('address')||$has('url'))$required[]='contact';
  return $required;
 }
 public function missingRequiredSections(array $content,Business $business):array {
  $types=array_column($content['sections']??[],'type');
  $missing=array_values(array_diff($this->requiredSections($business),$types));
  if(in_array('gallery',$types,true)&&$business->media()->exists()){
   $gallery=array_values(array_filter($content['sections'],fn($section)=>($section['type']??null)==='gallery'));
   if(!count(array_merge(...array_map(fn($section)=>$section['mediaRefs']??[],$gallery))))$missing[]='gallery with approved mediaRefs';
  }
  return $missing;
 }
 public function prompt(Business $b):string {
  $brief=app(DesignBriefService::class)->brief($b);
  $reference=app(DesignBriefService::class)->reference($b);
  if(($b->metadata_json['site_mode']??'business')==='creative')return 'Generate a polished, responsive single-page informational website as strict JSON from this creative brief: '.json_encode($brief).'. Use the supplied website name if present: '.json_encode($b->name).'. Confirmed real-world facts: '.json_encode(app(FactService::class)->accepted($b)).'. Approved media IDs: '.json_encode($b->media()->get(['id','alt_text'])).'. Schema: {"websiteName":"...","theme":{"primaryColor":"#6366F1","backgroundColor":"#FFFFFF","textColor":"#0F172A","fontFamily":"Inter"},"design":{"style":"editorial","heroLayout":"immersive","radius":"soft"},"seo":{"title":"...","description":"..."},"sections":[{"id":"hero","type":"hero","variant":"split","content":{"heading":"...","description":"...","buttonText":"","buttonLink":"","items":[{"title":"...","description":"..."}]},"factRefs":[],"mediaRefs":[]}]}. Font must be exactly Inter, Georgia, or Arial. Every section must include factRefs and mediaRefs arrays, even when empty. Allowed types: '.implode(',',self::TYPES).'. Variants: split,centered,grid. Design style: editorial,minimal,bold; heroLayout: split,immersive,centered; radius: sharp,soft,pill. Choose design tokens from the brief and content, and use 4 to 7 distinct sections suited to the prompt. For features, portfolio, services, pricing, FAQ and blog, put card content in content.items. Creative generic copy is allowed. Do not invent real people, business identities, client work, prices, addresses, dates, ratings, reviews, statistics or contact details. Omit unsupported factual sections. All anchors must target existing sections. Never put prompt instructions on the page. Reference confirmed facts and approved media by ID when used.';
  return 'Generate a visually polished, responsive, single-page website as strict JSON. '.
   'The following is DESIGN DIRECTION ONLY, not business evidence: '.json_encode(['brief'=>$brief,'visual_reference_url'=>$reference]).'. '.
   'A reference URL may guide the style, hierarchy and product presentation. Do not use its business name, menu, prices, images, claims or contact details. '.
   'CONFIRMED FACTS: '.json_encode(app(FactService::class)->accepted($b)).'. '.
   'APPROVED BUSINESS MEDIA: '.json_encode($b->media()->get(['id','alt_text'])).'. If suitable photos exist, use an approved photo in the hero and place approved photos in the gallery. '.
   'REQUIRED SECTIONS SUPPORTED BY THESE SOURCES, in this order: '.json_encode($this->requiredSections($b)).'. Include every required section. For a gallery, put approved media IDs in mediaRefs. Do not add empty factual sections. '.
   'Schema: {"websiteName":"...","theme":{"primaryColor":"#375A60","backgroundColor":"#F7F5F0","textColor":"#162329","fontFamily":"Inter"},"design":{"style":"editorial","heroLayout":"immersive","radius":"soft"},"seo":{"title":"...","description":"..."},"sections":[{"id":"hero","type":"hero","variant":"split","content":{"heading":"...","description":"...","buttonText":"","buttonLink":""},"factRefs":[],"mediaRefs":[]}]}. Every section must include factRefs and mediaRefs arrays, even when empty. Theme colors shown are examples; choose a palette that fits the design brief and business. Font must be exactly Inter, Georgia, or Arial. '.
   'Allowed section types: hero,about,services,products,gallery,hours,contact,cta. Variants: split,centered,grid. Design style: editorial,minimal,bold; heroLayout: split,immersive,centered; radius: sharp,soft,pill. Choose these design tokens to fit the brief. '.
   'Create an intentional editorial layout with a strong hero, thoughtful section rhythm, typography suited to the business and visual hierarchy. Avoid the default purple SaaS palette and generic sparkle artwork when the brief requests another style. Use short, meaningful headings and avoid repeating the business name as both hero heading and body copy. '.
   'Use the brief to choose section types and visual style, but only populate factual menu, hours, location, contact, service and product content if confirmed facts support them. '.
   'Include product/menu when actual products are confirmed; gallery only with approved media; hours only with confirmed hours; contact only with confirmed contact facts. '.
   'Do not display the design brief or prompt instructions as website copy. Do not claim this business is the reference business. '.
   'Factual text must be supported by factRefs. Use empty descriptions rather than invented claims. '.
   'All button anchor links must point to included section IDs. Avoid generic filler, testimonials, statistics and fake prices.';
 }
}
