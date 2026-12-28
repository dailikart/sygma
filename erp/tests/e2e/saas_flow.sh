#!/usr/bin/env bash
# Multi-company (SaaS) mode: owner control panel and separation between companies.
#
#   bash tests/e2e/saas_flow.sh
#
# Creates a fresh database, starts the app with saas.enabled, then drives the owner
# panel (127.0.0.1) and two companies (suna.test, moonb.test) over HTTP.
# Needs MySQL/MariaDB (user with CREATE DATABASE) and PHP. Restores .env afterwards.
set -u
cd "$(dirname "$0")/../.."

DB=${E2E_DB:-solar_saas_e2e}
DBUSER=${E2E_DBUSER:-solar}
DBPASS=${E2E_DBPASS:-solarpw}
PORT=${E2E_PORT:-8091}
W=$(mktemp -d)
D=$(date +%F)
PASS=0; FAIL=0; FAILS=()
O="http://127.0.0.1:$PORT"; SA="http://suna.test:$PORT"; SB="http://moonb.test:$PORT"; GH="http://ghost.test:$PORT"
RES=(--resolve "quotes.test:$PORT:127.0.0.1" --resolve "suna.test:$PORT:127.0.0.1" --resolve "moonb.test:$PORT:127.0.0.1" --resolve "ghost.test:$PORT:127.0.0.1")

