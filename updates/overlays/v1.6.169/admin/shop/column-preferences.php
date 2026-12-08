<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

function shop_column_preferences(array $columns): array
{
    $out=[];foreach(array_slice($columns,0,80) as $column){
        if(is_string($column)&&(in_array($column,['sku','price','old_price','barcode','image','category','stock','status','type','created'],true)||preg_match('/\Aattribute-[a-z0-9][a-z0-9_-]{0,63}\z/',$column)))$out[$column]=true;
    }return array_keys($out);
}

function shop_column_cookie_read(array $cookies): ?array
{
    $encoded='';for($i=0;$i<3;$i++){$part=$cookies['ewc_product_columns_'.$i]??'';if(!is_string($part)||strlen($part)>3000)return null;$encoded.=$part;}
    if($encoded===''||!preg_match('/\A[A-Za-z0-9_-]+\z/',$encoded))return null;
    $raw=base64_decode(strtr($encoded,'-_','+/'),true);$value=is_string($raw)?json_decode($raw,true):null;
    if(!is_array($value)||($value['version']??null)!==1||!is_array($value['columns']??null))return null;
    return shop_column_preferences($value['columns']);
}

function shop_column_cookie_write(array $columns,string $path,bool $secure): void
{
    $json=json_encode(['version'=>1,'columns'=>shop_column_preferences($columns)]);
    $encoded=rtrim(strtr(base64_encode($json),'+/','-_'),'=');
    if(strlen($encoded)>9000)throw new RuntimeException('Column preferences too large');
    for($i=0;$i<3;$i++){ $part=substr($encoded,$i*3000,3000);setcookie('ewc_product_columns_'.$i,$part,$part===''?time()-3600:time()+31536000,$path,'',$secure,true); }
}

function shop_column_preferences_apply(array $query,array $cookies,array &$session,string $path,bool $secure): void
{
    if(!isset($session['shopProductColumns'])){
        $saved=shop_column_cookie_read($cookies);
        if($saved!==null){$session['shopProductColumns']=array_values(array_diff($saved,['sku','price']));$session['shopProductShowSku']=in_array('sku',$saved,true);$session['shopProductShowPrice']=in_array('price',$saved,true);}
    }
    if(($query['columns_set']??'')!=='1')return;
    $columns=shop_column_preferences(is_array($query['columns']??null)?$query['columns']:[]);
    $session['shopProductColumns']=array_values(array_diff($columns,['sku','price']));
    if(($query['sku_control']??'')==='1')$session['shopProductShowSku']=in_array('sku',$columns,true);
    if(($query['price_control']??'')==='1')$session['shopProductShowPrice']=in_array('price',$columns,true);
    $saved=$session['shopProductColumns'];if($session['shopProductShowSku']??true)$saved[]='sku';if($session['shopProductShowPrice']??true)$saved[]='price';
    shop_column_cookie_write($saved,$path,$secure);
}


