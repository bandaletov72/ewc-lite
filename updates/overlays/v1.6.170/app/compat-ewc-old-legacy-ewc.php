<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

/** Read old EWC configuration as text; never execute the source site's PHP. */
function legacy_ewc_literal(string $text, string $name): ?string
{
    if (!preg_match('/\A[a-z_][a-z0-9_]*\z/i', $name)) throw new InvalidArgumentException('Invalid setting name');
    $pattern = '/^\s*\$' . preg_quote($name, '/') . '\s*=\s*([\x27\x22])([^\r\n\x27\x22]*)\1\s*;/m';
    if (!preg_match_all($pattern, $text, $matches)) return null;
    return end($matches[2]);
}

/** Report supported settings as data; never execute source configuration. */
function legacy_ewc_settings_preview(string $text): array
{
    $mappings = ['shop_name'=>'site.name', 'kwrd'=>'site.subtitle', 'telef'=>'contacts.phones', 'shop_mail'=>'site.messageRecipients',
        'codepage'=>'migration.source_encoding', 'base_loc'=>'migration.source_directory',
        'base_file'=>'migration.catalog_file'];
    $result = [];
    foreach ($mappings as $old => $new) {
        $value = legacy_ewc_literal($text, $old);
        if ($value !== null) $result[] = ['source'=>$old, 'target'=>$new, 'value'=>$value, 'status'=>'review'];
    }
    foreach (['koefpr1'=>'variables.legacy-price-coefficient', 'friendly_url'=>'migration.legacy_url_mode',
        'reg_in_userfile'=>'migration.user_layout'] as $old => $new) {
        $pattern = '/^\s*\$' . preg_quote($old, '/') . '\s*=\s*[\x27\x22]?([0-9]+(?:\.[0-9]+)?)[\x27\x22]?\s*;/m';
        if (preg_match($pattern, $text, $match)) $result[] = ['source'=>$old, 'target'=>$new, 'value'=>$match[1], 'status'=>'review'];
    }
    return $result;
}

/** Prepare only verified settings; the caller decides whether to apply them. */
function legacy_ewc_settings_prepare(string $text, array $currentSettings, array $currentContacts): array
{
    $settings=$currentSettings; $contacts=$currentContacts; $applied=[]; $warnings=[];
    foreach (['shop_name'=>'name','kwrd'=>'subtitle'] as $old=>$key) {
        $value=legacy_ewc_literal($text,$old);
        if ($value===null || trim($value)==='') continue;
        $value=trim(strip_tags($value));
        if (strlen($value)>500 || preg_match('/[\x00-\x1f\x7f]/',$value)) {$warnings[]=$old;continue;}
        $settings[$key]=$value; $applied[]=$old;
    }
    $phone=legacy_ewc_literal($text,'telef');
    if ($phone!==null && trim($phone)!=='') {
        $phone=trim(strip_tags($phone));
        if (strlen($phone)<=33 && preg_match('/\A[+0-9() .-]+\z/u',$phone)) {
            $contacts['phones']=[['number'=>$phone,'text'=>'']]; $applied[]='telef';
        } else $warnings[]='telef';
    }
    $email=legacy_ewc_literal($text,'shop_mail');
    if ($email!==null && trim($email)!=='') {
        $email=trim($email);
        if (filter_var($email,FILTER_VALIDATE_EMAIL) && strlen($email)<=254) {
            $settings['messageRecipients']=$email; $applied[]='shop_mail';
        } else $warnings[]='shop_mail';
    }
    return ['settings'=>$settings,'contacts'=>$contacts,'applied'=>$applied,'warnings'=>$warnings];
}

/** Detect the original operating mode as data, without executing configuration. */
function legacy_ewc_site_mode(string $root): array
{
    $found=[];
    foreach (['config.inc','templates/config.inc','templates/lang.inc','templates/1/config.inc','templates/1/rus/config.inc'] as $path) {
        if (!is_file(rtrim($root,'/\\').'/'.$path)) continue;
        $text=legacy_ewc_source_file($root,$path,4194304);
        $mode=legacy_ewc_literal($text,'smod');
        if ($mode!==null) $found[$path]=strtolower(trim($mode));
    }
    $values=array_values(array_unique(array_values($found)));
    $mode=count($values)===1 && in_array($values[0],['site','shop'],true) ? $values[0] : null;
    return ['mode'=>$mode,'sources'=>$found,'import_products'=>$mode===null?null:$mode==='shop',
        'marketplace_enabled'=>$mode===null?null:$mode==='shop',
        'warning'=>count($values)>1?'conflicting_modes':($mode===null?'unknown_mode':null)];
}

/** Never treat a legacy password digest as a clear-text password. */
function legacy_ewc_password_mode(string $root): string
{
    $values=[];foreach(['config.inc','templates/config.inc','templates/lang.inc','templates/1/config.inc','templates/1/rus/vars.txt'] as $path){
        if(!is_file(rtrim($root,'/\\').'/'.$path))continue;$text=legacy_ewc_source_file($root,$path,4194304);
        if(preg_match_all('/^\s*\$encrypt_pass\s*=\s*[\x27\x22]?([01])[\x27\x22]?\s*;/m',$text,$matches))foreach($matches[1] as $value)$values[$value]=true;
    }
    if(count($values)!==1)return 'unknown';return isset($values['0'])?'plaintext':'legacy_digest';
}

/** Read legacy digest parameters as data; the salt is kept out of public reports. */
function legacy_ewc_password_config(string $root): array
{
    $mode=legacy_ewc_password_mode($root);if($mode!=='legacy_digest')return ['mode'=>$mode];
    $algorithms=[];$salts=[];
    foreach(['config.inc','templates/config.inc','templates/lang.inc','templates/1/config.inc','templates/1/rus/vars.txt'] as $path){
        if(!is_file(rtrim($root,'/\\').'/'.$path))continue;$text=legacy_ewc_source_file($root,$path,4194304);
        $algorithm=legacy_ewc_literal($text,'encrypt_mode');$salt=legacy_ewc_literal($text,'encrypt_salt');
        if($algorithm!==null)$algorithms[strtolower(trim($algorithm))]=true;
        if($salt!==null)$salts[base64_encode($salt)]=true;
    }
    if(count($algorithms)!==1||count($salts)!==1)return ['mode'=>'unknown'];
    $algorithm=key($algorithms);if(!in_array($algorithm,['md5','sha1'],true))return ['mode'=>'unknown'];
    return ['mode'=>'legacy_digest','algorithm'=>$algorithm,'salt_base64'=>key($salts)];
}

/** Recognize a link to the source site's root, not another site's home. */
function legacy_ewc_is_home_link(string $value, string $sourceHost): bool
{
    $value=html_entity_decode(trim(strip_tags($value)),ENT_QUOTES,'UTF-8');
    if ($value==='/') return true;
    $parts=parse_url($value);
    if (!is_array($parts)||empty($parts['host'])||empty($parts['scheme'])
        ||!in_array(strtolower($parts['scheme']),['http','https'],true)
        ||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])) return false;
    $normalize=static function(string $host):string{return preg_replace('/\Awww\./i','',strtolower(rtrim($host,'.')));};
    return $sourceHost!=='' && $normalize($parts['host'])===$normalize($sourceHost)
        && in_array($parts['path']??'',['','/'],true) && empty($parts['query']) && empty($parts['fragment']);
}

/** Static assets may not expose private CMS data or introduce server-side code. */
function legacy_ewc_asset_path_valid(string $path): bool
{
    if($path===''||strlen($path)>2000||preg_match('/[\x00-\x1f\x7f\\\\:?#*<>|]/',$path)||$path[0]==='/'||preg_match('~(?:\A|/)\.[^/]*|//~',$path))return false;
    if(preg_match('~\A(?:admin|app|data|vendor)(?:/|\z)|\.(?:php[0-9]*|phtml|phar|cgi|pl|py|sh|exe|dll|asp|aspx|jsp)\z~i',$path))return false;
    if(preg_match('/\.inc\z/i',$path)&&!preg_match('~\Atemplates/1/rus/custom_iblocks_[a-f0-9]{32}\.inc\z~i',$path))return false;
    if(preg_match('~\Atemplates/~i',$path)&&!preg_match('~\Atemplates/(?:images/|themes/[a-z0-9_-]+/images/|1/rus/custom_iblocks_[a-f0-9]{32}\.inc\z)~i',$path))return false;
    return strpos(basename($path),'.')!==false;
}

/** Let the new theme control old font colours and sizes, keeping code examples intact. */
function legacy_ewc_normalize_fonts(string $html): string
{
    $parts=preg_split('~(<(?:pre|code|script|style)\b[^>]*>.*?</(?:pre|code|script|style)\s*>)~is',$html,-1,PREG_SPLIT_DELIM_CAPTURE);
    if(!is_array($parts))throw new RuntimeException('Cannot process legacy HTML');
    foreach($parts as $index=>$part){
        if($index%2===1)continue;
        $parts[$index]=preg_replace_callback('~<font\b(?:[^>"\x27]+|"[^"]*"|\x27[^\x27]*\x27)*>~i',static function($match){
            return preg_replace('~(?:"[^"]*"|\x27[^\x27]*\x27)(*SKIP)(*F)|\s+(?:size|color)\s*=\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>]+)~i','',$match[0]);
        },$part);
        if($parts[$index]===null)throw new RuntimeException('Cannot process legacy font tags');
    }
    return implode('',$parts);
}

/** Restore usable video links in pre-rendered legacy content without executing old scripts. */
function legacy_ewc_snapshot_videos(string $html): string
{
    return preg_replace_callback('~<a\b[^>]*>\s*</a>~i',static function(array $match):string{
        if(!preg_match('~\bclass\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~i',$match[0],$classes))return $match[0];
        $class=($classes[1]??'')?: (($classes[2]??'')?:($classes[3]??''));if(!preg_match('/(?:\A|\s)owl-video(?:\s|\z)/i',$class))return $match[0];
        if(!preg_match('~\bhref\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~i',$match[0],$href))return $match[0];
        $url=html_entity_decode(($href[1]??'')?: (($href[2]??'')?:($href[3]??'')),ENT_QUOTES|ENT_HTML5,'UTF-8');$button=site_video_button($url);
        if($button==='')return '<span class="legacy-video-unavailable"></span>';$source=site_video_source($url);$preview='';
        if(is_array($source)&&preg_match('~\Ahttps://www\.youtube-nocookie\.com/embed/([A-Za-z0-9_-]{11})\z~',$source[1],$video))$preview='<img src="https://i.ytimg.com/vi/'.site_escape($video[1]).'/hqdefault.jpg" alt="" loading="lazy">';
        return '<div class="legacy-video-card">'.$preview.$button.'</div>';
    },$html)??$html;
}

