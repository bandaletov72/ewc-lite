<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

/** Read a staged asset only when it is needed, verifying both its record and contents. */
function legacy_ewc_transaction_change_bytes(array $change): string
{
    if (isset($change['bytes']) && is_string($change['bytes'])) return $change['bytes'];
    $source=$change['staged_asset']??null;$recordHash=$change['staged_hash']??null;$contentHash=$change['content_hash']??null;
    if(!is_string($source)||!preg_match('~\Adata/migration-stage-[a-f0-9]{32}/asset-[a-f0-9]{64}\.php\z~',$source)
        ||!is_string($recordHash)||!preg_match('/\A[a-f0-9]{64}\z/',$recordHash)||!is_string($contentHash)||!preg_match('/\A[a-f0-9]{64}\z/',$contentHash))throw new RuntimeException('Invalid staged asset');
    $file=SITE_ROOT.'/'.$source;$directory=dirname($file);
    if(is_link(SITE_ROOT.'/data')||is_link($directory)||is_link($file)||!is_file($file)||!hash_equals($recordHash,hash_file('sha256',$file)))throw new RuntimeException('Staged asset changed');
    $record=site_read_record($file,67108864);$bytes=base64_decode($record['bytes']??'',true);
    if(($record['path']??null)!==($change['path']??null)||($record['sha256']??null)!==$contentHash||!is_string($bytes)||!hash_equals($contentHash,hash('sha256',$bytes)))throw new RuntimeException('Invalid staged asset');
    return $bytes;
}

/** Only CMS pages and explicitly named migration records can be written. */
function legacy_ewc_transaction_target(string $relative): string
{
    $records=['admin/.legacy-menu.php','admin/.legacy-menu-state.php','admin/.legacy-page-routes.php','admin/.legacy-compat.php','admin/.shop-enabled.php','admin/.shop-content.php','admin/.contacts.php','admin/.access.php','data/.accounts.php'];
    $settings=str_replace('\\','/',substr(SITE_SETTINGS_FILE,strlen(SITE_ROOT)+1));$records[]=$settings;
    $shopRecord=preg_match('~\A(?:admin/shop/data|shop/data)/(?:catalog|catalog-[a-f0-9]{32}|index-[a-f0-9]{32}|legacy-options)\.php\z~',$relative)===1
        ||preg_match('~\Adata/legacy-chart-[a-zA-Z0-9_-]{1,50}\.txt\.php\z~',$relative)===1;
    if(!in_array($relative,$records,true)&&!$shopRecord&&!site_valid_path($relative)&&(!function_exists('legacy_ewc_asset_path_valid')||!legacy_ewc_asset_path_valid($relative)))throw new RuntimeException('Invalid migration destination');
    $path=SITE_ROOT;foreach(explode('/',$relative) as $part){if($part===''||$part==='.'||$part==='..'||strpos($part,'\\')!==false)throw new RuntimeException('Invalid migration destination');
        $path.='/'.$part;if(is_link($path))throw new RuntimeException('Symbolic links are not allowed');}
    return $path;
}

/** Restore only files still matching this transaction, never overwrite later edits. */
function legacy_ewc_transaction_restore(string $id): void
{
    if(!preg_match('/\Amigration-rollback-[a-f0-9]{32}\z/',$id))throw new RuntimeException('Invalid rollback ID');
    $dir=SITE_ROOT.'/data/'.$id;if(!is_dir($dir)||is_link($dir)||is_link($dir.'/manifest.php'))throw new RuntimeException('Rollback unavailable');
    $manifest=site_read_record($dir.'/manifest.php',16777216);
    if(!in_array($manifest['state']??null,['prepared','applying','complete','rollback_failed'],true)||!is_array($manifest['files']??null))throw new RuntimeException('Invalid rollback manifest');
    $restore=[];foreach(array_reverse($manifest['files']) as $entry){
        $path=legacy_ewc_transaction_target($entry['path']);$current=is_file($path)?hash_file('sha256',$path):null;
        if($current===($entry['before_hash']??null))continue;
        if(!is_string($current)||!hash_equals($entry['after_hash'],$current))throw new RuntimeException('Rollback conflict: destination changed');
        if(empty($entry['existed'])){$restore[]=['path'=>$path,'bytes'=>null];continue;}
        $backupName=$entry['backup']??'';if(!preg_match('/\Aold-[a-f0-9]{64}\.php\z/',$backupName)||is_link($dir.'/'.$backupName))throw new RuntimeException('Invalid migration backup');
        $backup=site_read_record($dir.'/'.$backupName,67108864);$bytes=base64_decode($backup['bytes']??'',true);
        if(!is_string($bytes)||!hash_equals($entry['before_hash'],hash('sha256',$bytes)))throw new RuntimeException('Cannot restore migration backup');
        $restore[]=['path'=>$path,'bytes'=>$bytes];
    }
    foreach($restore as $entry){if($entry['bytes']===null){if(!unlink($entry['path']))throw new RuntimeException('Cannot restore migration');}
        elseif(!admin_replace_file($entry['path'],$entry['bytes']))throw new RuntimeException('Cannot restore migration backup');}
    $manifest['state']='rolled_back';admin_write_record($dir.'/manifest.php',$manifest,16777216);
}

