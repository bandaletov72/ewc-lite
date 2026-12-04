<?php
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

/**
 * Copy a legacy forum to private storage. The source is never changed.
 * Every stored file gets an additional .data suffix, including legacy PHP.
 */
function forum_import_utf8(string $bytes): string
{
    if (substr($bytes, 0, 3) === "\xEF\xBB\xBF") {
        $bytes = substr($bytes, 3);
        if (preg_match('//u', $bytes) !== 1) throw new RuntimeException('Invalid UTF-8 after a UTF-8 BOM.');
        return $bytes;
    }
    if (preg_match('//u', $bytes) === 1) return $bytes;
    if (!function_exists('iconv')) throw new RuntimeException('The iconv extension is required for forum migration.');
    $converted = @iconv('Windows-1251', 'UTF-8', $bytes);
    if ($converted === false || preg_match('//u', $converted) !== 1) {
        throw new RuntimeException('A forum text file cannot be converted to UTF-8 without losing data.');
    }
    return $converted;
}

/** Restore legacy poll totals only; never copy old scripts or IP-address files. */
function forum_import_polls(string $sourceRoot): array
{
    $root = realpath($sourceRoot);
    $poll = $root === false ? false : realpath($root . '/poll');
    if ($poll === false || !is_dir($poll) || is_link($root . '/poll') || dirname($poll) !== $root) {
        return ['found'=>0, 'imported'=>0, 'existing'=>0];
    }
    $items = [];
    foreach (glob($poll . '/*/*.txt') ?: [] as $file) {
        $bucket = dirname($file);
        $name = basename($file, '.txt');
        if (!preg_match('/\A[a-f0-9]{32}\z/', $name) || basename($bucket) !== substr($name, 0, 3)
            || is_link($bucket) || is_link($file) || !is_file($file) || filesize($file) > 65536) continue;
        $real = realpath($file);
        if ($real === false || strpos($real, $poll . DIRECTORY_SEPARATOR) !== 0) continue;
        $text = file_get_contents($real);
        if (!is_string($text)) continue;
        $counts = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($text)) ?: [] as $value) {
            $value = trim($value);
            if ($value === '') continue;
            if (!ctype_digit($value) || strlen($value) > 9 || count($counts) >= 200) { $counts = []; break; }
            $counts[] = (int)$value;
        }
        if (!$counts) continue;
        $closedDir = $bucket . '/' . $name;
        $closed = !is_link($closedDir) && !is_link($closedDir . '/closed.txt') && is_file($closedDir . '/closed.txt');
        $items[$name] = ['counts'=>$counts, 'closed'=>$closed];
        if (count($items) >= 10000) break;
    }
    $result = ['found'=>count($items), 'imported'=>0, 'existing'=>0];
    if (!$items) return $result;
    $lock = admin_lock();
    try {
        $file = SITE_ROOT . '/data/.forum-section-0.php';
        $saved = site_read_record($file, 8388608);
        $saved['_legacy_polls'] = is_array($saved['_legacy_polls'] ?? null) ? $saved['_legacy_polls'] : [];
        foreach ($items as $hash => $record) {
            if (isset($saved['_legacy_polls'][$hash])) { $result['existing']++; continue; }
            $saved['_legacy_polls'][$hash] = $record;
            $result['imported']++;
        }
        if ($result['imported']) admin_write_record($file, $saved, 8388608);
    } finally { fclose($lock); }
    return $result;
}

function forum_import_is_text(string $name, string $bytes): bool
{
    if (strpos($bytes, "\0") !== false) return false;
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return $extension === '' || in_array($extension, [
        'txt', 'php', 'inc', 'html', 'htm', 'css', 'js', 'json', 'xml',
        'csv', 'ini', 'md', 'log', 'htaccess', 'htpasswd', 'dat', 'man',
        'less', 'svg', 'htc', 'gitignore', 'jshintrc', 'eslintrc'
    ], true);
}

function forum_import_remove_stage(string $dir): void
{
    if (!is_dir($dir) || is_link($dir)) return;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isDir() && !$file->isLink()) @rmdir($file->getPathname());
        else @unlink($file->getPathname());
    }
    @rmdir($dir);
}