/** Replace old popup links with the native form, retaining each offer's subject. */
function legacy_ewc_snapshot_forms(string $html, array &$context): string
{
    $titles=[];preg_match_all('~<div\b[^>]*\bid=["\x27]?form_([0-9]+)["\x27]?[^>]*>\s*<form\b[^>]*>(.*?)</form>~is',$html,$forms,PREG_SET_ORDER);
    foreach($forms as $form){
        if(preg_match('~<input\b(?=[^>]*\bname=(?:["\x27]tith["\x27]|tith)(?:\s|>))[^>]*\bvalue=(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))[^>]*>~i',$form[2],$value))
            $titles[$form[1]]=html_entity_decode(($value[1]??'')?: (($value[2]??'')?:($value[3]??'')),ENT_QUOTES|ENT_HTML5,'UTF-8');
    }
    return preg_replace_callback('~<a\b[^>]*\bhref\s*=\s*(["\x27])\#form_([0-9]+)\1[^>]*>(.*?)</a>~is',static function($match)use($titles,&$context){
        $label=trim(html_entity_decode(strip_tags($match[3]),ENT_QUOTES|ENT_HTML5,'UTF-8'));if($label==='')return $match[0];
        $subject=trim((string)($titles[$match[2]]??''));return site_legacy_spec($subject!==''?$subject:$label,$context,$match[0],$label);
    },$html)??$html;
}

/** Keep old same-site page URLs and files on the migrated host when they exist. */
function legacy_ewc_localize_links(string $html, string $sourceHost, string $sourceRoot): string
{
    $host=strtolower(preg_replace('/\Awww\./i','',rtrim($sourceHost,'.')));
    if($host===''||!is_dir($sourceRoot))return $html;
    $partsHtml=preg_split('~(<(?:pre|code|script|style)\b[^>]*>.*?</(?:pre|code|script|style)\s*>)~is',$html,-1,PREG_SPLIT_DELIM_CAPTURE);
    if(!is_array($partsHtml))throw new RuntimeException('Cannot process legacy HTML');
    foreach($partsHtml as $index=>$part){if($index%2===1)continue;
    $partsHtml[$index]=preg_replace_callback('~\b(href|src)\s*=\s*(["\x27])(.*?)\2~is',static function($m)use($host,$sourceRoot){
        $url=html_entity_decode($m[3],ENT_QUOTES | ENT_HTML5,'UTF-8');$parts=parse_url($url);
        if(!is_array($parts)||empty($parts['host'])||empty($parts['scheme'])||!in_array(strtolower($parts['scheme']),['http','https'],true)
            ||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])
            ||strtolower(preg_replace('/\Awww\./i','',rtrim($parts['host'],'.')))!==$host)return $m[0];
        $path=$parts['path']??'/';if($path===''||$path[0]!=='/'||strpos($path,'\\')!==false||preg_match('~(?:\A|/)\.\.?(/|\z)|[\x00-\x1f]~',$path))return $m[0];
        $params=[];parse_str($parts['query']??'',$params);
        $legacyPage=$path==='/index.php'&&(isset($params['page'])||isset($params['pub'])||isset($params['pubid']));
        $file=false;if(!$legacyPage && !preg_match('/\.php[0-9]*\z/i',$path)){
            try{legacy_ewc_source_file($sourceRoot,ltrim(rawurldecode($path),'/'),33554432);$file=true;}catch(RuntimeException $error){}
        }
        if(!$legacyPage&&!$file&&!($path==='/'&&empty($parts['query'])))return $m[0];
        $local=$path.(isset($parts['query'])?'?'.$parts['query']:'').(isset($parts['fragment'])?'#'.$parts['fragment']:'');
        return $m[1].'='.$m[2].htmlspecialchars($local,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').$m[2];
    },$part);if($partsHtml[$index]===null)throw new RuntimeException('Cannot process legacy links');}
    return implode('',$partsHtml);
}

/** Decode legacy text without silently replacing invalid bytes. */
function legacy_ewc_utf8(string $text, string $encoding): string
{
    if (strpos($text, "\0") !== false) throw new RuntimeException('NUL in legacy data');
    $encoding = strtolower(trim($encoding));
    if (in_array($encoding, ['utf-8', 'utf8'], true)) {
        if (preg_match('//u', $text) !== 1) throw new RuntimeException('Invalid UTF-8 in legacy data');
        return $text;
    }
    if (!in_array($encoding, ['windows-1251', 'cp1251'], true) || !function_exists('iconv')) throw new RuntimeException('Unsupported legacy encoding');
    $converted = iconv('Windows-1251', 'UTF-8', $text);
    if ($converted === false) throw new RuntimeException('Invalid legacy encoding');
    return $converted;
}