function legacy_ewc_transaction_rollback(string $id): void
{
    $lock=admin_lock();try{legacy_ewc_transaction_restore($id);}finally{flock($lock,LOCK_UN);fclose($lock);}
}

/** Accept only the automatic legacy-password rehash as part of a completed migration. Caller holds the admin lock. */
function legacy_ewc_transaction_note_account_rehash(string $before,string $after): void
{
    if(!preg_match('/\A[a-f0-9]{64}\z/',$before)||!preg_match('/\A[a-f0-9]{64}\z/',$after))throw new RuntimeException('Invalid account revision');
    $pointer=SITE_ROOT.'/admin/.legacy-last-migration.php';if(!is_file($pointer))return;if(is_link($pointer))throw new RuntimeException('Invalid migration pointer');
    $record=site_read_record($pointer,32768);$id=$record['id']??'';if(!is_string($id)||!preg_match('/\Amigration-rollback-[a-f0-9]{32}\z/',$id))return;
    $directory=SITE_ROOT.'/data/'.$id;$file=$directory.'/manifest.php';if(is_link($directory)||is_link($file)||!is_file($file))throw new RuntimeException('Invalid rollback manifest');
    $manifest=site_read_record($file,16777216);if(($manifest['state']??'')!=='complete'||!is_array($manifest['files']??null))return;
    foreach($manifest['files'] as &$entry){if(($entry['path']??'')!=='data/.accounts.php')continue;
        if(!hash_equals($entry['after_hash']??'',$before))return;
        $current=hash_file('sha256',SITE_ROOT.'/data/.accounts.php');if(!is_string($current)||!hash_equals($after,$current))throw new RuntimeException('Account revision changed');
        $entry['after_hash']=$after;unset($entry);admin_write_record($file,$manifest,16777216);return;
    }unset($entry);
}

/** Recover transactions interrupted by a terminated PHP process. */
function legacy_ewc_recover_interrupted(): int
{
    $lock=admin_lock();$recovered=0;
    try{foreach(glob(SITE_ROOT.'/data/migration-rollback-*',GLOB_ONLYDIR) as $dir){
        $id=basename($dir);if(!preg_match('/\Amigration-rollback-[a-f0-9]{32}\z/',$id)||is_link($dir)||!is_file($dir.'/manifest.php'))continue;
        if(is_link($dir.'/manifest.php'))throw new RuntimeException('Invalid rollback manifest');
        $manifest=site_read_record($dir.'/manifest.php',16777216);
        if(($manifest['state']??'')==='applying'){legacy_ewc_transaction_restore($id);$recovered++;}
    }
    $marker=SITE_ROOT.'/data/.migration-in-progress.php';if(is_link($marker))throw new RuntimeException('Invalid migration marker');
    if(is_file($marker)){$state=site_read_record($marker,32768);$id=$state['id']??'';
        if(!is_string($id)||!preg_match('/\Amigration-rollback-[a-f0-9]{32}\z/',$id))throw new RuntimeException('Invalid migration marker');
        $file=SITE_ROOT.'/data/'.$id.'/manifest.php';if(!is_file($file)||is_link($file))throw new RuntimeException('Migration recovery unavailable');
        $saved=site_read_record($file,16777216);if(!in_array($saved['state']??'', ['prepared','complete','rolled_back'],true))throw new RuntimeException('Migration recovery incomplete');
        if(!unlink($marker))throw new RuntimeException('Cannot clear migration marker');
    }
    return $recovered;}finally{flock($lock,LOCK_UN);fclose($lock);}
}

