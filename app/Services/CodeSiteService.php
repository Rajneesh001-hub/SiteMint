<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

class CodeSiteService {
 public function generate(GeminiService $ai,string $brief,array $facts=[],array $media=[]):array {
  $context='User request: '.$brief.' Confirmed business facts: '.json_encode($facts).' Approved media: '.json_encode($media).'. Only use real business facts from confirmed data. If the user explicitly requests a fictional demo, sample items and prices may be used when clearly labelled as samples. Never include API keys, external libraries, or remote scripts.';
  $html=$ai->request('Return JSON {"code":"..."} containing ONLY the complete index.html file. Include html, head, body, semantic sections and IDs for requested interactions. Do not include script, style, or link tags; SiteMint injects CSS and JS. '.$context,[],false,true);
  $htmlCode=$this->code($html,'index.html');
  if(!preg_match('/<[a-z][^>]*>/i',$htmlCode)){
   $retry=$ai->request('Your previous index.html response contained no HTML tags. Return only JSON {"code":"<!doctype html><html lang=\\"en\\"><head><title>Website</title></head><body><main>...</main></body></html>"} with real markup. Build a complete site from: '.$context,[],false,true);
   $htmlCode=$this->code($retry,'index.html');
  }
  $css=$ai->request('Return JSON {"code":"..."} containing ONLY styles.css. Make the HTML responsive and visually polished. Do not use @import or external URLs. HTML: '.$htmlCode.' '.$context,[],false,true);
  $js=$ai->request('Return JSON {"code":"..."} containing ONLY app.js. Implement the interactions requested by the user for this exact HTML. For AI Barista, call fetch("/api/barista",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({message:userMessage})}) and read answer from JSON. Include loading and error states. Avoid imports and external URLs. HTML: '.$htmlCode.' '.$context,[],false,true);
  return $this->validate(['index.html'=>$htmlCode,'styles.css'=>$this->code($css,'styles.css'),'app.js'=>$this->code($js,'app.js')]);
 }
 private function code(array $result,string $name):string {
  $code=$result['code']??$result[$name]??null;
  if(!is_string($code)||trim($code)==='')throw ValidationException::withMessages(['files'=>"Gemini did not return {$name}. Retry generation."]);
  return $code;
 }
 public function validate(array $files):array {
  foreach(['index.html','styles.css','app.js'] as $name){
   if(!is_string($files[$name]??null)||trim($files[$name])==='')throw ValidationException::withMessages(['files'=>"Missing {$name} in the generated website."]);
   if(strlen($files[$name])>180000)throw ValidationException::withMessages(['files'=>"{$name} is too large."]);
  }
  $html=trim($files['index.html']);
  if(preg_match('/^```(?:html)?\s*(.*?)\s*```$/is',$html,$match))$html=trim($match[1]);
  if(!preg_match('/<body\b/i',$html)){
   if(!preg_match('/<[a-z][^>]*>/i',$html))throw ValidationException::withMessages(['files'=>'Gemini returned text instead of HTML twice. Try a shorter website prompt.']);
   if(preg_match('/<html\b/i',$html)){
    $html=preg_replace('/<\/html\s*>/i','</body></html>',$html,1);
    if(preg_match('/<\/head\s*>/i',$html))$html=preg_replace('/<\/head\s*>/i','</head><body>',$html,1);
    else $html=preg_replace('/<html\b[^>]*>/i','$0<body>',$html,1);
   }else $html='<body>'.$html.'</body>';
  }
  if(!preg_match('/<html\b/i',$html))$html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>'.$html.'</html>';
  if(!preg_match('/<\/body\s*>/i',$html))$html.='</body>';
  if(!preg_match('/<\/html\s*>/i',$html))$html.='</html>';
  $files['index.html']=$html;
  $unsafe='/<script\b|<iframe\b|<object\b|<embed\b|\bon\w+\s*=|javascript:|<base\b|<meta\b[^>]*http-equiv/i';
  if(preg_match($unsafe,$files['index.html'])||preg_match('/@import|url\s*\(\s*["\']?https?:/i',$files['styles.css'])||preg_match('/\b(?:eval|Function|importScripts)\s*\(|\bimport\s*\(|\bdocument\.write\s*\(|https?:\/\//i',$files['app.js']))throw ValidationException::withMessages(['files'=>'Generated code contains an unsupported external or executable construct. Retry generation.']);
  return array_intersect_key($files,array_flip(['index.html','styles.css','app.js']));
 }
 public function document(array $files):string {
  $files=$this->validate($files);
  $csp="default-src 'none'; img-src data: blob: http: https:; style-src 'unsafe-inline'; script-src 'unsafe-inline'; font-src data:; connect-src 'none'; form-action 'none'; base-uri 'none'";
  $meta='<meta http-equiv="Content-Security-Policy" content="'.htmlspecialchars($csp,ENT_QUOTES).'">';
  $style='<style>'.str_replace('</style','<\\/style',$files['styles.css']).'</style>';
  $script='<script>'.str_replace('</script','<\\/script',$files['app.js']).'</script>';
  $html=preg_replace('/<head\b[^>]*>/i','$0'.$meta.$style,$files['index.html'],1);
  if($html===$files['index.html'])$html=str_replace('<body',$meta.$style.'<body',$html);
  return preg_replace('/<\/body\s*>/i',$script.'</body>',$html,1)??$html.$script;
 }
}
