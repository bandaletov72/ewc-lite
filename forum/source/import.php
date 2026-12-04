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

/** Restore referenced pictures without changing the backup or existing files. */
function forum_import_restore_images(string $backupRoot, string $siteHost): array
{
    $backupRoot = realpath($backupRoot);
    $siteRoot = realpath(SITE_ROOT);
    $forumRoot = realpath(SITE_ROOT . '/data/.legacy-forum/data');
    if ($backupRoot === false || $siteRoot === false || $forumRoot === false || !is_dir($backupRoot)
        || is_link(SITE_ROOT . '/data/.legacy-forum')) throw new RuntimeException('Forum or backup not found.');
    $descriptor = $forumRoot . '/forums.txt.data';
    if (is_link($descriptor) || !is_file($descriptor) || filesize($descriptor) > 16777216) throw new RuntimeException('Forum sections not found.');
    $publicSections = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)file_get_contents($descriptor)) as $line) {
        $fields = explode('|', $line);
        if (count($fields) >= 11 && ctype_digit($fields[1]) && trim($fields[10]) === '0') $publicSections[$fields[1]] = true;
    }
    $paths = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($forumRoot, FilesystemIterator::SKIP_DOTS));
    $siteHost = preg_replace('/^www\./', '', strtolower(preg_replace('/:\d+$/', '', $siteHost)));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->isLink() || $file->getSize() > 16777216 || !preg_match('/\Atopic[0-9]+\.txt\.data\z/', $file->getFilename())
            || !isset($publicSections[basename(dirname($file->getPathname()))])) continue;
        $text = file_get_contents($file->getPathname());
        if (!is_string($text)) throw new RuntimeException('Cannot read a forum topic.');
        preg_match_all('~\[img\]\s*([^\[\]<>\s]+)\s*\[/img\]|<img\s[^>]*?src\s*=\s*["\']([^"\']+)["\']~iu', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $url = html_entity_decode($match[1] !== '' ? $match[1] : $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $parsed = parse_url($url);
            if ($parsed === false || isset($parsed['user']) || isset($parsed['pass'])) continue;
            $host = preg_replace('/^www\./', '', strtolower($parsed['host'] ?? ''));
            if ($host !== '' && ($siteHost === '' || $host !== $siteHost)) continue;
            if (isset($parsed['scheme']) && !in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) continue;
            $path = ltrim(rawurldecode($parsed['path'] ?? ''), '/');
            if (strpos($path, '..') !== false || !preg_match('~\A(?:uploads|uploads2016|gallery|images|i/forum)/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|gif|webp)\z~i', $path)) continue;
            $paths[$path] = true;
            if (count($paths) > 10000) throw new RuntimeException('Too many referenced images.');
        }
    }
    $result = ['restored' => 0, 'existing' => 0, 'missing' => 0, 'missing_paths' => []];
    foreach (array_keys($paths) as $path) {
        $existing = $siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (file_exists($existing) || is_link($existing)) { $result['existing']++; continue; }
        $source = realpath($backupRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
        if ($source === false || strpos($source, $backupRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($source)
            || filesize($source) > 33554432 || !function_exists('getimagesize') || @getimagesize($source) === false) {
            $result['missing']++;
            if (count($result['missing_paths']) < 100) $result['missing_paths'][] = $path;
            continue;
        }
        $parts = explode('/', $path); $name = array_pop($parts); $directory = $siteRoot;
        foreach ($parts as $part) {
            $directory .= DIRECTORY_SEPARATOR . $part;
            if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) throw new RuntimeException('Unsafe image destination.');
            if (!is_dir($directory) && !mkdir($directory, 0755) && !is_dir($directory)) throw new RuntimeException('Cannot create image directory.');
            $real = realpath($directory);
            if ($real === false || strpos($real, $siteRoot . DIRECTORY_SEPARATOR) !== 0) throw new RuntimeException('Unsafe image destination.');
        }
        $destination = $directory . DIRECTORY_SEPARATOR . $name;
        if (file_exists($destination) || is_link($destination)) { $result['existing']++; continue; }
        $input = fopen($source, 'rb'); $output = @fopen($destination, 'xb');
        if (!$input || !$output) { if (is_resource($input)) fclose($input); throw new RuntimeException('Cannot restore image.'); }
        try { if (stream_copy_to_stream($input, $output) !== filesize($source)) throw new RuntimeException('Cannot restore complete image.'); }
        catch (Throwable $error) { fclose($input); fclose($output); @unlink($destination); throw $error; }
        fclose($input); fclose($output); $result['restored']++;
    }
    return $result;
}

/** Allow restoring missing public forum images from an archive with original paths. */
function forum_import_restore_images_zip(string $archive, string $siteHost): array
{
    if (!is_file($archive) || filesize($archive) > 25165824) throw new RuntimeException('Image ZIP is too large.');
    $dataRoot = realpath(SITE_ROOT . '/data');
    if ($dataRoot === false) throw new RuntimeException('Data directory not found.');
    $stage = $dataRoot . '/.forum-images-' . bin2hex(random_bytes(12));
    if (!mkdir($stage, 0700)) throw new RuntimeException('Cannot prepare image archive.');
    $zip = new ZipArchive();
    try {
        if ($zip->open($archive, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Invalid image ZIP.');
        if ($zip->numFiles > 10000) throw new RuntimeException('Too many image files.');
        $total = 0; $seen = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'] ?? '';
            if (!is_string($name) || $name === '') throw new RuntimeException('Invalid image ZIP entry.');
            if (substr($name, -1) === '/') continue;
            if (strpos($name, '..') !== false || !preg_match('~\A(?:uploads|uploads2016|gallery|images|i/forum)/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|gif|webp)\z~i', $name)
                || isset($seen[strtolower($name)]) || ($stat['size'] ?? -1) < 0 || $stat['size'] > 33554432
                || ($total += $stat['size']) > 268435456) throw new RuntimeException('Unsafe image ZIP entry.');
            $seen[strtolower($name)] = true;
            $target = $stage . '/' . $name;
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true) && !is_dir(dirname($target))) throw new RuntimeException('Cannot prepare image directory.');
            $in = $zip->getStream($name); $out = @fopen($target, 'xb');
            if (!$in || !$out) { if (is_resource($in)) fclose($in); throw new RuntimeException('Cannot read image ZIP entry.'); }
            try { if (stream_copy_to_stream($in, $out, $stat['size'] + 1) !== $stat['size']) throw new RuntimeException('Invalid image ZIP size.'); }
            finally { fclose($in); fclose($out); }
        }
        return forum_import_restore_images($stage, $siteHost);
    } finally {
        $zip->close();
        forum_import_remove_stage($stage);
    }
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