/** Prepare verified backups before writes; restore them automatically on failure. */
function legacy_ewc_transaction_apply(array $changes, ?callable $afterWrite=null): string
{
    if(!$changes||count($changes)>100000)throw new RuntimeException('Invalid migration changes');
    $lock=admin_lock();$id='migration-rollback-'.bin2hex(random_bytes(16));$dir=SITE_ROOT.'/data/'.$id;
    try{
        if(is_link(SITE_ROOT.'/data')||!mkdir($dir,0700))throw new RuntimeException('Cannot create migration backup');
        $entries=[];$seen=[];
        foreach($changes as $change){
            $relative=$change['path']??null;$bytes=legacy_ewc_transaction_change_bytes($change);
            if(!is_string($relative)||strlen($bytes)>33554432||isset($seen[$relative]))throw new RuntimeException('Invalid migration change');
            $seen[$relative]=true;$path=legacy_ewc_transaction_target($relative);
            if(file_exists($path)&&!is_file($path))throw new RuntimeException('Migration destination is not a file');
            $existed=is_file($path);if($existed&&empty($change['replace']))throw new RuntimeException('Migration destination already exists');
            if(array_key_exists('expected_before',$change)&&($existed?hash_file('sha256',$path):null)!==$change['expected_before'])throw new RuntimeException('Migration destination changed');
            $before=null;$backupName='';if($existed){$old=file_get_contents($path);if(!is_string($old)||strlen($old)>33554432)throw new RuntimeException('Cannot back up migration destination');
                $before=hash('sha256',$old);$backupName='old-'.hash('sha256',$relative).'.php';admin_write_record($dir.'/'.$backupName,['bytes'=>base64_encode($old)],67108864);
                $verify=site_read_record($dir.'/'.$backupName,67108864);$restored=base64_decode($verify['bytes']??'',true);if(!is_string($restored)||!hash_equals($before,hash('sha256',$restored)))throw new RuntimeException('Migration backup verification failed');unset($old,$verify,$restored);}
            $entries[]=['path'=>$relative,'existed'=>$existed,'before_hash'=>$before,'after_hash'=>hash('sha256',$bytes),'backup'=>$backupName];unset($bytes);
        }
        $manifest=['state'=>'prepared','files'=>$entries,'created'=>gmdate('c')];admin_write_record($dir.'/manifest.php',$manifest,16777216);
        $marker=SITE_ROOT.'/data/.migration-in-progress.php';if(file_exists($marker)||is_link($marker))throw new RuntimeException('Another migration requires recovery');
        admin_write_record($marker,['id'=>$id],32768);
        $manifest['state']='applying';admin_write_record($dir.'/manifest.php',$manifest,16777216);
        try{
            foreach($changes as $index=>$change){$path=legacy_ewc_transaction_target($change['path']);$entry=$entries[$index];$current=is_file($path)?hash_file('sha256',$path):null;
                if($current!==$entry['before_hash'])throw new RuntimeException('Migration destination changed');
                $parent=dirname($path);if(!is_dir($parent)&&!mkdir($parent,0700,true)&&!is_dir($parent))throw new RuntimeException('Cannot create destination directory');
                legacy_ewc_transaction_target($change['path']);
                $bytes=legacy_ewc_transaction_change_bytes($change);
                if(!hash_equals($entry['after_hash'],hash('sha256',$bytes))||!admin_replace_file($path,$bytes)||hash_file('sha256',$path)!==$entry['after_hash'])throw new RuntimeException('Cannot write migration destination');unset($bytes);
                if($afterWrite!==null)$afterWrite($index);
            }
            $manifest['state']='complete';admin_write_record($dir.'/manifest.php',$manifest,16777216);
            if(!unlink($marker))throw new RuntimeException('Cannot clear migration marker');
        }catch(Throwable $error){try{legacy_ewc_transaction_restore($id);if(is_file($marker))unlink($marker);}catch(Throwable $rollback){throw new RuntimeException('Migration failed and automatic rollback requires recovery',0,$rollback);}throw $error;}
        return $id;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
