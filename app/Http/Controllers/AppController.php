<?php
namespace App\Http\Controllers;
use App\Models\{User,Business,Source,Website,Media};
use App\Jobs\ProcessBusiness;
use App\Services\{FactService,ContentService,GeminiService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Gate,Storage,Hash};
use Illuminate\Validation\ValidationException;
class AppController {
 private function own(Business $business):void {Gate::authorize('update',$business);}
 public function session(){return response()->json(['user'=>Auth::user(),'csrf'=>csrf_token()]);}
 public function auth(Request $r,string $action){
  if($action==='logout'){Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return response()->json(['ok'=>true]);}
  $v=$r->validate(['email'=>'required|email|max:255','password'=>'required|string|min:8|max:200','name'=>($action==='register'?'required':'nullable').'|string|max:100']);
  if($action==='register'){$r->validate(['email'=>'unique:users,email']);$user=User::create($v);Auth::login($user);}
  elseif(!Auth::attempt(['email'=>$v['email'],'password'=>$v['password']]))throw ValidationException::withMessages(['email'=>'Email or password is incorrect.']);
  $r->session()->regenerate();return response()->json(['user'=>Auth::user(),'csrf'=>csrf_token()]);
 }
 public function index(){return Business::where('user_id',Auth::id())->with('website')->latest('updated_at')->get();}
 public function create(Request $r){
  $v=$r->validate(['name'=>'nullable|string|max:150','city'=>'nullable|string|max:150','description'=>'nullable|string|max:10000','urls'=>'nullable|array|max:10','urls.*'=>'required|url:http,https|max:2000','files'=>'nullable|array|max:10','files.*'=>'file|max:10240|mimes:pdf,csv,txt,jpg,jpeg,png,webp']);
  if(!array_filter([$v['name']??null,$v['description']??null,$v['urls']??null,$r->file('files')]))throw ValidationException::withMessages(['name'=>'Add business details, a link, or a file to get started.']);
  $b=DB::transaction(function()use($v,$r){
   $b=Business::create(['user_id'=>Auth::id(),'name'=>$v['name']??null,'city'=>$v['city']??null,'description'=>$v['description']??null]);
   $text=collect($v)->only(['name','city','description'])->filter()->toJson();
   if($text!=='[]'&&$text!=='{}')$b->sources()->create(['type'=>'text','extracted_content'=>$text]);
   foreach($v['urls']??[] as $url)$b->sources()->create(['type'=>'url','url'=>$url]);
   foreach($r->file('files',[]) as $file){$path=$file->store('sources/'.$b->id);$b->sources()->create(['type'=>'file','file_path'=>$path,'metadata_json'=>['name'=>$file->getClientOriginalName(),'mime'=>$file->getMimeType()]]);if(str_starts_with($file->getMimeType(),'image/'))$b->media()->create(['storage_path'=>$path,'mime_type'=>$file->getMimeType(),'alt_text'=>$file->getClientOriginalName()]);}
   return $b;
  });return response()->json($b,201);
 }
 public function show(Business $business){$this->own($business);return $business->load('sources','facts','conflicts','website','media');}
 public function process(Request $r,Business $business){$this->own($business);$operation=$r->validate(['operation'=>'required|in:research,generate'])['operation'];
  DB::transaction(function()use($business,$operation){$b=Business::lockForUpdate()->findOrFail($business->id);abort_if(in_array($b->workflow_status,['RESEARCHING','GENERATING']),409,'Already processing.');
   if($operation==='generate'){
    abort_if($b->conflicts()->where('status','OPEN')->exists(),422,'Resolve all conflicts first.');
    abort_if($b->facts()->whereIn('status',['EXTRACTED','CONFLICTING'])->exists(),422,'Confirm or reject every fact first.');
    abort_unless($b->facts()->where('status','CONFIRMED')->where('fact_key','name')->exists(),422,'Confirm the business name before generating.');
    abort_if(!empty($b->metadata_json['candidates'])&&!$b->selected_identity_json,422,'Select the correct business first.');
    abort_if(!empty($b->metadata_json['research_error'])&&!($b->metadata_json['skip_research']??false),422,'Retry research or explicitly continue with your own sources.');
   }
   $b->update(['workflow_status'=>$operation==='generate'?'GENERATING':'RESEARCHING','error_message'=>null,'progress'=>'Queued for processing']);ProcessBusiness::dispatch($b->id,$operation);
  });return ['ok'=>true];
 }
 public function identity(Request $r,Business $business){$this->own($business);$v=$r->validate(['index'=>'required|integer|min:-1','skip_research'=>'boolean']);$meta=$business->metadata_json??[];
  if($v['index']===-1){$meta['skip_research']=true;$business->update(['selected_identity_json'=>['manual'=>true],'metadata_json'=>$meta,'workflow_status'=>'WAITING_FOR_CLARIFICATION']);return ['ok'=>true];}
  $candidate=$meta['candidates'][$v['index']]??null;abort_unless($candidate,422,'Unknown business candidate.');
  $business->update(['selected_identity_json'=>$candidate,'name'=>$candidate['name'],'workflow_status'=>'DRAFT']);
  // Research snippets are never accepted as facts. Read the selected business source separately.
  $business->sources()->firstOrCreate(['type'=>'url','url'=>$candidate['source_url']],['status'=>'Pending']);
  $business->update(['workflow_status'=>'RESEARCHING','progress'=>'Reading the selected business source']);ProcessBusiness::dispatch($business->id,'research');
  return ['ok'=>true];
 }
 public function fact(Request $r,Business $business){$this->own($business);$v=$r->validate(['id'=>'nullable|integer','key'=>'required|string|max:100','value'=>'required|string|max:4000','status'=>'required|in:CONFIRMED,REJECTED']);
  abort_if(in_array($business->workflow_status,['RESEARCHING','GENERATING']),409,'Wait for processing to finish.');
  if(!empty($v['id'])){$f=$business->facts()->findOrFail($v['id']);abort_if($f->status==='CONFLICTING',422,'Use the conflict card to resolve this fact.');$f->update(['value_json'=>['value'=>$v['value']],'normalized_value'=>app(FactService::class)->normalize($v['key'],$v['value']),'status'=>$v['status'],'confirmed_at'=>now()]);}
  else {app(FactService::class)->add($business,$v['key'],$v['value'],['user_id'=>Auth::id(),'quote'=>'Entered and confirmed by business owner'],$v['status']);app(FactService::class)->detect($business);}
  return ['ok'=>true];
 }
 public function resolve(Request $r,Business $business,int $conflict){$this->own($business);$v=$r->validate(['values'=>'present|array|max:10','values.*'=>'string|max:4000']);
  DB::transaction(function()use($business,$conflict,$v){$c=$business->conflicts()->lockForUpdate()->findOrFail($conflict);$business->facts()->where('fact_key',$c->fact_key)->update(['status'=>'REJECTED']);foreach($v['values'] as $value){$business->facts()->create(['fact_key'=>$c->fact_key,'value_json'=>['value'=>$value],'normalized_value'=>app(FactService::class)->normalize($c->fact_key,$value),'evidence_json'=>[['user_id'=>Auth::id(),'quote'=>'Owner resolved conflict','conflict_id'=>$c->id]],'status'=>'CONFIRMED','confirmed_at'=>now()]);}$c->update(['status'=>'RESOLVED','resolution_json'=>$v]);});return ['ok'=>true];
 }
 public function source(Request $r,Business $business,int $source){$this->own($business);abort_if(in_array($business->workflow_status,['RESEARCHING','GENERATING']),409,'Wait for processing to finish.');$s=$business->sources()->findOrFail($source);$s->update(['status'=>'Pending','error_message'=>null]);return ['ok'=>true];}
 public function removeSource(Business $business,int $source){$this->own($business);abort_if(in_array($business->workflow_status,['RESEARCHING','GENERATING']),409,'Wait for processing to finish.');$s=$business->sources()->findOrFail($source);$path=$s->file_path;foreach($business->facts as $fact){$evidence=array_values(array_filter($fact->evidence_json??[],fn($e)=>($e['source_id']??null)!=$s->id));if(!$evidence)$fact->delete();else $fact->update(['evidence_json'=>$evidence]);}$s->delete();if($path)Storage::delete($path);app(FactService::class)->detect($business);return ['ok'=>true];}
 public function save(Request $r,Business $business){$this->own($business);$v=$r->validate(['content'=>'required|array','revision'=>'required|integer','confirm_claims'=>'accepted']);$content=app(ContentService::class)->validate($v['content'],$business);
  DB::transaction(function()use($business,$v,$content){$w=$business->website()->lockForUpdate()->firstOrFail();abort_unless($w->revision===$v['revision'],409,'This draft changed in another window. Reload before saving.');$w->update(['draft_content_json'=>$content,'revision'=>$w->revision+1]);});return $business->website()->first();
 }
 public function regenerate(Request $r,Business $business){$this->own($business);$v=$r->validate(['section'=>'required|array','instruction'=>'required|string|max:2000','theme'=>'required|array']);$w=$business->website()->firstOrFail();
  $draft=$w->draft_content_json;$draft['theme']=$v['theme'];$draft['sections']=[$v['section']];app(ContentService::class)->validate($draft,$business);
  $result=app(GeminiService::class)->request('Regenerate only this section. Return {"section":{...}} with identical id and type. Preserve facts. Instructions: '.$v['instruction'].' Section: '.json_encode($v['section']).' Theme: '.json_encode($v['theme']).' Confirmed facts: '.json_encode(app(FactService::class)->accepted($business)));
  $section=$result['section']??[];abort_unless(($section['id']??null)===$v['section']['id']&&($section['type']??null)===$v['section']['type'],422,'AI changed the section identity; retry.');$draft['sections']=[$section];app(ContentService::class)->validate($draft,$business);return ['section'=>$section];
 }
 public function publish(Request $r,Business $business){$this->own($business);$r->validate(['revision'=>'required|integer','confirm_claims'=>'accepted']);
  $w=DB::transaction(function()use($business,$r){$w=$business->website()->lockForUpdate()->firstOrFail();abort_unless($w->revision===$r->integer('revision'),409,'Save your latest draft before publishing.');abort_if($business->conflicts()->where('status','OPEN')->exists(),422,'Resolve conflicts before publishing.');$content=app(ContentService::class)->validate($w->draft_content_json,$business);$snapshot=['content'=>$content,'facts'=>app(FactService::class)->accepted($business)];$w->update(['published_content_json'=>$snapshot,'publication_status'=>'published','published_at'=>now()]);return $w;});return ['url'=>rtrim(config('app.url'),'/').'/site/'.$w->slug];
 }
 public function unpublish(Business $business){$this->own($business);$business->website()->update(['publication_status'=>'draft','published_content_json'=>null,'published_at'=>null]);return ['ok'=>true];}
 public function publicData(string $slug){$w=Website::where('slug',$slug)->where('publication_status','published')->firstOrFail();return $w->published_content_json;}
 public function publicPage(string $slug){$w=Website::where('slug',$slug)->where('publication_status','published')->firstOrFail();return view('app',['seoTitle'=>$w->published_content_json['content']['seo']['title'],'seoDescription'=>$w->published_content_json['content']['seo']['description']]);}
 public function media(Media $media){$allowed=Auth::id()===Business::findOrFail($media->business_id)->user_id;
  if(!$allowed){$w=Website::where('business_id',$media->business_id)->where('publication_status','published')->first();foreach($w?->published_content_json['content']['sections']??[] as $s)if(in_array($media->id,$s['mediaRefs'],true))$allowed=true;}
  abort_unless($allowed,404);return Storage::response($media->storage_path,null,['Cache-Control'=>'private, no-store','Content-Type'=>$media->mime_type]);
 }
 public function upload(Request $r,Business $business){$this->own($business);$r->validate(['image'=>'required|image|mimes:jpg,jpeg,png,webp|max:10240']);$f=$r->file('image');return $business->media()->create(['storage_path'=>$f->store('media/'.$business->id),'mime_type'=>$f->getMimeType(),'alt_text'=>$f->getClientOriginalName()]);}
 public function delete(Business $business){$this->own($business);abort_if(in_array($business->workflow_status,['RESEARCHING','GENERATING']),409,'Wait for processing to finish before deleting.');$paths=array_unique(array_merge($business->sources()->whereNotNull('file_path')->pluck('file_path')->all(),$business->media()->pluck('storage_path')->all()));$business->delete();Storage::delete($paths);return ['ok'=>true];}
}
