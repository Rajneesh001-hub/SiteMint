<?php
namespace Tests\Feature;

use App\Models\{Business,User};
use App\Services\{FactService,GeminiService,GeminiUnavailableException};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerationFallbackTest extends TestCase {
 use RefreshDatabase;

 public function test_business_gets_publishable_draft_when_gemini_is_unavailable():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Local Market','city'=>'Navi Mumbai','workflow_status'=>'WAITING_FOR_CLARIFICATION','metadata_json'=>['site_mode'=>'business','skip_research'=>true]]);
  $facts=app(FactService::class);
  foreach(['name'=>'Local Market','city'=>'Navi Mumbai','product:Tea'=>'₹185.00','phone'=>'+91 1234567890'] as $key=>$value)$facts->add($business,$key,$value,['user_id'=>$owner->id],'CONFIRMED');
  $ai=\Mockery::mock(GeminiService::class);
  $ai->shouldReceive('request')->once()->andThrow(new GeminiUnavailableException('Gemini HTTP 503'));
  app()->instance(GeminiService::class,$ai);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/process',['operation'=>'generate'])->assertOk();
  $business->refresh();
  $this->assertSame('READY',$business->workflow_status);
  $this->assertTrue($business->metadata_json['generation_fallback']);
  $content=$business->website->draft_content_json;
  $this->assertSame(['hero','about','products','contact'],array_column($content['sections'],'type'));
  $this->assertSame('Local Market',$content['websiteName']);
  $this->assertArrayNotHasKey('files',$content);
  $this->postJson('/api/businesses/'.$business->id.'/publish',['revision'=>$business->website->revision,'confirm_claims'=>true])->assertOk();
  $this->getJson('/api/public/'.$business->website->slug)->assertOk()->assertJsonPath('content.websiteName','Local Market');
 }

 public function test_creative_brief_gets_editable_draft_when_gemini_is_unavailable():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $ai=\Mockery::mock(GeminiService::class);
  $ai->shouldReceive('request')->once()->andThrow(new GeminiUnavailableException('Gemini HTTP 429'));
  app()->instance(GeminiService::class,$ai);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'My Portfolio','metadata_json'=>['site_mode'=>'creative','design_brief'=>'Build a creative portfolio website.','skip_research'=>true]]);
  $this->actingAs($owner);
  $this->postJson('/api/businesses/'.$business->id.'/process',['operation'=>'generate'])->assertOk();
  $business->refresh();
  $this->assertSame('READY',$business->workflow_status);
  $this->assertSame('My Portfolio',$business->website->draft_content_json['websiteName']);
  $this->assertContains('portfolio',array_column($business->website->draft_content_json['sections'],'type'));
 }

 public function test_failed_project_can_build_a_draft_without_an_ai_request():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'name'=>'Local Market','workflow_status'=>'FAILED','error_message'=>'Gemini is temporarily overloaded.','metadata_json'=>['site_mode'=>'business','skip_research'=>true]]);
  app(FactService::class)->add($business,'name','Local Market',['user_id'=>$owner->id],'CONFIRMED');
  $ai=\Mockery::mock(GeminiService::class);
  $ai->shouldNotReceive('request');
  app()->instance(GeminiService::class,$ai);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/process',['operation'=>'generate_basic'])->assertOk();
  $business->refresh();
  $this->assertSame('READY',$business->workflow_status);
  $this->assertNull($business->error_message);
  $this->assertNotNull($business->website);
 }

 public function test_grocery_brief_builds_the_requested_storefront():void {
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'secret123']);
  $business=Business::create(['user_id'=>$owner->id,'metadata_json'=>['site_mode'=>'creative','design_brief'=>'Create a responsive e-commerce frontend UI for a grocery store named "Daily Needs Mart". Delivering to: Andheri West, Mumbai. Include category filters, search and a cart.','skip_research'=>true]]);
  $this->actingAs($owner)->postJson('/api/businesses/'.$business->id.'/process',['operation'=>'generate_basic'])->assertOk();
  $business->refresh();
  $content=$business->website->draft_content_json;
  $this->assertSame('Daily Needs Mart',$content['websiteName']);
  $this->assertSame('grocery-store',$content['template']);
  $this->assertSame('Andheri West, Mumbai',$content['storefront']['location']);
  $this->assertSame(['hero','features','products','cta'],array_column($content['sections'],'type'));
  $this->assertSame('#16A34A',$content['theme']['primaryColor']);
  $this->assertSame('Daily Needs Mart',$business->name);
  $content['storefront']['products']=[['id'=>'atta','name'=>'Aashirvaad Atta 5kg','category'=>'Staples','size'=>'5kg','rating'=>4.2,'price'=>249,'mrp'=>290,'image'=>0]];
  $saved=$this->postJson('/api/businesses/'.$business->id.'/save',['content'=>$content,'revision'=>$business->website->revision,'confirm_claims'=>true])->assertOk()->json();
  $this->postJson('/api/businesses/'.$business->id.'/publish',['revision'=>$saved['revision'],'confirm_claims'=>true])->assertOk();
  $this->getJson('/api/public/'.$business->website->slug)->assertOk()->assertJsonPath('content.template','grocery-store')->assertJsonPath('content.storefront.products.0.price',249);
 }
}
