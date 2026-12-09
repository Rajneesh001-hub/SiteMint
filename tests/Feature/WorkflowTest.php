<?php
namespace Tests\Feature;
use App\Models\{User,Business,Website};
use App\Services\FactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class WorkflowTest extends TestCase {
 use RefreshDatabase;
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
 public function test_brave_research_keeps_real_result_urls():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Example Bakery','city'=>'Pune']);
  config(['services.search.provider'=>'brave','services.search.key'=>'test-token']);
  \Illuminate\Support\Facades\Http::fake(['api.search.brave.com/*'=>\Illuminate\Support\Facades\Http::response(['web'=>['results'=>[['title'=>'Example Bakery','url'=>'https://example.test/bakery','description'=>'Bakery listing']]]],200)]);
  $result=app(\App\Services\WebResearchService::class)->research($business);
  $this->assertSame('https://example.test/bakery',$result['grounding']['groundingChunks'][0]['web']['uri']);
  $this->assertStringContainsString('Example Bakery',$result['text']);
 }
 public function test_published_snapshot_is_separate_from_draft_and_unpublishes():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);$b=Business::create(['user_id'=>$owner->id,'name'=>'Demo']);
  $content=['websiteName'=>'Demo','theme'=>['primaryColor'=>'#6366F1','backgroundColor'=>'#FFFFFF','textColor'=>'#0F172A','fontFamily'=>'Inter'],'seo'=>['title'=>'Demo','description'=>'Demo website'],'sections'=>[['id'=>'hero','type'=>'hero','variant'=>'centered','content'=>['heading'=>'Welcome','description'=>''],'factRefs'=>[],'mediaRefs'=>[]]]];
  $w=Website::create(['user_id'=>$owner->id,'business_id'=>$b->id,'name'=>'Demo','slug'=>'demo-test','draft_content_json'=>$content]);
  $this->actingAs($owner)->postJson('/api/businesses/'.$b->id.'/publish',['revision'=>1,'confirm_claims'=>true])->assertOk();
  $this->getJson('/api/public/demo-test')->assertOk()->assertJsonPath('content.sections.0.content.heading','Welcome');
  $this->get('/site/demo-test')->assertOk()->assertSee('Demo website');
  $content['sections'][0]['content']['heading']='Edited draft';$w->update(['draft_content_json'=>$content]);
  $this->getJson('/api/public/demo-test')->assertJsonPath('content.sections.0.content.heading','Welcome');
  $this->actingAs($owner)->postJson('/api/businesses/'.$b->id.'/unpublish')->assertOk();
  $this->getJson('/api/public/demo-test')->assertNotFound();
 }
}