ok()   { PASS=$((PASS+1)); printf '  \e[32m✓\e[0m %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); FAILS+=("$1"); printf '  \e[31m✗ %s\e[0m\n' "$1"; }
eq()   { [ "$2" == "$3" ] && ok "$1" || bad "$1 (expected '$3', got '$2')"; }
has()  { [[ "$2" == *"$3"* ]] && ok "$1" || bad "$1 (expected to contain '$3', got '${2:0:200}')"; }
hasnt() { [[ "$2" != *"$3"* ]] && ok "$1" || bad "$1 (should not contain '$3')"; }
section() { printf '\n\e[1m== %s\e[0m\n' "$1"; }
q()    { mysql -N -B -u"$DBUSER" -p"$DBPASS" "$DB" -e "$1" 2>/dev/null | tr '\t' '|'; }
c()    { curl -s "${RES[@]}" -b "$1" -c "$1" "${@:2}"; }                                     # c jar url [args]
get()  { c "$1" "$2"; }
code() { c "$1" -o /dev/null -w '%{http_code}' "$2"; }
tok()  { get "$1" "$2" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
post() { local j=$1 p=$2 u=$3; shift 3; c "$j" -o "$W/last.html" -w '%{http_code} %{redirect_url}' -F "csrf_test_name=$(tok "$j" "$p")" "$@" "$u"; }
flash() { get "$1" "$2" | grep -o 'alert alert-[a-z]* [^>]*>[^<]*' | sed 's/.*>//' | head -2 | tr '\n' ' '; }
login() { rm -f "$1"; local t; t=$(tok "$1" "$2/login"); c "$1" -o /dev/null -w '%{http_code}' --data-urlencode "csrf_test_name=$t" --data-urlencode "email=$3" --data-urlencode "password=$4" "$2/login"; }
ologin() { local t; t=$(tok "$1" "$O/owner/login"); c "$1" -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "csrf_test_name=$t" --data-urlencode "email=$2" --data-urlencode "password=$3" "$O/owner/login"; }

section "Setup: fresh database, multi-company .env, app server"
LOGF=writable/logs/log-$D.log; LOGSTART=$( [ -f "$LOGF" ] && wc -l < "$LOGF" || echo 0 )
mysql -u"$DBUSER" -p"$DBPASS" -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null || { echo "Cannot create $DB"; exit 1; }
[ -f .env ] && cp .env "$W/env.backup"
cat > .env <<EOF
CI_ENVIRONMENT = development
app.baseURL = 'http://127.0.0.1:$PORT/'
database.default.hostname = localhost
database.default.database = $DB
database.default.username = $DBUSER
database.default.password = '$DBPASS'
database.default.DBDriver = MySQLi
saas.enabled = true
saas.ownerHosts = '127.0.0.1'
saas.baseDomain = 'test'
saas.ownerEmail = 'owner@sygma.test'
saas.ownerPassword = 'Owner#Pass2026'
saas.secret = 'saas-e2e-secret-0123456789'
encryption.key = hex2bin:0db75599c1c20b5598c951f2e5b4659fe880ecea66ea062a5826579329c1739e
EOF
FPORT=$((PORT+7))
restore() { pkill -f "spark serve --host 127.0.0.1 --port $PORT" 2>/dev/null; pkill -f -- "-S 127.0.0.1:$FPORT" 2>/dev/null; pkill -f -- "-S 127.0.0.1:$PORT" 2>/dev/null; [ -f "$W/env.backup" ] && cp "$W/env.backup" .env || rm -f .env; }
trap restore EXIT
(php spark serve --host 127.0.0.1 --port "$PORT" > "$W/serve.log" 2>&1 &)
for i in $(seq 1 30); do curl -s -o /dev/null "$O/owner/login" && break; sleep 1; done
OJ="$W/owner"

section "Owner panel: address and sign-in"
eq "owner panel sign-in page" "$(code "$OJ" "$O/owner/login")" "200"
eq "company pages are not served on the owner address (→ owner panel)" "$(c "$OJ" -o /dev/null -w '%{http_code} %{redirect_url}' "$O/admin")" "302 $O/owner"
eq "owner panel needs sign-in" "$(c "$OJ" -o /dev/null -w '%{redirect_url}' "$O/owner")" "$O/owner/login"
r=$(ologin "$OJ" owner@sygma.test 'wrong-password'); has "wrong owner password refused" "$(get "$OJ" "$O/owner/login")" "Wrong email or password"
eq "first sign-in with the owner from .env" "$(ologin "$OJ" owner@sygma.test 'Owner#Pass2026')" "303 $O/owner"
eq "owner login stored (hashed)" "$(q "select concat(count(*),'/',sum(password_hash like '\$2y\$%')) from saas_owners")" "1/1"
has "dashboard: no companies yet" "$(get "$OJ" "$O/owner")" "No companies yet"

section "Create two companies"
r=$(post "$OJ" "$O/owner/companies/new" "$O/owner/companies" -F name="Sun A Energy" -F code=suna -F domain=suna.test -F contact_name=Arun -F phone=9000000001 -F email=a@suna.test \
  -F state="Tamil Nadu" -F gstin=33ABCDE1234F1Z5 -F status=active -F plan=Standard -F expires_on="$(date -d '+1 year' +%F)" \
  -F 'on[leads]=1' -F 'on[quotations]=1' -F 'on[design]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[accounts]=1' -F 'on[tally]=1' -F 'on[invoices.loan]=1' -F 'on[invoices.einvoice]=1' \
  -F admin_email=boss@suna.test -F admin_password='SunA#2026pw')
has "company A created → its page" "$r" "/owner/companies/"
AID=$(q "select id from saas_companies where code='suna'")
eq "company A row: active, prefix t_suna_" "$(q "select concat(status,'|',db_prefix,'|',domain) from saas_companies where code='suna'")" "active|t_suna_|suna.test"
eq "company A tables created with its prefix" "$(q "select count(*)>40 from information_schema.tables where table_schema='$DB' and table_name like 't\_suna\_%'")" "1"
eq "company A settings: name, GSTIN, state" "$(q "select group_concat(concat(\`key\`,'=',value) order by \`key\` separator ';') from t_suna_settings where \`key\` in ('companyName','companyGstin','companyState')")" "companyGstin=33ABCDE1234F1Z5;companyName=Sun A Energy;companyState=Tamil Nadu"
has "company A modules: AMC off (not ticked)" "$(q "select value from t_suna_settings where \`key\`='off'")" '"amc"'
r=$(post "$OJ" "$O/owner/companies/new" "$O/owner/companies" -F name="Moon B Solar" -F code=moonb -F domain=moonb.test -F state="Karnataka" -F status=trial \
  -F 'on[leads]=1' -F 'on[quotations]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[accounts]=1' -F 'on[amc]=1' \
  -F admin_email=boss@moonb.test -F admin_password='MoonB#2026pw')
BID=$(q "select id from saas_companies where code='moonb'")
eq "company B created (trial, designs off)" "$(q "select status from saas_companies where code='moonb'")|$(q "select value like '%"design"%' from t_moonb_settings where \`key\`='off'")" "trial|1"
r=$(post "$OJ" "$O/owner/companies/new" "$O/owner/companies" -F name="Copy" -F code=suna -F domain=x.test -F admin_email=x@x.test -F admin_password='Abcdefgh1')
has "same company code refused" "$(get "$OJ" "$O/owner/companies/new")" "already used"
r=$(post "$OJ" "$O/owner/companies/new" "$O/owner/companies" -F name="Copy" -F code=other -F domain=suna.test -F admin_email=x@x.test -F admin_password='Abcdefgh1')
has "same address refused" "$(get "$OJ" "$O/owner/companies/new")" "already used"
r=$(post "$OJ" "$O/owner/companies/new" "$O/owner/companies" -F name="Bad" -F code="9bad" -F domain=bad.test -F admin_email=x@x.test -F admin_password='Abcdefgh1')
eq "invalid code refused, nothing created" "$(q "select count(*) from saas_companies")" "2"
eq "only owner tables have no prefix" "$(q "select count(*) from information_schema.tables where table_schema='$DB' and table_name not like 't\_%' and table_name not like 'saas\_%'")" "0"
P=$(get "$OJ" "$O/owner"); has "dashboard lists company A" "$P" "Sun A Energy"; has "…and company B" "$P" "Moon B Solar"

section "Each company at its own address"
eq "unknown address → company not found" "$(curl -s "${RES[@]}" -o "$W/g.html" -w '%{http_code}' "$GH/login")|$(grep -c 'Company not found' "$W/g.html")" "404|1"
has "company A login page shows its name" "$(get "$W/a" "$SA/login")" "Sun A Energy"
eq "company A Super Admin signs in" "$(login "$W/a" "$SA" boss@suna.test 'SunA#2026pw')" "303"
eq "company A admin works" "$(code "$W/a" "$SA/admin")" "200"
eq "company B Super Admin signs in" "$(login "$W/b" "$SB" boss@moonb.test 'MoonB#2026pw')" "303"
eq "A's login does not work at B" "$(login "$W/x" "$SB" boss@suna.test 'SunA#2026pw')|$(code "$W/x" "$SB/admin")" "303|302"
eq "owner panel is not served on a company address" "$(code "$W/a" "$SA/owner")" "404"

section "Data stays inside its company"
r=$(post "$W/a" "$SA/admin/leads/new" "$SA/admin/leads/save" -F name="Alpha Only Lead" -F phone=9111111111 -F customer_type=b2c -F required_kw=3 -F source=Referral -F next_followup_date="$D")
eq "lead saved in company A's table" "$(q "select count(*) from t_suna_leads where name='Alpha Only Lead'")|$(q "select count(*) from t_moonb_leads where name='Alpha Only Lead'")" "1|0"
has "A sees its lead" "$(get "$W/a" "$SA/admin/leads")" "Alpha Only Lead"
hasnt "B does not see A's lead" "$(get "$W/b" "$SB/admin/leads")" "Alpha Only Lead"
LID=$(q "select id from t_suna_leads where name='Alpha Only Lead'")
eq "B cannot open A's lead by its number" "$(code "$W/b" "$SB/admin/leads/$LID")" "404"
php -r '$i=imagecreatetruecolor(40,30);imagefill($i,0,0,imagecolorallocate($i,200,100,20));imagejpeg($i,$argv[1]);' "$W/logo.jpg"
r=$(post "$W/a" "$SA/admin/settings" "$SA/admin/settings" -F "logo=@$W/logo.jpg")
LP=$(q "select value from t_suna_settings where \`key\`='logoPath'")
eq "A's logo stored in A's own upload folder" "$( [ -n "$LP" ] && [ -f "writable/uploads/tenants/suna/$LP" ] && echo yes)" "yes"
eq "A's logo served at A, not at B" "$(code "$W/a" "$SA/branding/logo")|$(code "$W/b" "$SB/branding/logo")" "200|404"
SID=$(grep -P '\tsy_suna\t' "$W/a" | awk '{print $7}')
printf '127.0.0.1\tFALSE\t/\tFALSE\t0\tsy_moonb\t%s\n' "$SID" > "$W/stolen"
eq "A's session cookie replayed at B does not log in" "$(curl -s "${RES[@]}" -b "$W/stolen" -o /dev/null -w '%{http_code}' -H "Cookie: sy_moonb=$SID" "$SB/admin")" "302"

section "Modules per company"
eq "A: AMC switched off → back to dashboard" "$(c "$W/a" -o /dev/null -w '%{http_code}' "$SA/admin/amc")" "302"
has "…with a note" "$(get "$W/a" "$SA/admin")" "is not in your plan"
eq "B: AMC on" "$(code "$W/b" "$SB/admin/amc")" "200"
eq "B: 3D designs off, A: on" "$(c "$W/b" -o /dev/null -w '%{http_code}' "$SB/admin/designs")|$(code "$W/a" "$SA/admin/designs")" "302|200"
eq "company admins cannot manage modules themselves" "$(code "$W/a" "$SA/admin/features")" "403"
CF=$(get "$OJ" "$O/owner/companies/$BID")
has "company page shows usage" "$CF" "Active users"; has "…and warns that the address has no DNS record yet (create the sub-domain)" "$CF" "does not open yet"; has "…and the Super Admin login" "$CF" "boss@moonb.test"; has "…database up to date" "$CF" "Up to date"
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID" -F name="Moon B Solar" -F domain=moonb.test -F status=trial -F max_users=1 \
  -F 'on[leads]=1' -F 'on[quotations]=1' -F 'on[design]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[accounts]=1' -F 'on[amc]=1')
eq "owner switches designs on for B" "$(code "$W/b" "$SB/admin/designs")" "200"

section "Plans: Basic / Business / Pro, locked items, B2C-only"
has "owner form offers the plans" "$(get "$OJ" "$O/owner/companies/$BID")" "Basic – 10 users"
BASIC=(); for k in leads quotations invoices projects projects.payment projects.eb projects.subsidy inventory purchase accounts; do BASIC+=(-F "on[$k]=1"); done
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID" -F name="Moon B Solar" -F domain=moonb.test -F status=trial -F max_users=1 -F plan=Basic "${BASIC[@]}")
eq "plan saved" "$(q "select plan from saas_companies where id=$BID")" "Basic"
eq "Basic: income & expenses open, full accounts locked" "$(code "$W/b" "$SB/admin/incomes")|$(c "$W/b" -o /dev/null -w '%{http_code}' "$SB/admin/accounts/day-book")" "200|302"
has "…note names the plan that has it" "$(get "$W/b" "$SB/admin")" "Full accounts is not in your plan – it comes with the Pro plan"
eq "Basic: purchase bills open, purchase orders locked" "$(code "$W/b" "$SB/admin/purchases")|$(c "$W/b" -o /dev/null -w '%{http_code}' "$SB/admin/purchase-orders")" "200|302"
BM=$(get "$W/b" "$SB/admin")
has "admin sees locked items with a lock" "$BM" "admin/plan?f=accounts.full"; has "…also whole modules (payroll)" "$BM" "admin/plan?f=payroll"
PL=$(get "$W/b" "$SB/admin/plan?f=payroll")
has "Your Plan page: current plan" "$PL" "Your plan</span>"; has "…the locked feature and its plan" "$PL" "comes with the <strong>Pro</strong> plan"
has "B2B off: customer type hidden on the lead form" "$(get "$W/b" "$SB/admin/leads/new")" "d-none\"><label class=\"form-label\">Customer type"
r=$(post "$W/b" "$SB/admin/leads/new" "$SB/admin/leads/save" -F name="Factory Lead" -F phone=9000011122 -F customer_type=b2b -F required_kw=10)
eq "…a B2B lead posted anyway is saved as B2C" "$(q "select customer_type from t_moonb_leads where phone='9000011122'")" "b2c"
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID" -F name="Moon B Solar" -F domain=moonb.test -F status=trial -F max_users=1 -F plan= \
  -F 'on[leads]=1' -F 'on[leads.b2b]=1' -F 'on[quotations]=1' -F 'on[design]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[purchase.orders]=1' -F 'on[accounts]=1' -F 'on[accounts.full]=1' -F 'on[amc]=1')
eq "custom again: day book and purchase orders open" "$(code "$W/b" "$SB/admin/accounts/day-book")|$(code "$W/b" "$SB/admin/purchase-orders")" "200|200"

section "Plan limits, suspend, expiry"
r=$(post "$W/b" "$SB/admin/users/new" "$SB/admin/users/save" -F username=extra -F email=extra@moonb.test -F password='Passw0rd!x' -F 'roles[]=marketing')
has "B (max 1 user) cannot add a second user" "$(get "$W/b" "$SB/admin/users/new")" "plan allows 1 active users"
eq "…no user added" "$(q "select count(*) from t_moonb_users")" "1"
r=$(post "$OJ" "$O/owner/companies/$AID" "$O/owner/companies/$AID" -F name="Sun A Energy" -F domain=suna.test -F status=suspended -F suspend_note="Payment pending. Call 7540096575." \
  -F 'on[leads]=1' -F 'on[design]=1' -F 'on[quotations]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[accounts]=1')
eq "suspended company A: blocked with the owner's message" "$(c "$W/a" -o "$W/s.html" -w '%{http_code}' "$SA/admin")|$(grep -c 'Payment pending' "$W/s.html")" "403|1"
eq "…login page too" "$(code "$W/x" "$SA/login")" "403"
eq "B unaffected" "$(code "$W/b" "$SB/admin")" "200"
r=$(post "$OJ" "$O/owner/companies/$AID" "$O/owner/companies/$AID" -F name="Sun A Energy" -F domain=suna.test -F status=active -F expires_on="$(date -d '-1 day' +%F)" \
  -F 'on[leads]=1' -F 'on[design]=1' -F 'on[quotations]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[accounts]=1')
eq "expired subscription → notice" "$(c "$W/a" -o "$W/s.html" -w '%{http_code}' "$SA/admin")|$(grep -q 'Subscription ended' "$W/s.html" && echo shown)" "403|shown"
has "dashboard counts it as expired" "$(get "$OJ" "$O/owner?show=expired")" "Sun A Energy"
r=$(post "$OJ" "$O/owner/companies/$AID" "$O/owner/companies/$AID" -F name="Sun A Energy" -F domain=suna.test -F status=active -F expires_on="$(date -d '+5 day' +%F)" \
  -F 'on[leads]=1' -F 'on[design]=1' -F 'on[quotations]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[accounts]=1')
has "renewed: works again, admin warned 5 days before the end" "$(get "$W/a" "$SA/admin")" "subscription ends in 5 days"
has "owner dashboard: expiring soon" "$(get "$OJ" "$O/owner?show=expiring")" "Sun A Energy"

section "Support login, Super Admin reset, database updates"
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID/support"); LOC=${r#* }
has "support login goes to company B's address" "$LOC" "$SB/saas/support/"
eq "one-time link signs in as B's Super Admin" "$(curl -s "${RES[@]}" -c "$W/sup" -b "$W/sup" -o /dev/null -w '%{http_code} %{redirect_url}' "$LOC")" "302 $SB/admin"
eq "…and B's admin pages open" "$(code "$W/sup" "$SB/admin/users")" "200"
eq "the same link cannot be used again" "$(curl -s "${RES[@]}" -o /dev/null -w '%{http_code}' "$LOC")" "404"
eq "B's link does not work at A" "$(curl -s "${RES[@]}" -o /dev/null -w '%{http_code}' "${LOC/moonb.test/suna.test}")" "404"
eq "support login recorded in B's user log" "$(q "select count(*) from t_moonb_activity_log where action='support_login'")" "1"
r=$(post "$OJ" "$O/owner/companies/$AID" "$O/owner/companies/$AID/admin" -F admin_email=new@suna.test -F admin_password='Fresh#Pw2026')
eq "owner resets A's Super Admin login" "$(login "$W/a2" "$SA" new@suna.test 'Fresh#Pw2026')|$(code "$W/a2" "$SA/admin")" "303|200"
r=$(post "$OJ" "$O/owner" "$O/owner/migrate-all")
has "database updates for all companies" "$(get "$OJ" "$O/owner")" "2 companies up to date"
mysql -u"$DBUSER" -p"$DBPASS" "$DB" -e "DELETE FROM t_moonb_migrations WHERE class LIKE '%EInvoice'; ALTER TABLE t_moonb_invoices DROP COLUMN irn, DROP COLUMN irn_ack_no, DROP COLUMN irn_ack_date, DROP COLUMN irn_qr;" 2>/dev/null
has "company page shows the waiting update" "$(get "$OJ" "$O/owner/companies/$BID")" "1 update(s) waiting"
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID/migrate")
eq "owner runs it for B" "$(q "select count(*) from information_schema.columns where table_schema='$DB' and table_name='t_moonb_invoices' and column_name='irn'")" "1"
mysql -u"$DBUSER" -p"$DBPASS" "$DB" -e "DELETE FROM t_suna_migrations WHERE class LIKE '%TravelAllowance'; DROP TABLE t_suna_travel_claims;" 2>/dev/null; rm -f writable/cache/saas_schema_suna
eq "after a deploy, the company's first visit runs the new database update by itself" "$(code "$W/a2" "$SA/admin")|$(q "select count(*) from information_schema.tables where table_schema='$DB' and table_name='t_suna_travel_claims'")" "200|1"

section "Demo company: sample data, nightly reset, other companies untouched"
SNAP_A=$(q "select concat((select count(*) from t_suna_leads),'/',(select count(*) from t_suna_users),'/',(select count(*) from information_schema.tables where table_schema='$DB' and table_name like 't\_suna\_%'))")
FILES_A=$(find writable/uploads/tenants/suna -type f | wc -l)
r=$(post "$OJ" "$O/owner/companies/new" "$O/owner/companies" -F name="Sygma Demo Solar" -F code=demob -F domain=demob.test -F status=active -F is_demo=1 \
  -F 'on[leads]=1' -F 'on[quotations]=1' -F 'on[design]=1' -F 'on[projects]=1' -F 'on[inventory]=1' -F 'on[purchase]=1' -F 'on[accounts]=1' -F 'on[amc]=1' -F 'on[payroll]=1' \
  -F admin_email=show@demob.test -F admin_password='Demo#Show2026')
DID=$(q "select id from saas_companies where code='demob'")
eq "demo company created with sample data (leads, invoices, projects, employees)" "$(q "select concat((select count(*)>5 from t_demob_leads),'/',(select count(*)>3 from t_demob_invoices),'/',(select count(*)>3 from t_demob_projects),'/',(select count(*)>0 from t_demob_employees))")" "1/1/1/1"
eq "…its own photos and documents copied" "$( [ "$(find writable/uploads/tenants/demob -type f | wc -l)" -gt 10 ] && echo yes)" "yes"
eq "…dates moved to today (newest record is today)" "$(q "select date(greatest((select max(created_at) from t_demob_leads),(select max(created_at) from t_demob_invoices),(select max(created_at) from t_demob_projects)))=curdate()")" "1"
eq "other company untouched: same leads, users, tables" "$(q "select concat((select count(*) from t_suna_leads),'/',(select count(*) from t_suna_users),'/',(select count(*) from information_schema.tables where table_schema='$DB' and table_name like 't\_suna\_%'))")" "$SNAP_A"
eq "…and the same files" "$(find writable/uploads/tenants/suna -type f | wc -l)" "$FILES_A"
eq "no table outside the companies' prefixes" "$(q "select count(*) from information_schema.tables where table_schema='$DB' and table_name not like 't\_%' and table_name not like 'saas\_%'")" "0"
RESD=(--resolve "demob.test:$PORT:127.0.0.1"); SD="http://demob.test:$PORT"
dl() { curl -s "${RES[@]}" "${RESD[@]}" -b "$1" -c "$1" "${@:2}"; }
T=$(dl "$W/d" "$SD/login" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
eq "owner's Super Admin login kept after loading the sample data" "$(dl "$W/d" -o /dev/null -w '%{http_code}' --data-urlencode "csrf_test_name=$T" --data-urlencode email=show@demob.test --data-urlencode password='Demo#Show2026' "$SD/login")" "303"
DH=$(dl "$W/d" "$SD/admin"); [[ "$DH" == *"Demo company"* ]] && ok "demo banner shown" || bad "demo banner shown"
eq "sample logins share the Super Admin password" "$(q "select count(distinct secret2) from t_demob_auth_identities where type='email_password'")" "1"
T=$(dl "$W/d" "$SD/admin/settings" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
dl "$W/d" -o /dev/null --data-urlencode "csrf_test_name=$T" --data-urlencode companyName=Hacked "$SD/admin/settings"
eq "settings are view-only in the demo" "$(q "select value from t_demob_settings where \`key\`='companyName'")" "Sygma Demo Solar"
q "insert into t_demob_leads (name, phone, status, created_at) values ('Typed during a demo', '9000000099', 'new', now())"
r=$(post "$OJ" "$O/owner/companies/$DID" "$O/owner/companies/$DID/demo-reset")
eq "owner 'Reset demo data now' removes what was typed" "$(q "select count(*) from t_demob_leads where name='Typed during a demo'")" "0"
q "insert into t_demob_leads (name, phone, status, created_at) values ('Typed yesterday', '9000000098', 'new', now())"; q "update saas_companies set demo_reset_at = now() - interval 1 day where id=$DID"
dl "$W/d" -o /dev/null "$SD/admin"
eq "nightly: first visit of a new day resets the demo" "$(q "select count(*) from t_demob_leads where name='Typed yesterday'")|$(q "select date(demo_reset_at)=curdate() from saas_companies where id=$DID")" "0|1"
eq "other company still untouched after the resets" "$(q "select concat((select count(*) from t_suna_leads),'/',(select count(*) from t_suna_users),'/',(select count(*) from information_schema.tables where table_schema='$DB' and table_name like 't\_suna\_%'))")" "$SNAP_A"
r=$(post "$OJ" "$O/owner/companies/$AID" "$O/owner/companies/$AID/demo-reset"); has "a normal company can never be reset" "$(get "$OJ" "$O/owner/companies/$AID")" "Only a company marked"
has "saas:demo-reset command (cron)" "$(php spark saas:demo-reset 2>&1)" "demob: sample data loaded"

section "Command line (cron) in multi-company mode"
has "plain company commands are refused (must name the company)" "$(php spark amc:remind 2>&1)" "saas:run"
OUT=$(php spark saas:run "amc:remind" 2>&1); has "saas:run runs for each active company" "$OUT" "== moonb"; has "…including A" "$OUT" "== suna"
has "saas:list" "$(php spark saas:list 2>&1)" "moonb.test"
has "saas:migrate" "$(php spark saas:migrate 2>&1)" "suna: up to date"

section "Delete a company"
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID/delete" -F confirm=moonb)
has "active company cannot be deleted" "$(get "$OJ" "$O/owner/companies/$BID")" "Suspend the company first"
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID" -F name="Moon B Solar" -F domain=moonb.test -F status=suspended -F 'on[leads]=1')
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID/delete" -F confirm=wrong)
eq "wrong confirmation keeps it" "$(q "select count(*) from saas_companies where id=$BID")" "1"
r=$(post "$OJ" "$O/owner/companies/$BID" "$O/owner/companies/$BID/delete" -F confirm=moonb)
eq "deleted: row and all t_moonb_ tables gone" "$(q "select count(*) from saas_companies where id=$BID")|$(q "select count(*) from information_schema.tables where table_schema='$DB' and table_name like 't\_moonb\_%'")" "0|0"
eq "company A untouched" "$(q "select count(*) from t_suna_leads where name='Alpha Only Lead'")|$(code "$W/a2" "$SA/admin")" "1|200"
eq "deleted address is not found any more" "$(curl -s "${RES[@]}" -o /dev/null -w '%{http_code}' "$SB/login")" "404"

section "Owner leads (our own sales: Meta ads, website form, demo, quotation, convert)"
eq "Leads page" "$(code "$OJ" "$O/owner/leads")" "200"
r=$(post "$OJ" "$O/owner/leads/new" "$O/owner/leads" -F name="Ravi Kumar" -F company_name="Ravi Solar Works" -F phone="+91 98765 43210" -F email=ravi@ravisolar.test -F source=phone -F city=Madurai -F state=Kerala)
LID=$(q "select id from saas_leads where name='Ravi Kumar'")
eq "lead added (phone cleaned, follow-up today)" "$(q "select concat(phone,'|',stage,'|',next_followup) from saas_leads where id=$LID")" "9876543210|new|$D"
r=$(post "$OJ" "$O/owner/leads/new" "$O/owner/leads" -F name="Ravi again" -F phone=9876543210 -F source=referral -F note="Second call")
eq "same phone → added to the open lead, not a new one" "$(q "select count(*) from saas_leads")|$(q "select count(*) from saas_lead_notes where lead_id=$LID and kind='enquiry'")" "1|1"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID/note" -F kind=call -F text="Interested, wants 5 users" -F next_followup="$(date -d '+2 days' +%F)")
eq "call note → stage Contacted, next follow-up set" "$(q "select concat(stage,'|',next_followup) from saas_leads where id=$LID")" "contacted|$(date -d '+2 days' +%F)"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID/note" -F kind=whatsapp -F contacted_on="$(date -d '-1 day' +%F)" -F text="Sent price list yesterday")
eq "follow-up entered late keeps the contact date" "$(q "select concat(date(created_at),'|',text) from saas_lead_notes where lead_id=$LID and text like '%price list%'")" "$(date -d '-1 day' +%F)|WhatsApp on $(date -d '-1 day' '+%d %b %Y'): Sent price list yesterday"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID/note" -F kind=call -F contacted_on="$(date -d '+3 days' +%F)" -F text="Future date typed by mistake")
eq "…a future contact date is saved as today" "$(q "select date(created_at) from saas_lead_notes where lead_id=$LID and text like 'Future date%'")" "$(date +%F)"
P=$(get "$OJ" "$O/owner/leads"); has "Leads list shows the last contact" "$P" "Future date typed by mistake"; has "…under a Last contact column" "$P" "Last contact"
has "…with the date added next to S.No" "$P" "<th>S.No</th><th>Added</th>"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID" -F name="Ravi Kumar" -F demo_at="$(date -d '+1 day' +%F)T11:00")
eq "demo date → Demo scheduled" "$(q "select concat(stage,'|',demo_at) from saas_leads where id=$LID")" "demo_scheduled|$(date -d '+1 day' +%F) 11:00:00"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID" -F stage=demo_given)
eq "Demo given (date recorded)" "$(q "select concat(stage,'|',demo_given_at is not null) from saas_leads where id=$LID")" "demo_given|1"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID" -F stage=quotation_sent -F quote_plan="Standard yearly" -F quote_users=5 -F quote_amount=36000 -F quote_valid_until="$(date -d '+15 days' +%F)")
eq "quotation saved, Quotation sent" "$(q "select concat(stage,'|',quote_plan,'|',quote_users,'|',quote_amount,'|',quote_sent_at is not null) from saas_leads where id=$LID")" "quotation_sent|Standard yearly|5|36000.00|1"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID" -F stage=won)
eq "cannot mark Won by hand (needs a company)" "$(q "select stage from saas_leads where id=$LID")" "quotation_sent"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID" -F stage=lost)
has "Lost needs a reason" "$(get "$OJ" "$O/owner/leads/$LID")" "reason the lead was lost"
P=$(get "$OJ" "$O/owner/leads/$LID"); has "history shows the stages" "$P" "Demo given → Quotation sent"; has "…the quotation" "$P" "36,000.00"
P=$(get "$OJ" "$O/owner/companies/new?lead=$LID"); has "Create company: filled from the lead" "$P" 'value="Ravi Solar Works"'; has "…code from the company name" "$P" 'value="ravisolarwor"'; has "…plan from the quotation" "$P" 'value="Standard yearly"'
r=$(post "$OJ" "$O/owner/companies/new?lead=$LID" "$O/owner/companies" -F lead_id=$LID -F name="Ravi Solar Works" -F code=ravis -F domain=ravis.test -F state=Kerala -F status=trial -F 'on[leads]=1' -F admin_email=boss@ravis.test -F admin_password='Ravi#2026pw')
RID=$(q "select id from saas_companies where code='ravis'")
eq "company created from the lead → lead Won and linked" "$(q "select concat(stage,'|',company_id) from saas_leads where id=$LID")" "won|$RID"
has "lead page links the company" "$(get "$OJ" "$O/owner/leads/$LID")" "Company: Ravi Solar Works"
# Meta Lead Ads webhook
VT=$(get "$OJ" "$O/owner/leads/settings" | grep -o 'font-monospace" readonly value="[0-9a-f]*' | tail -1 | sed 's/.*value="//')
has "setup page: Meta has not called yet, with what to check" "$(get "$OJ" "$O/owner/leads/settings")" "Meta has not called Sygma yet"
eq "Meta verify: right token → challenge" "$(curl -s "$O/owner/webhooks/meta?hub.mode=subscribe&hub.verify_token=$VT&hub.challenge=4242")" "4242"
eq "Meta verify: wrong token refused" "$(curl -s -o /dev/null -w '%{http_code}' "$O/owner/webhooks/meta?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=1")" "403"
r=$(post "$OJ" "$O/owner/leads/settings" "$O/owner/leads/settings" -F metaAppSecret=test-app-secret -F metaGraphUrl=http://127.0.0.1:9/v19.0)
BODY='{"object":"page","entry":[{"id":"1","time":1,"changes":[{"field":"leadgen","value":{"leadgen_id":"777001","page_id":"1","form_id":"2"}}]}]}'
SIG="sha256=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac test-app-secret | sed 's/.* //')"
eq "Meta lead: bad signature refused" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H 'X-Hub-Signature-256: sha256=00' --data "$BODY" "$O/owner/webhooks/meta")" "403"
LAST=$(get "$OJ" "$O/owner/leads/poll?after=0" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["latest"];')
eq "live alert check needs the owner login" "$(curl -s -o /dev/null -w '%{http_code}' "$O/owner/leads/poll?after=0")" "401"
has "Meta lead: signed call accepted" "$(curl -s -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $SIG" --data "$BODY" "$O/owner/webhooks/meta")" '"added": 1'
curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $SIG" --data "$BODY" "$O/owner/webhooks/meta"
has "live alert: the new ad lead is reported to the open owner panel" "$(get "$OJ" "$O/owner/leads/poll?after=$LAST")" "Facebook / Instagram ad"
has "…owner panel pages carry the live alert" "$(get "$OJ" "$O/owner/leads")" "Turn on new-lead alerts"
eq "Meta lead saved once (repeat ignored), source Meta" "$(q "select concat(count(*),'|',min(source),'|',min(stage)) from saas_leads where external_ref='meta:777001'")" "1|meta|new"
eq "Meta webhook only on the owner address" "$(curl -s "${RES[@]}" -o /dev/null -w '%{http_code}' "$SA/owner/webhooks/meta?hub.mode=subscribe")" "404"
P=$(get "$OJ" "$O/owner/leads/settings")
has "last calls from Meta: the lead and where it went" "$P" "Lead from page 1 → your Leads (added)"
has "…the repeat" "$P" "your Leads (skipped)"
has "…the refused bad signature" "$P" "signature does not match the saved App secret"
has "…the webhook verification" "$P" "Verify token: OK"
has "…and the wrong verify token" "$P" "Verify token did not match"
has "setup steps say to publish the app" "$P" "Publish the app"
# Website demo form (book-demo.php) → owner leads
WOUT=$(cd .. && php -r '$_SERVER["REQUEST_METHOD"]="POST"; $_SERVER["REMOTE_ADDR"]="10.9.9.".rand(1,250); $_POST=["kind"=>"demo","name"=>"Web Visitor","company"=>"Web Solar","phone"=>"9000012345","email"=>"web@websolar.test","type"=>"EPC","volume"=>"10"]; include "book-demo.php";' 2>/dev/null)
has "website demo form answers ok" "$WOUT" '"ok":true'
eq "website demo request is a lead (source website)" "$(q "select concat(name,'|',company_name,'|',source,'|',stage) from saas_leads where phone='9000012345'")" "Web Visitor|Web Solar|website|new"
P=$(get "$OJ" "$O/owner/leads"); has "Leads list shows the website lead" "$P" "Web Visitor"; has "…and the follow-up due counter" "$P" "Follow-up due"
eq "…last received lead first" "$(grep -o 'owner/leads/[0-9]*" class="fw-semibold">[^<]*' <<<"$P" | head -1 | sed 's/.*>//')" "Web Visitor"
has "Leads list has S.No and Added columns" "$P" "<th>S.No</th><th>Added</th>"; has "…and the date added" "$P" "Today</span>"
has "Today counter next to the stage filters" "$P" "Today <span class=\"badge text-bg-light\">$(q "select count(*) from saas_leads where created_at >= curdate()")</span>"
MN=$(q "select name from saas_leads where external_ref='meta:777001'")
B1=${P%%Web Visitor*}; B2=${P%%"$MN"*}
[ ${#B1} -lt ${#B2} ] && ok "newest lead first (website lead above the earlier ad lead)" || bad "newest lead first"
T=$(get "$OJ" "$O/owner/leads?stage=today"); has "Today filter lists today's leads" "$T" "Web Visitor"; has "…including the ad lead" "$T" "$MN"
hasnt "won lead not in the open list" "$P" "Ravi Kumar"
has "won filter shows it" "$(get "$OJ" "$O/owner/leads?stage=won")" "Ravi Kumar"
NID=$(q "select id from saas_leads where phone='9000012345'")
r=$(post "$OJ" "$O/owner/leads/$NID" "$O/owner/leads/$NID/delete")
eq "lead deleted with its history" "$(q "select count(*) from saas_leads where id=$NID")|$(q "select count(*) from saas_lead_notes where lead_id=$NID")" "0|0"
r=$(post "$OJ" "$O/owner/leads/$LID" "$O/owner/leads/$LID/delete")
eq "a lead that became a company is kept" "$(q "select count(*) from saas_leads where id=$LID")" "1"

section "Owner quotations and subscriptions"
r=$(post "$OJ" "$O/owner/business" "$O/owner/business" -F bizName="Instivision Test" -F bizState="Tamil Nadu" -F bizGstin=33AAAAA1111A1Z1 -F bizPhone=9000099999 -F bizBank="UPI: test@upi" -F gstRate=18 -F quoteValidDays=15 -F quoteTerms="Test terms")
eq "business details saved" "$(q "select v from saas_settings where k='bizName'")" "Instivision Test"
r=$(post "$OJ" "$O/owner/business" "$O/owner/business" -F bizName="Instivision Test" -F bizState="Tamil Nadu" -F gstRate=18 -F smtpHost=smtp.example.test -F smtpPort=465 -F smtpUser=noreply@example.test -F smtpPass='Secret#Mail1' -F smtpName=Sygma)
eq "SMTP saved in the owner panel, password stored encrypted" "$(q "select v from saas_settings where k='smtpUser'")|$(q "select left(v,4) from saas_settings where k='smtpPass'")|$(q "select count(*) from saas_settings where v like '%Secret#Mail1%'")" "noreply@example.test|enc:|0"
has "business page shows the SMTP mailbox in use" "$(get "$OJ" "$O/owner/business")" "set here"
r=$(post "$OJ" "$O/owner/business" "$O/owner/business" -F bizName="Instivision Test" -F bizState="Tamil Nadu" -F gstRate=18 -F smtpHost= -F smtpUser= -F smtpPort=465)
eq "…blank password keeps the saved one" "$(q "select left(v,4) from saas_settings where k='smtpPass'")" "enc:"
has "new company: option to email the login details" "$(get "$OJ" "$O/owner/companies/new")" "Email the login details to the client"
r=$(post "$OJ" "$O/owner/leads/new" "$O/owner/leads" -F name="Quote Person" -F company_name="Quote Solar" -F phone=9000077777 -F email=qp@quotesolar.test -F state=Kerala -F source=meta)
QL=$(q "select id from saas_leads where phone='9000077777'")
has "new quotation: choose a lead to fill it" "$(get "$OJ" "$O/owner/quotes/new")" "Quote Person – Quote Solar (9000077777)"
P=$(get "$OJ" "$O/owner/quotes/new?lead=$QL"); has "new quotation filled from the lead" "$P" 'value="Quote Solar"'
r=$(post "$OJ" "$O/owner/quotes/new?lead=$QL" "$O/owner/quotes" -F lead_id=$QL -F to_name="Quote Person" -F to_company="Quote Solar" -F to_phone=9000077777 -F to_email=qp@quotesolar.test -F to_state=Kerala \
  -F plan=Standard -F users=5 -F gst_rate=18 -F setup_fee=25000 -F yearly_fee=4000 -F 'item_d[]=Extra training day' -F 'item_qty[]=2' -F 'item_rate[]=1500' -F valid_until="$(date -d '+15 days' +%F)" -F terms="Test terms")
QID=$(q "select id from saas_quotes where lead_id=$QL")
eq "quotation saved: number, totals (25000+4000+3000, 18% GST)" "$(q "select concat(quote_no like 'SQ/%/0001','|',subtotal,'|',gst,'|',total,'|',status) from saas_quotes where id=$QID")" "1|32000.00|5760.00|37760.00|draft"
P=$(get "$OJ" "$O/owner/quotes/$QID"); has "quotation page: other state → IGST" "$P" "IGST"; has "…customer link" "$P" "/owner/q/"
eq "quotation PDF" "$(c "$OJ" -o "$W/q.pdf" -w '%{http_code} %{content_type}' "$O/owner/quotes/$QID/pdf")" "200 application/pdf"
[ -n "${KEEP_PDF:-}" ] && cp "$W/q.pdf" "$KEEP_PDF"
has "quotation page: print preview" "$(get "$OJ" "$O/owner/quotes/$QID")" "Print preview"
has "lead list: quotation shown as draft until sent" "$(get "$OJ" "$O/owner/leads")" "Draft – not sent"
WA=$(post "$OJ" "$O/owner/quotes/$QID" "$O/owner/quotes/$QID/whatsapp"); has "Send on WhatsApp → wa.me with the customer's number" "$WA" "https://wa.me/919000077777?text="
r=$(post "$OJ" "$O/owner/leads/new" "$O/owner/leads" -F name="Hand Sent" -F phone=9000066666 -F source=phone)
HL=$(q "select id from saas_leads where phone='9000066666'")
r=$(post "$OJ" "$O/owner/quotes/new?lead=$HL" "$O/owner/quotes" -F lead_id=$HL -F to_name="Hand Sent" -F setup_fee=1000 -F gst_rate=18)
HQ=$(q "select id from saas_quotes where lead_id=$HL")
has "quotation form: plan list with Pro – unlimited users" "$(get "$OJ" "$O/owner/quotes/new")" "Pro – unlimited users"
r=$(post "$OJ" "$O/owner/quotes/$HQ/edit" "$O/owner/quotes/$HQ" -F to_name="Hand Sent" -F plan=Pro -F users= -F setup_fee=0 -F yearly_fee=19999 -F gst_rate=18)
P=$(get "$OJ" "$O/owner/quotes/$HQ"); has "Pro yearly quotation: yearly line with unlimited users" "$P" "Yearly subscription – Pro (Unlimited users)"; hasnt "…no one-time setup line" "$P" "One-time setup"; hasnt "…no second-year line without a setup fee" "$P" "From the second year"
r=$(post "$OJ" "$O/owner/quotes/$HQ" "$O/owner/quotes/$HQ/status" -F status=sent)
eq "mark as sent by hand → quotation sent, lead Quotation sent" "$(q "select status from saas_quotes where id=$HQ")|$(q "select stage from saas_leads where id=$HL")" "sent|quotation_sent"
eq "sent: quotation status, lead stage Quotation sent" "$(q "select status from saas_quotes where id=$QID")|$(q "select stage from saas_leads where id=$QL")" "sent|quotation_sent"
TOK=$(q "select token from saas_quotes where id=$QID")
P=$(curl -s -c "$W/cust" -b "$W/cust" "$O/owner/q/$TOK"); has "customer link opens without login" "$P" "37,760.00"; has "…shows the accept form" "$P" "I accept"
eq "customer opening is recorded" "$(q "select viewed_at is not null from saas_quotes where id=$QID")" "1"
eq "customer can download the PDF" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$O/owner/q/$TOK/pdf")" "200 application/pdf"
eq "wrong link → not found" "$(curl -s -o /dev/null -w '%{http_code}' "$O/owner/q/0123456789abcdef0123456789abcdef01234567")" "404"
CT=$(echo "$P" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -c "$W/cust" -b "$W/cust" -o /dev/null --data-urlencode "csrf_test_name=$CT" --data-urlencode "name=Quote Person" --data-urlencode "note=Go ahead" "$O/owner/q/$TOK/accept"
eq "customer accepts online → quotation accepted, lead Negotiation" "$(q "select concat(status,'|',accepted_by) from saas_quotes where id=$QID")|$(q "select stage from saas_leads where id=$QL")" "accepted|Quote Person|negotiation"
has "lead history shows the acceptance" "$(get "$OJ" "$O/owner/leads/$QL")" "accepted (online by Quote Person: Go ahead)"
r=$(post "$OJ" "$O/owner/quotes/$QID/edit" "$O/owner/quotes/$QID" -F to_name=X -F setup_fee=1)
eq "accepted quotation cannot be changed" "$(q "select total from saas_quotes where id=$QID")" "37760.00"
P=$(get "$OJ" "$O/owner/companies/new?lead=$QL"); has "create company: yearly fee from the quotation" "$P" 'name="yearly_fee" class="form-control" value="4000.00"'
r=$(post "$OJ" "$O/owner/companies/new?lead=$QL" "$O/owner/companies" -F lead_id=$QL -F name="Quote Solar" -F code=quotes -F domain=quotes.test -F state=Kerala -F status=active -F yearly_fee=4000 -F billing_months=12 \
  -F expires_on="$(date -d '+5 days' +%F)" -F email=qp@quotesolar.test -F phone=9000077777 -F 'on[leads]=1' -F admin_email=boss@quotes.test -F admin_password='Quote#2026pw')
QC=$(q "select id from saas_companies where code='quotes'")
eq "company created with renewal amount" "$(q "select concat(yearly_fee,'|',billing_months) from saas_companies where id=$QC")|$(q "select stage from saas_leads where id=$QL")" "4000.00|12|won"
P=$(get "$OJ" "$O/owner/renewals"); has "Renewals lists the company due in 5 days" "$P" "Quote Solar"; has "…with a WhatsApp reminder" "$P" "wa.me/919000077777"
OLD=$(date -d '+5 days' +%F)
r=$(post "$OJ" "$O/owner/quotes/$QID" "$O/owner/quotes/$QID/invoice")
IV=$(q "select id from saas_invoices where quote_id=$QID")
eq "accepted quotation → invoice SI/… for the company, unpaid, subscription period from today" "$(q "select concat(invoice_no like 'SI/%/0001','|',company_id=$QC,'|',total,'|',status,'|',period_from,'|',period_to) from saas_invoices where id=$IV")" "1|1|37760.00|unpaid|$D|$(date -d "$D +1 year -1 day" +%F)"
r=$(post "$OJ" "$O/owner/quotes/$QID" "$O/owner/quotes/$QID/invoice"); eq "…converting again keeps the one invoice" "$(q "select count(*) from saas_invoices where quote_id=$QID")" "1"
has "quotation page links to its invoice" "$(get "$OJ" "$O/owner/quotes/$QID")" "owner/invoices/$IV"
P=$(get "$OJ" "$O/owner/invoices"); has "invoice list" "$P" "Quote Solar"; has "…side menu with Invoices and Invoice dues" "$P" 'Invoice dues<span class="badge'
has "dues list: balance and a WhatsApp reminder" "$(get "$OJ" "$O/owner/invoices?show=due")" "wa.me/919000077777?text=Dear%20Quote%20Solar"
r=$(post "$OJ" "$O/owner/invoices/$IV" "$O/owner/invoices/$IV/receive" -F amount=20000 -F paid_on="$D" -F mode=upi -F reference=UTR123)
eq "part payment → receipt RC/…, part paid, paid-until not moved yet" "$(q "select concat(p.invoice_no like 'RC/%/0001','|',p.company_id=$QC,'|',i.status,'|',i.paid) from saas_payments p join saas_invoices i on i.id=p.invoice_id where i.id=$IV")|$(q "select expires_on from saas_companies where id=$QC")" "1|1|partial|20000.00|$OLD"
r=$(post "$OJ" "$O/owner/invoices/$IV" "$O/owner/invoices/$IV/receive" -F amount=20000 -F paid_on="$D" -F mode=upi); has "more than the balance refused" "$(get "$OJ" "$O/owner/invoices/$IV")" "more than the balance"
r=$(post "$OJ" "$O/owner/invoices/$IV" "$O/owner/invoices/$IV/receive" -F amount=17760 -F paid_on="$D" -F mode=bank -F reference=NEFT9)
eq "balance paid → invoice paid, company paid until a year from today" "$(q "select concat(status,'|',paid) from saas_invoices where id=$IV")|$(q "select expires_on from saas_companies where id=$QC")" "paid|37760.00|$(date -d "$D +1 year -1 day" +%F)"
RC=$(q "select max(id) from saas_payments where invoice_id=$IV")
eq "receipt PDF" "$(c "$OJ" -o /dev/null -w '%{http_code} %{content_type}' "$O/owner/payments/$RC/invoice")" "200 application/pdf"
eq "invoice PDF" "$(c "$OJ" -o /dev/null -w '%{http_code} %{content_type}' "$O/owner/invoices/$IV/pdf")" "200 application/pdf"
eq "customer invoice link opens without a login" "$(c "$W/anon" -o /dev/null -w '%{http_code} %{content_type}' "$O/owner/inv/$(q "select token from saas_invoices where id=$IV")")" "200 application/pdf"
eq "…a wrong link does not" "$(c "$W/anon" -o /dev/null -w '%{http_code}' "$O/owner/inv/0000000000000000000000000000000000000000")" "404"
IP=$(get "$OJ" "$O/owner/invoices/$IV")
has "receipt on WhatsApp with thanks and the receipt link" "$IP" "Thank%20you%20for%20your%20payment%20of%20%E2%82%B917%2C760.00"
IL=$(echo "$IP" | grep -o "owner%2Fi%2F$RC%2F[a-f0-9]*" | head -1 | sed "s/%2F/\//g")
eq "…receipt link opens without a login" "$(c "$W/anon" -o /dev/null -w '%{http_code} %{content_type}' "$O/$IL")" "200 application/pdf"
hasnt "after payment: not due any more" "$(get "$OJ" "$O/owner/renewals")" 'class="fw-semibold">Quote Solar'
r=$(post "$OJ" "$O/owner/invoices/$IV" "$O/owner/payments/$(q "select min(id) from saas_payments where invoice_id=$IV")/delete"); eq "only the latest payment of an invoice can be deleted" "$(q "select count(*) from saas_payments where invoice_id=$IV")" "2"
r=$(post "$OJ" "$O/owner/invoices/$IV" "$O/owner/payments/$RC/delete")
eq "deleting the last payment: part paid again, paid-until back" "$(q "select concat(status,'|',paid) from saas_invoices where id=$IV")|$(q "select expires_on from saas_companies where id=$QC")" "partial|20000.00|$OLD"
r=$(post "$OJ" "$O/owner/companies/$QC" "$O/owner/companies/$QC/payments" -F kind=renewal -F amount=4000 -F gst_rate=18 -F invoice_date="$D" -F due_date="$D" -F extend=1 -F paid_now=1 -F paid_on="$D" -F mode=upi)
eq "company page: new renewal invoice, paid at once" "$(q "select concat(total,'|',status,'|',period_from) from saas_invoices where company_id=$QC and kind='renewal'")|$(q "select expires_on from saas_companies where id=$QC")" "4720.00|paid|$D|$(date -d "$D +1 year -1 day" +%F)"
r=$(post "$OJ" "$O/owner/companies/$QC" "$O/owner/companies/$QC/payments" -F kind=renewal -F amount=4000 -F gst_rate=18 -F extend=1)
eq "…next renewal invoice: from after paid-until, unpaid → paid-until unchanged" "$(q "select concat(status,'|',period_from) from saas_invoices where company_id=$QC and kind='renewal' order by id desc limit 1")|$(q "select expires_on from saas_companies where id=$QC")" "unpaid|$(date -d "$D +1 year" +%F)|$(date -d "$D +1 year -1 day" +%F)"
has "company page lists its invoices" "$(get "$OJ" "$O/owner/companies/$QC")" "owner/invoices/$IV"
mysql -u"$DBUSER" -p"$DBPASS" "$DB" -e "UPDATE saas_companies SET expires_on='$(date -d '+7 days' +%F)', reminded_on=NULL WHERE id=$QC" 2>/dev/null
has "saas:remind: reminder on the 7-day mark" "$(php spark saas:remind --force 2>&1)" "quotes: "
eq "…recorded on the company" "$(q "select concat(reminded_on,'|',reminded_days) from saas_companies where id=$QC")" "$D|7"
eq "…not sent twice the same day" "$(php spark saas:remind --force 2>&1 | grep -c 'quotes:')" "0"
eq "client Super Admin signs in" "$(login "$W/qc" "http://quotes.test:$PORT" boss@quotes.test 'Quote#2026pw')" "303"
has "client ERP shows the renewal reminder with the amount" "$(curl -s --resolve "quotes.test:$PORT:127.0.0.1" -b "$W/qc" "http://quotes.test:$PORT/admin")" "Renewal: ₹4,720.00 incl. GST"

section "Connect Facebook (one Meta app, leads routed to the right company)"
(php -S 127.0.0.1:$FPORT tests/e2e/fake_graph.php > "$W/fg.log" 2>&1 &)
for i in $(seq 1 20); do curl -s -o /dev/null "http://127.0.0.1:$FPORT/x" && break; sleep 0.3; done
r=$(post "$OJ" "$O/owner/leads/settings" "$O/owner/leads/settings" -F metaAppId=123456 -F metaGraphUrl="http://127.0.0.1:$FPORT/v27.0")
P=$(get "$OJ" "$O/owner/leads/settings"); has "owner setup shows the OAuth redirect URI for Meta" "$P" "$O/owner/meta/callback"; has "…and the Connect button (no owner Page token yet)" "$P" "Connect your own Page"
OFFV=$(q "select value from t_suna_settings where \`key\`='off'"); OFFN=$(php -r '$a = unserialize($argv[1]); echo serialize(array_values(array_diff($a, ["leads.meta"])));' "$OFFV")
mysql -u"$DBUSER" -p"$DBPASS" "$DB" -e "UPDATE t_suna_settings SET value = '$OFFN' WHERE \`key\`='off'" 2>/dev/null
login "$W/fa" "$SA" new@suna.test 'Fresh#Pw2026' >/dev/null
P=$(get "$W/fa" "$SA/admin/settings"); has "company settings: Connect Facebook button" "$P" "Connect Facebook"; hasnt "…no token fields to fill" "$P" "Page access token (long-lived)"
LOC=$(c "$W/fa" -o /dev/null -w '%{redirect_url}' "$SA/admin/meta/connect")
has "Connect → Facebook login of the owner's app" "$LOC" "https://www.facebook.com/v27.0/dialog/oauth?client_id=123456"
has "…returning to the owner address" "$LOC" "redirect_uri=http%3A%2F%2F127.0.0.1%3A$PORT%2Fowner%2Fmeta%2Fcallback"
ST=$(php -r 'parse_str(parse_url($argv[1], PHP_URL_QUERY), $q); echo $q["state"];' "$LOC")
eq "tampered state refused" "$(curl -s -o /dev/null -w '%{http_code}' "$O/owner/meta/callback?code=good&state=${ST}x")" "400"
has "Facebook error → back to the company with the reason" "$(curl -s -o /dev/null -w '%{redirect_url}' "$O/owner/meta/callback?code=bad&state=$ST")" "suna.test:$PORT/admin/settings?meta_error=Facebook%20did%20not%20accept"
P=$(curl -s -c "$W/fb" -b "$W/fb" "$O/owner/meta/callback?code=good&state=$ST"); has "Pages listed for the company to choose" "$P" "Sun A Solar Page"; has "…including Pages owned by the business portfolio" "$P" "Sun A Business Page"
FT=$(echo "$P" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
BACK=$(curl -s -c "$W/fb" -b "$W/fb" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_test_name=$FT" --data-urlencode "state=$ST" -d "pages[]=555001" -d "pages[]=555002" "$O/owner/meta/choose")
has "choose → back to the company's settings, connected" "$BACK" "suna.test:$PORT/admin/settings?meta_connected=Sun%20A%20Solar%20Page"
eq "both Pages stored for company A, tokens encrypted" "$(q "select concat(count(*),'|',sum(company_id=$AID),'|',sum(token like 'enc:%')) from saas_meta_pages")" "2|2|2"
has "company settings list the connected Page" "$(get "$W/fa" "$SA/admin/settings")" "Sun A Solar Page"
BODY='{"object":"page","entry":[{"id":"555001","time":1,"changes":[{"field":"leadgen","value":{"leadgen_id":"424200111","page_id":"555001","form_id":"7"}}]}]}'
SIG="sha256=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac test-app-secret | sed 's/.* //')"
curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $SIG" --data "$BODY" "$O/owner/webhooks/meta"
eq "lead from company A's Page lands in company A's Leads with the form answers" "$(q "select concat(name,'|',phone,'|',city,'|',source) from t_suna_leads where external_ref='FB-424200111'")" "Meta Customer 424200111|9840000111|Erode|Facebook / Instagram"
eq "…not in the owner's leads" "$(q "select count(*) from saas_leads where external_ref='meta:424200111'")" "0"
eq "…Page lead counter" "$(q "select leads from saas_meta_pages where page_id='555001'")" "1"
has "last calls from Meta: company Page lead → that company" "$(get "$OJ" "$O/owner/leads/settings")" "Lead from Sun A Solar Page → Sun A Energy (added)"
q "update saas_companies set is_demo=1 where id=$AID" >/dev/null
has "Page connected to a demo company → warning on the setup page" "$(get "$OJ" "$O/owner/leads/settings")" "is a demo company: its data is reset every night"
q "update saas_companies set is_demo=0 where id=$AID" >/dev/null
BODY2='{"object":"page","entry":[{"id":"100684679463366","time":1,"changes":[{"field":"leadgen","value":{"leadgen_id":"424200222","page_id":"100684679463366"}}]}]}'
SIG2="sha256=$(printf '%s' "$BODY2" | openssl dgst -sha256 -hmac test-app-secret | sed 's/.* //')"
curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $SIG2" --data "$BODY2" "$O/owner/webhooks/meta"
eq "lead from the owner's own Page → owner Leads" "$(q "select count(*) from saas_leads where external_ref='meta:424200222'")|$(q "select count(*) from t_suna_leads where external_ref='FB-424200222'")" "1|0"
eq "…token missing: saved with only the Lead ID" "$(q "select concat(name,'|',ifnull(phone,'-')) from saas_leads where external_ref='meta:424200222'")" "Enquiry|-"
has "setup page: warns that the token stopped working" "$(get "$OJ" "$O/owner/leads/settings")" "the Page access token is missing or has stopped working"
r=$(post "$OJ" "$O/owner/leads/settings" "$O/owner/leads/settings" -F metaAppId=123456 -F metaGraphUrl="http://127.0.0.1:$FPORT/v27.0" -F metaPageToken=OWNERPAGE)
has "setup page: Fetch leads from Meta button" "$(get "$OJ" "$O/owner/leads/settings")" "Fetch leads from Meta now"
r=$(post "$OJ" "$O/owner/leads/settings" "$O/owner/leads/meta-pull")
has "fetch: missed lead added, the one already here skipped" "$(flash "$OJ" "$O/owner/leads/settings")" "Checked Dailikart: 1 lead form(s), 1 new lead(s) added, 1 earlier lead(s) filled in with name and phone, 0 already here."
eq "…the lead that came with only its ID now has name and phone" "$(q "select concat(name,'|',phone) from saas_leads where external_ref='meta:424200222'")" "Already Here|9840022222"
eq "…missed lead in owner Leads with its answers" "$(q "select concat(name,'|',phone,'|',city) from saas_leads where external_ref='meta:424200333'")" "Missed Lead Kumar|9840033333|Erode"
eq "…received date = when the customer filled the form, not when it was fetched" "$(q "select date_format(created_at,'%Y-%m-%d %H:%i') from saas_leads where external_ref='meta:424200333'")" "$(TZ=Asia/Kolkata date -d "$(TZ=UTC date -d '-3 days 10:15' -Iseconds)" '+%Y-%m-%d %H:%M')"
has "…Reconnect button stays available with a saved token" "$(get "$OJ" "$O/owner/leads/settings")" "Reconnect your own Page"
r=$(post "$OJ" "$O/owner/leads/settings" "$O/owner/leads/meta-pull"); has "…second fetch: nothing new, nothing to fill" "$(flash "$OJ" "$O/owner/leads/settings")" "0 new lead(s) added, 2 already here."
eq "…fetching again adds no duplicates" "$(q "select count(*) from saas_leads where external_ref like 'meta:4242003%'")" "1"
has "…last check shown" "$(get "$OJ" "$O/owner/leads/settings")" "Last check:"
r=$(post "$OJ" "$O/owner/leads/settings" "$O/owner/leads/settings" -F metaAppId=123456 -F metaGraphUrl="http://127.0.0.1:$FPORT/v27.0" -F clear_metaPageToken=1)
login "$W/fq" "http://quotes.test:$PORT" boss@quotes.test 'Quote#2026pw' >/dev/null
LOC2=$(c "$W/fq" -o /dev/null -w '%{redirect_url}' "http://quotes.test:$PORT/admin/meta/connect")
ST2=$(php -r 'parse_str(parse_url($argv[1], PHP_URL_QUERY), $q); echo $q["state"];' "$LOC2")
P=$(curl -s -c "$W/fb2" -b "$W/fb2" "$O/owner/meta/callback?code=good&state=$ST2"); FT2=$(echo "$P" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
B2=$(curl -s -c "$W/fb2" -b "$W/fb2" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_test_name=$FT2" --data-urlencode "state=$ST2" -d "pages[]=555001" "$O/owner/meta/choose")
has "another company cannot take a Page that is already connected" "$B2" "meta_error=The%20Page%20%22Sun%20A%20Solar%20Page%22%20is%20already%20connected"
PG2=$(q "select id from saas_meta_pages where page_id='555002'")
eq "company B cannot disconnect company A's Page" "$(c "$W/fq" -o /dev/null -w '%{http_code}' -X POST "http://quotes.test:$PORT/admin/meta/$PG2/disconnect")" "403"
T=$(tok "$W/fa" "$SA/admin/settings"); c "$W/fa" -o /dev/null --data-urlencode "csrf_test_name=$T" "$SA/admin/meta/$PG2/disconnect"
eq "company A disconnects a Page" "$(q "select count(*) from saas_meta_pages where page_id='555002'")" "0"
has "owner sees connected Pages and which company" "$(get "$OJ" "$O/owner/leads/settings")" "→ Sun A Energy"

section "WhatsApp Cloud API: connect, inbox, leads, auto-replies"
r=$(post "$OJ" "$O/owner/leads/settings" "$O/owner/leads/settings" -F metaAppId=123456 -F metaGraphUrl="http://127.0.0.1:$FPORT/v27.0" -F metaSystemToken=SYSTOKEN)
eq "owner system-user token saved (encrypted store not needed: owner settings)" "$(q "select v='SYSTOKEN' from saas_settings where k='metaSystemToken'")" "1"
OFFV=$(q "select value from t_suna_settings where \`key\`='off'"); OFFN=$(php -r '$a = unserialize($argv[1]); echo serialize(array_values(array_diff($a, ["whatsapp"])));' "$OFFV")
mysql -u"$DBUSER" -p"$DBPASS" "$DB" -e "UPDATE t_suna_settings SET value = '$OFFN' WHERE \`key\`='off'; INSERT INTO t_suna_settings (class, \`key\`, value, type, created_at, updated_at) VALUES ('Config\\\\Solar', 'waHours', '00:00-23:59', 'string', NOW(), NOW())" 2>/dev/null
P=$(get "$W/fa" "$SA/admin/settings"); has "company settings: Connect WhatsApp" "$P" "Connect WhatsApp"; has "…auto-reply settings with a ready menu" "$P" "Get a free quote"
T=$(tok "$W/fa" "$SA/admin/settings"); c "$W/fa" -o /dev/null --data-urlencode "csrf_test_name=$T" -d wa_phone_id=777001 -d wa_waba_id=777100 "$SA/admin/whatsapp/connect"
eq "number checked with Meta and stored for company A (owner token, none stored)" "$(q "select concat(display_phone,'|',verified_name,'|',company_id=$AID,'|',token is null) from saas_wa_numbers")" "+91 90000 77700|Sun A Solar|1|1"
has "settings show the connected number" "$(get "$W/fa" "$SA/admin/settings")" "+91 90000 77700"
wa() { local B; B=$(cat); local S="sha256=$(printf '%s' "$B" | openssl dgst -sha256 -hmac test-app-secret | sed 's/.* //')"; curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $S" --data "$B" "$O/owner/webhooks/meta"; }
wa <<'J'
{"object":"whatsapp_business_account","entry":[{"id":"777100","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"display_phone_number":"919000077700","phone_number_id":"777001"},"contacts":[{"profile":{"name":"Ravi Shankar"},"wa_id":"919876500001"}],"messages":[{"from":"919876500001","id":"wamid.IN1","timestamp":"1","type":"text","text":{"body":"Hi, I need rooftop solar"},"referral":{"source_type":"ad","headline":"Rooftop solar offer"}}]}}]}]}
J
eq "WhatsApp ad chat → new lead in company A (source WhatsApp ad)" "$(q "select concat(name,'|',phone,'|',source) from t_suna_leads where external_ref='WA-wamid.IN1'")" "Ravi Shankar|9876500001|WhatsApp ad"
eq "…not in other companies or the owner's leads" "$(q "select count(*) from t_quotes_leads where phone='9876500001'")|$(q "select count(*) from saas_leads where phone='9876500001'")" "0|0"
eq "…chat stored with the ad" "$(q "select concat(name,'|',unread,'|',ad_headline) from t_suna_wa_contacts where wa_id='919876500001'")" "Ravi Shankar|1|Rooftop solar offer"
has "…instant welcome auto-reply with the menu" "$(q "select body from t_suna_wa_messages where direction='out' order by id limit 1")" "1. Get a free quote"
wa <<'J'
{"object":"whatsapp_business_account","entry":[{"id":"777100","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"777001"},"contacts":[{"profile":{"name":"Ravi Shankar"},"wa_id":"919876500001"}],"messages":[{"from":"919876500001","id":"wamid.IN2","timestamp":"2","type":"text","text":{"body":"1"}}]}}]}]}
J
has "reply 1 → the quote option's answer (asks for the EB bill)" "$(q "select body from t_suna_wa_messages where direction='out' order by id desc limit 1")" "EB bill"
LID=$(q "select id from t_suna_leads where external_ref='WA-wamid.IN1'")
has "…choice noted on the lead" "$(q "select group_concat(note) from t_suna_lead_followups where lead_id=$LID")" 'chose "Get a free quote"'
wa <<'J'
{"object":"whatsapp_business_account","entry":[{"id":"777100","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"777001"},"contacts":[{"profile":{"name":"Ravi Shankar"},"wa_id":"919876500001"}],"messages":[{"from":"919876500001","id":"wamid.IN3","timestamp":"3","type":"image","image":{"id":"888001","mime_type":"image/jpeg","caption":"my EB bill"}}]}}]}]}
J
MP=$(q "select media_path from t_suna_wa_messages where wa_message_id='wamid.IN3'")
eq "photo of the bill downloaded into company A's own folder" "$([ -f "writable/uploads/tenants/suna/$MP" ] && echo yes)" "yes"
has "…and thanked automatically" "$(q "select body from t_suna_wa_messages where direction='out' order by id desc limit 1")" "we received it"
wa <<'J'
{"object":"whatsapp_business_account","entry":[{"id":"777100","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"777001"},"contacts":[{"profile":{"name":"Ravi Shankar"},"wa_id":"919876500001"}],"messages":[{"from":"919876500001","id":"wamid.IN3b","timestamp":"3","type":"text","text":{"body":"Hi!"}}]}}]}]}
J
has "returning customer says Hi → the welcome menu again" "$(q "select body from t_suna_wa_messages where direction='out' order by id desc limit 1")" "1. Get a free quote"
wa <<'J'
{"object":"whatsapp_business_account","entry":[{"id":"777100","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"777001"},"messages":[{"from":"919876500001","id":"wamid.IN1","timestamp":"1","type":"text","text":{"body":"Hi, I need rooftop solar"}}]}}]}]}
J
eq "the same message twice is stored once" "$(q "select count(*) from t_suna_wa_messages where wa_message_id='wamid.IN1'")" "1"
wa <<'J'
{"object":"whatsapp_business_account","entry":[{"id":"777100","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"777001"},"contacts":[{"profile":{"name":"Ravi Shankar"},"wa_id":"919876500001"}],"messages":[{"from":"919876500001","id":"wamid.IN4","timestamp":"4","type":"text","text":{"body":"STOP"}}]}}]}]}
J
eq "lead replies STOP → no more lead series messages" "$(q "select messages_stopped is not null from t_suna_leads where id=$LID")" "1"
WOUT=$(q "select wa_message_id from t_suna_wa_messages where direction='out' order by id limit 1")
printf '{"object":"whatsapp_business_account","entry":[{"id":"777100","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"777001"},"statuses":[{"id":"%s","status":"read","recipient_id":"919876500001"}]}}]}]}' "$WOUT" | wa
eq "delivery status (read) recorded" "$(q "select status from t_suna_wa_messages where wa_message_id='$WOUT'")" "read"
CID=$(q "select id from t_suna_wa_contacts where wa_id='919876500001'")
P=$(get "$W/fa" "$SA/admin/whatsapp?c=$CID"); has "inbox: reply waits 10 seconds with Undo" "$P" 'id="waUndoBtn"'; has "…and the note that a sent message cannot be deleted" "$P" "cannot be deleted or edited"; has "inbox shows the chat" "$P" "Hi, I need rooftop solar"; has "…the bill photo" "$P" "admin/whatsapp/media/"; has "…and the ad" "$P" "From ad: Rooftop solar offer"
eq "photo served to staff" "$(c "$W/fa" -o /dev/null -w '%{http_code} %{content_type}' "$SA/admin/whatsapp/media/$(q "select id from t_suna_wa_messages where wa_message_id='wamid.IN3'")")" "200 image/jpeg"
T=$(tok "$W/fa" "$SA/admin/whatsapp?c=$CID"); c "$W/fa" -o /dev/null --data-urlencode "csrf_test_name=$T" --data-urlencode "text=Hello Ravi, our engineer will call you at 4 pm." "$SA/admin/whatsapp/$CID/send"
eq "staff reply sent from Sygma (by the user)" "$(q "select concat(user_id is not null,'|',status) from t_suna_wa_messages where body like 'Hello Ravi%'")" "1|sent"
eq "unread cleared when opened" "$(q "select unread from t_suna_wa_contacts where id=$CID")" "0"
OFFQ=$(q "select value from t_quotes_settings where \`key\`='off'"); OFFQN=$(php -r '$a = unserialize($argv[1]); echo serialize(array_values(array_diff($a, ["whatsapp"])));' "$OFFQ")
mysql -u"$DBUSER" -p"$DBPASS" "$DB" -e "UPDATE t_quotes_settings SET value = '$OFFQN' WHERE \`key\`='off'" 2>/dev/null
login "$W/fq2" "http://quotes.test:$PORT" boss@quotes.test 'Quote#2026pw' >/dev/null
T=$(tok "$W/fq2" "http://quotes.test:$PORT/admin/settings"); c "$W/fq2" -o /dev/null --data-urlencode "csrf_test_name=$T" -d wa_phone_id=777001 -d wa_waba_id=777100 "http://quotes.test:$PORT/admin/whatsapp/connect"
has "another company cannot take a connected number" "$(get "$W/fq2" "http://quotes.test:$PORT/admin/settings")" "already connected to another Sygma account"
has "company B's inbox does not see company A's chats" "$(get "$W/fq2" "http://quotes.test:$PORT/admin/whatsapp")" "No WhatsApp number is connected"
has "owner sees the connected number and its company" "$(get "$OJ" "$O/owner/leads/settings")" "Sun A Solar → Sun A Energy"

section "Facebook Messenger and Instagram chats in the same inbox"
eq "Page subscribed to messages too, linked Instagram account stored" "$(q "select concat(messaging,'|',ig_id,'|',ig_username) from saas_meta_pages where page_id='555001'")" "1|17841400001|sunasolar"
wa <<'J'
{"object":"page","entry":[{"id":"555001","time":1,"messaging":[{"sender":{"id":"9001001"},"recipient":{"id":"555001"},"timestamp":1,"message":{"mid":"m_IN1","text":"Hi, price for 3 kW? My number 98765 43210"}}]}]}
J
eq "Messenger chat → lead in company A with name from Facebook and the number typed" "$(q "select concat(name,'|',phone,'|',source) from t_suna_leads where external_ref='DM-messenger-9001001'")" "Kavin R|9876543210|Messenger"
eq "…chat stored as a Messenger contact" "$(q "select concat(channel,'|',page_id,'|',unread) from t_suna_wa_contacts where wa_id='9001001'")" "messenger|555001|1"
MC=$(q "select id from t_suna_wa_contacts where wa_id='9001001'")
has "…welcome auto-reply sent on Messenger" "$(q "select concat(status,'|',body) from t_suna_wa_messages where contact_id=$MC and direction='out' order by id limit 1")" "sent|"
wa <<'J'
{"object":"page","entry":[{"id":"555001","time":2,"messaging":[{"sender":{"id":"555001"},"recipient":{"id":"9001001"},"timestamp":2,"message":{"mid":"m_ECHO1","is_echo":true,"text":"echo of our reply"}}]}]}
J
eq "…our own replies coming back (echo) are not stored as customer messages" "$(q "select count(*) from t_suna_wa_messages where wa_message_id='m_ECHO1'")" "0"
q "update saas_meta_pages set ig_id=null, ig_username=null where page_id='555001'" >/dev/null
wa <<'J'
{"object":"instagram","entry":[{"id":"17841400001","time":3,"messaging":[{"sender":{"id":"7001001"},"recipient":{"id":"17841400001"},"timestamp":3,"message":{"mid":"ig_IN1","text":"Interested in solar for my house"}}]}]}
J
eq "Instagram linked later: the link is looked up again when its first DM comes" "$(q "select ig_id from saas_meta_pages where page_id='555001'")" "17841400001"
eq "Instagram DM → lead in company A (found through the linked Instagram account)" "$(q "select concat(name,'|',source) from t_suna_leads where external_ref='DM-instagram-7001001'")" "Insta Priya|Instagram"
eq "…not in company B" "$(q "select count(*) from t_quotes_wa_contacts where wa_id in ('7001001','9001001')")" "0"
for n in 1 2; do printf '{"object":"instagram","entry":[{"id":"17841400001","time":4,"messaging":[{"sender":{"id":"7001001"},"recipient":{"id":"17841400001"},"timestamp":4,"message":{"mid":"aWdfZAG1faXRlbToxOklHTWVzc2FnZAUlEOjE3ODQxNDAwMDAxOjM0MDI4MjM2Njg0MTcxMDMwMDk0OTEyODEzMTkwNDQ2NjQ3NTIzNDozMjQ5NTk3NDQ4NzQ2MTU1MjcyMjE5NDk3MjI0NTI0NTA1MDA4LONG%s","text":"long id message %s"}}]}]}' "$n" "$n" | wa; done
eq "Instagram's long message ids (same long start) are both kept" "$(q "select count(*) from t_suna_wa_messages where body like 'long id message %'")" "2"
P=$(get "$W/fa" "$SA/admin/whatsapp?ch=instagram"); has "inbox Instagram tab shows the Instagram chat" "$P" "Insta Priya"; hasnt "…and not the Messenger one" "$P" "Kavin R"
T=$(tok "$W/fa" "$SA/admin/whatsapp?c=$MC"); c "$W/fa" -o /dev/null --data-urlencode "csrf_test_name=$T" --data-urlencode "text=Hi Kavin, 3 kW is about 1.9 lakh." "$SA/admin/whatsapp/$MC/send"
eq "staff reply goes out through the Page" "$(q "select concat(status,'|',user_id is not null,'|',wa_message_id like 'm_OUT%') from t_suna_wa_messages where body like 'Hi Kavin, 3 kW%'")" "sent|1|1"
LK=$(q "select id from t_suna_leads where external_ref='DM-messenger-9001001'")
has "lead timeline shows the Messenger chat" "$(get "$W/fa" "$SA/admin/leads/$LK")" "Messenger from customer"

section "Free trial sign-up"
TP="$O/owner/trial"
eq "trial page is public" "$(code "$W/tr" "$TP")" "200"
has "…offers the free trial" "$(get "$W/tr" "$TP")" "Start your free trial"
r=$(post "$W/tr" "$TP" "$TP" -F name="Ravi Kumar" -F company="Ravi Green Power" -F phone=9876501234 -F email=ravi@greenpower.test -F city=Madurai -F agree=1)
has "approve mode: request accepted" "$(cat "$W/last.html")" "We have your request"
eq "…becomes a lead: Free trial signup" "$(q "select concat(name,'|',company_name,'|',source,'|',stage) from saas_leads where email='ravi@greenpower.test'")" "Ravi Kumar|Ravi Green Power|trial|new"
eq "…no company yet" "$(q "select count(*) from saas_companies where email='ravi@greenpower.test'")" "0"
hasnt "…the sign-up page does not show the demo login" "$(cat "$W/last.html")" "demo.sygmasolarsuite.com"
TL=$(q "select id from saas_leads where email='ravi@greenpower.test'")
eq "…and nothing is sent to them by itself" "$(q "select count(*) from saas_lead_notes where lead_id=$TL and text like '%demo.sygmasolarsuite.com%'")" "0"
has "lead page has Send demo details on WhatsApp and email" "$(get "$OJ" "$O/owner/leads/$TL")" "Email demo details"
r=$(post "$OJ" "$O/owner/leads/$TL" "$O/owner/leads/$TL/demo-details")
has "Send demo details: opens WhatsApp with the message" "$r" "https://wa.me/919876501234?text=Hi%20Ravi%20Green%20Power"
eq "…saved in the history, lead moves to Contacted" "$(q "select concat((select count(*) from saas_lead_notes where lead_id=$TL and kind='whatsapp' and text like 'Demo details sent on WhatsApp%'),'|',stage) from saas_leads where id=$TL")" "1|contacted"
r=$(post "$OJ" "$O/owner/leads/$TL" "$O/owner/leads/$TL/demo-details" -F via=email)
has "Email demo details: sends now and returns to the lead (not WhatsApp)" "$r" "/owner/leads/$TL"
F=$(flash "$OJ" "$O/owner/leads/$TL"); N=$(q "select count(*) from saas_lead_notes where lead_id=$TL and kind='email' and text like 'Demo details emailed to ravi@greenpower.test%'")
[[ ( "$F" == *"Demo details emailed"* && "$N" == 1 ) || ( "$F" == *"Email not sent"* && "$N" == 0 ) ]] && ok "…emailed and saved in history, or the mail error is shown ($F)" || bad "…email result (flash '$F', notes $N)"
r=$(post "$W/tr" "$TP" "$TP" -F name="X" -F company="Y" -F phone=12345 -F email=bad -F agree=1)
has "bad mobile is refused" "$(cat "$W/last.html")" "valid 10-digit mobile"
r=$(post "$W/tr" "$TP" "$TP" -F name="Bot" -F company="Spam" -F phone=9876500000 -F email=bot@spam.test -F agree=1 -F website=http://spam)
eq "spam trap: nothing saved" "$(q "select count(*) from saas_leads where email='bot@spam.test'")" "0"
TL=$(q "select id from saas_leads where email='ravi@greenpower.test'")
F=$(get "$OJ" "$O/owner/companies/new?lead=$TL")
has "create company from the trial lead: status Trial" "$F" 'value="trial" selected'
has "…plan Pro" "$F" 'value="Pro" selected'
has "…trial users" "$F" 'name="max_users" class="form-control" value="5"'
has "…end date in 14 days" "$F" "$(date -d '+14 days' +%F)"
has "owner settings page" "$(get "$OJ" "$O/owner/trial/settings")" "How a sign-up is handled"
r=$(post "$OJ" "$O/owner/trial/settings" "$O/owner/trial/settings" -F trialMode=instant -F trialDays=7 -F trialPlan=pro -F trialUsers=4)
eq "instant mode saved" "$(q "select v from saas_settings where k='trialMode'")" "instant"
has "instant mode asks for the address" "$(get "$W/tr2" "$TP")" ".test</span>"
r=$(post "$W/tr2" "$TP" "$TP" -F name="Meena S" -F company="Meena Solar" -F phone=9876505678 -F email=meena@meenasolar.test -F code=meena -F password='Meena#Trial1' -F state="Kerala" -F agree=1)
has "instant: trial is ready" "$(cat "$W/last.html")" "Your free trial is ready"
eq "…company created: trial, Pro, 4 users, ends in 7 days" "$(q "select concat(status,'|',plan,'|',max_users,'|',expires_on,'|',domain) from saas_companies where code='meena'")" "trial|Pro|4|$(date -d '+7 days' +%F)|meena.test"
eq "…lead linked and follow-up in 2 days" "$(q "select concat(company_id is not null,'|',stage,'|',next_followup) from saas_leads where email='meena@meenasolar.test'")" "1|demo_given|$(date -d '+2 days' +%F)"
RES+=(--resolve "meena.test:$PORT:127.0.0.1"); MT="http://meena.test:$PORT"
eq "…they can sign in with their own password" "$(login "$W/mt" "$MT" meena@meenasolar.test 'Meena#Trial1')" "303"
D=$(get "$W/mt" "$MT/admin"); has "…trial banner with days left" "$D" "Free trial</b>: 7 days left"
eq "…Pro features on (3D design)" "$(code "$W/mt" "$MT/admin/designs")" "200"
r=$(post "$W/tr2" "$TP" "$TP" -F name="Meena S" -F company="Meena Solar 2" -F phone=9876505678 -F email=other@meenasolar.test -F code=meena2 -F password='Meena#Trial1' -F agree=1)
has "same mobile again is refused" "$(cat "$W/last.html")" "already have a Sygma Solar Suite account"
r=$(post "$W/tr2" "$TP" "$TP" -F name="Arun" -F company="Arun" -F phone=9876509999 -F email=arun@arun.test -F code=meena -F password='Arun#Trial12' -F agree=1)
has "address already taken is refused" "$(cat "$W/last.html")" "is taken"
q "update saas_companies set expires_on='$(date -d '-1 day' +%F)' where code='meena'"
has "after the end date: Free trial ended" "$(get "$W/mt" "$MT/admin")" "Your free trial ended"
has "owner trial list shows it" "$(get "$OJ" "$O/owner/trial/settings")" "Meena Solar"
q "update saas_settings set v='off' where k='trialMode'"
hasnt "mode off: no form" "$(get "$W/tr3" "$TP")" "Start my free trial"

section "Owner logins and activity"
r=$(post "$OJ" "$O/owner/account" "$O/owner/account" -F action=add -F name=Partner -F email=partner@sygma.test -F password='Partner#Pw2026')
eq "second owner login added" "$(ologin "$W/o2" partner@sygma.test 'Partner#Pw2026')" "303 $O/owner"
L=$(get "$OJ" "$O/owner/log"); has "activity log: company created" "$L" "company created"; has "…support login" "$L" "support login"; has "…company deleted" "$L" "company deleted"
for i in 1 2 3 4 5; do ologin "$W/bf" owner@sygma.test "bad$i" >/dev/null; done
r=$(ologin "$W/bf" owner@sygma.test 'Owner#Pass2026'); has "5 wrong passwords → locked for 15 minutes" "$(get "$W/bf" "$O/owner/login")" "Too many wrong attempts"

section "Errors"
errs=$(tail -n +"$((LOGSTART+1))" "$LOGF" 2>/dev/null | grep -h "CRITICAL" | grep -v "ForbiddenException\|PageNotFound\|Broken pipe\|input ended\|SecurityException" | sort -u | head -5)
eq "no unexpected errors in today's log" "${errs:-none}" "none"

printf '\n\e[1mResult: %d passed, %d failed\e[0m\n' "$PASS" "$FAIL"
for f in "${FAILS[@]}"; do printf '  - %s\n' "$f"; done
[ "$FAIL" -eq 0 ]
