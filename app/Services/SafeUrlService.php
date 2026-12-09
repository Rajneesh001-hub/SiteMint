<?php
namespace App\Services;
use RuntimeException;
class SafeUrlService {
 public function fetch(string $url):string {
  for($redirect=0;$redirect<4;$redirect++){
   $parts=parse_url($url); $host=$parts['host']??''; $scheme=$parts['scheme']??'';
   if(!in_array($scheme,['http','https'],true)||!$host||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])&&!in_array($parts['port'],[80,443]))throw new RuntimeException('Only public HTTP and HTTPS links are supported.');
   $records=filter_var($host,FILTER_VALIDATE_IP)?[['ip'=>$host]]:dns_get_record($host,DNS_A|DNS_AAAA);
   $ips=array_values(array_filter(array_map(fn($r)=>$r['ip']??$r['ipv6']??null,$records?:[])));
   if(!$ips)throw new RuntimeException('The website address could not be resolved.');
   foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw new RuntimeException('Private or reserved network addresses are not allowed.');
   $port=$parts['port']??($scheme==='https'?443:80); $ip=$ips[0]; $pin=str_contains($ip,':')?'['.$ip.']':$ip;
   $ch=curl_init($url);$data='';$location=null;
   curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>["$host:$port:$pin"],CURLOPT_USERAGENT=>'SiteMint/1.0 (business website research)',CURLOPT_WRITEFUNCTION=>function($c,$chunk)use(&$data){if(strlen($data)+strlen($chunk)>2000000)return 0;$data.=$chunk;return strlen($chunk);},CURLOPT_HEADERFUNCTION=>function($c,$line)use(&$location){if(str_starts_with(strtolower($line),'location:'))$location=trim(substr($line,9));return strlen($line);}]);
   $ok=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
   if($ok===false)throw new RuntimeException('Link could not be read within the time or size limit.');
   if($code>=300&&$code<400&&$location){$url=(string)\GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($url),new \GuzzleHttp\Psr7\Uri($location));continue;}
   if(in_array($code,[401,403,429]))throw new RuntimeException('Access blocked. Upload a screenshot or paste the business profile instead.');
   if($code>=400)throw new RuntimeException('The link returned an error (HTTP '.$code.').');
   $doc=new \DOMDocument();@$doc->loadHTML($data);$xp=new \DOMXPath($doc);foreach($xp->query('//script|//style|//nav|//footer') as $node)$node->parentNode->removeChild($node);
   return mb_substr(preg_replace('/\s+/u',' ',$doc->textContent),0,40000);
  }
  throw new RuntimeException('Too many link redirects.');
 }
}
