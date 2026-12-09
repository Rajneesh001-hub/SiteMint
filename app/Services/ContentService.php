<?php
namespace App\Services;
use App\Models\Business;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
class ContentService {
 public const TYPES=['hero','about','services','products','gallery','hours','contact','cta'];
 public function validate(array $data,Business $b):array {
  Validator::make($data,['websiteName'=>'required|string|max:150','theme'=>'required|array','theme.primaryColor'=>['required','regex:/^#[0-9a-fA-F]{6}$/'],'theme.backgroundColor'=>['required','regex:/^#[0-9a-fA-F]{6}$/'],'theme.textColor'=>['required','regex:/^#[0-9a-fA-F]{6}$/'],'theme.fontFamily'=>'required|in:Inter,Georgia,Arial','seo.title'=>'required|string|max:160','seo.description'=>'required|string|max:320','sections'=>'required|array|min:1|max:15','sections.*.id'=>'required|string|distinct|regex:/^[a-zA-Z0-9-]+$/|max:50','sections.*.type'=>'required|in:'.implode(',',self::TYPES),'sections.*.variant'=>'required|in:split,centered,grid','sections.*.content'=>'required|array','sections.*.content.heading'=>'required|string|max:200','sections.*.content.description'=>'present|string|max:3000','sections.*.content.buttonText'=>'nullable|string|max:60','sections.*.content.buttonLink'=>['nullable','string','regex:/^(#[a-zA-Z0-9-]+|https:\/\/[^\s]+|mailto:[^\s]+|tel:\+?[0-9 ()-]+)$/'],'sections.*.factRefs'=>'present|array','sections.*.factRefs.*'=>'integer','sections.*.mediaRefs'=>'present|array','sections.*.mediaRefs.*'=>'integer'])->validate();
  $facts=$b->facts()->where('status','CONFIRMED')->pluck('id')->all();$media=$b->media()->pluck('id')->all();
  foreach($data['sections'] as $s){if(array_diff($s['factRefs'],$facts)||array_diff($s['mediaRefs'],$media))throw ValidationException::withMessages(['content'=>'Content refers to unconfirmed facts or unavailable media.']);}
  return $data;
 }
 public function prompt(Business $b):string {
  return 'Create a polished single-page business website as JSON. Use only these confirmed facts: '.json_encode(app(FactService::class)->accepted($b)).'. Media IDs: '.json_encode($b->media()->get(['id','alt_text'])).'. Schema: {"websiteName":"...","theme":{"primaryColor":"#6366F1","backgroundColor":"#FFFFFF","textColor":"#0F172A","fontFamily":"Inter"},"seo":{"title":"...","description":"..."},"sections":[{"id":"hero","type":"hero","variant":"split","content":{"heading":"...","description":"...","buttonText":"Contact us","buttonLink":"#contact"},"factRefs":[],"mediaRefs":[]}]}. Types: hero,about,services,products,gallery,hours,contact,cta. Variants split,centered,grid. Use source-supported descriptions. Reference every supporting fact ID. Never introduce claims, statistics, testimonials or prices not explicitly confirmed. Put factual values in factRefs; keep descriptions minimal. Only include supported sections. Include contact only if contact facts exist. All anchor links must refer to existing section IDs.';
 }
}
