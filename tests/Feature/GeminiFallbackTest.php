<?php
namespace Tests\Feature;

use App\Services\GeminiService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiFallbackTest extends TestCase {
 public function test_temporary_overload_uses_fallback_model():void {
  config(['services.gemini.key'=>'test-key','services.gemini.model'=>'gemini-3.5-flash-lite','services.gemini.fallback_model'=>'gemini-3.1-flash-lite']);
  Http::fakeSequence()
   ->push(['error'=>['status'=>'UNAVAILABLE','message'=>'High demand']],503)
   ->push(['error'=>['status'=>'UNAVAILABLE','message'=>'High demand']],503)
   ->push(['candidates'=>[['content'=>['parts'=>[['text'=>'{"ok":true}']]]]]],200);
  $this->assertSame(['ok'=>true],app(GeminiService::class)->request('Return JSON.'));
  Http::assertSentCount(3);
  Http::assertSent(fn($request)=>str_contains($request->url(),'/models/gemini-3.1-flash-lite:generateContent'));
 }
 public function test_quota_error_does_not_switch_models():void {
  config(['services.gemini.key'=>'test-key','services.gemini.model'=>'gemini-3.5-flash-lite','services.gemini.fallback_model'=>'gemini-3.1-flash-lite']);
  Http::fakeSequence()->push(['error'=>['status'=>'RESOURCE_EXHAUSTED','message'=>'Quota exceeded']],429);
  try{app(GeminiService::class)->request('Return JSON.');$this->fail('Expected quota failure.');}
  catch(\RuntimeException $e){$this->assertStringContainsString('429',$e->getMessage());}
  Http::assertSentCount(1);
 }
}
