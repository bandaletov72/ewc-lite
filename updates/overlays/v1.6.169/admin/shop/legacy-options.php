<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

/** Read preserved old choices only on sites with legacy compatibility enabled. */
function shop_legacy_options(string $product): ?array
{
    static $cache;
    if (empty(site_settings()['legacyEwcCompatibility'])) return null;
    if ($cache===null) $cache=site_read_record(SHOP_DIR.'/legacy-options.php',16777216);
    $entry=$cache[$product]??null;
    if(!is_array($entry)||!is_string($entry['source']??null))return null;
    require_once SITE_ROOT.'/app/legacy-ewc.php';
    $parsed=legacy_ewc_product_options($entry['source']);
    return $parsed['groups']||$parsed['warnings']?$parsed:null;
}

/** Recalculate a selection from server-side data; never use a price supplied by the browser. */
function shop_legacy_offer(array $index, string $baseId, array $selection): ?array
{
    $base=$index['offers'][$baseId]??null;
    if(!is_array($base)||!empty($base['shared_stock_offer'])||isset($index['kits'][$baseId]))return null;
    $parsed=shop_legacy_options((string)($base['product_id']??''));
    if($parsed===null)return null;
    try {$selected=legacy_ewc_option_selection($parsed,$selection,(int)$base['price_minor']);}
    catch(RuntimeException $error){return null;}
    $values=[];foreach($selection as $value){if(!is_string($value)&&!is_int($value))return null;$values[]=(string)$value;}
    // A changed option definition invalidates stale selections instead of silently changing their meaning.
    $id='lo-'.substr(hash('sha256',json_encode([$baseId,$values,hash('sha256',$parsed['source'])])),0,40);
    $variant=trim((string)($base['variant']??''));$variant=($variant!==''?$variant.' · ':'').$selected['variant'];
    if(strlen($variant)>500||$selected['price_minor']<1)return null;
    $offer=$base;$offer['id']=$id;$offer['variant']=$variant;$offer['price_minor']=(string)$selected['price_minor'];
    $offer['stock']='0';$offer['shared_stock_offer']=$baseId;$offer['old_price_minor']='';
    return ['id'=>$id,'offer'=>$offer,'selection'=>['base'=>$baseId,'choices'=>$values]];
}

/** Rebuild virtual cart offers from the current catalog and the session's selected choices. */
function shop_legacy_cart_index(array $index): array
{
    $items=$_SESSION['shopLegacyOffers']??[];if(!is_array($items))return $index;
    foreach(array_slice($items,0,80,true) as $id=>$item){
        if(!is_string($id)||!is_array($item)||!is_string($item['base']??null)||!is_array($item['choices']??null))continue;
        $resolved=shop_legacy_offer($index,$item['base'],$item['choices']);
        if($resolved!==null&&hash_equals($resolved['id'],$id))$index['offers'][$id]=$resolved['offer'];
    }
    return $index;
}