function forum_import_legacy(string $source, string $destination): array
{
    $source = realpath($source);
    $dataRoot = realpath(SITE_ROOT . '/data');
    $parent = realpath(dirname($destination));
    if ($source === false || !is_dir($source) || $dataRoot === false || $parent === false
        || $parent !== $dataRoot || basename($destination) !== '.legacy-forum'
        || is_link($destination) || file_exists($destination)
        || !is_file($source . '/data/forums.txt')) {
        throw new RuntimeException('The forum source or destination is invalid, or forum data already exists.');
    }
    $stage = $dataRoot . '/.forum-import-' . bin2hex(random_bytes(12));
    if (!mkdir($stage, 0700)) throw new RuntimeException('Cannot create a forum import staging directory.');
    $counts = ['text' => 0, 'binary' => 0, 'bytes' => 0];
    $destinations = [];
    try {
        if (file_put_contents($stage . '/.htaccess', "Require all denied\n") === false) throw new RuntimeException('Cannot protect forum data.');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isLink()) throw new RuntimeException('Symbolic links are not allowed in a forum import.');
            $relative = substr($entry->getPathname(), strlen($source) + 1);
            $parts = preg_split('~[\\\\/]~', $relative);
            $safe = [];
            foreach ($parts as $part) {
                $part = forum_import_utf8($part);
                if ($part === '' || $part === '.' || $part === '..' || rtrim($part, ' .') !== $part
                    || preg_match('~[<>:"|?*\\\\/\x00-\x1f]~', $part)
                    || preg_match('/\A(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|\z)/i', $part)) {
                    throw new RuntimeException('Invalid forum file name.');
                }
                $safe[] = $part;
            }
            if (strlen('data/.legacy-forum/' . implode('/', $safe) . '.data') > 320) throw new RuntimeException('Forum file path is too long for backups.');
            $target = $stage . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $safe);
            if ($entry->isDir()) {
                if (!is_dir($target) && !mkdir($target, 0700, true)) throw new RuntimeException('Cannot create a forum data directory.');
                continue;
            }
            if (!$entry->isFile() || $entry->getSize() > 33554432 || ($counts['bytes'] += $entry->getSize()) > 1073741824) {
                throw new RuntimeException('Forum import exceeds the supported size or contains an unsupported file.');
            }
            $target .= '.data';
            $key = strtolower(str_replace('\\', '/', $target));
            if (isset($destinations[$key]) || file_exists($target)) throw new RuntimeException('Forum file names collide after conversion.');
            $destinations[$key] = true;
            $bytes = file_get_contents($entry->getPathname());
            if ($bytes === false) throw new RuntimeException('Cannot read a forum file.');
            if (forum_import_is_text($relative, $bytes)) {
                $bytes = forum_import_utf8($bytes);
                $counts['text']++;
            } else {
                $counts['binary']++;
            }
            if (file_put_contents($target, $bytes, LOCK_EX) !== strlen($bytes)) throw new RuntimeException('Cannot write a forum data file.');
        }
        if (!rename($stage, $destination)) throw new RuntimeException('Cannot finish the forum import.');
        return $counts;
    } catch (Throwable $e) {
        forum_import_remove_stage($stage);
        throw $e;
    }
}

/** Import only the forum/ subtree of an uploaded ZIP, without executing old PHP. */
function forum_import_zip(string $archive, string $destination, string $password = ''): array
{
    $root = realpath(SITE_ROOT . '/data');
    if ($root === false || realpath(dirname($destination)) !== $root || basename($destination) !== '.legacy-forum'
        || is_link($destination) || file_exists($destination)) throw new RuntimeException('Forum data already exists or destination is invalid.');
    $zip = new ZipArchive();
    if ($zip->open($archive, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Cannot open the forum archive.');
    if ($password !== '' && !$zip->setPassword($password)) { $zip->close(); throw new RuntimeException('Cannot unlock the forum archive.'); }
    $stage = $root . '/.forum-import-' . bin2hex(random_bytes(12));
    if (!mkdir($stage, 0700)) { $zip->close(); throw new RuntimeException('Cannot create staging directory.'); }
    $counts = ['text'=>0, 'binary'=>0, 'bytes'=>0];
    $destinations = [];
    try {
        if ($zip->numFiles > 50000 || file_put_contents($stage . '/.htaccess', "Require all denied\n") === false) throw new RuntimeException('Cannot protect forum data.');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name) || strpos($name, 'forum/') !== 0 || substr($name, -1) === '/') continue;
            $relative = substr($name, 6);
            $parts = explode('/', $relative);
            $safe = [];
            foreach ($parts as $part) {
                $part = forum_import_utf8($part);
                if ($part === '' || $part === '.' || $part === '..' || rtrim($part, ' .') !== $part
                    || preg_match('~[<>:"|?*\\\\/\x00-\x1f]~', $part)
                    || preg_match('/\A(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|\z)/i', $part)) throw new RuntimeException('Invalid archive file name.');
                $safe[] = $part;
            }
            if (strlen('data/.legacy-forum/' . implode('/', $safe) . '.data') > 320) throw new RuntimeException('Forum file path is too long for backups.');
            $stat = $zip->statIndex($i);
            if (!is_array($stat) || $stat['size'] > 33554432 || ($counts['bytes'] += $stat['size']) > 1073741824) throw new RuntimeException('Forum archive is too large.');
            $target = $stage . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $safe) . '.data';
            $key = strtolower(str_replace('\\', '/', $target));
            if (isset($destinations[$key]) || file_exists($target)) throw new RuntimeException('Forum file names collide after conversion.');
            $destinations[$key] = true;
            $dir = dirname($target);
            if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create forum data directory.');
            $bytes = $zip->getFromIndex($i);
            if (!is_string($bytes)) throw new RuntimeException('Cannot read a forum archive file. Check archive encryption.');
            if (forum_import_is_text($relative, $bytes)) { $bytes = forum_import_utf8($bytes); $counts['text']++; }
            else $counts['binary']++;
            if (file_put_contents($target, $bytes, LOCK_EX) !== strlen($bytes)) throw new RuntimeException('Cannot write forum data.');
        }
        if (!is_file($stage . '/data/forums.txt.data')) throw new RuntimeException('Forum archive does not contain forum/data/forums.txt.');
        if (!rename($stage, $destination)) throw new RuntimeException('Cannot finish the forum import.');
        return $counts;
    } catch (Throwable $e) {
        forum_import_remove_stage($stage);
        throw $e;
    } finally { $zip->close(); }
}