/** Decode supported legacy shortcodes without executing their PHP components. */
function legacy_ewc_iblock_shortcode(string $value, array $snippets = [], ?string $defaultFactor = null): ?array
{
    $parts = explode('|', trim(strip_tags($value)));
    if (count($parts) !== 4) return null;
    $parts = array_map('trim', $parts);
    $originalParameter = $parts[0];
    if ($parts[2] === 'ib_default_unlim_calc' && $parts[0] === '' && $defaultFactor !== null) $parts[0] = trim($defaultFactor);
    if (preg_match('/\A\[([a-z][a-z0-9_-]{0,63})\]\z/i', $parts[0], $snippet)) {
        $name = strtolower($snippet[1]);
        if (!isset($snippets[$name]) || !is_string($snippets[$name])) return null;
        $parts[0] = trim(html_entity_decode(strip_tags($snippets[$name]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if (!preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $parts[1])
        || !in_array($parts[2], ['ib_default_unlim_calc','ib_default_unlim','ib_tabs','ib_site_numlist3','ib_site_specorder_div_img3','ib_owl_carousel','ib_chart'], true) || !in_array($parts[3], ['0','1'], true)) return null;
    if ($parts[2] === 'ib_default_unlim_calc' && (!preg_match('/\A(?:[0-9]{1,6})(?:[.,][0-9]{1,6})?\z/', $parts[0])
        || (float) str_replace(',', '.', $parts[0]) <= 0)) return null;
    if ($parts[2] === 'ib_tabs' && $parts[0] !== '' && !preg_match('/\A[0-9]{1,5}\z/', $parts[0])) return null;
    if ($parts[2] === 'ib_site_numlist3' && !preg_match('/\A[0-9]{1,3}\z/', $parts[0])) return null;
    if ($parts[2] === 'ib_site_specorder_div_img3' && $parts[0] !== '' && !preg_match('/\A[0-9]{1,4}\z/', $parts[0])) return null;
    if ($parts[2] === 'ib_owl_carousel' && !preg_match('/\A[0-9]{1,4}(?:_[0-9]{1,4}){0,3}\z/', $parts[0])) return null;
    if ($parts[2] === 'ib_chart' && $parts[0] !== '' && !preg_match('/\A[1-6]\z/', $parts[0])) return null;
    return ['parameter'=>$parts[0], 'original_parameter'=>$originalParameter, 'id'=>$parts[1], 'component'=>$parts[2], 'inline'=>$parts[3] === '1',
        'data'=>'iblocks/data/' . $parts[1] . '.txt', 'columns'=>'custom_iblocks_' . md5($parts[1]) . '.inc'];
}

/** Read a regular source file below the chosen root, without following symlinks. */
function legacy_ewc_source_file(string $root, string $relative, int $limit): string
{
    $root = realpath($root);
    if ($root === false || !is_dir($root) || $relative === '' || strpos($relative, "\0") !== false || preg_match('~(?:\A|[\\\\/])\.\.(?:[\\\\/]|\z)~', $relative) || preg_match('~\A(?:[\\\\/]|[A-Za-z]:)~', $relative)) throw new RuntimeException('Invalid legacy path');
    $parts = preg_split('~[\\\\/]+~', $relative);
    $path = $root;
    foreach ($parts as $part) {
        if ($part === '' || $part === '.') continue;
        $path .= DIRECTORY_SEPARATOR . $part;
        if (is_link($path)) throw new RuntimeException('Symbolic links are not allowed');
    }
    if (!is_file($path) || !is_readable($path) || filesize($path) > $limit) throw new RuntimeException('Legacy file unavailable or too large');
    $value = file_get_contents($path, false, null, 0, $limit + 1);
    if ($value === false || strlen($value) > $limit) throw new RuntimeException('Cannot read legacy file');
    return $value;
}

/** Extract the legacy ==title|metadata== header without injecting it into the body. */
function legacy_ewc_content_record(string $text): array
{
    $result = ['title'=>'', 'header'=>'', 'html'=>$text, 'metadata'=>[], 'tags'=>[]];
    if (!preg_match('/\A\s*==(.*?)==/s', $text, $match)
        && !preg_match('~\A\s*<(div|p)(?:\s[^>]*)?>\s*==(.*?)==~is', $text, $wrapped)) return $result;
    if (isset($wrapped)) $match=[$wrapped[0],$wrapped[2]];
    $header = $match[1];
    $title = explode('[', strip_tags($header), 2)[0];
    $title = trim(explode('|', $title, 2)[0]);
    $result['title'] = $title;
    $result['header'] = $header;
    preg_match_all('~\[([a-z][a-z0-9_-]*)\](.*?)\[/\1\]~is',$header,$matches,PREG_SET_ORDER);
    foreach($matches as $entry){$name=strtolower($entry[1]);$result['metadata'][$name][]=$entry[2];}
    $before=preg_split('/\[[a-z][a-z0-9_-]*\]/i',$header,2)[0];
    $parts=explode('|',strip_tags($before));array_shift($parts);
    foreach($parts as $part){$part=trim($part);if($part!=='')$result['tags'][]=$part;}
    $result['html'] = isset($wrapped)
        ? preg_replace('/==.*?==/s', '', $match[0], 1) . substr($text, strlen($match[0]))
        : substr($text, strlen($match[0]));
    return $result;
}

/** Map known legacy metadata while retaining every original tag for later review. */
function legacy_ewc_content_fields(array $record): array
{
    $fields=site_page_metadata_defaults();$warnings=[];
    $meta=is_array($record['metadata']??null)?$record['metadata']:[];
    $clean=static function($value): string {
        $text=trim(preg_replace('/[\x00-\x1f\x7f]+/u',' ',html_entity_decode(strip_tags((string)$value),ENT_QUOTES|ENT_HTML5,'UTF-8')));
        if(strlen($text)>1500){$text=substr($text,0,1500);while($text!==''&&preg_match('//u',$text)!==1)$text=substr($text,0,-1);}
        return $text;
    };
    $heading=$clean($record['title']??'');$seo=$clean($meta['title'][0]??'');
    $fields['Heading']=$heading;$fields['Title']=$seo!==''?$seo:$heading;
    $fields['Description']=$clean($meta['comm'][0]??'');$fields['Keywords']=$clean(implode(', ',$record['tags']??[]));
    $sort=trim((string)($meta['sort'][0]??''));if($sort!==''&&preg_match('/\A[0-9]{1,5}\z/',$sort))$fields['Order']=$sort;elseif($sort!=='')$warnings[]='invalid_sort';
    $sitemap=trim((string)($meta['sitemap'][0]??''));if($sitemap==='0'||$sitemap==='1')$fields['Sitemap']=$sitemap==='1'?'0':'1';elseif($sitemap!=='')$warnings[]='invalid_sitemap';
    $coord=trim((string)($meta['coord'][0]??($meta['coords'][0]??'')));
    if($coord!==''){
        $parts=explode(':',$coord);$lat=trim($parts[0]??'');$lng=trim($parts[1]??'');
        if(function_exists('site_map_coordinates')&&site_map_coordinates($lat,$lng)!==null){$fields['Lat']=$lat;$fields['Lng']=$lng;}
        else $warnings[]='invalid_coordinates';
        if(count($parts)>2)$warnings[]='extra_coordinate_fields_preserved';
    }
    return ['fields'=>$fields,'metadata'=>$meta,'tags'=>$record['tags']??[],'header'=>$record['header']??'','warnings'=>$warnings];
}

/** Identify old service pages and category text files before building a menu. */
function legacy_ewc_content_kind(string $id): array
{
    if(preg_match('/\Az_(item[0-9]+)\z/i',$id,$m))return ['kind'=>'product_text','product'=>strtolower($m[1])];
    if(preg_match('/\Az___(.+)\z/i',$id,$m))return ['kind'=>'category_extra','category'=>$m[1]];
    if(preg_match('/\A(?:z__|zz_)(.+)\z/i',$id,$m))return ['kind'=>'category_bottom','category'=>$m[1]];
    if(preg_match('/\Az_(.+)\z/i',$id,$m))return ['kind'=>'category_top','category'=>$m[1]];
    if(preg_match('/\A[xyz](?:[0-9]+)?\z/i',$id))return ['kind'=>'service','category'=>''];
    return ['kind'=>'page','category'=>''];
}

/** Build a readable new URL segment from a legacy page title. */
function legacy_ewc_title_slug(string $title): string
{
    $text=html_entity_decode(strip_tags($title),ENT_QUOTES | ENT_HTML5,'UTF-8');
    $letters=preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюяАБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY);
    $values=explode(' ','a b v g d e yo j z i y k l m n o p r s t u f h tz ch sh sch _ yi _ e u ya a b v g d e yo j z i y k l m n o p r s t u f h tz ch sh sch _ yi _ e u ya');
    $map=array_combine($letters,$values);foreach(['ъ','ь','Ъ','Ь'] as $sign)$map[$sign]='';
    $text=strtolower(strtr($text,$map));
    return trim(substr(trim(preg_replace('/[^a-z0-9]+/', '_', $text), '_'), 0, 100), '_');
}

/** Convert the old editor's code-example boxes into semantic preformatted text. */
function legacy_ewc_code_samples(string $html): string
{
    return preg_replace_callback('~<div\b(?=[^>]*\bclass\s*=\s*[\x27\x22][^\x27\x22]*\bround2\b)[^>]*>((?:(?!<div\b|</div\s*>).)*)</div\s*>~is',static function(array $m):string {
        $content=preg_replace('~<br\s*/?>~i',"\n",$m[1]);
        $content=html_entity_decode(strip_tags($content),ENT_QUOTES|ENT_HTML5,'UTF-8');
        if(strpos($content,'|')===false&&strpos($content,'$')===false&&strpos($content,'=>')===false)return $m[0];
        return '<pre class="legacy-code-sample"><code>'.htmlspecialchars(trim($content,"\r\n"),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</code></pre>';
    },$html) ?? $html;
}

/** Recover section nesting from old one-letter [url] targets, without following cycles. */
function legacy_ewc_section_hierarchy(array $records): array
{
    $sections=[];$parents=[];$links=[];$warnings=[];
    foreach($records as $id=>$record)if(is_string($id)&&preg_match('/\A[a-z]\z/i',$id)&&is_array($record))$sections[strtolower($id)]=true;
    ksort($records,SORT_NATURAL);
    foreach($records as $id=>$record){
        if(!is_string($id)||!is_array($record)||!preg_match('/\A([a-z])[0-9]+\z/i',$id,$m))continue;
        $parent=strtolower($m[1]);
        if(!isset($sections[$parent])||!preg_match('~\[url\]\s*([a-z])\s*\[/url\]~i',(string)($record['header']??''),$match))continue;
        $target=strtolower($match[1]);
        if(!isset($sections[$target])){$warnings[]=['id'=>$id,'reason'=>'missing_section'];continue;}
        $status='nested';
        if($target===$parent)$status='cycle';
        elseif(isset($parents[$target])&&$parents[$target]!==$parent)$status='multiple_parents';
        else {
            $ancestor=$parent;$visited=[];
            while(isset($parents[$ancestor])&&!isset($visited[$ancestor])){$visited[$ancestor]=true;$ancestor=$parents[$ancestor];}
            if($ancestor===$target)$status='cycle';
        }
        if($status==='nested')$parents[$target]=$parent;
        else $warnings[]=['id'=>$id,'reason'=>$status];
        $links[]=['id'=>$id,'parent'=>$parent,'target'=>$target,'title'=>(string)($record['title']??''),'status'=>$status];
    }
    return ['parents'=>$parents,'links'=>$links,'warnings'=>$warnings];
}

/** Read old menu order declarations as data; never execute raz.inc. */
function legacy_ewc_menu_order(string $text): array
{
    $result=[];
    preg_match_all('~\$raz\[([\x27\x22])([a-z][a-z0-9_]*)\1\]\s*=\s*([\x27\x22])([0-9]*)\3\s*;~i',$text,$matches,PREG_SET_ORDER);
    foreach($matches as $match)if($match[4]!=='')$result[strtolower($match[2])]=(int)$match[4];
    return $result;
}

/** Restore old section order and nested one-letter links, excluding service sections. */
function legacy_ewc_menu_structure(array $records, array $order, string $hidden = '', string $wikiRubric = ''): array
{
    $graph=legacy_ewc_section_hierarchy($records);$hidden=strtolower($hidden.'xyz'.$wikiRubric);
    $sections=[];foreach($records as $id=>$record)if(is_string($id)&&preg_match('/\A[a-z]\z/i',$id))$sections[strtolower($id)]=true;
    $byParent=[];
    foreach($graph['links'] as $link)$byParent[$link['parent']][$link['id']]=$link;
    $sort=static function(array &$items)use($order):void{
        usort($items,static function($a,$b)use($order){$oa=$order[$a['order_id']]??999999;$ob=$order[$b['order_id']]??999999;$byOrder=$oa<=>$ob;if($byOrder!==0)return $byOrder;if($oa!==999999)return strcmp($a['order_id'],$b['order_id']);return strcmp($a['label'],$b['label']);});
    };
    $build=function(string $id, string $label, array $seen)use(&$build,$records,$byParent,$sections,$hidden,$sort):array{
        $seen[$id]=true;$children=[];
        foreach($records as $childId=>$record){
            if(!preg_match('/\A'.preg_quote($id,'/').'[0-9]+\z/i',(string)$childId))continue;
            $link=$byParent[$id][$childId]??null;$title=trim((string)($record['title']??''));if($title==='')continue;
            if($link!==null){$target=$link['target'];if(strpos($hidden,$target)!==false)continue;
                if($link['status']==='nested'&&!isset($seen[$target]))$item=$build($target,$title,$seen);
                else $item=['id'=>$target,'label'=>$title,'children'=>[]];
            }else $item=['id'=>$childId,'label'=>$title,'children'=>[]];
            $item['order_id']=$childId;$children[]=$item;
        }
        $sort($children);return ['id'=>$id,'label'=>$label,'children'=>$children];
    };
    $roots=[];foreach(array_keys($sections) as $id){
        if(strpos($hidden,$id)!==false||isset($graph['parents'][$id]))continue;
        $title=trim((string)($records[$id]['title']??''));if($title==='')continue;
        $item=$build($id,$title,[]);$item['order_id']=$id;$roots[]=$item;
    }
    $sort($roots);return ['items'=>$roots,'warnings'=>$graph['warnings']];
}

/** Read a named block for migration preview, preserving source content. */
function legacy_ewc_content_block(string $root, string $id, string $encoding = 'windows-1251'): array
{
    if (!preg_match('/\A[a-z][0-9]{4}\z/i', $id)) throw new RuntimeException('Invalid legacy content ID');
    $raw = legacy_ewc_source_file($root, 'admin/db_rus/content/' . strtolower($id) . '.txt', 4194304);
    $text = preg_match('//u', $raw) === 1 ? $raw : legacy_ewc_utf8($raw, $encoding);
    return legacy_ewc_content_record($text);
}

/** Inspect old content blocks; this does not change source or destination files. */
function legacy_ewc_content_blocks_preview(string $root, string $encoding = 'windows-1251'): array
{
    $base = realpath($root);
    if ($base === false) throw new RuntimeException('Legacy source unavailable');
    $folder = $base;
    foreach (['admin', 'db_rus', 'content'] as $part) {
        $folder .= DIRECTORY_SEPARATOR . $part;
        if (is_link($folder)) throw new RuntimeException('Symbolic links are not allowed');
    }
    if (!is_dir($folder) || !is_readable($folder)) throw new RuntimeException('Legacy content directory unavailable');
    $files = scandir($folder);
    if (!is_array($files)) throw new RuntimeException('Cannot list legacy content');
    $blocks = []; $warnings = [];
    foreach ($files as $file) {
        if (!preg_match('/\A([a-z][0-9]{4})\.txt\z/', $file, $match)) continue;
        try { $blocks[$match[1]] = legacy_ewc_content_block($base, $match[1], $encoding); }
        catch (RuntimeException $error) { $warnings[] = ['id'=>$match[1], 'reason'=>'unreadable']; }
        if (count($blocks) + count($warnings) > 100000) throw new RuntimeException('Legacy content limit exceeded');
    }
    return ['blocks'=>$blocks, 'warnings'=>$warnings];
}

/** Home blocks are content placements, not public pages or new shortcodes. */
function legacy_ewc_home_blocks(array $blocks): array
{
    $result=[];
    foreach(['x0001','x0002','x0003'] as $order=>$id){
        if(!isset($blocks[$id])||!is_array($blocks[$id]))continue;
        $result[]=['source'=>$id,'order'=>$order+1,'html'=>(string)($blocks[$id]['html']??'')];
    }
    return $result;
}

/** Preserve product-specific text until its legacy item ID is mapped unambiguously. */
function legacy_ewc_product_texts(string $root, string $encoding='windows-1251'): array
{
    $folder=rtrim($root,'/\\').'/admin/db_rus/content';$texts=[];
    if(!is_dir($folder))return $texts;
    if(is_link($folder))throw new RuntimeException('Symbolic links are not allowed');
    foreach(glob($folder.'/z_item*.txt') as $file){
        $name=basename($file);if(!preg_match('/\Az_(item[0-9]+)\.txt\z/i',$name,$match))continue;
        $bytes=legacy_ewc_source_file($root,'admin/db_rus/content/'.$name,4194304);
        $text=preg_match('//u',$bytes)===1?$bytes:legacy_ewc_utf8($bytes,$encoding);
        $texts[strtolower($match[1])]=legacy_ewc_content_record($text);
    }
    return $texts;
}

/** Prepare category text placements only where the old category ID is mapped unambiguously. */
function legacy_ewc_category_texts(string $root, array $categoryMap, string $encoding = 'windows-1251'): array
{
    $base=realpath($root);if($base===false)throw new RuntimeException('Legacy source unavailable');
    $folder=$base.'/admin/db_rus/content';if(!is_dir($folder)||is_link($folder))throw new RuntimeException('Legacy content directory unavailable');
    $blocks=[];$warnings=[];$source=[];
    foreach(glob($folder.'/z*.txt') as $file){
        $id=pathinfo($file,PATHINFO_FILENAME);$kind=legacy_ewc_content_kind($id);
        if(!in_array($kind['kind'],['category_top','category_bottom','category_extra'],true))continue;
        if(is_link($file)){$warnings[]=['source'=>$id,'reason'=>'symlink'];continue;}
        $oldId=$kind['category'];$target=($oldId==='0'||$oldId==='0000')?'_root':($categoryMap[$oldId]??'');
        if($kind['kind']==='category_extra'||!is_string($target)||$target===''){$warnings[]=['source'=>$id,'reason'=>'unmapped_category'];continue;}
        $position=$kind['kind']==='category_top'?'top':'bottom';
        if(isset($blocks[$target][$position])){$warnings[]=['source'=>$id,'reason'=>'duplicate_placement'];continue;}
        $raw=legacy_ewc_source_file($base,'admin/db_rus/content/'.$id.'.txt',4194304);
        if(preg_match('//u',$raw)!==1)$raw=legacy_ewc_utf8($raw,$encoding);
        $record=legacy_ewc_content_record($raw);
        if(strlen($record['html'])>32768 || preg_match('/<\?(?:php|=)?/i',$record['html'])){$warnings[]=['source'=>$id,'reason'=>'content_requires_review'];continue;}
        $blocks[$target][$position]=$record['html'];$source[$target][$position]=$id;
    }
    return ['blocks'=>$blocks,'sources'=>$source,'warnings'=>$warnings];
}

/** Parse source rows without executing HTML or importing anything. */
function legacy_ewc_rows(string $contents): array
{
    $rows = [];
    foreach (preg_split('/\r\n|\n|\r/', $contents) as $line) {
        if (trim($line) === '') continue;
        $rows[] = explode('|', $line);
        if (count($rows) > 250000) throw new RuntimeException('Legacy row limit exceeded');
    }
    return $rows;
}

/** Convert old X|series|value|colour|enabled rows to a native editable block. */
function legacy_ewc_chart_to_iblock(string $contents): array
{
    if(preg_match('//u',$contents)!==1)$contents=legacy_ewc_utf8($contents,'windows-1251');
    $categories=[];$series=[];$points=[];$duplicates=[];
    foreach(legacy_ewc_rows($contents) as $row){
        $x=trim((string)($row[0]??''));$name=trim((string)($row[1]??''));$value=str_replace(',','.',trim((string)($row[2]??'')));
        $color=trim((string)($row[3]??''));$active=trim((string)($row[4]??''));
        if(preg_match('/\A#([0-9a-f])([0-9a-f])([0-9a-f])\z/i',$color,$short))$color='#'.$short[1].$short[1].$short[2].$short[2].$short[3].$short[3];
        if($x===''||$name===''||!is_numeric($value)||!is_finite((float)$value)||!in_array($active,['0','1'],true)||($color!==''&&!preg_match('/\A#[0-9a-f]{6}\z/i',$color)))throw new RuntimeException('Legacy chart row requires review');
        if(!isset($series[$name]))$series[$name]='s'.(count($series)+1);
        if(!isset($categories[$x]))$categories[$x]=count($categories);
        if(isset($points[$x][$name]))$duplicates[$x][]=array_merge([$name],$points[$x][$name]);
        $points[$x][$name]=[$value,$color,$active];
    }
    if(!$categories||!$series||count($series)>8)throw new RuntimeException('Legacy chart series require review');
    $columns=[['key'=>'label','label'=>'X','type'=>'text']];
    foreach($series as $name=>$key){$columns[]=['key'=>$key,'label'=>$name,'type'=>'number'];$columns[]=['key'=>'chart_color_'.$key,'label'=>$name.' — цвет','type'=>'color'];$columns[]=['key'=>'chart_active_'.$key,'label'=>$name.' — включено','type'=>'bool'];}
    if($duplicates)$columns[]=['key'=>'legacy_duplicate_points','label'=>'Исходные повторяющиеся точки','type'=>'hidden'];
    $rows=[];foreach($categories as $x=>$unused){$row=[$x];foreach($series as $name=>$key){$point=$points[$x][$name]??['0','','1'];array_push($row,...$point);}if($duplicates)$row[]=isset($duplicates[$x])?json_encode($duplicates[$x],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):'';$rows[]=$row;}
    return ['columns'=>$columns,'rows'=>$rows];
}

/** Old circular charts sum each series across all X labels. */
function legacy_ewc_chart_pie_iblock(array $block): array
{
    $columns=[['key'=>'label','label'=>'Ряд','type'=>'text'],['key'=>'value','label'=>'Значение','type'=>'number'],['key'=>'chart_color_value','label'=>'Цвет','type'=>'color'],['key'=>'legacy_original_points','label'=>'Исходные точки','type'=>'hidden']];$rows=[];
    foreach($block['columns'] as $position=>$column){if(($column['type']??'')!=='number')continue;
        $sum=0;$color='';$original=[];foreach($block['rows'] as $row){$value=(string)($row[$position]??'');$enabled=(string)($row[$position+2]??'');$pointColor=(string)($row[$position+1]??'');
            if($value==='')continue;$original[]=[$row[0]??'',$value,$pointColor,$enabled];if($enabled==='0')continue;$sum+=(float)$value;if($color==='')$color=$pointColor;}
        if($sum<0)throw new RuntimeException('Legacy circular chart requires review');
        $rows[]=[$column['label'],(string)$sum,$color,json_encode($original,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
    }
    return ['columns'=>$columns,'rows'=>$rows];
}

/** Adapt the old ib_chart column layout to the same editable chart block. */
function legacy_ewc_iblock_chart_to_native(array $legacy): array
{
    $columns=$legacy['columns']??[];$lines=[];if(count($columns)<2)throw new RuntimeException('Legacy chart columns missing');
    foreach($legacy['rows']??[] as $row){$x=trim((string)($row[1]??''));$value=trim((string)($row[2]??''));
        $series=count($columns)>=3?trim((string)($row[3]??'')):trim((string)($columns[1][0]??''));
        $enabled=trim((string)($row[count($columns)+1]??'1'));if($series==='')$series='Значение';
        $lines[]=implode('|',[$x,$series,$value,'#'.substr(md5($series),0,6),$enabled]);
    }
    return legacy_ewc_chart_to_iblock(implode("\n",$lines));
}

/** Compatibility fallback; migration normally replaces this with a native infoblock. */
function site_legacy_chart_render(int $type,string $id,bool $iblock,string $original): string
{
    $types=[1=>'line',2=>'bar',3=>'radar',4=>'pie',5=>'doughnut',6=>'stacked'];
    if(!isset($types[$type])||!preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/',$id))return $original;
    try{
        if($iblock){$spec=['id'=>$id];$legacy=legacy_ewc_iblock_load(SITE_ROOT,$spec,'1','rus','windows-1251');
            $block=legacy_ewc_iblock_chart_to_native($legacy);
        }else $block=legacy_ewc_chart_to_iblock(legacy_ewc_source_file(SITE_ROOT,'chart/'.$id.'.txt',524288));
        if(in_array($type,[4,5],true))$block=legacy_ewc_chart_pie_iblock($block);
        $options=['type'=>$types[$type],'labels'=>'label'];$config=site_iblock_chart_config($block,$options);
    }catch(RuntimeException $error){return $original;}
    if(!$config)return $original;$json=json_encode($config,JSON_INVALID_UTF8_SUBSTITUTE|JSON_HEX_TAG);
    if(!is_string($json))return $original;
    $html='<figure class="iblock-chart" data-iblock-chart="'.site_escape($json).'"><div class="iblock-chart-canvas" hidden><canvas role="img" aria-label="График"></canvas></div><details open><summary>Таблица данных</summary><table><tbody>';
    foreach($block['rows'] as $row){$html.='<tr>';foreach($row as $value)$html.='<td>'.site_escape($value).'</td>';$html.='</tr>';}
    return $html.'</tbody></table></details></figure>';
}

/** Load the two data files used by a supported old infoblock, without PHP execution. */
function legacy_ewc_iblock_load(string $root, array $shortcode, string $template, string $language, string $encoding): array
{
    if (!preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $template) || !preg_match('/\A[a-zA-Z0-9_-]{1,16}\z/', $language)
        || !preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', (string) ($shortcode['id'] ?? ''))) throw new RuntimeException('Invalid legacy infoblock settings');
    $id = $shortcode['id'];
    $base = 'iblocks/data/' . $id . '.txt';
    $settings = 'templates/' . $template . '/' . $language . '/custom_iblocks_' . md5($id) . '.inc';
    // Older installations used automatic detection; migrated sites record the
    // actual encoding so valid-looking UTF-8 byte sequences are not misread.
    $declared = '';
    if (realpath($root) === realpath(SITE_ROOT) && function_exists('site_read_record')) {
        try { $compat = site_read_record(SITE_ROOT . '/admin/.legacy-compat.php', 32768); $declared = (string)($compat['iblock_encoding'] ?? ''); }
        catch (RuntimeException $error) { $declared = ''; }
    }
    $decode = static function (string $bytes) use ($encoding, $declared): string {
        if (in_array($declared, ['windows-1251', 'utf-8'], true)) return legacy_ewc_utf8($bytes, $declared);
        return preg_match('//u', $bytes) === 1 ? $bytes : legacy_ewc_utf8($bytes, $encoding);
    };
    $data = $decode(legacy_ewc_source_file($root, $base, 25165824));
    $columns = $decode(legacy_ewc_source_file($root, $settings, 524288));
    return ['columns'=>legacy_ewc_rows($columns), 'rows'=>legacy_ewc_rows($data)];
}

/** Map only types whose meaning is shared; retain the original type for rendering. */
function legacy_ewc_native_column_type(string $type): ?string
{
    $aliases = ['' => 'text', 'text' => 'text', 'price' => 'price'];
    $type = strtolower(trim($type));
    return $aliases[$type] ?? null;
}

/** Legacy calc rounds comma-decimal prices to tenths, other prices to tens. */
function legacy_ewc_calculated_price(string $value, string $factor): ?float
{
    $value = trim($value);
    if (!preg_match('/\A[0-9]{1,9}(?:,[0-9]{1,6})?\z/', $value)
        || !preg_match('/\A[0-9]{1,6}(?:[.,][0-9]{1,6})?\z/', $factor)) return null;
    $price = (float) str_replace(',', '.', $value);
    $coefficient = (float) str_replace(',', '.', $factor);
    if ($coefficient <= 0) return null;
    return strpos($value, ',') !== false ? round($price * $coefficient * 10) / 10 : round($price * $coefficient / 10) * 10;
}

/** Render legacy gallery files in place, without executing legacy code. */
function site_legacy_gallery(string $argument, string $base, string $original, bool $carousel = true): string
{
    $path = trim($argument, " \t\r\n/");
    if (!preg_match('~\Agallery(?:/[a-z0-9_-]+)+\z~i', $path)) return $original;
    $folder = SITE_ROOT;
    foreach (explode('/', $path) as $part) {
        $folder .= '/' . $part;
        if (is_link($folder)) return $original;
    }
    if (!is_dir($folder) || !is_readable($folder)) return $original;
    $files = @scandir($folder);
    if (!is_array($files)) return $original;
    $images = []; $downloads = [];
    foreach ($files as $file) {
        if ($file === '' || $file[0] === '.' || is_link($folder . '/' . $file) || !is_file($folder . '/' . $file)) continue;
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $url = site_url($base, implode('/', array_map('rawurlencode', explode('/', $path))) . '/' . rawurlencode($file));
        if (in_array($ext, site_component_asset_extensions('gal'), true)) {
            $images[] = ['url'=>$url, 'alt'=>pathinfo($file, PATHINFO_FILENAME), 'name'=>$file];
        } elseif (!preg_match('/\A(?:php[0-9]*|phtml|phar|cgi|pl|asp|aspx|jsp|sh)\z/i', $ext)) {
            $downloads[] = ['url'=>$url, 'name'=>$file, 'extension'=>$ext, 'size'=>filesize($folder . '/' . $file)];
        }
    }
    if (!$images && !$downloads) return $original;
    ob_start();
    if ($images) { $options = site_component_options($carousel ? 'gal' : 'fotos', ''); require site_template_file('components/gallery.php'); }
    if ($downloads) {
        echo '<div class="legacy-gallery-files">';
        foreach ($downloads as $file) {
            $icon = in_array($file['extension'], ['zip','rar','7z','tar','gz'], true) ? 'file-zipper'
                : ($file['extension'] === 'pdf' ? 'file-pdf' : (in_array($file['extension'], ['mp3','wav','ogg'], true) ? 'file-audio' : 'file'));
            echo '<a class="legacy-gallery-file" href="' . site_escape($file['url']) . '"><i class="fa-solid fa-' . $icon . '" aria-hidden="true"></i><span>' . site_escape($file['name']) . '</span>';
            if (is_int($file['size']) && $file['size'] > 0) {
                $size = $file['size'] < 1024 ? $file['size'] . ' B'
                    : ($file['size'] < 1048576 ? number_format($file['size'] / 1024, 1, '.', ' ') . ' KiB'
                        : number_format($file['size'] / 1048576, 2, '.', ' ') . ' MiB');
                echo '<small>' . site_escape($size) . '</small>';
            }
            echo '</a>';
        }
        echo '</div>';
    }
    return (string) ob_get_clean();
}

/** Preserve legacy header line breaks and small text after escaping the label. */
function legacy_ewc_format_price_heading(string $label): string
{
    return preg_replace(
        ['~&lt;small\s*&gt;~i', '~&lt;/small\s*&gt;~i', '~&lt;br\s*/?\s*&gt;~i'],
        ['<small>', '</small>', '<br>'],
        site_escape($label)
    );
}

/** Display the old production-time markers after escaping the row text. */
function legacy_ewc_format_production_days(string $value): string
{
    $escaped = site_escape($value);
    return preg_replace_callback('/(?:\[\+([1-9]|[1-4][0-9]|50)\]|\(\+([1-9]|[1-4][0-9]|50)\))/', static function (array $match): string {
        $days = (int) ($match[1] !== '' ? $match[1] : $match[2]);
        return '<span class="legacy-production-days badge" data-production-days="' . $days . '" title="+' . $days . ' рабочих дней к сроку">+' . $days . '</span>';
    }, $escaped) ?? $escaped;
}

function legacy_ewc_price_is_handle_or_knocker(string $label): bool
{
    $name = trim(strip_tags(html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    return preg_match(
        '/\A(?:комплект\s+ручек|(?:дверн\p{L}+\s+|нажимн\p{L}+\s+|входн\p{L}+\s+)?ручк[аи]|дверн\p{L}+\s+(?:кольц[оа]|молоток)|кольц[оа][\s-]+(?:дверн\p{L}+|стучалк[аи]))\b/iu',
        $name
    ) === 1;
}

/** Prepare price-table values without trusting source markup as code. */
function legacy_ewc_price_table(array $block, string $factor, bool $calculate = true): array
{
    $columns = []; $warnings = []; $special = [];
    $hidden = ['hidden','hprice','sort','url','layer','thumb','hidcheckbox','bg'];
    if ($calculate) $hidden[] = 'image';
    foreach ($block['columns'] as $index => $column) {
        $type = strtolower(trim($column[1] ?? ''));
        if (!in_array($type, ['', 'text', 'price', 'hprice', 'edizm', 'checkbox', 'checkboxdate', 'checkboxuser', 'color', 'layer', 'thumb', 'image', 'hidden', 'hidcheckbox', 'sort', 'url', 'bg', 'date'], true) && !(!$calculate && $type === '1c')) {
            $warnings[] = ['column'=>$index + 1, 'reason'=>'unsupported_column_type'];
        }
        if (in_array($type, ['url','layer','thumb','image','bg','sort'], true) && ($calculate || $type !== 'image')) $special[$type] = $index + 1;
        if (!in_array($type, $hidden, true)) $columns[] = ['offset'=>$index + 1, 'label'=>trim($column[0] ?? ''), 'type'=>$type,
            'native_type'=>legacy_ewc_native_column_type($type)];
    }
    $rows = []; $metadata = [];
    foreach ($block['rows'] as $index => $row) {
        $activeIndex = count($block['columns']) + 1;
        if (isset($row[$activeIndex]) && trim($row[$activeIndex]) === '0') continue;
        $cells = []; $unitMarkers = [];
        foreach ($columns as $column) {
            $value = trim((string) ($row[$column['offset']] ?? ''));
            if (!$calculate && $column['type'] === 'image' && $value !== '') {
                if (preg_match('~<img\b[^>]*\bsrc\s*=\s*(["\x27])([^"\x27]+)\1~i', $value, $match)) $value = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (site_map_url($value) === '') $warnings[] = ['row'=>$index + 1, 'column'=>$column['offset'], 'reason'=>'unsafe_image'];
            }
            if ($column['type'] === 'edizm' && preg_match('/\A(\S+)\s+(o\S+)(?:\s.*)?\z/u', $value, $unit)) {
                $value = $unit[1];
                $unitMarkers[count($cells)] = $unit[2];
            }
            if ($column['type'] === 'price' && $value !== '' && $value !== '0') {
                $calculated = $calculate ? legacy_ewc_calculated_price($value, $factor) : (is_numeric($value) ? round((float) $value, 2) : null);
                if ($calculated === null) {
                    if (!preg_match('/\A(?:бесплатно|\+\s*\d+(?:[.,]\d+)?\s*%\s*\*?)\z/ui', $value)) $warnings[] = ['row'=>$index + 1, 'column'=>$column['offset'], 'reason'=>'non_numeric_price'];
                } else { $value = (string) $calculated; }
            }
            $cells[] = $value;
        }
        $rows[] = $cells;
        $details = [];
        $details['unit_markers'] = $unitMarkers;
        $identity = preg_split('/\s+/', trim((string) ($row[0] ?? '')), 2);
        $details['row_id'] = $identity[0] ?? '';
        $details['row_link'] = '';
        if (!empty($identity[1])) {
            $candidate = trim($identity[1]);
            if (site_map_url($candidate) !== '') {
                $fragment = '';
                if (strpos($candidate, '#') !== false) list($candidate, $fragment) = explode('#', $candidate, 2);
                $candidate .= strpos($candidate, '?') === false ? '?mpol=2' : (substr($candidate, -1) === '?' || substr($candidate, -1) === '&' ? 'mpol=2' : '&mpol=2');
                $details['row_link'] = $candidate . ($fragment !== '' ? '#' . $fragment : '');
            } else { $warnings[] = ['row'=>$index + 1, 'reason'=>'unsafe_row_link']; }
        }
        foreach ($special as $type => $offset) $details[$type] = trim((string) ($row[$offset] ?? ''));
        foreach (['url','thumb','image'] as $type) {
            if (!empty($details[$type]) && site_map_url($details[$type]) === '') { $warnings[] = ['row'=>$index + 1, 'reason'=>'unsafe_' . $type]; $details[$type] = ''; }
        }
        $metadata[] = $details;
    }
    if (isset($special['sort'])) {
        $order = array_keys($rows);
        usort($order, static function (int $a, int $b) use ($metadata): int {
            $comparison = strnatcasecmp($metadata[$a]['sort'] ?? '', $metadata[$b]['sort'] ?? '');
            return $comparison !== 0 ? $comparison : $a <=> $b;
        });
        $sortedRows = []; $sortedMetadata = [];
        foreach ($order as $position) { $sortedRows[] = $rows[$position]; $sortedMetadata[] = $metadata[$position]; }
        $rows = $sortedRows; $metadata = $sortedMetadata;
    }
    return ['columns'=>$columns, 'rows'=>$rows, 'metadata'=>$metadata, 'warnings'=>$warnings];
}

/** Prepare tabs with local text targets; unsupported targets remain explicit. */
function legacy_ewc_tabs_prepare(array $block): array
{
    $tabs = []; $warnings = [];
    foreach ($block['rows'] as $index => $row) {
        $label = trim($row[1] ?? '');
        if ($label === '') continue;
        $target = trim($row[2] ?? '');
        if ($target !== '' && !preg_match('~\A/public/(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.txt\z~i', $target)) {
            $warnings[] = ['row'=>$index + 1, 'reason'=>'unsupported_target'];
        }
        $tabs[] = ['label'=>$label, 'target'=>$target, 'class'=>trim($row[3] ?? ''),
            'icon'=>trim($row[4] ?? ''), 'color'=>trim($row[5] ?? '')];
    }
    return ['tabs'=>$tabs, 'warnings'=>$warnings];
}

/** Render the supported inline price table without loading legacy PHP files. */
function site_legacy_iblock_render(string $argument, array $snippets, array &$context, string $original): string
{
    $defaultFactor = null;try{$compat=site_read_record(SITE_ROOT.'/admin/.legacy-compat.php',32768);}catch(RuntimeException $error){$compat=[];}
    if (preg_match('/\A\s*\|/', $argument)) {
        try {
            $value=$compat['price_coefficient']??'';
            if(is_string($value)&&preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/',$value))$defaultFactor=$value;
            if($defaultFactor===null){$settings = legacy_ewc_source_file(SITE_ROOT, 'templates/1/rus/vars.txt', 1048576);
                if (preg_match('/^\s*\$koefpr1\s*=\s*[\x27\x22]?([0-9]+(?:\.[0-9]+)?)[\x27\x22]?\s*;/m', $settings, $factor)) $defaultFactor = $factor[1];}
        } catch (RuntimeException $error) { /* An undefined coefficient must not silently change prices. */ }
    }
    $spec = legacy_ewc_iblock_shortcode($argument, $snippets, $defaultFactor);
    if ($spec === null) return $original;
    if ($spec['component'] === 'ib_tabs') return site_legacy_iblock_tabs($spec, $snippets, $context, $original);
    if ($spec['component'] === 'ib_chart') return site_legacy_chart_render((int)($spec['parameter']?:1),$spec['id'],true,$original);
    if ($spec['component'] === 'ib_site_specorder_div_img3') {
        try { $block = legacy_ewc_iblock_load(SITE_ROOT, $spec, '1', 'rus', 'windows-1251'); }
        catch (RuntimeException $error) { return $original; }
        $cards = [];
        foreach ($block['rows'] as $row) {
            if (trim((string)($row[8] ?? '')) !== '1') continue;
            $image = trim((string)($row[2] ?? '')); $title = trim(strip_tags((string)($row[3] ?? '')));
            $description = trim(strip_tags((string)($row[4] ?? ''))); $url = trim((string)($row[6] ?? ''));
            $label = trim(strip_tags((string)($row[7] ?? ''))); $media = '';
            if ($image !== '') {
                if (preg_match('/\Afa\s+fa-[a-z0-9-]+(?:\s+fa-[a-z0-9-]+)*\z/i', $image)) $media = '<i class="'.site_escape($image).'" aria-hidden="true"></i>';
                else {
                    if (preg_match('~<img\b[^>]*\bsrc\s*=\s*(["\x27])([^"\x27]+)\1~i', $image, $match)) $image = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (site_map_url($image) === '') return $original;
                    $media = '<img src="'.site_escape($image).'" alt="" loading="lazy">';
                }
            }
            if ($url !== '' && site_map_url($url) === '' && !preg_match('~\A[a-z0-9_-]+(?:/[a-z0-9_.-]+)*/?\z~i', $url)) return $original;
            $style = ''; foreach (['background-color'=>1, 'color'=>5] as $property=>$index) {
                $color = trim((string)($row[$index] ?? ''));
                if (preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $color)) $style .= $property.':'.$color.';';
            }
            $body = '<div class="legacy-specorder-media">'.$media.'</div>'.($title !== '' ? '<strong>'.site_escape($title).'</strong>' : '').($description !== '' ? '<p>'.nl2br(site_escape(str_replace(';', ";\n", $description))).'</p>' : '');
            if ($url !== '') $body = '<a class="legacy-specorder-link" href="'.site_escape($url).'">'.$body.'</a>';
            if ($label !== '') {
                if ($url !== '') $body .= '<a class="legacy-specorder-button" href="'.site_escape($url).'">'.site_escape($label).'</a>';
                elseif ($title !== '') $body .= site_legacy_spec($title, $context, '', $label);
            }
            $cards[] = '<article class="legacy-specorder-card"'.($style !== '' ? ' style="'.$style.'"' : '').'>'.$body.'</article>';
        }
        return '<div class="legacy-specorder-grid">'.implode('', $cards).'</div>';
    }
    if ($spec['component'] === 'ib_owl_carousel') {
        try { $block=legacy_ewc_iblock_load(SITE_ROOT,$spec,'1','rus','windows-1251'); }
        catch (RuntimeException $error) { return $original; }
        $cards=[];
        foreach($block['rows'] as $row){
            if(trim((string)($row[7]??''))!=='1')continue;
            $source=trim((string)($row[2]??''));$title=trim(strip_tags((string)($row[3]??'')));$description=trim(strip_tags((string)($row[4]??'')));
            $media='';if($source!==''){
                if(preg_match('/\Afa\s+fa-[a-z0-9-]+(?:\s+fa-[a-z0-9-]+)*\z/i',$source))$media='<i class="'.site_escape($source).'" aria-hidden="true"></i>';
                else {if(preg_match('~<img\b[^>]*\bsrc\s*=\s*(["\x27])([^"\x27]+)\1~i',$source,$match))$source=html_entity_decode($match[2],ENT_QUOTES|ENT_HTML5,'UTF-8');
                    if(site_map_url($source)==='')return $original;$media='<img src="'.site_escape($source).'" alt="" loading="lazy">';}
            }
            $url=trim((string)($row[6]??''));
            if($url!==''&&site_map_url($url)===''&&!preg_match('~\A[a-z0-9_-]+(?:/[a-z0-9_.-]+)*/?\z~i',$url))return $original;
            $bg=trim((string)($row[1]??''));$fg=trim((string)($row[5]??''));$style='';
            if(preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i',$bg))$style.='background-color:'.$bg.';';
            if(preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i',$fg))$style.='color:'.$fg.';';
            $body=$media.'<strong>'.site_escape($title).'</strong><span>'.site_escape($description).'</span>';
            $element=$url!==''?'a':'div';$cards[]='<'.$element.' class="legacy-owl-card"'.($url!==''?' href="'.site_escape($url).'"':'').($style!==''?' style="'.$style.'"':'').'>'.$body.'</'.$element.'>';
        }
        return '<div class="legacy-owl-frame"><div class="legacy-owl-carousel" aria-label="Карусель" tabindex="0">'.implode('',$cards).'</div></div>';
    }
    if ($spec['component'] === 'ib_site_numlist3') {
        try { $block=legacy_ewc_iblock_load(SITE_ROOT,$spec,'1','rus','windows-1251'); }
        catch (RuntimeException $error) { return $original; }
        $size=max(1,min(300,(int)$spec['parameter']));$items=[];
        foreach($block['rows'] as $row){
            if(trim((string)($row[11]??''))!=='1')continue;
            $source=trim((string)($row[2]??''));if($source==='')continue;
            $label=site_escape(trim((string)($row[3]??'')));$color=trim((string)($row[5]??''));
            $colorStyle=preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i',$color)?';color:'.$color:'';
            if(preg_match('/\Afa\s+fa-[a-z0-9-]+(?:\s+fa-[a-z0-9-]+)*\z/i',$source)){
                $source=strtr($source,['fa-hdd-o'=>'fa-hard-drive','fa-clock-o'=>'fa-clock']);
                $item='<i class="'.site_escape($source).'" aria-hidden="true" style="font-size:'.$size.'px'.$colorStyle.'"></i>';
            }else{
                if(preg_match('~<img\b[^>]*\bsrc\s*=\s*(["\x27])([^"\x27]+)\1~i',$source,$match))$source=html_entity_decode($match[2],ENT_QUOTES|ENT_HTML5,'UTF-8');
                if(site_map_url($source)==='')return $original;
                $item='<img src="'.site_escape($source).'" alt="'.$label.'" loading="lazy" style="width:'.$size.'px;height:'.$size.'px;object-fit:contain">';
            }
            $items[]='<span class="legacy-numlist-item" title="'.$label.'">'.$item.'</span>';
        }
        return '<div class="legacy-numlist">'.implode(' ',$items).'</div>';
    }
    if (!in_array($spec['component'], ['ib_default_unlim_calc','ib_default_unlim'], true)) return $original;
    try {
        $block = legacy_ewc_iblock_load(SITE_ROOT, $spec, '1', 'rus', 'windows-1251');
        $table = legacy_ewc_price_table($block, $spec['parameter'], $spec['component'] === 'ib_default_unlim_calc');
    } catch (RuntimeException $error) { return $original; }
    foreach ($table['warnings'] as $warning) {
        if (!in_array($warning['reason'], ['non_numeric_price', 'unsafe_thumb'], true)) {
            return $original;
        }
    }
    $priceSettings = site_settings();
    $handlesOnly = !empty($priceSettings['legacyEwcHandleLinksOnly']);
    $categoryKeepsLinks = legacy_ewc_price_is_handle_or_knocker($table['columns'][0]['label'] ?? '');
    $striped = !empty($priceSettings['legacyEwcStripedPriceRows']) ? ' legacy-price-striped' : '';
    $photoLabels = require SITE_ROOT . '/app/help-portfolio.php';
    $language = site_public_language($context['base'] ?? '', '');
    $closePhoto = ($photoLabels[$language] ?? $photoLabels['en'])[7];
    $html = '<div class="legacy-price-wrap" tabindex="0" data-kt-collection data-photo-close="' . site_escape($closePhoto)
        . '"><table class="legacy-price-table' . $striped . '"><thead><tr>';
    foreach ($table['columns'] as $column) $html .= '<th scope="col" class="legacy-price-' . site_escape($column['type']) . '">' . legacy_ewc_format_price_heading($column['label']) . '</th>';
    $html .= '</tr></thead><tbody>';
    foreach ($table['rows'] as $rowNumber => $row) {
        $meta = $table['metadata'][$rowNumber] ?? [];
        $showLinks = !$handlesOnly || $categoryKeepsLinks || legacy_ewc_price_is_handle_or_knocker($row[0] ?? '');
        $bg = $meta['bg'] ?? '';
        $html .= '<tr' . (preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $bg) ? ' style="background:' . site_escape($bg) . '"' : '') . '>';
        foreach ($row as $index => $value) {
            $type = $table['columns'][$index]['type'];
            $cell = $index === 0 ? legacy_ewc_format_production_days($value) : site_escape($value);
            if ($type === 'image') $cell = $value === '' ? '' : '<img src="' . site_escape($value) . '" alt="" loading="lazy">';
            if ($index === 0 && !empty($meta['unit_markers'])) {
                $warning = '<span aria-hidden="true">&#9888;</span>';
                $markerBase=$compat['unit_marker_url']??'';
                if ($showLinks && (string) ($_GET['mpol'] ?? '') !== '6' && is_string($markerBase) && preg_match('~\Ahttps://[a-z0-9.-]+/index\.php\?pub=\z~i',$markerBase)) {
                    $url = $markerBase . rawurlencode((string) end($meta['unit_markers'])) . '&mpol=1';
                    $warning = '<a href="' . site_escape($url) . '" target="_blank" rel="noopener noreferrer" data-legacy-price-frame aria-label="Дополнительная информация">' . $warning . '</a>';
                }
            }
            if ($type === 'checkbox') $cell = is_numeric($value) && (float) $value != 0 ? '&#10003;' : '';
            if ($type === 'checkboxdate' || $type === 'checkboxuser') {
                $parts = preg_split('/\s+/', $value, 2); $stamp = $parts[0] ?? '';
                $cell = ctype_digit($stamp) && (int) $stamp > 0 ? '&#10003; <small>' . site_escape(date('d-m-Y', (int) $stamp)) . '</small>' : '';
                if ($type === 'checkboxuser' && !empty($parts[1])) $cell .= ' <small>' . site_escape($parts[1]) . '</small>';
            }
            if ($type === 'color' && preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $value)) $cell = '<span aria-label="' . site_escape($value) . '" style="display:inline-block;width:1em;height:1em;background:' . site_escape($value) . '"></span>';
            $link = $meta['url'] ?? '';
            if ($index === 0 && $showLinks) {
                if (!empty($meta['row_link']) && (string) ($_GET['mpol'] ?? '') !== '6') $cell = '<a href="' . site_escape($meta['row_link']) . '" target="_blank" rel="noopener noreferrer" data-legacy-price-frame aria-label="Дополнительная информация">' . $cell . '</a>';
                elseif ($link !== '') $cell = '<a href="' . site_escape($link) . '" target="_blank" rel="noopener noreferrer">' . $cell . '</a>';
                elseif (!empty($meta['image'])) $cell = '<a href="' . site_escape($meta['image']) . '" target="_blank" rel="noopener noreferrer">' . $cell . '</a>';
            }
            if ($index === 0 && !empty($meta['thumb'])) {
                $photo = $meta['image'] ?? '';
                if ($photo === '') $photo = $meta['thumb'];
                $photoLabel = site_escape(trim(strip_tags($value)));
                $cell = '<a class="legacy-price-photo" data-kt-photo href="' . site_escape($photo) . '" data-caption="' . $photoLabel . '">'
                    . '<img class="legacy-price-thumb" src="' . site_escape($meta['thumb']) . '" alt="' . $photoLabel . '" loading="lazy"></a> '
                    . $cell;
            }
            if ($index === 0 && isset($warning)) { $cell = $warning . ' ' . $cell; unset($warning); }
            $html .= '<td class="legacy-price-' . site_escape($type) . '">' . $cell . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}

function site_legacy_spec_form(string $label = ''): array
{
    return ['button' => $label !== '' ? $label : 'Отправить', 'fields' => [
        ['name'=>'name', 'label'=>'Имя', 'type'=>'text', 'required'=>true, 'options'=>[]],
        ['name'=>'phone', 'label'=>'Телефон', 'type'=>'tel', 'required'=>true, 'options'=>[]],
    ]];
}

function site_legacy_spec(string $title, array &$context, string $original, ?string $buttonLabel = null): string
{
    $subject = trim(preg_replace('/\s+/u', ' ', strip_tags($title)) ?? '');
    $label = $buttonLabel === null ? $subject : trim(preg_replace('/\s+/u', ' ', strip_tags($buttonLabel)) ?? '');
    if ($label === '' || strlen($label) > 360 || $subject === '' || strlen($subject) > 360) return $original;
    $form = site_legacy_spec_form($label);
    $id = 'legacy-spec'; $base = $context['base']; $page = $context['page'];
    $session = $context['formSession']; $instance = 'legacy-spec-' . bin2hex(random_bytes(6)); $legacySpecLabel = $subject;
    ob_start(); require site_template_file('components/form.php'); $body = (string) ob_get_clean();
    $dialogId = 'action-' . bin2hex(random_bytes(6)); $options = []; $locale = $context['locale'] ?? 'ru';
    ob_start(); require site_template_file('components/action-button.php');
    return (string) ob_get_clean();
}

/** Render local legacy tabs without executing source-site PHP. */
function site_legacy_iblock_tabs(array $spec, array $snippets, array &$context, string $original): string
{
    try { $block = legacy_ewc_iblock_load(SITE_ROOT, $spec, '1', 'rus', 'windows-1251'); }
    catch (RuntimeException $error) { return $original; }
    $parsed = legacy_ewc_tabs_prepare($block);
    if ($parsed['warnings'] || !$parsed['tabs']) return $original;
    static $sequence = 0; $prefix = 'legacy-tabs-' . ++$sequence . '-';
    $labels = ''; $panels = '';
    foreach ($parsed['tabs'] as $index => $tab) {
        $id = $prefix . $index; $active = $index === 0;
        $icon = '';
        if (preg_match('/\Afa fa-[a-z0-9-]+\z/i', $tab['icon'])) $icon = '<i class="' . site_escape($tab['icon']) . '" aria-hidden="true"></i> ';
        elseif ($tab['icon'] !== '' && site_map_url($tab['icon']) !== '') $icon = '<img class="legacy-tabs-icon" src="' . site_escape($tab['icon']) . '" alt=""> ';
        $color = preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $tab['color']) ? ' style="color:' . site_escape($tab['color']) . '"' : '';
        $labels .= '<button type="button" role="tab" id="' . $id . '-tab" aria-controls="' . $id . '" aria-selected="' . ($active ? 'true' : 'false') . '" tabindex="' . ($active ? '0' : '-1') . '"' . $color . '>' . $icon . site_escape($tab['label']) . '</button>';
        $body = $tab['target'] === '' ? '' : site_component_legacy_include($tab['target'], $snippets, $context);
        $height = (int) $spec['parameter'];
        $size = $height >= 100 ? ' style="height:' . min($height, 5000) . 'px;overflow:auto"' : '';
        $panels .= '<div role="tabpanel" id="' . $id . '" aria-labelledby="' . $id . '-tab"' . ($active ? '' : ' hidden') . $size . '>' . $body . '</div>';
    }
    return '<div class="legacy-tabs" data-legacy-tabs><div class="legacy-tabs-list" role="tablist">' . $labels . '</div>' . $panels . '</div>';
}

/** Read legacy product option groups without evaluating their contents. */
function legacy_ewc_product_options(string $text): array
{
    $groups=[]; $warnings=[]; $seenGroups=[];
    preg_match_all('~\[(option|radio)\](.*?)\[/\1\]~is', $text, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        $body=preg_replace('~<br\s*/?>~i', "\n", $match[2]);
        $parts=preg_split('/[#\r\n]+/', $body); $title=''; $choices=[]; $seenChoices=[];
        foreach ($parts as $part) {
            if (strpos($part, '^') === false) {
                $heading=trim(html_entity_decode(strip_tags($part), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($heading !== '') { if (!$choices) $title=trim($title.' '.$heading); else $warnings[]='unsupported_option'; }
                continue;
            }
            $fields=explode('^', $part); $label=trim(html_entity_decode(strip_tags($fields[0] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $amount=trim(strip_tags($fields[1] ?? ''));
            if ($label === '' || !preg_match('/\A[+-]?(?:[0-9]+(?:[.,][0-9]+)?|[.,][0-9]+)%?\z/', $amount)) { $warnings[]='unsupported_option'; continue; }
            $extra=array_map('trim', array_slice($fields,2));
            while ($extra && end($extra)==='') array_pop($extra);
            $choice=['label'=>$label, 'adjustment'=>$amount, 'extra'=>$extra];
            $choiceKey=hash('sha256', json_encode($choice, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            if (isset($seenChoices[$choiceKey])) continue;
            $seenChoices[$choiceKey]=true; $choices[]=$choice;
        }
        if ($title === '' || !$choices) $warnings[]='empty_option_group';
        $groupKey=hash('sha256', json_encode([$title,$choices], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        if (isset($seenGroups[$groupKey])) continue;
        $seenGroups[$groupKey]=true;
        $groups[]=['type'=>strtolower($match[1]), 'title'=>$title, 'choices'=>$choices, 'source'=>$match[0]];
    }
    $plain=preg_replace('~\[(option|radio)\].*?\[/\1\]~is', ' ', $text);
    $plain=preg_replace('~<br\s*/?>|</(?:p|div|li|tr|h[1-6])\s*>~i', ' ', $plain);
    $plain=html_entity_decode(strip_tags($plain), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $plain=preg_replace('~\[/?[a-z][a-z0-9_-]*(?:\s[^\]]*)?\]~i', '', $plain);
    $plain=trim(preg_replace('/\s+/u', ' ', $plain));
    if (strlen($plain)>5000) { $plain=substr($plain,0,5000); while ($plain!=='' && preg_match('//u',$plain)!==1) $plain=substr($plain,0,-1); }
    return ['summary'=>$plain,'groups'=>$groups,'warnings'=>$warnings,'source'=>$text];
}

/** Calculate combinations for a migration preview; stock must be resolved separately. */
function legacy_ewc_option_combinations(array $parsed, int $baseMinor, int $limit = 4096): array
{
    if ($baseMinor < 0 || $baseMinor > 999999999 || $limit < 1 || $limit > 10000 || !empty($parsed['warnings'])) throw new RuntimeException('Legacy options require review');
    $combinations=[['variant'=>'','price_minor'=>$baseMinor]];
    foreach ($parsed['groups'] ?? [] as $group) {
        if (empty($group['choices']) || count($combinations) > intdiv($limit, count($group['choices']))) throw new RuntimeException('Too many legacy option combinations');
        $next=[];
        foreach ($combinations as $entry) foreach ($group['choices'] as $choice) {
            $raw=str_replace(',', '.', $choice['adjustment']); $percent=substr($raw,-1)==='%';
            $number=(float) ($percent ? substr($raw,0,-1) : $raw);
            $delta=(int) round($percent ? $baseMinor*$number/100 : $number*100);
            $price=$entry['price_minor']+$delta;
            $name=trim($group['title']).': '.trim($choice['label']);
            $variant=$entry['variant']==='' ? $name : $entry['variant'].' · '.$name;
            if ($price < 0 || $price > 999999999 || strlen($variant)>500) throw new RuntimeException('Legacy option price or label requires review');
            $next[]=['variant'=>$variant,'price_minor'=>$price];
        }
        $combinations=$next;
    }
    return $combinations;
}

/** Resolve one selection without expanding all combinations or trusting client prices. */
function legacy_ewc_option_selection(array $parsed, array $selected, int $baseMinor): array
{
    $groups=$parsed['groups'] ?? null;
    if (!is_array($groups) || !$groups || count($groups)>100 || count($selected)!==count($groups)
        || !empty($parsed['warnings']) || $baseMinor<0 || $baseMinor>999999999) throw new RuntimeException('Legacy options require review');
    $price=$baseMinor; $labels=[];
    foreach ($groups as $i=>$group) {
        $value=$selected[$i] ?? null;
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A(?:0|[1-9][0-9]{0,4})\z/',(string)$value)) throw new RuntimeException('Invalid legacy option selection');
        $choice=$group['choices'][(int)$value] ?? null;
        if (!is_array($choice) || !is_string($choice['adjustment'] ?? null)
            || !preg_match('/\A[+-]?(?:[0-9]+(?:[.,][0-9]+)?|[.,][0-9]+)%?\z/',$choice['adjustment'])) throw new RuntimeException('Invalid legacy option selection');
        $raw=str_replace(',', '.', $choice['adjustment']); $percent=substr($raw,-1)==='%';
        $amount=(float)($percent?substr($raw,0,-1):$raw);
        $delta=$percent?$baseMinor*$amount/100:$amount*100;
        if (!is_finite($delta) || abs($delta)>1999999998) throw new RuntimeException('Legacy option price requires review');
        $price+=(int)round($delta);
        $labels[]=trim((string)($group['title']??'')).': '.trim((string)($choice['label']??''));
    }
    $variant=implode(' · ',$labels);
    if($price<0||$price>999999999||strlen($variant)>500)throw new RuntimeException('Legacy option price or label requires review');
    return ['variant'=>$variant,'price_minor'=>$price];
}

/** Gather source catalog data for a preview; validation and import are separate. */
function legacy_ewc_catalog_preview(string $products, string $categories, string $definitions, array $categoryDefinitions = []): array
{
    $result = ['categories' => [], 'products' => [], 'warnings' => []];
    $categoryIds = [];
    foreach (legacy_ewc_rows($categories) as $number => $row) {
        if (count($row) < 3 || trim($row[0]) === '' || trim($row[1]) === '') {
            $result['warnings'][] = 'category:' . ($number + 1); continue;
        }
        $key = trim($row[1]) . "\0" . trim($row[2]);
        if (isset($categoryIds[$key])) { $result['warnings'][] = 'duplicate-category:' . ($number + 1); continue; }
        $categoryIds[$key] = trim($row[0]);
        $result['categories'][] = ['id' => trim($row[0]), 'name' => trim($row[1]), 'subcategory' => trim($row[2])];
    }
    $fields = legacy_ewc_rows($definitions);
    foreach (legacy_ewc_rows($products) as $number => $row) {
        if (count($row) < 17 || trim($row[3]) === '') { $result['warnings'][] = 'product:' . ($number + 1); continue; }
        $key = trim($row[1]) . "\0" . trim($row[2]);
        $category = $categoryIds[$key] ?? '';
        if ($category === '') $result['warnings'][] = 'unknown-category:' . ($number + 1);
        $attributes = [];
        $localFields = isset($categoryDefinitions[$category]) && is_string($categoryDefinitions[$category])
            ? legacy_ewc_rows($categoryDefinitions[$category]) : [];
        foreach (array_merge($fields, $localFields) as $i => $definition) {
            if (trim($definition[0] ?? '') !== '' && isset($row[17 + $i]) && trim($row[17 + $i]) !== '') {
                $attributes[] = ['name' => trim($definition[0]), 'unit' => trim($definition[2] ?? ''), 'value' => trim($row[17 + $i])];
            }
        }
        $options=legacy_ewc_product_options($row[7]);
        $result['products'][] = ['category' => $category, 'name' => trim($row[3]), 'sku' => trim($row[6]),
            'price' => trim($row[4]), 'summary' => $row[7], 'image_html' => $row[9], 'gallery_html' => $row[10],
            'description' => $row[15], 'stock' => trim($row[16]), 'attributes' => $attributes, 'legacy_options'=>$options, 'source_index'=>$number];
    }
    return $result;
}

/** Decode the post-per-line sidecar used by old public pages and directories. */
function legacy_ewc_public_metadata(string $contents): array
{
    $lines = preg_split('/\r\n|\n|\r/', $contents);
    return ['title' => trim($lines[0] ?? ''), 'description' => trim($lines[1] ?? ''),
        'author' => trim($lines[2] ?? ''), 'timestamp' => trim($lines[3] ?? ''),
        'redirect' => trim($lines[4] ?? ''), 'keywords' => trim($lines[5] ?? ''),
        'image_html' => trim($lines[6] ?? ''), 'seo_title' => trim($lines[9] ?? ''),
        'menu_closed' => trim($lines[10] ?? ''),
        'order' => trim($lines[11] ?? ''), 'sitemap_excluded' => (int) trim($lines[12] ?? '0') !== 0];
}

/** Map verified public-page metadata to the new page format. */
function legacy_ewc_page_fields(array $metadata): array
{
    $name = trim((string) ($metadata['title'] ?? ''));
    $title = trim((string) ($metadata['seo_title'] ?? ''));
    $order = (string) ($metadata['order'] ?? '');
    return ['Title' => $title !== '' ? $title : $name, 'Heading' => $name,
        'Description' => trim((string) ($metadata['description'] ?? '')),
        'Keywords' => trim((string) ($metadata['keywords'] ?? '')),
        'Order' => preg_match('/\A[0-9]{1,5}\z/', $order) ? $order : '100',
        'MenuExpand' => ($metadata['menu_closed'] ?? '') === '1' ? '0' : '1',
        'Sitemap' => !empty($metadata['sitemap_excluded']) ? '0' : '1'];
}

/** Parse a legacy user record without exposing its password in reports. */
function legacy_ewc_user_preview(array $row): ?array
{
    if (count($row) < 8 || trim($row[1]) === '') return null;
    return ['login' => trim($row[1]), 'name' => trim($row[3]), 'email' => trim($row[4]),
        'phone' => trim($row[5]), 'status' => trim($row[7]),
        'address' => array_map('trim', array_slice($row, 8, 12)),
        'password_present' => trim($row[2]) !== ''];
}

/** Enumerate public pages without following links or changing source files. */
function legacy_ewc_public_preview(string $root, string $encoding): array
{
    $base = realpath($root);
    if ($base === false || !is_dir($base . '/public') || is_link($base . '/public')) throw new RuntimeException('Legacy public directory unavailable');
    $pending = ['public']; $pages = []; $warnings = [];
    while ($pending) {
        $relative = array_pop($pending);
        $names = scandir($base . '/' . $relative);
        if ($names === false) throw new RuntimeException('Cannot list legacy directory');
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') continue;
            $path = $relative . '/' . $name;
            if (is_link($base . '/' . $path)) { $warnings[] = 'symlink'; continue; }
            if (is_dir($base . '/' . $path)) {
                if (count($pending) + count($pages) > 100000) throw new RuntimeException('Legacy page limit exceeded');
                $pending[] = $path;
                if (!is_file($base . '/' . $path . '.idx')) continue;
                $meta = legacy_ewc_utf8(legacy_ewc_source_file($base, $path . '.idx', 65536), $encoding);
                $body = is_file($base . '/' . $path . '.text') ? legacy_ewc_utf8(legacy_ewc_source_file($base, $path . '.text', 4194304), $encoding) : '';
                $pages[] = ['kind'=>'section', 'path'=>substr($path, 7), 'metadata'=>legacy_ewc_public_metadata($meta), 'html'=>$body];
            } elseif (substr($name, -4) === '.txt' && is_file($base . '/' . $path . '.idx')) {
                $meta = legacy_ewc_utf8(legacy_ewc_source_file($base, $path . '.idx', 65536), $encoding);
                $body = legacy_ewc_utf8(legacy_ewc_source_file($base, $path, 4194304), $encoding);
                $pages[] = ['kind'=>'page', 'path'=>substr($path, 7, -4), 'metadata'=>legacy_ewc_public_metadata($meta), 'html'=>$body];
                if (count($pages) > 100000) throw new RuntimeException('Legacy page limit exceeded');
            }
        }
    }
    return ['pages'=>$pages, 'warnings'=>$warnings];
}

/** Build old ?pub= and ?pubid= routes only for pages accepted by the destination preview. */
function legacy_ewc_public_routes(array $pages, array $prepared, array $destinations=[]): array
{
    $accepted = [];
    foreach ($prepared as $entry) if (is_string($entry['path'] ?? null)) $accepted[$entry['path']] = true;
    $routes = ['pub'=>[], 'pubid'=>[], 'pretty'=>[]]; $conflicts = [];
    foreach ($pages as $page) {
        $kind = $page['kind'] ?? ''; $source = $page['path'] ?? '';
        if (!in_array($kind, ['page', 'section'], true) || !is_string($source) || $source === '') continue;
        $path = $destinations[$source] ?? ($source . '/index.php');
        if (!isset($accepted[$path])) continue;
        $parts = explode('/', $source);
        foreach ($parts as $part) {
            if ($part === '' || strpos($part, '__') !== false) { $conflicts[]=['path'=>$source, 'reason'=>'ambiguous_legacy_id']; continue 2; }
        }
        $key = $kind === 'section' ? 'pubid' : 'pub'; $id = implode('__', $parts);
        if (isset($routes[$key][$id]) && $routes[$key][$id] !== $path) { $conflicts[]=['path'=>$source, 'reason'=>'duplicate_legacy_id']; continue; }
        $routes[$key][$id] = $path;
    }
    foreach($pages as $page){
        $kind=$page['kind']??'';$source=$page['path']??'';
        if(!is_string($source)||!in_array($kind,['page','section'],true))continue;
        $destination=$destinations[$source]??($source.'/index.php');if(!isset($accepted[$destination]))continue;
        $legacyKey=$kind==='section'?'pubid':'pub';$legacyId=str_replace('/','__',$source);
        if(!isset($routes[$legacyKey][$legacyId]))continue;
        $key=substr($destination, -strlen('/index.php')) === '/index.php'
            ? substr($destination, 0, -strlen('/index.php')) : $source;
        if(isset($routes['pretty'][$key])&&$routes['pretty'][$key]!==$destination){$conflicts[]=['path'=>$source,'reason'=>'duplicate_pretty_path'];continue;}
        $routes['pretty'][$key]=$destination;
    }
    return ['routes'=>$routes, 'conflicts'=>$conflicts];
}

/** Prepare new-page bytes in memory; never overwrite the destination. */
function legacy_ewc_prepare_pages(array $pages): array
{
    $prepared = []; $conflicts = []; $seen = [];
    foreach ($pages as $page) {
        $source = (string) ($page['path'] ?? '');
        $path = $source . '/index.php';
        if (!site_valid_path($path) || admin_page_reserved_path($path) || isset($seen[$path])) { $conflicts[] = ['path'=>$source, 'reason'=>'invalid_or_duplicate_path']; continue; }
        $seen[$path] = true;
        $root = site_content_root();
        $parent = $root;
        foreach (explode('/', dirname($path)) as $part) {
            $parent .= '/' . $part;
            if (is_link($parent)) { $conflicts[] = ['path'=>$source, 'reason'=>'destination_symlink']; continue 2; }
        }
        if (file_exists($root . '/' . $path) || is_link($root . '/' . $path) || site_read_page($path) !== null) {
            $conflicts[] = ['path'=>$source, 'reason'=>'destination_exists']; continue;
        }
        $meta = is_array($page['metadata'] ?? null) ? $page['metadata'] : [];
        if (trim((string) ($meta['redirect'] ?? '')) !== '') {
            $conflicts[] = ['path'=>$source, 'reason'=>'legacy_redirect_requires_review']; continue;
        }
        $fields = array_merge(site_page_metadata_defaults(), legacy_ewc_page_fields($meta));
        try {
            $prepared[] = ['path'=>$path, 'bytes'=>admin_page_bytes($path, $fields, (string) ($page['html'] ?? ''))];
        } catch (RuntimeException $error) {
            $conflicts[] = ['path'=>$source, 'reason'=>'invalid_page_content'];
        }
    }
    return ['pages'=>$prepared, 'conflicts'=>$conflicts];
}
