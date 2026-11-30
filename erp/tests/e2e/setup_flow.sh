#!/usr/bin/env bash
# One-time setup page (public/setup.php) for the multi-company version:
# fresh empty database → setup writes .env → owner signs in → first company → setup refuses again.
#   bash tests/e2e/setup_flow.sh
set -u
cd "$(dirname "$0")/../.."
DB=${E2E_DB:-solar_setup_e2e}; DBUSER=${E2E_DBUSER:-solar}; DBPASS=${E2E_DBPASS:-solarpw}; PORT=${E2E_PORT:-8093}
W=$(mktemp -d); PASS=0; FAIL=0; FAILS=()
DOM=sygmatest.in; O="http://admin.$DOM:$PORT"; C="http://alpha.$DOM:$PORT"
RES=(--resolve "admin.$DOM:$PORT:127.0.0.1" --resolve "alpha.$DOM:$PORT:127.0.0.1")
ok()   { PASS=$((PASS+1)); printf '  \e[32m✓\e[0m %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); FAILS+=("$1"); printf '  \e[31m✗ %s\e[0m\n' "$1"; }
eq()   { [ "$2" == "$3" ] && ok "$1" || bad "$1 (expected '$3', got '$2')"; }
has()  { [[ "$2" == *"$3"* ]] && ok "$1" || bad "$1 (expected to contain '$3', got '${2:0:200}')"; }
c()    { curl -s "${RES[@]}" -b "$1" -c "$1" "${@:2}"; }
tok()  { c "$1" "$2" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
setup() { curl -s "${RES[@]}" -o "$W/setup.html" -w '%{http_code}' --data-urlencode "domain=$DOM" --data-urlencode scheme=http --data-urlencode "db_name=$DB" \
  --data-urlencode "db_user=$DBUSER" --data-urlencode "db_pass=$DBPASS" --data-urlencode db_host=localhost --data-urlencode owner_name=Owner \
  --data-urlencode owner_email=owner@$DOM --data-urlencode "owner_password=$1" --data-urlencode "owner_password2=$1" "$O/setup.php"; }

printf '\n\e[1m== Setup page\e[0m\n'
mysql -u"$DBUSER" -p"$DBPASS" -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null || { echo "Cannot create $DB"; exit 1; }
[ -f .env ] && mv .env "$W/env.backup"
restore() { pkill -f "spark serve --host 127.0.0.1 --port $PORT" 2>/dev/null; pkill -f -- "-S 127.0.0.1:$PORT" 2>/dev/null; rm -f .env; [ -f "$W/env.backup" ] && mv "$W/env.backup" .env; }
trap restore EXIT
(php spark serve --host 127.0.0.1 --port "$PORT" > "$W/serve.log" 2>&1 &)
for i in $(seq 1 30); do curl -s -o /dev/null "${RES[@]}" "$O/setup.php" && break; sleep 1; done
has "setup page opens while there is no .env" "$(curl -s "${RES[@]}" "$O/setup.php")" "Set up the multi-company version"
r=$(curl -s "${RES[@]}" --data-urlencode "domain=$DOM" --data-urlencode "db_name=$DB" --data-urlencode "db_user=$DBUSER" --data-urlencode db_pass=wrong --data-urlencode db_host=localhost \
  --data-urlencode owner_email=owner@$DOM --data-urlencode owner_password=Owner#Pass2026 --data-urlencode owner_password2=Owner#Pass2026 "$O/setup.php")
has "wrong database password is explained" "$r" "Cannot connect to the database"
r=$(curl -s "${RES[@]}" --data-urlencode "domain=$DOM" --data-urlencode "db_name=$DB" --data-urlencode "db_user=$DBUSER" --data-urlencode "db_pass=$DBPASS" --data-urlencode db_host=evil.example.com \
  --data-urlencode owner_email=owner@$DOM --data-urlencode owner_password=Owner#Pass2026 --data-urlencode owner_password2=Owner#Pass2026 "$O/setup.php")
has "remote database host refused" "$r" "must be on this server"
eq "nothing written after errors" "$( [ -f .env ] && echo yes || echo no)" "no"
eq "setup saves the settings" "$(setup 'Owner#Pass2026')|$(grep -c 'Setup complete' "$W/setup.html")" "200|1"
ENV=$(cat .env)
has ".env: multi-company on, owner address" "$ENV" "saas.ownerHosts = 'admin.$DOM'"
has ".env: new encryption key" "$ENV" "encryption.key = hex2bin:"
has ".env: password stored only as a hash" "$ENV" "saas.ownerPasswordHash = '\$2y\$"
eq ".env: plain password not stored" "$(grep -c 'Owner#Pass2026' .env)" "0"
eq "setup refuses once done" "$(setup 'Other#Pass2026')|$(grep -c 'Already set up' "$W/setup.html")" "403|1"

printf '\n\e[1m== Owner panel after setup\e[0m\n'
pkill -f "spark serve --host 127.0.0.1 --port $PORT" 2>/dev/null; pkill -f -- "-S 127.0.0.1:$PORT" 2>/dev/null; sleep 1
(php spark serve --host 127.0.0.1 --port "$PORT" > "$W/serve.log" 2>&1 &)
for i in $(seq 1 30); do curl -s -o /dev/null "${RES[@]}" "$O/owner/login" && break; sleep 1; done
T=$(tok "$W/o" "$O/owner/login")
eq "owner signs in with the password chosen in setup" "$(c "$W/o" -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "csrf_test_name=$T" --data-urlencode email=owner@$DOM --data-urlencode password=Owner#Pass2026 "$O/owner/login")" "303 $O/owner"
eq "owner login saved" "$(mysql -N -u"$DBUSER" -p"$DBPASS" "$DB" -e "select concat(name,'/',email) from saas_owners" 2>/dev/null)" "Owner/owner@$DOM"
T=$(tok "$W/o" "$O/owner/companies/new")
r=$(c "$W/o" -o /dev/null -w '%{http_code} %{redirect_url}' -F "csrf_test_name=$T" -F name="Alpha Solar" -F code=alpha -F domain=alpha.$DOM -F status=active -F 'on[quotations]=1' -F admin_email=boss@alpha.test -F admin_password='Alpha#2026pw' "$O/owner/companies")
has "first company created from the owner panel" "$r" "/owner/companies/"
T=$(tok "$W/a" "$C/login")
eq "company admin signs in at alpha.$DOM" "$(c "$W/a" -o /dev/null -w '%{http_code}' --data-urlencode "csrf_test_name=$T" --data-urlencode email=boss@alpha.test --data-urlencode password='Alpha#2026pw' "$C/login")|$(c "$W/a" -o /dev/null -w '%{http_code}' "$C/admin")" "303|200"

printf '\n\e[1mResult: %d passed, %d failed\e[0m\n' "$PASS" "$FAIL"
for f in "${FAILS[@]}"; do printf '  - %s\n' "$f"; done
[ "$FAIL" -eq 0 ]
