<?php
namespace App\Jobs;
use App\Models\Business;
use App\Services\{GeminiService,SafeUrlService,FactService,ContentService,CodeSiteService,DesignBriefService,FallbackSiteService,GeminiUnavailableException};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{Storage,DB};
use Illuminate\Support\Str;
class ProcessBusiness implements ShouldQueue {
 use Queueable;
 public $tries=1;public $timeout=540;
 public function __construct(public int $businessId,public string $operation='research'){}
 public function handle(GeminiService $ai,FactService $facts):void {
  $b=Business::find($this->businessId);if(!$b)return;
  try{
   if($this->operation==='generate_basic'){$this->storeFallback($b);return;}
   if($this->operation==='generate'){
    $b->update(['progress'=>'Designing your website']);
    if($b->conflicts()->where('status','OPEN')->exists())throw new \RuntimeException('Resolve conflicts before generation.');
    $contentService=app(ContentService::class);
    if(($b->metadata_json['site_mode']??'business')==='creative'){
     $brief=app(DesignBriefService::class)->brief($b);
     $accepted=$facts->accepted($b);
     $files=app(CodeSiteService::class)->generate($ai,$brief,$accepted,$b->media()->get(['id','alt_text'])->toArray());
     $review=$ai->request('Audit the visible text in these generated website files. Return {"supported":true|false,"issues":["..."]}. Sample products and prices are allowed only when the brief requests samples and they are labelled as demo content. Reject unsupported real business claims. Brief: '.json_encode($brief).' Confirmed facts: '.json_encode($accepted).' Files: '.json_encode($files));
     if(($review['supported']??false)!==true)throw new \RuntimeException('Website code needs clarification: '.(implode('; ',array_slice(array_filter($review['issues']??[],'is_string'),0,3))?:'unsupported content'));
     preg_match('/<title[^>]*>(.*?)<\/title>/is',$files['index.html'],$titleMatch);
     $name=mb_substr(trim($b->name?:html_entity_decode(strip_tags($titleMatch[1]??'')))?:'Your website',0,150);
     $content=$contentService->prepareGenerated(['websiteName'=>$name,'theme'=>['primaryColor'=>'#6B432B','backgroundColor'=>'#FFF9F0','textColor'=>'#2A1A13','fontFamily'=>'Inter'],'seo'=>['title'=>$name,'description'=>mb_substr($brief,0,320)],'sections'=>[['id'=>'hero','type'=>'hero','variant'=>'split','content'=>['heading'=>$name,'description'=>''],'factRefs'=>[],'mediaRefs'=>[]]],'files'=>$files],$b);
     $content=$contentService->validate($content,$b);
     $previous=$b->website;
     $b->website()->updateOrCreate(['business_id'=>$b->id],['user_id'=>$b->user_id,'name'=>$name,'slug'=>$previous?->slug??Str::slug($name).'-'.Str::lower(Str::random(8)),'draft_content_json'=>$content,'revision'=>($previous?->revision??0)+1]);
     $b->update(['workflow_status'=>'READY','progress'=>'Website ready','error_message'=>null]);return;
    }
    $prompt=$contentService->prompt($b);
    $content=$contentService->validate($contentService->prepareGenerated($ai->request($prompt),$b),$b);
    if($missing=$contentService->missingRequiredSections($content,$b)){
     $content=$contentService->validate($contentService->prepareGenerated($ai->request($prompt.' Your previous answer omitted these supported sections: '.json_encode($missing).'. Return a complete corrected website JSON, including every required section.'),$b),$b);
     if($missing=$contentService->missingRequiredSections($content,$b))throw new \RuntimeException('AI omitted supported website sections: '.implode(', ',$missing).'. Retry generation or add clearer sources.');
    }
    $accepted=$facts->accepted($b);
    $creative=($b->metadata_json['site_mode']??'business')==='creative';
    $auditPrompt=($creative?'Audit this creative website for invented real-world factual claims. Generic nonfactual marketing copy and clearly neutral editable text are allowed. Reject invented names, clients, prices, addresses, dates, reviews, ratings, statistics or contact details.':'Audit ALL factual claims in this website against confirmed facts. Be conservative.').' Return {"supported":true|false,"issues":["..."]}. Confirmed facts: '.json_encode($accepted).' Website: ';
    $review=$ai->request($auditPrompt.json_encode($content));
    if(($review['supported']??false)!==true){
     $issues=array_values(array_filter($review['issues']??[],'is_string'));
     $b->update(['progress'=>'Removing unsupported claims']);
     $repairPrompt=$prompt.' Revise this previous draft. Remove or rewrite every unsupported claim listed in AUDIT ISSUES. Keep confirmed facts, approved images, required sections and the visual design. Empty neutral descriptions are allowed. Do not add new factual claims. AUDIT ISSUES: '.json_encode($issues).' PREVIOUS DRAFT: '.json_encode($content);
     $content=$contentService->validate($contentService->prepareGenerated($ai->request($repairPrompt),$b),$b);
     if($missing=$contentService->missingRequiredSections($content,$b))throw new \RuntimeException('AI removed required website sections while correcting claims: '.implode(', ',$missing).'.');
     $review=$ai->request($auditPrompt.json_encode($content));
     if(($review['supported']??false)!==true){
      $remaining=array_values(array_filter($review['issues']??[],'is_string'));
      throw new \RuntimeException('Website needs verified details: '.(implode('; ',array_slice($remaining,0,3))?:'some claims could not be confirmed').'. Edit the business facts or design brief, then retry.');
     }
    }
    $content['files']=app(CodeSiteService::class)->generate($ai,app(DesignBriefService::class)->brief($b).' Website content and design: '.json_encode($content),$accepted,$b->media()->get(['id','alt_text'])->toArray());
    $codeReview=$ai->request('Audit the visible text in these generated website files. Return {"supported":true|false,"issues":["..."]}. For a creative demo, sample products and prices are permitted only when the user explicitly requested them and the website labels them as demo content. For a real business, reject any unsupported names, products, prices, hours, addresses, testimonials, ratings, or contact details. User brief: '.json_encode(app(DesignBriefService::class)->brief($b)).' Confirmed facts: '.json_encode($accepted).' Files: '.json_encode($content['files']));
    if(($codeReview['supported']??false)!==true)throw new \RuntimeException('Generated website code needs more verified details: '.implode('; ',array_slice(array_filter($codeReview['issues']??[],'is_string'),0,3)));
    $name=$b->name?:$content['websiteName'];
    $previous=$b->website;
    $b->website()->updateOrCreate(['business_id'=>$b->id],['user_id'=>$b->user_id,'name'=>$name,'slug'=>$previous?->slug??Str::slug($name).'-'.Str::lower(Str::random(8)),'draft_content_json'=>$content,'revision'=>($previous?->revision??0)+1]);
    $b->update(['workflow_status'=>'READY','progress'=>'Website ready','error_message'=>null]);return;
   }
   $b->update(['progress'=>'Reading your sources']);
   foreach($b->sources()->whereIn('status',['Pending','Failed','Blocked'])->get() as $source){
    $source->update(['status'=>'Processing','error_message'=>null]);
    try{
     $parts=[];$text=$source->extracted_content??'';
     if($source->type==='text'&&$text){$input=json_decode($text,true);if(is_array($input)&&app(\App\Services\DesignBriefService::class)->isDesignInstruction($input['description']??null)){$input['description']=null;$text=json_encode(array_filter($input));}}
     if($source->type==='url')$text=app(SafeUrlService::class)->fetch($source->url);
     if($source->file_path){$bytes=Storage::get($source->file_path);$mime=$source->metadata_json['mime'];
      if($mime==='text/csv'||str_ends_with($source->file_path,'.csv')){$rows=[];$h=fopen(Storage::path($source->file_path),'r');while(($row=fgetcsv($h,0,',','"',''))!==false&&count($rows)<500)$rows[]=$row;fclose($h);$text=json_encode($rows);}
      else $parts[]=['inline_data'=>['mime_type'=>$mime,'data'=>base64_encode($bytes)]];
     }
     $result=$ai->request('Extract business facts from this source. Return {"facts":[{"key":"name|city|phone|email|address|hours|service:name|product:name|description|url","value":"exact source supported value","evidence":"exact quote","reference":"page or row if known"}]}. Do not extract website design instructions, prompts or design reference URLs as business facts. Do not guess unreadable text. Distinct services/products use distinct keys. Source: '.mb_substr($text,0,40000),$parts);
     if(!isset($result['facts'])||!is_array($result['facts']))throw new \RuntimeException('Invalid extraction response. Retry this source.');
     foreach($result['facts'] as $f)if(is_string($f['key']??null)&&is_string($f['value']??null)&&!empty($f['evidence']))$facts->add($b,mb_substr($f['key'],0,100),$f['value'],['source_id'=>$source->id,'quote'=>$f['evidence'],'reference'=>$f['reference']??'']);
     $source->update(['status'=>'Extracted','extracted_content'=>mb_substr($text,0,50000)]);
    }catch(\Throwable $e){$source->update(['status'=>str_contains(strtolower($e->getMessage()),'blocked')?'Blocked':'Failed','error_message'=>$e->getMessage()]);}
   }
   $b->update(['progress'=>'Researching and identifying your business']);
   $meta=$b->metadata_json??[];
   if(($meta['site_mode']??'business')!=='creative'&&!($meta['research_completed']??false)&&!($meta['skip_research']??false)){
    try{
     $research=app(\App\Services\WebResearchService::class)->research($b);
     $chunks=$research['grounding']['groundingChunks']??[];
     if(!$chunks)throw new \RuntimeException('Web search returned no cited evidence. Add a specific link, name and city, or continue with your own sources.');
     $source=$b->sources()->create(['type'=>'research','status'=>'Extracted','extracted_content'=>$research['text'],'metadata_json'=>['grounding'=>$research['grounding'],'retrieved_at'=>now()->toIso8601String()]]);
     $identity=$ai->request('From this cited research return {"candidates":[{"name":"...","address":"...","source_url":"...","summary":"..."}]}. Keep each business separate. Only cite actual provided URLs. Research: '.json_encode($research));
     $verifiedUrls=array_map(fn($chunk)=>$chunk['web']['uri']??null,$chunks);
     $candidates=array_values(array_filter($identity['candidates']??[],fn($c)=>is_array($c)&&is_string($c['name']??null)&&in_array($c['source_url']??null,$verifiedUrls,true)));
     $meta['candidates']=$candidates;$meta['research_completed']=true;$meta['research_source_id']=$source->id;unset($meta['research_error']);
    }catch(\Throwable $e){$meta['research_error']=$e->getMessage();}
   }
   $facts->detect($b);
   $b->update(['metadata_json'=>$meta,'workflow_status'=>!empty($meta['candidates'])&&!$b->selected_identity_json?'WAITING_FOR_BUSINESS_SELECTION':'WAITING_FOR_CLARIFICATION','progress'=>'Review your sources and confirm the facts']);
  }catch(\Throwable $e){
   if($this->operation==='generate'&&($e instanceof GeminiUnavailableException||$e instanceof \Illuminate\Http\Client\ConnectionException)){
    try{$this->storeFallback($b);return;}catch(\Throwable $fallbackError){$e=$fallbackError;}
   }
   $b->update(['workflow_status'=>'FAILED','error_message'=>$e->getMessage(),'progress'=>'Action needed']);
  }
 }
 private function storeFallback(Business $b):void {
  $content=app(FallbackSiteService::class)->build($b);
  $name=$content['websiteName'];
  if(($b->metadata_json['site_mode']??'business')==='creative'&&!$b->name)$b->update(['name'=>$name]);
  $previous=$b->website;
  $b->website()->updateOrCreate(['business_id'=>$b->id],['user_id'=>$b->user_id,'name'=>$name,'slug'=>$previous?->slug??Str::slug($name).'-'.Str::lower(Str::random(8)),'draft_content_json'=>$content,'revision'=>($previous?->revision??0)+1]);
  $meta=$b->metadata_json??[];$meta['generation_fallback']=true;
  $b->update(['metadata_json'=>$meta,'workflow_status'=>'READY','progress'=>'Website ready from your confirmed information','error_message'=>null]);
 }
 public function failed(?\Throwable $e):void {Business::whereKey($this->businessId)->update(['workflow_status'=>'FAILED','progress'=>'Processing interrupted','error_message'=>'Processing timed out or was interrupted. Retry to continue from saved sources.']);}
}
