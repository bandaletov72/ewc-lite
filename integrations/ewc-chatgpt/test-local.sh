#!/usr/bin/env bash
# Usage: bash test-local.sh /path/to/unsigned-candidate-install.zip [php-binary]
set -euo pipefail
test_dir=$(cd "$(dirname "$0")" && pwd)
archive=$(realpath "${1:?pass the install archive}")
php=${2:-php}
tmp=$(mktemp -d)
pid=
trap '[ -z "$pid" ] || kill "$pid" 2>/dev/null || true; rm -rf "$tmp"' EXIT
unzip -q "$archive" -d "$tmp"
cd "$tmp/php-site"
export EWC_TEST_CALLBACK=${EWC_TEST_CALLBACK:-https://connector.example.com/connect/callback}
"$php" <<'PHP'
<?php
define('SITE_ROOT', getcwd());
require SITE_ROOT.'/app/site.php';
require SITE_ROOT.'/admin/files.php';
require SITE_ROOT.'/admin/access.php';
admin_write_record(SITE_ROOT.'/admin/.access.php', ['user'=>'fixtureadmin','password'=>password_hash('local-fixture-9415',PASSWORD_BCRYPT)]);
admin_write_record(SITE_ROOT.'/admin/.chatgpt-connect.php',['callback'=>getenv('EWC_TEST_CALLBACK')]);
admin_write_record(SITE_ROOT.'/data/content-api.php',['hash'=>hash('sha256','ewc_'.str_repeat('e',64)),'access'=>'read','gpt'=>true,'preview_key'=>str_repeat('a',64)]);
PHP
port=28849
mkdir "$tmp/sessions"
"$php" -d session.save_path="$tmp/sessions" -S "127.0.0.1:$port" router.php >"$tmp/server.log" 2>&1 &
pid=$!
for tries in {1..30}; do
  kill -0 "$pid"
  if curl -fsS --noproxy '*' "http://127.0.0.1:$port/" >/dev/null 2>&1; then break; fi
  sleep .1
done
EWC_TEST_PORT=$port python3 "$test_dir/test-http.py"
