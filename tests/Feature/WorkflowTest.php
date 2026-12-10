<?php
namespace Tests\Feature;
use App\Models\{User,Business,Website};
use App\Services\FactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
class WorkflowTest extends TestCase {
 use RefreshDatabase;
 public function test_generated_html_fragment_is_wrapped_as_a_document():void {
  $files=app(\App\Services\CodeSiteService::class)->validate(['index.html'=>'<main><h1>Roast & Co.</h1></main>','styles.css'=>'body{color:brown}','app.js'=>'document.querySelector("h1");']);
  $this->assertStringContainsString('<html lang="en">',$files['index.html']);
  $this->assertStringContainsString('<body><main>',$files['index.html']);
  $partial=app(\App\Services\CodeSiteService::class)->validate(['index.html'=>'<html><head><title>Roast & Co.</title></head><main>Menu</main>','styles.css'=>'body{color:brown}','app.js'=>'document.querySelector("main");']);
  $this->assertStringContainsString('<body>',$partial['index.html']);
  $this->assertStringContainsString('</html>',$partial['index.html']);
 }
 public function test_landing_page_renders():void { $this->get('/')->assertOk()->assertSee('SiteMint AI'); }
 public function test_database_session_renders_without_php_86_warning_exception():void { config(['session.driver'=>'database']); $this->get('/')->assertOk()->assertSee('SiteMint AI'); }
 public function test_registration_and_business_ownership():void {
  $this->postJson('/api/auth/register',['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123'])->assertOk()->assertJsonPath('user.name','Owner');
  $owner=User::firstOrFail();$this->actingAs($owner)->postJson('/api/businesses',['name'=>'Test business','city'=>'Pune'])->assertCreated();
  $business=Business::firstOrFail();$other=User::create(['name'=>'Other','email'=>'other@example.test','password'=>'secret123']);
  $this->actingAs($other)->getJson('/api/businesses/'.$business->id)->assertForbidden();
 }
 public function test_conflicting_phone_numbers_require_resolution():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);$b=Business::create(['user_id'=>$owner->id,'name'=>'Demo']);$facts=app(FactService::class);
  $facts->add($b,'phone','+1 555 0101',['source_id'=>1,'quote'=>'first phone']);$facts->add($b,'phone','+1 555 0102',['source_id'=>2,'quote'=>'second phone']);$facts->detect($b);
  $this->assertSame(1,$b->conflicts()->where('status','OPEN')->count());
  $this->actingAs($owner)->postJson('/api/businesses/'.$b->id.'/conflicts/'.$b->conflicts()->first()->id,['values'=>['+1 555 0102']])->assertOk();
  $this->assertSame(0,$b->conflicts()->where('status','OPEN')->count());
  $this->assertSame('CONFIRMED',$b->facts()->where('normalized_value','15550102')->latest('id')->first()->status);
 }
 public function test_prompt_only_website_generates_without_business_research():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $content=['websiteName'=>'Creative Portfolio','theme'=>['primaryColor'=>'#6366F1','backgroundColor'=>'#FFFFFF','textColor'=>'#0F172A','fontFamily'=>'Inter'],'seo'=>['title'=>'Creative Portfolio','description'=>'A portfolio of ideas'],'sections'=>[['id'=>'hero','type'=>'hero','variant'=>'split','content'=>['heading'=>'Ideas in focus','description'=>'A place to explore creative work','items'=>[]],'factRefs'=>[],'mediaRefs'=>[]],['id'=>'features','type'=>'features','variant'=>'grid','content'=>['heading'=>'Explore','description'=>'','items'=>[['title'=>'Selected work','description'=>'Browse the collection']]],'factRefs'=>[],'mediaRefs'=>[]]]];
  $ai=\Mockery::mock(\App\Services\GeminiService::class);
  $ai->shouldReceive('request')->times(4)->andReturn(['code'=>'<!doctype html><html><head><title>Creative Portfolio</title></head><body><h1>Demo</h1></body></html>'],['code'=>'body{color:#333}'],['code'=>'document.querySelector("h1");'],['supported'=>true,'issues'=>[]]);
  app()->instance(\App\Services\GeminiService::class,$ai);
  $this->actingAs($owner)->postJson('/api/businesses',['site_mode'=>'creative','description'=>'Build a modern creative portfolio with features.'])->assertCreated();
  $business=Business::firstOrFail();
  $this->assertSame('creative',$business->metadata_json['site_mode']);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/process',['operation'=>'generate'])->assertOk();
  $business->refresh();
  $this->assertSame('READY',$business->workflow_status);
  $this->assertSame('Creative Portfolio',$business->website->draft_content_json['websiteName']);
  $this->assertArrayHasKey('index.html',$business->website->draft_content_json['files']);
 }
 public function test_generation_normalizes_missing_ai_reference_arrays():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $content=['websiteName'=>'Coffee Studio','theme'=>['primaryColor'=>'#6B432B','backgroundColor'=>'#FFF9F0','textColor'=>'#2A1A13','fontFamily'=>'Playfair Display'],'seo'=>['title'=>'Coffee Studio','description'=>'A coffee website'],'sections'=>[['id'=>'hero','type'=>'hero','content'=>['heading'=>'Coffee Studio']],['id'=>'about','type'=>'about','content'=>['heading'=>'About']]]];
  $ai=\Mockery::mock(\App\Services\GeminiService::class);
  $ai->shouldReceive('request')->times(4)->andReturn(['code'=>'<!doctype html><html><head><title>Coffee Studio</title></head><body><h1>Coffee Studio</h1></body></html>'],['code'=>'body{color:#333}'],['code'=>'document.querySelector("h1");'],['supported'=>true,'issues'=>[]]);
  app()->instance(\App\Services\GeminiService::class,$ai);
  $this->actingAs($owner)->postJson('/api/businesses',['site_mode'=>'creative','description'=>'A fictional coffee shop website concept.'])->assertCreated();
  $business=Business::firstOrFail();
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/process',['operation'=>'generate'])->assertOk();
  $business->refresh();$this->assertSame('READY',$business->workflow_status);
  $this->assertSame('editorial',$business->website->draft_content_json['design']['style']);
  $normalized=app(\App\Services\ContentService::class)->prepareGenerated($content,$business);
  $this->assertSame('Georgia',$normalized['theme']['fontFamily']);
  $this->assertSame('immersive',$business->website->draft_content_json['design']['heroLayout']);
  foreach($business->website->draft_content_json['sections'] as $section){$this->assertSame([],$section['factRefs']);$this->assertSame([],$section['mediaRefs']);$this->assertSame('',$section['content']['description']);$this->assertSame('split',$section['variant']);}
 }
 public function test_approved_photos_fill_generated_hero_and_gallery():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Wave Coffee']);
  $photo=$business->media()->create(['storage_path'=>'businesses/1/photo.jpg','mime_type'=>'image/jpeg','alt_text'=>'Coffee counter']);
  $content=['websiteName'=>'Wave Coffee','theme'=>['primaryColor'=>'#6B432B','backgroundColor'=>'#FFF9F0','textColor'=>'#2A1A13','fontFamily'=>'Georgia'],'seo'=>['title'=>'Wave Coffee','description'=>'Wave Coffee'],'sections'=>[['id'=>'hero','type'=>'hero','content'=>['heading'=>'Wave Coffee']],['id'=>'gallery','type'=>'gallery','content'=>['heading'=>'Gallery']]]];
  $prepared=app(\App\Services\ContentService::class)->prepareGenerated($content,$business);
  $this->assertSame([$photo->id],$prepared['sections'][0]['mediaRefs']);
  $this->assertSame([$photo->id],$prepared['sections'][1]['mediaRefs']);
  $this->assertSame([],$prepared['sections'][0]['factRefs']);
 }
 public function test_design_brief_is_not_extracted_as_business_description():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $brief='Create a premium coffee shop website with a warm brown and cream color palette. Use https://bluetokaicoffee.com/ as a design reference. Do not copy business information.';
  $this->actingAs($owner)->postJson('/api/businesses',['name'=>'Wave Coffee','city'=>'Kharghar','description'=>$brief])->assertCreated();
  $business=Business::firstOrFail();
  $this->assertNull($business->description);
  $this->assertSame($brief,$business->metadata_json['design_brief']);
  $this->assertStringNotContainsString('bluetokaicoffee',$business->sources()->first()->extracted_content);
 }
 public function test_coffee_brief_updates_existing_draft_and_removes_missing_anchor():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Wave Coffee','workflow_status'=>'READY']);
  $content=['websiteName'=>'Wave Coffee','theme'=>['primaryColor'=>'#6366F1','backgroundColor'=>'#FFFFFF','textColor'=>'#0F172A','fontFamily'=>'Inter'],'seo'=>['title'=>'Wave Coffee','description'=>'Wave Coffee'],'sections'=>[['id'=>'hero','type'=>'hero','variant'=>'split','content'=>['heading'=>'Wave Coffee','description'=>'','buttonText'=>'Contact us','buttonLink'=>'#contact'],'factRefs'=>[],'mediaRefs'=>[]]]];
  $business->website()->create(['user_id'=>$owner->id,'name'=>'Wave Coffee','slug'=>'wave-coffee-test','draft_content_json'=>$content,'revision'=>1]);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/brief',['design_brief'=>'Create a modern coffee shop website with a warm brown and cream palette.'])->assertOk();
  $draft=$business->website->fresh()->draft_content_json;
  $this->assertSame('#6B432B',$draft['theme']['primaryColor']);
  $this->assertSame('#FFF9F0',$draft['theme']['backgroundColor']);
  $this->assertSame('',$draft['sections'][0]['content']['buttonLink']);
 }
 public function test_section_regeneration_accepts_empty_copy_and_link_to_another_section():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Wave Coffee','workflow_status'=>'READY']);
  $hero=['id'=>'hero','type'=>'hero','variant'=>'split','content'=>['heading'=>'Wave Coffee','description'=>'','buttonText'=>'Contact us','buttonLink'=>'#contact'],'factRefs'=>[],'mediaRefs'=>[]];
  $contact=['id'=>'contact','type'=>'contact','variant'=>'centered','content'=>['heading'=>'Contact','description'=>'Create a modern contact section with a warm palette.'],'factRefs'=>[],'mediaRefs'=>[]];
  $content=['websiteName'=>'Wave Coffee','theme'=>['primaryColor'=>'#6B432B','backgroundColor'=>'#FFF9F0','textColor'=>'#2A1A13','fontFamily'=>'Georgia'],'seo'=>['title'=>'Wave Coffee','description'=>'Wave Coffee'],'sections'=>[$hero,$contact]];
  $business->website()->create(['user_id'=>$owner->id,'name'=>'Wave Coffee','slug'=>'wave-coffee-regenerate-test','draft_content_json'=>$content,'revision'=>1]);
  $ai=\Mockery::mock(\App\Services\GeminiService::class);
  $ai->shouldReceive('request')->once()->andReturn(['section'=>['content'=>['heading'=>'Wave Coffee','description'=>null,'buttonText'=>'Contact us','buttonLink'=>'#contact']]]);
  app()->instance(\App\Services\GeminiService::class,$ai);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/regenerate',['section'=>$hero,'instruction'=>'Improve the layout','theme'=>$content['theme']])->assertOk()->assertJsonPath('section.content.buttonLink','#contact')->assertJsonPath('section.content.description','')->assertJsonPath('section.factRefs',[])->assertJsonPath('section.mediaRefs',[]);
 }
 public function test_ai_retries_when_confirmed_business_sections_are_missing():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Wave Coffee','city'=>'Kharghar','workflow_status'=>'WAITING_FOR_CLARIFICATION']);
  app(FactService::class)->add($business,'name','Wave Coffee',['user_id'=>$owner->id],'CONFIRMED');
  app(FactService::class)->add($business,'city','Kharghar',['user_id'=>$owner->id],'CONFIRMED');
  app(FactService::class)->add($business,'product:espresso','Espresso',['user_id'=>$owner->id],'CONFIRMED');
  $section=fn(string $id,string $type,string $heading)=>['id'=>$id,'type'=>$type,'variant'=>'split','content'=>['heading'=>$heading,'description'=>''],'factRefs'=>[],'mediaRefs'=>[]];
  $base=['websiteName'=>'Wave Coffee','theme'=>['primaryColor'=>'#6B432B','backgroundColor'=>'#FFF9F0','textColor'=>'#2A1A13','fontFamily'=>'Georgia'],'seo'=>['title'=>'Wave Coffee','description'=>'Wave Coffee in Kharghar'],'sections'=>[$section('hero','hero','Wave Coffee')]];
  $complete=$base;$complete['sections'][]=$section('about','about','About Wave Coffee');$complete['sections'][]=$section('products','products','Coffee menu');
  $ai=\Mockery::mock(\App\Services\GeminiService::class);
  $ai->shouldReceive('request')->times(7)->andReturn($base,$complete,['supported'=>true,'issues'=>[]],['code'=>'<!doctype html><html><head></head><body><h1>Demo</h1></body></html>'],['code'=>'body{color:#333}'],['code'=>'document.querySelector("h1");'],['supported'=>true,'issues'=>[]]);
  app()->instance(\App\Services\GeminiService::class,$ai);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/process',['operation'=>'generate'])->assertOk();
  $business->refresh();$this->assertSame('READY',$business->workflow_status);
  $this->assertSame(['hero','about','products'],array_column($business->website->draft_content_json['sections'],'type'));
 }
 public function test_existing_project_can_reclassify_design_instructions_and_regenerate():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $brief='Create a premium coffee shop website. Use https://bluetokaicoffee.com/ as a design reference.';
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Wave Coffee','description'=>$brief,'workflow_status'=>'READY']);
  $business->facts()->create(['fact_key'=>'description','value_json'=>['value'=>$brief],'normalized_value'=>mb_strtolower($brief),'evidence_json'=>[['source_id'=>1]],'status'=>'CONFIRMED']);
  $business->facts()->create(['fact_key'=>'url','value_json'=>['value'=>'https://bluetokaicoffee.com/'],'normalized_value'=>'bluetokaicoffee.com','evidence_json'=>[['source_id'=>1]],'status'=>'CONFIRMED']);
  $business->facts()->create(['fact_key'=>'name','value_json'=>['value'=>'Wave Coffee'],'normalized_value'=>'wave coffee','evidence_json'=>[['user_id'=>$owner->id]],'status'=>'CONFIRMED']);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/brief',['design_brief'=>$brief])->assertOk();
  $business->refresh();
  $this->assertNull($business->description);
  $this->assertSame('REJECTED',$business->facts()->where('fact_key','description')->first()->status);
  $this->assertSame('REJECTED',$business->facts()->where('fact_key','url')->first()->status);
  $this->assertCount(1,app(\App\Services\FactService::class)->accepted($business));
  $prompt=app(\App\Services\ContentService::class)->prompt($business);
  $this->assertStringContainsString('DESIGN DIRECTION ONLY',$prompt);
 }
 public function test_owner_can_continue_with_own_sources_after_research_failure():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Demo','metadata_json'=>['research_error'=>'Search unavailable'],'workflow_status'=>'WAITING_FOR_CLARIFICATION']);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/identity',['index'=>-1,'skip_research'=>true])->assertOk();
  $business->refresh();
  $this->assertTrue($business->metadata_json['skip_research']);
  $this->assertSame(['manual'=>true],$business->selected_identity_json);
 }
 public function test_brave_research_keeps_real_result_urls():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Example Bakery','city'=>'Pune']);
  config(['services.search.provider'=>'brave','services.search.key'=>'test-token']);
  \Illuminate\Support\Facades\Http::fake(['api.search.brave.com/*'=>\Illuminate\Support\Facades\Http::response(['web'=>['results'=>[['title'=>'Example Bakery','url'=>'https://example.test/bakery','description'=>'Bakery listing']]]],200)]);
  $result=app(\App\Services\WebResearchService::class)->research($business);
  $this->assertSame('https://example.test/bakery',$result['grounding']['groundingChunks'][0]['web']['uri']);
  $this->assertStringContainsString('Example Bakery',$result['text']);
 }
 public function test_missing_brave_key_uses_gemini_grounding():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Wave Coffee','city'=>'Kharghar']);
  config(['services.search.provider'=>'brave','services.search.key'=>null]);
  $ai=\Mockery::mock(\App\Services\GeminiService::class);
  $ai->shouldReceive('request')->once()->withArgs(fn($prompt,$parts,$search)=>$search===true&&str_contains($prompt,'Wave Coffee'))->andReturn(['text'=>'A cited result','grounding'=>['groundingChunks'=>[['web'=>['uri'=>'https://example.test/']]]]]);
  app()->instance(\App\Services\GeminiService::class,$ai);
  $result=app(\App\Services\WebResearchService::class)->research($business);
  $this->assertSame('https://example.test/',$result['grounding']['groundingChunks'][0]['web']['uri']);
 }
 public function test_file_link_ai_edit_regenerate_and_public_publish_workflow():void {
  Storage::fake();
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $safe=\Mockery::mock(\App\Services\SafeUrlService::class);
  $safe->shouldReceive('fetch')->once()->with('https://example.test/wave')->andReturn('Espresso appears on the menu.');
  app()->instance(\App\Services\SafeUrlService::class,$safe);
  $section=fn(string $id,string $type,string $heading)=>['id'=>$id,'type'=>$type,'variant'=>'split','content'=>['heading'=>$heading,'description'=>''],'factRefs'=>[],'mediaRefs'=>[]];
  $content=['websiteName'=>'Wave Coffee','theme'=>['primaryColor'=>'#6B432B','backgroundColor'=>'#FFF9F0','textColor'=>'#2A1A13','fontFamily'=>'Georgia'],'seo'=>['title'=>'Wave Coffee','description'=>'Wave Coffee in Kharghar'],'sections'=>[$section('hero','hero','Wave Coffee'),$section('about','about','About Wave Coffee'),$section('products','products','Menu'),$section('hours','hours','Opening hours')]];
  $ai=\Mockery::mock(\App\Services\GeminiService::class);
  $ai->shouldReceive('request')->times(10)->andReturn(
   ['facts'=>[['key'=>'name','value'=>'Wave Coffee','evidence'=>'Wave Coffee'],['key'=>'city','value'=>'Kharghar','evidence'=>'Kharghar']]],
   ['facts'=>[['key'=>'product:espresso','value'=>'Espresso','evidence'=>'Espresso appears on the menu.']]],
   ['facts'=>[['key'=>'hours','value'=>'Monday to Friday, 9am to 5pm','evidence'=>'Monday to Friday, 9am to 5pm']]],
   $content,['supported'=>true,'issues'=>[]],['code'=>'<!doctype html><html><head></head><body><h1>Demo</h1></body></html>'],['code'=>'body{color:#333}'],['code'=>'document.querySelector("h1");'],['supported'=>true,'issues'=>[]],['section'=>['content'=>['heading'=>'Coffee, your way','description'=>'']]]
  );
  app()->instance(\App\Services\GeminiService::class,$ai);
  $this->actingAs($owner)->post('/api/businesses',['name'=>'Wave Coffee','city'=>'Kharghar','urls'=>['https://example.test/wave'],'files'=>[UploadedFile::fake()->create('hours.pdf',10,'application/pdf')]],['Accept'=>'application/json'])->assertCreated();
  $b=Business::firstOrFail();$this->assertSame(3,$b->sources()->count());
  $this->postJson('/api/businesses/'.$b->id.'/identity',['index'=>-1,'skip_research'=>true])->assertOk();
  $this->postJson('/api/businesses/'.$b->id.'/process',['operation'=>'research'])->assertOk();
  $b->refresh();$this->assertSame('WAITING_FOR_CLARIFICATION',$b->workflow_status);
  foreach($b->facts as $fact)$this->postJson('/api/businesses/'.$b->id.'/fact',['id'=>$fact->id,'key'=>$fact->fact_key,'value'=>$fact->value_json['value'],'status'=>'CONFIRMED'])->assertOk();
  $this->postJson('/api/businesses/'.$b->id.'/process',['operation'=>'generate'])->assertOk();
  $b->refresh();$this->assertSame('READY',$b->workflow_status);
  $draft=$b->website->draft_content_json;$draft['sections'][0]['content']['heading']='Fresh coffee in Kharghar';
  $saved=$this->postJson('/api/businesses/'.$b->id.'/save',['content'=>$draft,'revision'=>$b->website->revision,'confirm_claims'=>true])->assertOk()->json();
  $suggestion=$this->postJson('/api/businesses/'.$b->id.'/regenerate',['section'=>$draft['sections'][0],'instruction'=>'Make the heading shorter','theme'=>$draft['theme']])->assertOk()->json('section');
  $this->assertSame('Coffee, your way',$suggestion['content']['heading']);
  $draft['sections'][0]=$suggestion;
  $saved=$this->postJson('/api/businesses/'.$b->id.'/save',['content'=>$draft,'revision'=>$saved['revision'],'confirm_claims'=>true])->assertOk()->json();
  $this->postJson('/api/businesses/'.$b->id.'/publish',['revision'=>$saved['revision'],'confirm_claims'=>true])->assertOk();
  $slug=$b->website->fresh()->slug;
  $this->getJson('/api/public/'.$slug)->assertOk()->assertJsonPath('content.sections.0.content.heading','Coffee, your way');
  $this->get('/site/'.$slug)->assertOk();
 }
 public function test_published_snapshot_is_separate_from_draft_and_unpublishes():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);$b=Business::create(['user_id'=>$owner->id,'name'=>'Demo']);
  $content=['websiteName'=>'Demo','theme'=>['primaryColor'=>'#6366F1','backgroundColor'=>'#FFFFFF','textColor'=>'#0F172A','fontFamily'=>'Inter'],'design'=>['style'=>'editorial','heroLayout'=>'immersive','radius'=>'sharp'],'seo'=>['title'=>'Demo','description'=>'Demo website'],'sections'=>[['id'=>'hero','type'=>'hero','variant'=>'centered','content'=>['heading'=>'Welcome','description'=>''],'factRefs'=>[],'mediaRefs'=>[]]]];
  $w=Website::create(['user_id'=>$owner->id,'business_id'=>$b->id,'name'=>'Demo','slug'=>'demo-test','draft_content_json'=>$content]);
  $this->actingAs($owner)->postJson('/api/businesses/'.$b->id.'/publish',['revision'=>1,'confirm_claims'=>true])->assertOk();
  $this->getJson('/api/public/demo-test')->assertOk()->assertJsonPath('content.sections.0.content.heading','Welcome');
  $this->getJson('/api/public/demo-test')->assertJsonPath('content.design.style','editorial');
  $this->get('/site/demo-test')->assertOk()->assertSee('Demo website');
  $content['sections'][0]['content']['heading']='Edited draft';$w->update(['draft_content_json'=>$content]);
  $this->getJson('/api/public/demo-test')->assertJsonPath('content.sections.0.content.heading','Welcome');
  $this->actingAs($owner)->postJson('/api/businesses/'.$b->id.'/unpublish')->assertOk();
  $this->getJson('/api/public/demo-test')->assertNotFound();
 }
}
