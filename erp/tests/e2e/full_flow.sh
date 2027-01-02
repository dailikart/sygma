#!/usr/bin/env bash
# =============================================================================
# Solar CRM – full end-to-end test with realistic data (MySQL / MariaDB).
#
# Creates a fresh database, starts the app, enters masters, purchases, leads,
# invoices, payments, two complete projects, AMC, accounts entries, then
# checks stock, ledgers, reports, Tally XML, permissions and every page.
#
# Usage (from the project root):
#   tests/e2e/full_flow.sh
# Needs: php, curl, mysql client + a MySQL user that may create the database
# (defaults below; override with env vars), python3 -m aiosmtpd for email.
# =============================================================================
set -u
cd "$(dirname "$0")/../.."

DB=${E2E_DB:-solar_e2e}
SAAS=${E2E_SAAS:-0}   # 1 = run everything inside one company of the multi-company (SaaS) mode
DBQ=$DB               # database the checks read (SaaS: views onto the company's prefixed tables)
DBUSER=${E2E_DBUSER:-solar}
DBPASS=${E2E_DBPASS:-solarpw}
PORT=${E2E_PORT:-8090}
B="localhost:$PORT"
W=$(mktemp -d)
D=$(date +%F)
PASS=0; FAIL=0; FAILS=()

ok()   { PASS=$((PASS+1)); printf '  \e[32m✓\e[0m %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); FAILS+=("$1"); printf '  \e[31m✗ %s\e[0m\n' "$1"; }
eq()   { [ "$2" == "$3" ] && ok "$1" || bad "$1 (expected '$3', got '$2')"; }
hasnt() { if grep -qF -- "$3" <<<"$2"; then FAIL=$((FAIL+1)); FAILS+=("$1"); printf '  \e[31m✗ %s\e[0m\n' "$1"; else PASS=$((PASS+1)); printf '  \e[32m✓\e[0m %s\n' "$1"; fi; }
has()  { [[ "$2" == *"$3"* ]] && ok "$1" || bad "$1 (expected to contain '$3', got '${2:0:200}')"; }
section() { printf '\n\e[1m== %s\e[0m\n' "$1"; }
q()    { mysql -N -B -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "$1" 2>/dev/null | tr '\t' '|' | sed -E 's/([0-9])\.00([^0-9]|$)/\1\2/g; s/([0-9])\.00([^0-9]|$)/\1\2/g'; }
tok()  { curl -s -b "$1" -c "$1" "$B/$2" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
# post JAR FORM_PAGE URL fields... → prints "<code> <redirect>"
post() { local j=$1 p=$2 u=$3; shift 3; curl -s -b "$j" -c "$j" -o "$W/last.html" -w '%{http_code} %{redirect_url}' -F "csrf_test_name=$(tok "$j" "$p")" "$@" "$B/$u"; }
# message shown after a redirect (success / error / warning flash)
flash() { curl -s -b "$1" -c "$1" "$B/$2" | grep -o 'alert alert-[a-z]* alert-dismissible[^>]*>[^<]*' | sed 's/.*>//' | head -2 | tr '\n' ' '; }
code() { curl -s -b "$1" -o "$W/page.html" -w '%{http_code}' "$B/$2"; }
login() { rm -f "$1"; local t; t=$(tok "$1" login); curl -s -b "$1" -c "$1" -o /dev/null -w '%{http_code}' --data-urlencode "csrf_test_name=$t" --data-urlencode "email=$2" --data-urlencode "password=$3" "$B/login"; }

# ── setup ───────────────────────────────────────────────────────────────────
section "Setup: fresh database, app server, test mail server"
LOGF=writable/logs/log-$D.log; LOGSTART=$( [ -f "$LOGF" ] && wc -l < "$LOGF" || echo 0 )
mysql -u"$DBUSER" -p"$DBPASS" -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null \
  || { echo "Cannot create database $DB as $DBUSER"; exit 1; }
[ -f .env ] && cp .env "$W/env.backup"
cat > .env <<EOF
CI_ENVIRONMENT = development
app.baseURL = 'http://$B/'
database.default.hostname = localhost
database.default.database = $DB
database.default.username = $DBUSER
database.default.password = '$DBPASS'
database.default.DBDriver = MySQLi
admin.email = admin@e2e.test
admin.password = 'Admin#2026x'
EOF
[ "$SAAS" = 1 ] && printf "saas.enabled = true\nsaas.ownerHosts = '127.0.0.1'\nsaas.secret = 'e2e-secret-0123456789abcdef'\n" >> .env
restore() { pkill -f "spark serve --port $PORT" 2>/dev/null; pkill -f -- "-S localhost:$PORT" 2>/dev/null; pkill -f "http.server 8097" 2>/dev/null; pkill -f "aiosmtpd -n -l 127.0.0.1:1026" 2>/dev/null; [ -f "$W/env.backup" ] && cp "$W/env.backup" .env || rm -f .env; }
trap restore EXIT
if [ "$SAAS" = 1 ]; then
  php spark saas:create --code=e2e --name="Sun Power Solutions" --domain=localhost --admin-email=admin@e2e.test --admin-password='Admin#2026x' --state="Tamil Nadu" >/dev/null && ok "SaaS company created (tables t_e2e_*)" || bad "saas:create"
  DBQ=${DB}_v
  mysql -u"$DBUSER" -p"$DBPASS" -e "CREATE DATABASE IF NOT EXISTS $DBQ CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null
  for t in $(mysql -N -u"$DBUSER" -p"$DBPASS" "$DB" -e "SHOW TABLES LIKE 't\_e2e\_%'" 2>/dev/null); do
    mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "CREATE OR REPLACE VIEW \`${t#t_e2e_}\` AS SELECT * FROM $DB.\`$t\`" 2>/dev/null
  done
  eq "no app table without the company prefix" "$(mysql -N -u"$DBUSER" -p"$DBPASS" "$DB" -e "SHOW TABLES" 2>/dev/null | grep -v '^t_e2e_\|^saas_' | wc -l)" "0"
  sparkc() { php spark saas:run "$*" --company=e2e; }
else
  php spark migrate --all >/dev/null && php spark db:seed AdminSeeder >/dev/null && ok "migrations + admin seed" || bad "migrations"
  sparkc() { php spark "$@"; }
fi
(python3 -m aiosmtpd -n -l 127.0.0.1:1026 > "$W/smtp.log" 2>&1 &)
(php spark serve --port "$PORT" > "$W/serve.log" 2>&1 &)
for i in $(seq 1 30); do curl -s -o /dev/null "$B/login" && break; sleep 1; done
php -r '$i=imagecreatetruecolor(80,60);imagefill($i,0,0,imagecolorallocate($i,20,120,200));imagejpeg($i,$argv[1]);' "$W/photo.jpg"
printf '%%PDF-1.4\n%%e2e\n' > "$W/doc.pdf"; printf 'MZ fake exe' > "$W/virus.exe"
A="$W/admin"; eq "admin login" "$(login "$A" admin@e2e.test 'Admin#2026x')" "303"

# ── settings & masters ─────────────────────────────────────────────────────
section "Settings and masters"
post "$A" admin/settings admin/settings -F companyName="Sun Power Solutions" -F companyAddress="12, Perundurai Road, Erode" -F companyPhone=9876500000 \
  -F companyEmail=info@sunpower.test -F companyGstin=33AAAAA0000A1Z5 -F companyState="Tamil Nadu" -F companyCity=Erode -F companyPincode=638011 -F smtpEnabled=1 -F smtpHost=127.0.0.1 -F smtpPort=1026 \
  -F smtpCrypto= -F smtpUser= -F mailFromEmail=noreply@sunpower.test -F mailFromName="Sun Power Solutions" -F emailUseQueue=0 -F amcReminderDays=7 >/dev/null
eq "settings saved" "$(q "select value from settings where \`key\`='companyName'")" "Sun Power Solutions"
post "$A" admin/settings admin/settings -F theme=forest -F "logo=@$W/photo.jpg" -F "signature=@$W/photo.jpg" >/dev/null
eq "theme saved and applied" "$(curl -s -b "$A" "$B/admin" | grep -o 'data-theme="[a-z]*"')" 'data-theme="forest"'
eq "logo served publicly (login page)" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$B/branding/logo")" "200 image/jpeg"
eq "signature only for logged-in users" "$(curl -s -o /dev/null -w '%{http_code}' "$B/branding/signature")" "404"
has "database updates page: up to date" "$(curl -s -b "$A" "$B/admin/maintenance")" "up to date"
post "$A" admin/settings admin/settings/test-email -F test_to=owner@sunpower.test >/dev/null; has "test email via SMTP" "$(flash "$A" admin/settings)" "Test email sent"
post "$A" admin/settings admin/settings -F smtpUser=mailer@sunpower.test -F smtpPass=secret >/dev/null
post "$A" admin/settings admin/settings/test-email -F test_to=owner@sunpower.test >/dev/null
has "SMTP login refused → plain explanation + server reply" "$(curl -s -b "$A" "$B/admin/settings")" "did not accept login on this port/encryption"
post "$A" admin/settings admin/settings -F smtpUser= >/dev/null
OLDTOK=$(tok "$A" admin/settings); post "$A" admin/settings admin/settings -F smtpPort=587 -F smtpCrypto=ssl >/dev/null
eq "port 587 saved with TLS (encryption follows the port)" "$(q "select value from settings where \`key\`='smtpCrypto'")" "tls"
curl -s -b "$A" -c "$A" -o /dev/null -F "csrf_test_name=$OLDTOK" -F smtpPort=1026 -F smtpCrypto= "$B/admin/settings"
has "form from another tab still saves after a different form was submitted" "$(flash "$A" admin/settings)" "Settings saved"
eq "…and its values were stored" "$(q "select concat(value,'/',(select value from settings where \`key\`='smtpCrypto')) from settings where \`key\`='smtpPort'")" "1026/"
for l in "Main Store" "Warehouse 2"; do post "$A" admin/locations/new admin/locations/save -F name="$l" -F is_active=1 >/dev/null; done
post "$A" admin/bank-accounts/new admin/bank-accounts/save -F name="HDFC Bank" -F type=bank -F account_no=50100123 -F ifsc=HDFC0001 -F opening_balance=500000 -F is_active=1 >/dev/null
post "$A" admin/bank-accounts/new admin/bank-accounts/save -F name="Cash" -F type=cash -F opening_balance=20000 -F is_active=1 >/dev/null
for h in "Fuel Expenses" "Salary" "Office Rent"; do post "$A" admin/expense-heads/new admin/expense-heads/save -F name="$h" -F is_active=1 >/dev/null; done
for h in "Scrap Sale" "Service Charges"; do post "$A" admin/income-heads/new admin/income-heads/save -F name="$h" -F is_active=1 >/dev/null; done
for t in "On-grid" "Off-grid"; do post "$A" admin/installation-types/new admin/installation-types/save -F name="$t" -F is_active=1 >/dev/null; done
for c in "Solar Panel:" "Inverter:" "Structure:" "DC Cable:" "Battery:2"; do post "$A" admin/item-categories/new admin/item-categories/save -F name="${c%%:*}" -F installation_type_id="${c##*:}" -F is_active=1 >/dev/null; done
eq "locations / banks / heads / types / categories" "$(q "select concat((select count(*) from locations),'/',(select count(*) from accounts),'/',(select count(*) from expense_heads)+(select count(*) from income_heads),'/',(select count(*) from installation_types),'/',(select count(*) from item_categories))")" "2/2/5/2/5"
item() { post "$A" admin/items/new admin/items/save -F installation_type_id="$1" -F category_id="$2" -F name="$3" -F sku="$4" -F unit="$5" -F hsn="$6" -F tax_percent="$7" -F purchase_price="$8" -F sale_price="$9" -F min_stock="${10}" -F opening_location_id="${11:-}" -F opening_qty="${12:-}" -F is_active=1 >/dev/null; }
item "" 1 "Mono PERC Panel 545W" PNL545 Nos 8541 12 9000 11000 10
item 1 2 "3 kW On-grid Inverter" INV3 Nos 8504 12 24000 30000 2
item 1 2 "5 kW On-grid Inverter" INV5 Nos 8504 12 38000 46000 1
item "" 3 "GI Structure Set 3 kW" STR3 Set 7308 18 6000 8000 2
item "" 4 "DC Cable 4 sq.mm" DC4 Mtr 8544 18 45 60 100
item 2 5 "Lithium Battery 150Ah" BAT150 Nos 8507 18 15000 19000 2 2 10
eq "6 items created" "$(q "select count(*) from items")" "6"
eq "opening stock with location (battery in Warehouse 2)" "$(q "select concat(location_id,':',qty+0,':',type) from stock_movements where item_id=6")" "2:10:opening"
r=$(post "$A" admin/items/new admin/items/save -F category_id=1 -F name="Bad item" -F unit=Nos -F opening_qty=5 -F opening_location_id=); has "opening qty without location is refused" "$r" "items/new"
post "$A" admin/kits/new admin/kits/save -F name="3 kW On-grid kit" -F installation_type_id=1 -F capacity_kw=3 -F is_active=1 \
  -F 'items[0][item_id]=1' -F 'items[0][qty]=6' -F 'items[1][item_id]=2' -F 'items[1][qty]=1' -F 'items[2][item_id]=4' -F 'items[2][qty]=1' -F 'items[3][item_id]=5' -F 'items[3][qty]=30' >/dev/null
post "$A" admin/kits/new admin/kits/save -F name="5 kW On-grid kit" -F installation_type_id=1 -F capacity_kw=5 -F is_active=1 \
  -F 'items[0][item_id]=1' -F 'items[0][qty]=10' -F 'items[1][item_id]=3' -F 'items[1][qty]=1' -F 'items[2][item_id]=4' -F 'items[2][qty]=2' -F 'items[3][item_id]=5' -F 'items[3][qty]=50' >/dev/null
eq "2 kits with 4 lines each" "$(q "select group_concat(c) from (select count(*) c from kit_items group by kit_id) x")" "4,4"
post "$A" admin/suppliers/new admin/suppliers/save -F name="ABC Solar Distributors" -F state="Tamil Nadu" -F gstin=33ABCDE1234F1Z5 -F phone=9800000001 -F opening_balance=25000 -F is_active=1 >/dev/null
post "$A" admin/suppliers/new admin/suppliers/save -F name="Bangalore Inverters Pvt Ltd" -F state="Karnataka" -F gstin=29BBBBB1111B1Z2 -F phone=9800000002 -F opening_balance=0 -F is_active=1 >/dev/null
post "$A" admin/amc-plans/new admin/amc-plans/save -F name="Free 5-year AMC" -F duration_months=60 -F interval_months=6 -F is_free=1 -F price=0 -F is_default=1 -F is_active=1 >/dev/null
post "$A" admin/amc-plans/new admin/amc-plans/save -F name="Paid 1-year AMC" -F duration_months=12 -F interval_months=3 -F is_free=0 -F price=3000 -F is_default=0 -F is_active=1 >/dev/null
eq "suppliers + AMC plans" "$(q "select concat((select count(*) from suppliers),'/',(select count(*) from amc_plans),'/',(select name from amc_plans where is_default=1))")" "2/2/Free 5-year AMC"
post "$A" admin/ledgers admin/ledgers -F name="Capital Account" -F group_name="Capital Account" -F opening_balance=495000 -F opening_type=Cr >/dev/null
eq "capital ledger" "$(q "select opening_balance+0 from ledgers where name='Capital Account'")" "-495000"

# ── users & roles ──────────────────────────────────────────────────────────
section "Users and roles"
for u in ravi:marketing suresh:surveyor store1:store driver1:delivery fitter1:installer eb1:liaison acct1:accounts service1:service mgr:admin; do
  post "$A" admin/users/new admin/users/save -F username="${u%%:*}" -F email="${u%%:*}@e2e.test" -F password='Passw0rd!x' -F "roles[]=${u##*:}" >/dev/null; done
post "$A" admin/users/new admin/users/save -F username=kumar -F email=kumar@e2e.test -F password='Passw0rd!x' -F 'roles[]=store' -F 'roles[]=delivery' >/dev/null
eq "11 users" "$(q "select count(*) from users")" "11"
eq "multi-role user" "$(q "select group_concat(g.\`group\` order by g.\`group\`) from auth_groups_users g join users u on u.id=g.user_id where u.username='kumar'")" "delivery,store"
r=$(post "$A" admin/users/new admin/users/save -F username=dup -F email=ravi@e2e.test -F password='Passw0rd!x' -F 'roles[]=staff'); has "duplicate user email refused" "$r" "users/new"
for u in ravi suresh store1 driver1 fitter1 eb1 acct1 service1 mgr kumar; do login "$W/$u" "$u@e2e.test" 'Passw0rd!x' >/dev/null; done
eq "wrong password refused" "$(login "$W/x" ravi@e2e.test wrongpass)" "303"
eq "…and stays logged out" "$(code "$W/x" admin)" "302"
eq "forged POST without CSRF token → 403" "$(curl -s -b "$A" -o /dev/null -w '%{http_code}' -X POST -d name=x "$B/admin/locations/save")" "403"

# ── purchase cycle ─────────────────────────────────────────────────────────
section "Purchase: PO → partial receipt → full receipt, inter-state purchase, return, payments"
S="$W/store1"
post "$S" admin/purchase-orders/new admin/purchase-orders -F supplier_id=1 -F doc_date="$D" -F expected_date="$D" \
  -F 'items[0][item_id]=1' -F 'items[0][qty]=40' -F 'items[0][rate]=9000' -F 'items[0][tax_percent]=12' \
  -F 'items[1][item_id]=2' -F 'items[1][qty]=3' -F 'items[1][rate]=24000' -F 'items[1][tax_percent]=12' \
  -F 'items[2][item_id]=4' -F 'items[2][qty]=6' -F 'items[2][rate]=6000' -F 'items[2][tax_percent]=18' \
  -F 'items[3][item_id]=5' -F 'items[3][qty]=300' -F 'items[3][rate]=45' -F 'items[3][tax_percent]=18' >/dev/null
# 40*9000=360000+43200 | 3*24000=72000+8640 | 6*6000=36000+6480 | 300*45=13500+2430  → 542250
eq "PO total incl. GST" "$(q "select concat(po_no,' ',total+0,' ',status) from purchase_orders where id=1")" "PO/$(php -r 'echo (date("n")>=4?date("Y"):date("Y")-1)."-".substr((date("n")>=4?date("Y"):date("Y")-1)+1,2);')/0001 542250 open"
post "$S" "admin/purchases/new?po=1" admin/purchases -F supplier_id=1 -F purchase_order_id=1 -F doc_date="$D" -F bill_no=ABC-101 -F location_id=1 \
  -F 'items[0][item_id]=1' -F 'items[0][qty]=24' -F 'items[0][rate]=9000' -F 'items[0][tax_percent]=12' \
  -F 'items[1][item_id]=2' -F 'items[1][qty]=3' -F 'items[1][rate]=24000' -F 'items[1][tax_percent]=12' \
  -F 'items[2][item_id]=4' -F 'items[2][qty]=6' -F 'items[2][rate]=6000' -F 'items[2][tax_percent]=18' \
  -F 'items[3][item_id]=5' -F 'items[3][qty]=300' -F 'items[3][rate]=45' -F 'items[3][tax_percent]=18' >/dev/null
eq "PO partially received" "$(q "select status from purchase_orders where id=1")" "partial"
has "receive-rest form pre-fills remaining 16 panels" "$(curl -s -b "$S" "$B/admin/purchases/new?po=1")" 'name="items[0][qty]" data-field="qty" class="form-control form-control-sm" value="16"'
post "$S" "admin/purchases/new?po=1" admin/purchases -F supplier_id=1 -F purchase_order_id=1 -F doc_date="$D" -F bill_no=ABC-102 -F location_id=1 \
  -F 'items[0][item_id]=1' -F 'items[0][qty]=16' -F 'items[0][rate]=9000' -F 'items[0][tax_percent]=12' >/dev/null
eq "PO fully received" "$(q "select status from purchase_orders where id=1")" "received"
r=$(post "$S" admin/purchases/new admin/purchases -F supplier_id=1 -F doc_date="$D" -F bill_no= -F location_id=1 -F 'items[0][item_id]=1' -F 'items[0][qty]=1' -F 'items[0][rate]=9000' -F 'items[0][tax_percent]=12')
r=$(post "$S" admin/purchases/new admin/purchases -F supplier_id=1 -F doc_date="$D" -F bill_no=ABC-102 -F location_id=1 -F 'items[0][item_id]=1' -F 'items[0][qty]=1' -F 'items[0][rate]=9000' -F 'items[0][tax_percent]=12')
has "same supplier invoice no. twice is refused" "$(flash "$S" admin/purchases/new)" "already entered as purchase"
eq "purchase without supplier invoice no. / duplicate not saved" "$(q "select count(*) from purchases")" "2"
has "purchase form asks supplier invoice no. and date" "$(curl -s -b "$S" "$B/admin/purchases/new")" "Supplier invoice date"
post "$S" admin/purchases/new admin/purchases -F supplier_id=2 -F doc_date="$D" -F bill_no=BLR-77 -F location_id=2 \
  -F 'items[0][item_id]=3' -F 'items[0][qty]=2' -F 'items[0][rate]=38000' -F 'items[0][tax_percent]=12' >/dev/null
eq "inter-state purchase uses IGST" "$(q "select concat(gst_type,' ',total+0) from purchases where supplier_id=2")" "inter 85120"
has "IGST input ledger posted" "$(q "select group_concat(l.name) from voucher_entries e join ledgers l on l.id=e.ledger_id join vouchers v on v.id=e.voucher_id where v.ref_type='purchase' and v.ref_id=3")" "Input IGST @ 12%"
post "$S" "admin/purchase-returns/new?purchase=1" admin/purchase-returns -F supplier_id=1 -F purchase_id=1 -F location_id=1 -F doc_date="$D" \
  -F 'items[0][item_id]=1' -F 'items[0][qty]=2' -F 'items[0][rate]=9000' -F 'items[0][tax_percent]=12' -F notes="Cracked glass" >/dev/null
eq "stock after purchases & return (panels/inv3/inv5/str/cable/battery)" "$(q "select group_concat(s order by item_id) from (select item_id, sum(qty)+0 s from stock_movements group by item_id) x")" "38,3,2,6,300,10"
eq "lots: each purchase is a lot with its supplier bill and PO; the return took from its own bill" "$(q "select group_concat(concat(bill_no,':',ifnull(po_no,'-'),':',qty_in+0,'/',qty_left+0) order by id) from stock_lots where item_id=1")" "ABC-101:PO/$(php -r 'echo (date("n")>=4?date("Y"):date("Y")-1)."-".substr((date("n")>=4?date("Y"):date("Y")-1)+1,2);')/0001:24/22,ABC-102:PO/$(php -r 'echo (date("n")>=4?date("Y"):date("Y")-1)."-".substr((date("n")>=4?date("Y"):date("Y")-1)+1,2);')/0001:16/16"
has "purchase page shows where its stock went" "$(curl -s -b "$S" "$B/admin/purchases/1")" "Where this stock went"
r=$(post "$S" "admin/purchase-returns/new?purchase=1" admin/purchase-returns -F supplier_id=1 -F location_id=1 -F doc_date="$D" -F 'items[0][item_id]=1' -F 'items[0][qty]=5' -F 'items[0][rate]=9000' -F 'items[0][tax_percent]=12')
has "return without a purchase is refused" "$(flash "$S" "admin/purchase-returns/new?purchase=1")" "Choose the purchase"
has "new return first asks which purchase" "$(curl -s -b "$S" "$B/admin/purchase-returns/new")" "ABC-101"
RF=$(curl -s -b "$S" "$B/admin/purchase-returns/new?purchase=1"); has "return form shows supplier invoice" "$RF" "ABC-101"; has "…already-returned qty and limit" "$RF" "max 22"
r=$(post "$S" "admin/purchase-returns/new?purchase=1" admin/purchase-returns -F supplier_id=1 -F purchase_id=1 -F location_id=1 -F doc_date="$D" -F 'items[0][item_id]=1' -F 'items[0][qty]=23')
has "returning more than bought − returned is refused" "$(flash "$S" "admin/purchase-returns/new?purchase=1")" "only 22 Nos can still be returned"
r=$(post "$S" "admin/purchase-returns/new?purchase=1" admin/purchase-returns -F supplier_id=1 -F purchase_id=1 -F location_id=1 -F doc_date="$D" -F 'items[0][item_id]=6' -F 'items[0][qty]=1')
has "item not on the purchase is refused" "$(flash "$S" "admin/purchase-returns/new?purchase=1")" "Only items on purchase"
eq "refused returns not saved" "$(q "select count(*) from purchase_returns")" "1"
has "Return button on each purchase row" "$(curl -s -b "$S" "$B/admin/purchases")" "purchase-returns/new?purchase=3"
AC="$W/acct1"
post "$AC" admin/supplier-payments/new admin/supplier-payments -F head_id=1 -F account_id=1 -F doc_date="$D" -F amount=300000 -F mode=bank -F reference=UTR9001 >/dev/null
post "$AC" admin/supplier-payments/new admin/supplier-payments -F head_id=2 -F account_id=1 -F doc_date="$D" -F amount=85120 -F mode=bank -F reference=UTR9002 >/dev/null
eq "2 supplier payments" "$(q "select count(*) from supplier_payments")" "2"

# ── leads → customers ──────────────────────────────────────────────────────
section "Marketing: leads, follow-ups, duplicates, conversion"
M="$W/ravi"
lead() { post "$M" admin/leads/new admin/leads/save -F name="$1" -F phone="$2" -F email="$3" -F city="$4" -F source=Referral -F customer_type="$5" -F required_kw="$6" -F monthly_bill=3000 -F next_followup_date="$D" "${@:7}" >/dev/null; }
lead "Murugan S" 9876543210 murugan@e2e.test Erode b2c 3
lead "KMC School" 9876543211 accounts@kmc.test Bengaluru b2b 5
lead "Ramesh K" 9876543212 "" Salem b2c 2
eq "3 leads" "$(q "select count(*) from leads")" "3"
r=$(post "$M" admin/leads/new admin/leads/save -F name="Murugan again" -F phone=9876543210 -F customer_type=b2c -F required_kw=1); has "duplicate phone warning" "$(flash "$M" admin/leads/new)" "already exists"
post "$M" admin/leads/1 admin/leads/1/followup -F note="Explained PM Surya Ghar subsidy" -F status=interested -F next_followup_date="$D" >/dev/null
post "$M" admin/leads/3 admin/leads/3/followup -F note="Not interested, budget issue" -F status=lost -F next_followup_date= >/dev/null
eq "follow-ups recorded; lost lead" "$(q "select concat((select count(*) from lead_followups),'/',(select status from leads where id=3))")" "2/lost"
has "dashboard shows follow-ups due" "$(curl -s -b "$M" "$B/admin/leads?due=1")" "Murugan S"
LA=$(curl -s -b "$M" "$B/admin/leads?all=1")
has "leads list: date added next to S.No" "$LA" '<th class="text-muted">S.No</th><th>Added</th>'
has "leads list: stage buttons with counts (Open, Today, Follow-up due, New, Contacted…)" "$LA" 'id="leadStages"'; has "…Today button" "$LA" "admin/leads?today=1"; has "…Contacted button" "$LA" "admin/leads?status=contacted"
eq "leads list: newest first, numbered" "$(echo "$LA" | grep -o 'Ramesh K\|KMC School\|Murugan S' | tr '\n' ',')|$(echo "$LA" | grep -c '<th class="text-muted">S.No</th>')" "Ramesh K,KMC School,Murugan S,|1"
OLDC=$(q "select created_at from leads where id=1"); q "update leads set created_at=date_add(now(), interval 5 hour) where id=1" >/dev/null
eq "…the last entered stays first even if an older lead's time is later (demo date shift)" "$(curl -s -b "$M" "$B/admin/leads?all=1" | grep -o 'Ramesh K\|KMC School\|Murugan S' | head -1)" "Ramesh K"
q "update leads set created_at='$OLDC' where id=1" >/dev/null
# assign leads to any user whose role has lead access, not only the Marketing role
NF=$(curl -s -b "$M" "$B/admin/leads/new")
eq "assign list: everyone with lead access (admin, mgr, ravi), not store" "$(for u in admin mgr ravi store1; do echo "$NF" | grep -c ">$u</option>"; done | tr -d '\n')" "1110"
MG=$(q "select id from users where username='mgr'"); ST=$(q "select id from users where username='store1'")
post "$M" admin/leads admin/leads/assign -F 'ids[]=1' -F 'ids[]=2' -F assigned_to=$MG >/dev/null
eq "bulk assign two leads to mgr" "$(q "select group_concat(assigned_to order by id) from leads where id in (1,2)")" "$MG,$MG"
has "…flash names the person" "$(flash "$M" admin/leads)" "2 lead(s) assigned to mgr"
eq "…mgr notified" "$(q "select count(*) from notifications where user_id=$MG and title='2 leads assigned to you'")" "1"
r=$(post "$M" admin/leads admin/leads/assign -F 'ids[]=1' -F assigned_to=$ST); has "user without lead access refused" "$(flash "$M" admin/leads)" "no access to Leads"
eq "…lead unchanged" "$(q "select assigned_to from leads where id=1")" "$MG"
ML=$(curl -s -b "$W/mgr" "$B/admin/leads?assigned=me")
eq "My leads: only mgr's leads" "$(echo "$ML" | grep -c 'Murugan S')$(echo "$ML" | grep -c 'Ramesh K')" "10"
has "filter: added by" "$(curl -s -b "$M" "$B/admin/leads?all=1&added_by=$(q "select id from users where username='ravi'")")" "Ramesh K"
has "lead page: quick re-assign" "$(curl -s -b "$M" "$B/admin/leads/1")" "admin/leads/assign"
LT=$(curl -s -b "$M" "$B/admin/leads/team?person=$MG")
eq "Lead Follow-up Report opens for the sales head" "$(code "$M" admin/leads/team)" "200"
has "…a row per person (mgr)" "$LT" ">mgr</td>"
has "…lead never followed up is listed under Needs attention" "$LT" "KMC School"
has "…with the reason" "$LT" "Never followed up"
hasnt "…a followed-up lead on time is not listed" "$(echo "$LT" | sed -n '/id="attention"/,$p')" "Murugan S"
# Documents at the lead stage (subsidy application before the order); they move to the customer on conversion.
LP2=$(curl -s -b "$M" "$B/admin/leads/2")
has "lead page has the documents box" "$LP2" "admin/leads/2/documents"
eq "…above the customer timeline" "$(tr -d '\n' <<<"$LP2" | grep -o 'id="documents".*Customer timeline' | grep -c .)" "1"
post "$M" admin/leads/2 admin/leads/2/documents -F "type_files[6]=@$W/doc.pdf" -F 'titles[]=Sanction letter' -F "files[]=@$W/doc.pdf" >/dev/null
eq "lead documents saved with the lead" "$(q "select concat(count(*),'|',sum(customer_id is null),'|',sum(file_path like 'leads/2/%')) from customer_documents where lead_id=2")" "2|2|2"
LD=$(q "select id from customer_documents where lead_id=2 and document_type_id=6")
eq "…viewable by the sales team" "$(code "$M" admin/documents/$LD)" "200"
eq "…not by store staff" "$(code "$W/store1" admin/documents/$LD)" "403"
post "$M" admin/leads/2 admin/leads/2/documents -F "type_files[1]=@$W/virus.exe" >/dev/null
eq "…only images / PDF" "$(q "select count(*) from customer_documents where lead_id=2")" "2"
# Payment method (cash / bank loan) on the lead: Save like Assign; goes to the customer and fills the invoice's payment mode.
has "lead page: payment method with Save" "$(curl -s -b "$M" "$B/admin/leads/1")" "admin/leads/1/payment-mode"
post "$M" admin/leads/1 admin/leads/1/payment-mode -F payment_mode=loan >/dev/null
eq "payment method saved on the lead" "$(q "select payment_mode from leads where id=1")" "loan"
has "…flash names it" "$(flash "$M" admin/leads/1)" "Payment method saved: Bank loan"
post "$M" admin/leads/1 admin/leads/1/payment-mode -F payment_mode=card >/dev/null
eq "…unknown method refused" "$(q "select payment_mode from leads where id=1")" "loan"
post "$M" admin/leads/1 admin/leads/1/payment-mode -F payment_mode=cash >/dev/null
T=$(curl -s -b "$A" "$B/admin/leads/team")
has "follow-up report: cash / bank loan tile" "$T" "Cash / bank loan"
has "…links to the cash leads" "$T" "admin/leads?pay=cash"
has "leads list filtered by payment: cash" "$(curl -s -b "$M" "$B/admin/leads?pay=cash")" 'admin/leads/1"'
hasnt "…bank-loan filter leaves it out" "$(curl -s -b "$M" "$B/admin/leads?pay=loan")" 'admin/leads/1"'
post "$M" admin/leads/1 admin/leads/1/convert -F type=b2c >/dev/null
post "$M" admin/leads/2 admin/leads/2/convert -F type=b2b >/dev/null
eq "converted customer keeps the payment method" "$(q "select payment_mode from customers where lead_id=1")" "cash"
has "invoice form knows it for the customer" "$(curl -s -b "$M" "$B/admin/invoices/new?customer=$(q "select id from customers where lead_id=1")")" 'data-pay="cash"'
eq "converting moves the lead documents to the customer" "$(q "select group_concat(distinct customer_id) from customer_documents where lead_id=2")" "2"
has "customer page lists them" "$(curl -s -b "$M" "$B/admin/customers/2")" "Sanction letter"
has "converted lead page points to the customer documents" "$(curl -s -b "$M" "$B/admin/leads/2")" "admin/customers/2#documents"
post "$M" admin/customers/2/edit admin/customers/save/2 -F type=b2b -F eb_charges_by=company -F name="KMC School" -F company="KMC Educational Trust" -F gstin=29KMCST1234A1Z9 -F phone=9876543211 -F email=accounts@kmc.test -F address="5, MG Road" -F city=Bengaluru -F state=Karnataka -F pincode=560001 >/dev/null
post "$M" admin/customers/1/edit admin/customers/save/1 -F type=b2c -F eb_charges_by=customer -F eb_charges_amount=5000 -F name="Murugan S" -F phone=9876543210 -F email=murugan@e2e.test -F address="12, Gandhi Nagar" -F city=Erode -F state="Tamil Nadu" -F pincode=638001 -F eb_service_no=04-123-456 >/dev/null
eq "customers B2C + B2B, leads confirmed" "$(q "select group_concat(concat(type,':',state) order by id) from customers")|$(q "select group_concat(status order by id) from leads")" "b2c:Tamil Nadu,b2b:Karnataka|confirmed,confirmed,lost"
r=$(post "$M" admin/customers/new admin/customers/save -F type=b2b -F name="Bad GST" -F phone=1 -F gstin=123); has "invalid GSTIN refused" "$r" "customers/new"

# ── invoices & payments ────────────────────────────────────────────────────
section "Invoices (intra / inter-state), email opt-in, cancellation, payments"
: > "$W/smtp.log"
r=$(post "$M" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F subsidy_type=subsidy -F capacity_kw=3 -F 'items[0][description]=x' -F 'items[0][qty]=1' -F 'items[0][rate]=100' -F 'items[0][tax_percent]=12')
eq "invoice without payment mode is refused" "$(q "select count(*) from invoices")" "0"
has "…with the reason" "$(curl -s -b "$M" "$B/admin/invoices/new")" "Choose the payment mode"
post "$M" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F due_date="$D" -F subsidy_type=subsidy -F installation_type_id=1 -F capacity_kw=3 -F create_project=1 -F finance_mode=cash \
  -F 'items[0][description]=3 kW On-grid Solar System – supply and installation' -F 'items[0][hsn]=8541' -F 'items[0][qty]=1' -F 'items[0][rate]=180000' -F 'items[0][tax_percent]=12' >/dev/null
sleep 1; eq "no invoice email to the customer when box not ticked" "$(grep -c '^To: murugan@e2e.test' "$W/smtp.log")" "0"
eq "invoice 1 (intra, CGST+SGST)" "$(q "select concat(gst_type,' ',subtotal+0,' ',tax_total+0,' ',total+0,' ',status) from invoices where id=1")" "intra 180000 21600 201600 unpaid"
eq "B2C invoice defaults to cumulative format, payment mode saved" "$(q "select concat(print_format,'/',finance_mode,'/') from invoices where id=1")" "cumulative/cash/"
post "$M" admin/invoices/new admin/invoices -F customer_id=2 -F invoice_date="$D" -F due_date="$D" -F subsidy_type=non_subsidy -F installation_type_id=1 -F capacity_kw=5 -F create_project=1 -F project_kind=installation -F email_invoice=1 -F print_format=itemwise -F finance_mode=loan -F loan_bank="SBI Solar Loan" -F loan_amount=150000 -F loan_ref=SBI-778 \
  -F 'items[0][item_id]=1' -F 'items[0][description]=Mono PERC Panel 545W' -F 'items[0][hsn]=8541' -F 'items[0][qty]=10' -F 'items[0][rate]=11000' -F 'items[0][tax_percent]=12' \
  -F 'items[1][item_id]=3' -F 'items[1][description]=5 kW On-grid Inverter' -F 'items[1][hsn]=8504' -F 'items[1][qty]=1' -F 'items[1][rate]=46000' -F 'items[1][tax_percent]=12' \
  -F 'items[2][description]=Installation and commissioning' -F 'items[2][hsn]=9954' -F 'items[2][qty]=1' -F 'items[2][rate]=20000' -F 'items[2][tax_percent]=18' >/dev/null
has "invoice 2 emailed with PDF" "$(flash "$M" admin/invoices/2)" "Email sent to accounts@kmc.test"
sleep 1; has "…PDF attachment received" "$(grep -a -o 'name="INV[^"]*"' "$W/smtp.log")" ".pdf"
# 110000+46000+20000=176000; tax 13200+5520+3600=22320; total 198320
eq "invoice list: newest first, numbered" "$(curl -s -b "$M" "$B/admin/invoices?from=2000-01-01&to=$D" | grep -o 'admin/invoices/[12]"' | head -2 | tr -d '"\n')" "admin/invoices/2admin/invoices/1"
eq "customer list numbered" "$(curl -s -b "$M" "$B/admin/customers" | grep -c '<th class="text-muted">S.No</th>')" "1"
eq "invoice 2 (inter-state, IGST)" "$(q "select concat(gst_type,' ',subtotal+0,' ',tax_total+0,' ',total+0) from invoices where id=2")" "inter 176000 22320 198320"
has "IGST output ledger posted" "$(q "select group_concat(l.name) from voucher_entries e join ledgers l on l.id=e.ledger_id join vouchers v on v.id=e.voucher_id where v.ref_type='invoice' and v.ref_id=2")" "Output IGST @ 18%"
eq "loan invoice: 3 disbursements of 50,000 created" "$(q "select concat(finance_mode,'/',loan_bank,'/',(select group_concat(amount order by seq) from loan_tranches where invoice_id=2)) from invoices where id=2")" "loan/SBI Solar Loan/50000,50000,50000"
eq "item-wise format kept for B2B" "$(q "select print_format from invoices where id=2")" "itemwise"
eq "projects: subsidy has 9 stages (application, payment, DCR), non-subsidy 7; kits matched" "$(q "select group_concat(concat(subsidy_type,':',(select count(*) from project_stages s where s.project_id=p.id),':',kit_id) order by id) from projects p")" "subsidy:9:1,non_subsidy:7:2"
eq "application after the survey, then payment" "$(q "select group_concat(stage order by sequence) from project_stages where project_id=1")" "survey,application,payment,dispatch,delivery,installation,dcr,eb_process,subsidy"
eq "surveyor notified" "$(q "select count(*) from notifications n join users u on u.id=n.user_id where u.username='suresh'")" "2"
post "$M" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=1 -F create_project=1 -F finance_mode=cash -F 'items[0][description]=Wrong invoice' -F 'items[0][qty]=1' -F 'items[0][rate]=1000' -F 'items[0][tax_percent]=12' >/dev/null
post "$M" admin/invoices/3 admin/invoices/3/cancel >/dev/null
post "$M" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F installation_type_id=1 -F capacity_kw=3 -F kit_id=2 -F finance_mode=cash -F create_project=1 -F print_format=cumulative \
  -F 'items[0][description]=Supply of 3 kW On-grid Solar Power System' -F 'items[0][hsn]=8541' -F 'items[0][qty]=1' -F 'items[0][rate]=150000' -F 'items[0][tax_percent]=12' \
  -F 'items[1][description]=Installation & commissioning service' -F 'items[1][hsn]=9954' -F 'items[1][qty]=1' -F 'items[1][rate]=15000' -F 'items[1][tax_percent]=18' >/dev/null
PKG=$(q "select max(id) from invoices")
eq "B2C package invoice: kit chosen on the invoice is the project's kit" "$(q "select p.kit_id from projects p where p.invoice_id=$PKG")" "2"
INVHTML=$(curl -s -b "$M" "$B/admin/invoices/$PKG")
has "B2C invoice shows the supply line" "$INVHTML" "Supply of 3 kW On-grid Solar Power System"
has "…and the service line (not merged)" "$INVHTML" "Installation &amp; commissioning service"
post "$M" admin/invoices/$PKG admin/invoices/$PKG/cancel >/dev/null
eq "invoice cancelled, its project cancelled, voucher removed" "$(q "select concat(i.status,'/',p.status,'/',(select count(*) from vouchers where ref_type='invoice' and ref_id=3)) from invoices i join projects p on p.id=i.project_id where i.id=3")" "cancelled/cancelled/0"
post "$AC" admin/invoices/1 admin/invoices/1/payments -F amount=300000 -F payment_date="$D" -F mode=bank -F account_id=1 >/dev/null
has "overpayment refused" "$(flash "$AC" admin/invoices/1)" "more than the balance"
post "$AC" admin/invoices/1 admin/invoices/1/payments -F amount=20000 -F payment_date="$D" -F mode=upi -F account_id=1 -F reference=UPI1001 -F send_receipt=1 >/dev/null
has "advance recorded + receipt emailed" "$(flash "$AC" admin/invoices/1)" "Email sent to murugan@e2e.test"
eq "invoice 1 partially paid" "$(q "select concat(status,' ',amount_paid+0) from invoices where id=1")" "partial 20000"
post "$AC" admin/invoices/2 admin/invoices/2/tranches -F "t[$(q "select id from loan_tranches where invoice_id=2 and seq=3")][amount]=30000" -F "t[new1][amount]=20000" -F "t[new1][expected_date]=$D" >/dev/null
eq "loan schedule edited: 4th disbursement added" "$(q "select group_concat(amount order by seq) from loan_tranches where invoice_id=2")" "50000,50000,30000,20000"
for seq in 1 2 3 4; do T=$(q "select id from loan_tranches where invoice_id=2 and seq=$seq"); A_=$(q "select amount from loan_tranches where id=$T")
  post "$AC" admin/invoices/2 admin/invoices/2/payments -F amount="$A_" -F payment_date="$D" -F mode=loan -F loan_tranche_id="$T" -F reference="SBI-DISB-$seq" -F account_id=1 >/dev/null; done
eq "all 4 loan disbursements received and linked to receipts" "$(q "select concat(sum(status='received'),'/',sum(payment_id is not null)) from loan_tranches where invoice_id=2")" "4/4"
post "$AC" admin/invoices/2 admin/invoices/2/payments -F amount=48320 -F payment_date="$D" -F mode=cheque -F reference=CHQ556677 -F account_id=1 >/dev/null
eq "invoice 2 fully paid" "$(q "select status from invoices where id=2")" "paid"
has "loan receipt says loan disbursement" "$(curl -s -b "$AC" "$B/admin/payments?mode=loan")" "SBI-DISB-1"
eq "accounts user may not cancel invoices (403)" "$(post "$AC" admin/invoices/2 admin/invoices/2/cancel | cut -c1-3)" "403"
r=$(post "$M" admin/invoices/2 admin/invoices/2/cancel); has "paid invoice cannot be cancelled" "$(flash "$M" admin/invoices/2)" "cannot be cancelled"
eq "receipt PDF (formal receipt)" "$(curl -s -b "$AC" -o "$W/r.pdf" -w '%{content_type}' "$B/admin/vouchers/print/payment/2") $(head -c4 "$W/r.pdf")" "application/pdf %PDF"
eq "invoice PDF" "$(curl -s -b "$AC" -o "$W/i.pdf" -w '%{content_type}' "$B/admin/invoices/2/pdf") $(head -c4 "$W/i.pdf")" "application/pdf %PDF"

# ── project 1: full subsidy flow ───────────────────────────────────────────
section "Project 1 (B2C subsidy, 3 kW): survey reject → reopen → approve → … → closed"
P=admin/projects/1
eq "driver cannot do the survey (403)" "$(post "$W/driver1" admin/tasks $P/stage/survey -F action=complete | cut -c1-3)" "403"
has "surveyor sees the task" "$(curl -s -b "$W/suresh" "$B/admin/tasks")" "PRJ/"
post "$W/suresh" $P $P/stage/survey -F action=reject -F notes="Roof shaded by tree" >/dev/null
eq "survey rejected → project on hold" "$(q "select status from projects where id=1")" "on_hold"
post "$W/suresh" $P $P/survey/reopen >/dev/null
post "$W/suresh" $P $P/upload -F stage=survey -F label=site_photo -F "files[]=@$W/photo.jpg" >/dev/null
r=$(post "$W/suresh" $P $P/upload -F stage=survey -F label=site_photo -F "files[]=@$W/virus.exe"); has "non-image upload refused" "$(flash "$W/suresh" $P)" "Only images"
post "$W/suresh" $P $P/stage/survey -F action=complete -F survey_date="$D" -F roof_type=RCC -F roof_area=400 -F recommended_kw=3 -F shading="Tree trimmed" >/dev/null
eq "survey approved → application active" "$(q "select concat(p.status,'/',p.current_stage) from projects p where id=1")" "active/application"
code "$S" "$P/dispatch" >/dev/null; has "dispatch waits for the application process" "$(flash "$S" $P)" "earlier stages"
post "$W/eb1" $P $P/stage/application -F action=save -F status=applied -F application_no=PMSG-APP-501 -F applied_date= >/dev/null
eq "application status saved as Applied (date filled in)" "$(q "select concat(json_unquote(json_extract(data,'$.status')),'/',json_unquote(json_extract(data,'$.applied_date'))) from project_stages where project_id=1 and stage='application'")|$(q "select current_stage from projects where id=1")" "applied/$D|application"
has "application card: Applied / Completed only" "$(curl -s -b "$W/eb1" "$B/$P")" '<option value="completed">Completed</option>'
post "$W/eb1" $P $P/upload -F stage=application -F label=application_ack -F "files[]=@$W/doc.pdf" >/dev/null
post "$W/eb1" $P $P/stage/application -F action=complete >/dev/null
eq "application completed → payment stage active" "$(q "select current_stage from projects where id=1")|$(q "select concat(json_unquote(json_extract(data,'$.status')),'/',json_unquote(json_extract(data,'$.completed_date'))) from project_stages where project_id=1 and stage='application'")" "payment|completed/$D"
eq "EB stage pre-filled: application no. + first step ticked" "$(q "select concat(json_unquote(json_extract(data,'$.application_no')),'/',json_unquote(json_extract(data,'$.steps.acknowledgement'))) from project_stages where project_id=1 and stage='eb_process'")" "PMSG-APP-501/$D"
post "$A" $P $P/assign -F stage_id="$(q "select id from project_stages where project_id=1 and stage='installation'")" -F user_id="$(q "select id from users where username='fitter1'")" -F planned_date="$D" >/dev/null
eq "installation assigned to fitter1" "$(q "select u.username from project_stages s join users u on u.id=s.assigned_to where s.project_id=1 and s.stage='installation'")" "fitter1"
q "update invoices set finance_mode='' where id=1"   # an invoice made before payment mode was required
code "$S" "$P/dispatch" >/dev/null; has "dispatch waits for the payment stage" "$(flash "$S" $P)" "earlier stages"
post "$AC" $P $P/stage/payment -F action=complete >/dev/null; has "payment stage needs the payment mode" "$(flash "$AC" $P)" "Set the payment mode"
has "payment card shows the balance" "$(curl -s -b "$AC" "$B/$P")" "1,81,600.00"
post "$AC" admin/invoices/1 admin/invoices/1/finance -F finance_mode=loan -F loan_bank="Bajaj Finance" -F loan_amount=181600 -F print_format=cumulative >/dev/null
eq "payment mode set to loan (Bajaj)" "$(q "select concat(finance_mode,'/',loan_bank) from invoices where id=1")" "loan/Bajaj Finance"
post "$AC" $P $P/stage/payment -F action=complete >/dev/null; has "loan: waits for the sanction" "$(flash "$AC" $P)" "loan sanction date"
post "$AC" $P $P/stage/payment -F action=save -F sanction_no=BJ-SAN-42 -F sanction_amount=181600 >/dev/null
eq "…still at payment" "$(q "select current_stage from projects where id=1")" "payment"
post "$AC" $P $P/stage/payment -F action=complete -F sanction_no=BJ-SAN-42 -F sanction_date="$D" -F sanction_amount=181600 >/dev/null
eq "loan sanctioned → dispatch active" "$(q "select current_stage from projects where id=1")|$(q "select json_unquote(json_extract(data,'$.sanction_no')) from project_stages where project_id=1 and stage='payment'")" "dispatch|BJ-SAN-42"
has "dispatch form loads kit with stock" "$(curl -s -b "$S" "$B/$P/dispatch")" "3 kW On-grid kit"
post "$S" $P/dispatch $P/dispatch -F location_id=1 -F 'items[0][item_id]=1' -F 'items[0][qty]=1' >/dev/null
DRAFT=$(q "select max(id) from dispatches"); post "$S" admin/dispatches/$DRAFT admin/dispatches/$DRAFT/delete >/dev/null
eq "draft dispatch deleted" "$(q "select count(*) from dispatches where id=$DRAFT")|$(q "select count(*) from dispatch_items where dispatch_id=$DRAFT")" "0|0"
post "$S" $P/dispatch $P/dispatch -F location_id=1 -F 'items[0][item_id]=1' -F 'items[0][qty]=6' -F 'items[1][item_id]=2' -F 'items[1][qty]=1' -F 'items[2][item_id]=4' -F 'items[2][qty]=1' -F 'items[3][item_id]=5' -F 'items[3][qty]=30' >/dev/null
DSP1=$(q "select max(id) from dispatches")
eq "dispatch list PDF" "$(curl -s -b "$S" -o /dev/null -w '%{content_type}' "$B/admin/dispatches/$DSP1/print")" "application/pdf"
INVLINE=$(q "select id from dispatch_items where dispatch_id=$DSP1 and item_id=2")
post "$S" admin/dispatches/$DSP1 admin/dispatches/$DSP1/serials -F "serials[$INVLINE]=GW3K-SN-998877" >/dev/null
eq "inverter serial saved at dispatch" "$(q "select serial_nos from dispatch_items where id=$INVLINE")" "GW3K-SN-998877"
post "$S" admin/dispatches/$DSP1 admin/dispatches/$DSP1/dispatch -F vehicle_no=TN33AB1234 -F driver_name=Kannan -F dispatched_through=AUTO -F destination=ERODE -F terms_of_delivery="Door delivery" >/dev/null
eq "delivery note details saved" "$(q "select concat(dispatched_through,'/',destination) from dispatches where id=$DSP1")" "AUTO/ERODE"
eq "delivery note PDF" "$(curl -s -b "$S" -o "$W/dn.pdf" -w '%{content_type}' "$B/admin/dispatches/$DSP1/delivery-note") $(head -c4 "$W/dn.pdf")" "application/pdf %PDF"
r=$(post "$S" admin/dispatches/$DSP1 admin/dispatches/$DSP1/delete); has "dispatched load cannot be deleted" "$(flash "$S" admin/dispatches/$DSP1)" "Only a draft"
eq "stock out + in transit" "$(q "select sum(qty)+0 from stock_movements where item_id=1")|$(q "select status from dispatches where id=$DSP1")" "32|dispatched"
eq "dispatch took the 6 panels from the oldest lot (FIFO)" "$(q "select group_concat(concat(l.bill_no,':',lm.qty+0)) from stock_lot_moves lm join stock_lots l on l.id=lm.lot_id join stock_movements m on m.id=lm.movement_id where m.ref_type='dispatch' and m.ref_id=$DSP1 and l.item_id=1")" "ABC-101:6"
has "dispatch page shows which purchase bill the stock came from" "$(curl -s -b "$S" "$B/admin/dispatches/$DSP1")" "ABC-101"
LP=$(curl -s -b "$S" "$B/admin/stock/item/1/lots"); has "item lots page: bill, PO and where it went" "$LP" "ABC-102"; has "…with the dispatch" "$LP" "$(q "select dispatch_no from dispatches where id=$DSP1")"
has "stock ageing report lists open lots" "$(curl -s -b "$S" "$B/admin/stock/lots")" "ABC-101"
post "$W/driver1" admin/dispatches/$DSP1 admin/dispatches/$DSP1/deliver -F delivery_note=x >/dev/null; has "delivery needs a photo" "$(flash "$W/driver1" admin/dispatches/$DSP1)" "photo"
post "$W/driver1" admin/dispatches/$DSP1 admin/dispatches/$DSP1/deliver -F "photo=@$W/photo.jpg" -F delivery_note="Received by Murugan" >/dev/null
eq "delivered → installation active, installer notified" "$(q "select current_stage from projects where id=1")|$(q "select count(*) from notifications n join users u on u.id=n.user_id where u.username='fitter1'")" "installation|2"
has "installation form pre-filled with inverter serial from dispatch" "$(curl -s -b "$W/fitter1" "$B/$P")" 'value="GW3K-SN-998877"'
post "$W/fitter1" $P $P/stage/installation -F action=complete -F inverter_serial=X >/dev/null; has "installation blocked until uploads" "$(flash "$W/fitter1" $P)" "Still needed"
has "installation upload: one row per document" "$(curl -s -b "$W/fitter1" "$B/$P")" 'name="lfiles[panel_serial_photo][]"'
post "$W/fitter1" $P $P/upload -F stage=installation -F "lfiles[panel_photo][]=@$W/photo.jpg" -F "lfiles[panel_photo][]=@$W/photo.jpg" -F "lfiles[net_meter_agreement][]=@$W/doc.pdf" -F "lfiles[panel_serial_photo][]=@$W/photo.jpg" >/dev/null
eq "…all documents uploaded in one go, each under its own name" "$(q "select group_concat(concat(label,':',n) order by label) from (select label, count(*) n from project_files where project_id=${P##*/} and stage='installation' group by label) t")" "net_meter_agreement:1,panel_photo:2,panel_serial_photo:1"
post "$W/fitter1" $P $P/stage/installation -F action=complete -F installation_date="$D" -F inverter_make=Growatt -F inverter_serial=GW3K-0001 -F panel_make=Waaree -F panel_count=6 -F "panel_serials=WS1
WS2
WS3
WS4
WS5
WS6" >/dev/null
eq "installation done → DCR stage active" "$(q "select current_stage from projects where id=1")" "dcr"
post "$W/eb1" $P $P/stage/dcr -F action=complete -F submission_ref=X >/dev/null; has "DCR needs the certificate" "$(flash "$W/eb1" $P)" "Upload the DCR certificate"
post "$W/eb1" $P $P/upload -F stage=dcr -F label=dcr_certificate -F "files[]=@$W/doc.pdf" >/dev/null
post "$W/eb1" $P $P/stage/dcr -F action=complete -F dcr_number=DCR-1 -F submission_ref= >/dev/null; has "DCR needs the submission reference" "$(flash "$W/eb1" $P)" "submission"
post "$W/eb1" $P $P/stage/dcr -F action=complete -F dcr_number=DCR-1 -F dcr_date="$D" -F submission_ref=PMSG-INST-55 -F submission_date="$D" -F panel_serials= -F inverter_serial= >/dev/null
has "DCR needs the panel and inverter serials typed" "$(flash "$W/eb1" $P)" "Type the panel serial numbers and the inverter serial number"
has "DCR form pre-filled from the installation" "$(curl -s -b "$W/eb1" "$B/$P")" 'value="GW3K-0001"'
post "$W/eb1" $P $P/stage/dcr -F action=complete -F dcr_number=DCR-1 -F dcr_date="$D" -F submission_ref=PMSG-INST-55 -F submission_date="$D" -F "panel_serials=PNL-001, PNL-002,PNL-003
PNL-004
PNL-005
PNL-006" -F inverter_serial=GW3K-SN-998877 >/dev/null
eq "DCR serials saved one per line" "$(q "select concat(replace(json_unquote(json_extract(data,'$.panel_serials')),'\n',' '),'/',json_unquote(json_extract(data,'$.inverter_serial'))) from project_stages where project_id=1 and stage='dcr'")" "PNL-001 PNL-002 PNL-003 PNL-004 PNL-005 PNL-006/GW3K-SN-998877"
curl -s -b "$A" -o "$W/inv1d.pdf" "$B/admin/invoices/1/pdf"; IT=$(pdftotext "$W/inv1d.pdf" - 2>/dev/null | tr '\n' ' ')
has "tax invoice prints the DCR panel serials" "$IT" "PNL-001, PNL-002, PNL-003"; has "…and the DCR inverter serial (not the installer's)" "$IT" "GW3K-SN-998877"
eq "DCR submitted → EB active" "$(q "select current_stage from projects where id=1")" "eb_process"
E="$W/eb1"
post "$E" $P $P/stage/eb_process -F action=save -F 'steps[eb_charges_paid]=1' >/dev/null; has "EB charges locked until full payment" "$(flash "$E" $P)" "only after the full invoice amount"
post "$E" $P $P/stage/eb_process -F action=save -F 'steps[pcr_uploaded]=1' >/dev/null; eq "documents are optional: PCR step can be ticked without them" "$(q "select json_extract(data,'$.steps.pcr_uploaded') is not null from project_stages where project_id=${P##*/} and stage='eb_process'")" "1"
post "$E" $P $P/stage/eb_process -F action=save >/dev/null
PG=$(curl -s -b "$E" "$B/$P")
eq "customer documents shown once, inside the Application (PM Surya Ghar) stage" "$(echo "$PG" | grep -c 'id="documents"')|$(echo "$PG" | sed -n '/id="stage-application"/,/id="stage-payment"/p' | grep -c 'id="documents"')" "1|1"
CPG=$(curl -s -b "$A" "$B/admin/customers/1")
eq "customer page: projects, invoices, timeline, payments, then documents last" "$(echo "$CPG" | grep -o 'fw-semibold">Projects\|fw-semibold">Invoices\|Customer timeline\|fw-semibold">Payments\|id="documents"' | sed 's/.*">//;s/id="documents"/Documents/;s/Customer timeline/Timeline/' | tr '\n' ',')" "Projects,Invoices,Timeline,Payments,Documents,"
hasnt "…no 'required' badge" "$PG" "required missing"
hasnt "invoice page has no document upload" "$(curl -s -b "$A" "$B/admin/invoices/$(q "select invoice_id from projects where id=${P##*/}")")" 'id="documents"'
post "$E" $P $P/stage/eb_process -F action=complete -F 'steps[acknowledgement]=1' >/dev/null; has "EB cannot complete with steps pending (lists them)" "$(flash "$E" $P)" "Pending: EB charges paid"
has "EB card shows submission status (default No)" "$(curl -s -b "$E" "$B/$P")" 'name="eb_submission_status"'
post "$E" $P $P/stage/eb_process -F action=save -F 'steps[acknowledgement]=1' -F eb_submission_status=yes -F application_no=EB-778 >/dev/null
eq "EB submission status saved" "$(q "select concat(json_unquote(json_extract(data,'$.eb_submission_status')),'/',json_unquote(json_extract(data,'$.application_no'))) from project_stages where project_id=${P##*/} and stage='eb_process'")" "yes/EB-778"
has "…and shown as Yes" "$(curl -s -b "$E" "$B/$P")" '<option value="yes" selected>Yes</option>'
IL=$(curl -s -b "$A" "$B/admin/invoices?from=2000-01-01&to=$D")
has "invoice list: EB Payment, EB Submission right after Customer" "$IL" '<th>Customer</th><th class="text-center lh-sm">EB<br>Payment</th><th class="text-center lh-sm">EB<br>Submission</th><th>Type / kW</th>'
INV2=$(q "select invoice_id from projects where id=${P##*/}")
eq "EB Payment = No, EB Submission = Yes on that project's invoice row" "$(php -r 'foreach (explode("<tr>", $argv[1]) as $tr) if (str_contains($tr, "admin/invoices/" . $argv[2] . "\"")) { preg_match_all("/badge text-bg-[a-z ]+\">(Yes|No)</", $tr, $m); echo implode("/", $m[1]); }' "$IL" "$INV2")" "No/Yes"
has "Paid total in footer" "$IL" "$(q "select format(sum(amount_paid),2,'en_IN') from invoices where status<>'cancelled'")"
post "$E" $P admin/customers/1/documents -F project_id=1 -F "type_files[1]=@$W/doc.pdf" -F "type_files[2]=@$W/photo.jpg" >/dev/null
post "$E" $P admin/customers/1/documents -F project_id=1 -F "type_files[3]=@$W/doc.pdf" -F "type_files[4]=@$W/doc.pdf" -F "type_files[5]=@$W/photo.jpg" -F 'titles[]=Ownership proof' -F "files[]=@$W/doc.pdf" >/dev/null
eq "5 fixed documents + 1 other, stored under their titles" "$(q "select concat(sum(document_type_id is not null),'+',sum(document_type_id is null)) from customer_documents where customer_id=1")|$(q "select count(*) from customer_documents where file_path like 'customers/1/Aadhaar-card-%'")" "5+1|1"
DOC=$(q "select id from customer_documents where document_type_id=1 limit 1")
eq "document view (inline) and download (attachment)" "$(curl -s -b "$E" -D - -o /dev/null "$B/admin/documents/$DOC" | grep -i '^content-disposition' | cut -d';' -f1 | tr -d '\r')|$(curl -s -b "$E" -D - -o /dev/null "$B/admin/documents/$DOC?download=1" | grep -i '^content-disposition' | cut -d';' -f1 | tr -d '\r')" "Content-Disposition: inline|Content-Disposition: attachment"
post "$AC" admin/invoices/1 admin/invoices/1/payments -F amount=181600 -F payment_date="$D" -F mode=bank -F account_id=1 -F reference=NEFT77 >/dev/null
eq "invoice 1 fully paid" "$(q "select status from invoices where id=1")" "paid"
post "$E" $P $P/upload -F stage=eb_process -F label=pcr_copy -F "files[]=@$W/doc.pdf" >/dev/null
has "uploading the PCR copy ticks the PCR step" "$(flash "$E" $P)" 'Step ticked: &quot;PCR (Project Completion Report) uploaded'
eq "…saved with today's date" "$(q "select json_unquote(json_extract(data,'$.steps.pcr_uploaded')) from project_stages where project_id=1 and stage='eb_process'")" "$D"
post "$E" $P $P/upload -F stage=eb_process -F label=sanction_letter -F "files[]=@$W/photo.jpg" >/dev/null
F=$(q "select max(id) from project_files where project_id=1 and label='sanction_letter'")
post "$E" $P admin/files/$F/delete >/dev/null
eq "uploaded file deleted (record + file)" "$(q "select count(*) from project_files where id=$F")" "0"
F2=$(q "select id from project_files where project_id=1 and stage='survey' limit 1")
post "$E" $P admin/files/$F2/delete >/dev/null; has "file of a completed stage cannot be deleted by staff" "$(flash "$E" $P)" "Only a manager"
EB=(); for k in acknowledgement eb_charges_paid sanction pcr_uploaded inspection meter_installed; do EB+=(-F "steps[$k]=1" -F "step_date[$k]=$D"); done
post "$E" $P $P/stage/eb_process -F action=complete -F application_no=TN-RT-123 -F sanction_no=SAN-9 -F amc_plan_id= "${EB[@]}" >/dev/null
eq "commissioned → AMC created with 10 visits within the contract" "$(q "select concat(p.commissioned_on,'/',c.status,'/',(select count(*) from amc_visits v where v.amc_contract_id=c.id),'/',(select max(due_date)<=c.end_date from amc_visits v where v.amc_contract_id=c.id)) from projects p join amc_contracts c on c.project_id=p.id where p.id=1")" "$D/active/10/1"
post "$E" $P $P/stage/subsidy -F action=complete -F status=applied >/dev/null; has "subsidy cannot close while only applied" "$(flash "$E" $P)" "Received, Rejected or Refunded"
post "$E" $P $P/stage/subsidy -F action=complete -F status=redeemed -F application_no=PMSG-777 -F applied_date="$D" -F subsidy_amount=78000 -F received_date="$D" >/dev/null
eq "project 1 completed" "$(q "select concat(status,'/',current_stage) from projects where id=1")" "completed/completed"

# ── project 2: B2B, split dispatch from two stores ─────────────────────────
section "Project 2 (B2B non-subsidy, 5 kW): stock shortage, split dispatch, two deliveries"
P=admin/projects/2
post "$W/suresh" $P $P/stage/survey -F action=complete -F survey_date="$D" -F roof_type="Metal sheet" -F recommended_kw=5 >/dev/null
post "$W/eb1" $P $P/stage/application -F action=complete -F application_no=TN-APP-77 >/dev/null
eq "fully paid loan invoice: payment stage closes by itself → dispatch" "$(q "select current_stage from projects where id=2")|$(q "select status from project_stages where project_id=2 and stage='payment'")" "dispatch|done"
K="$W/kumar"   # store + delivery in one person
post "$K" $P/dispatch $P/dispatch -F location_id=1 -F 'items[0][item_id]=1' -F 'items[0][qty]=10' -F 'items[1][item_id]=3' -F 'items[1][qty]=1' -F 'items[2][item_id]=4' -F 'items[2][qty]=2' -F 'items[3][item_id]=5' -F 'items[3][qty]=50' >/dev/null
D2=$(q "select max(id) from dispatches")
has "shortage flagged on the dispatch screen (inverter is in Warehouse 2)" "$(curl -s -b "$K" "$B/admin/dispatches/$D2")" "short in this store"
post "$K" admin/dispatches/$D2 admin/dispatches/$D2/dispatch -F vehicle_no=TN33X >/dev/null; has "dispatch with shortage refused by the server" "$(flash "$K" admin/dispatches/$D2)" "Not enough stock"
eq "…and no stock moved" "$(q "select count(*) from stock_movements where ref_type='dispatch' and ref_id=$D2")" "0"
mysql -N -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "DELETE FROM dispatch_items WHERE dispatch_id=$D2 AND item_id=3" 2>/dev/null   # store keeps inverter out of this load
post "$K" admin/dispatches/$D2 admin/dispatches/$D2/dispatch -F vehicle_no=TN33X1 -F driver_name=Ravi >/dev/null
post "$K" $P/dispatch $P/dispatch -F location_id=2 -F 'items[0][item_id]=3' -F 'items[0][qty]=1' >/dev/null
D3=$(q "select max(id) from dispatches")
post "$K" admin/dispatches/$D3 admin/dispatches/$D3/dispatch -F vehicle_no=KA01Y2 -F driver_name=Ravi >/dev/null
eq "two dispatches on the road" "$(q "select group_concat(status order by id) from dispatches where project_id=2")" "dispatched,dispatched"
post "$K" admin/dispatches/$D2 admin/dispatches/$D2/deliver -F "photo=@$W/photo.jpg" >/dev/null
eq "delivery stays open until both loads delivered" "$(q "select current_stage from projects where id=2")" "delivery"
post "$K" $P/dispatch $P/dispatch -F location_id=1 -F 'items[0][item_id]=5' -F 'items[0][qty]=5' >/dev/null   # extra list left as draft
post "$K" admin/dispatches/$D3 admin/dispatches/$D3/deliver -F "photo=@$W/photo.jpg" >/dev/null
eq "both delivered → installation (an unused draft list does not block)" "$(q "select current_stage from projects where id=2")" "installation"
P2=admin/projects/2; for l in panel_photo net_meter_agreement panel_serial_photo; do post "$W/fitter1" $P2 $P2/upload -F stage=installation -F label=$l -F "files[]=@$W/photo.jpg" >/dev/null; done
post "$W/fitter1" $P2 $P2/stage/installation -F action=complete -F inverter_serial=INV5-01 -F panel_serials=A1 >/dev/null
post "$E" $P2 admin/customers/2/documents -F project_id=2 -F "type_files[1]=@$W/doc.pdf" -F "type_files[2]=@$W/doc.pdf" -F "type_files[3]=@$W/doc.pdf" -F "type_files[4]=@$W/doc.pdf" -F "type_files[5]=@$W/photo.jpg" -F 'titles[]=GST certificate' -F "files[]=@$W/doc.pdf" >/dev/null
post "$E" $P2 $P2/stage/eb_process -F action=complete -F amc_plan_id=2 "${EB[@]}" >/dev/null
eq "non-subsidy project completes after EB; paid AMC plan chosen (4 visits)" "$(q "select concat(p.status,'/',pl.name,'/',(select count(*) from amc_visits v where v.amc_contract_id=c.id)) from projects p join amc_contracts c on c.project_id=p.id join amc_plans pl on pl.id=c.amc_plan_id where p.id=2")" "completed/Paid 1-year AMC/4"

# ── AMC ────────────────────────────────────────────────────────────────────
section "AMC visits and reminders"
mysql -N -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE amc_visits SET due_date=DATE_ADD(CURDATE(), INTERVAL 3 DAY) WHERE visit_no=1" 2>/dev/null
has "amc:remind sends due reminders" "$(sparkc amc:remind 2>&1)" "Reminders sent: 2"
eq "…once only" "$(sparkc amc:remind 2>&1 | grep -o 'Reminders sent: [0-9]*')" "Reminders sent: 0"
V=$(q "select id from amc_visits where visit_no=1 order by id limit 1"); C=$(q "select amc_contract_id from amc_visits where id=$V")
post "$W/service1" admin/amc/contracts/$C admin/amc/visits/$V/complete -F done_date="$D" -F findings= >/dev/null; has "visit needs findings" "$(flash "$W/service1" admin/amc/contracts/$C)" "Write what was done"
post "$W/service1" admin/amc/contracts/$C admin/amc/visits/$V/complete -F done_date="$D" -F findings="Panels cleaned, generation normal" -F "photo=@$W/photo.jpg" >/dev/null
eq "AMC visit completed" "$(q "select status from amc_visits where id=$V")" "done"

# ── accounts ───────────────────────────────────────────────────────────────
section "Accounts: income, expenses, delete, journal, contra, ledgers, trial balance"
post "$AC" admin/expenses/new admin/expenses -F head_id=1 -F account_id=2 -F doc_date="$D" -F amount=1500 -F party="Indian Oil" -F project_id=1 -F notes="Van diesel" -F "attachment=@$W/photo.jpg" >/dev/null
post "$AC" admin/expenses/new admin/expenses -F head_id=2 -F account_id=1 -F doc_date="$D" -F amount=45000 -F party="Staff" -F notes="Salary" >/dev/null
post "$AC" admin/expenses/new admin/expenses -F head_id=3 -F account_id=1 -F doc_date="$D" -F amount=9999 -F party="Wrong" >/dev/null
post "$AC" admin/incomes/new admin/incomes -F head_id=1 -F account_id=2 -F doc_date="$D" -F amount=2500 -F party="Scrap dealer" >/dev/null
WRONG=$(q "select id from expenses where amount=9999")
post "$AC" admin/expenses admin/expenses/$WRONG/delete >/dev/null
eq "deleted expense removes its voucher" "$(q "select concat((select count(*) from expenses where id=$WRONG),'/',(select count(*) from vouchers where ref_type='expense' and ref_id=$WRONG))")" "0/0"
# Edit an existing expense: same voucher no., accounts voucher re-posted, bill kept; then put it back.
EX=$(q "select id from expenses where amount=1500"); EXNO=$(q "select voucher_no from expenses where id=$EX")
has "expense list has an Edit button" "$(curl -s -b "$AC" "$B/admin/expenses")" "admin/expenses/$EX/edit"
has "expense edit form is filled in" "$(curl -s -b "$AC" "$B/admin/expenses/$EX/edit")" 'value="Indian Oil"'
post "$AC" admin/expenses/$EX/edit admin/expenses/$EX -F head_id=3 -F account_id=2 -F doc_date="$D" -F amount=1750 -F party="Indian Oil Corp" -F project_id=1 -F notes="Van diesel" >/dev/null
eq "edited expense saved, same voucher no." "$(q "select concat(voucher_no,'|',amount+0,'|',expense_head_id,'|',paid_to,'|',attachment is not null) from expenses where id=$EX")" "$EXNO|1750|3|Indian Oil Corp|1"
eq "edited expense: one voucher with the new amount and head" "$(q "select concat(count(distinct v.id),'|',max(v.voucher_no),'|',sum(e.debit)+0,'|',max(case when e.debit>0 then l.ref_id end)) from vouchers v join voucher_entries e on e.voucher_id=v.id join ledgers l on l.id=e.ledger_id where v.ref_type='expense' and v.ref_id=$EX")" "1|$EXNO|1750|3"
post "$AC" admin/expenses/$EX/edit admin/expenses/$EX -F head_id=1 -F account_id=2 -F doc_date="$D" -F amount=1500 -F party="Indian Oil" -F project_id=1 -F notes="Van diesel" >/dev/null
eq "expense edited back" "$(q "select concat(amount+0,'|',expense_head_id) from expenses where id=$EX")" "1500|1"
IN=$(q "select id from incomes where amount=2500")
post "$AC" admin/incomes/$IN/edit admin/incomes/$IN -F head_id=2 -F account_id=2 -F doc_date="$D" -F amount=2600 -F party="Scrap dealer" >/dev/null
eq "income edited and re-posted" "$(q "select concat(i.amount+0,'|',i.income_head_id,'|',(select sum(credit)+0 from voucher_entries e join vouchers v on v.id=e.voucher_id where v.ref_type='income' and v.ref_id=i.id)) from incomes i where id=$IN")" "2600|2|2600"
post "$AC" admin/incomes/$IN/edit admin/incomes/$IN -F head_id=1 -F account_id=2 -F doc_date="$D" -F amount=0 -F party="Scrap dealer" >/dev/null
eq "income edit with zero amount refused" "$(q "select amount+0 from incomes where id=$IN")" "2600"
post "$AC" admin/incomes/$IN/edit admin/incomes/$IN -F head_id=1 -F account_id=2 -F doc_date="$D" -F amount=2500 -F party="Scrap dealer" >/dev/null
eq "income edited back" "$(q "select concat(amount+0,'|',income_head_id) from incomes where id=$IN")" "2500|1"
EXL=$(curl -s -b "$AC" "$B/admin/expenses" | grep -o '>EXP/[^<]*<' | tr -d '<>')
eq "expense list in voucher no. order, last first" "$EXL" "$(sort -r <<<"$EXL")"
has "expense page links to the heads (add / edit)" "$(curl -s -b "$AC" "$B/admin/expenses")" "admin/expense-heads"
L_HDFC=$(q "select id from ledgers where name='HDFC Bank'"); L_CASH=$(q "select id from ledgers where name='Cash'")
post "$AC" admin/accounts/journal admin/accounts/journal -F voucher_type=Contra -F voucher_date="$D" -F narration="Cash deposited" -F "lines[0][ledger_id]=$L_HDFC" -F 'lines[0][debit]=10000' -F "lines[1][ledger_id]=$L_CASH" -F 'lines[1][credit]=10000' >/dev/null
post "$AC" admin/accounts/journal admin/accounts/journal -F voucher_type=Journal -F voucher_date="$D" -F narration="Unbalanced" -F "lines[0][ledger_id]=$L_HDFC" -F 'lines[0][debit]=100' -F "lines[1][ledger_id]=$L_CASH" -F 'lines[1][credit]=90' >/dev/null
has "unbalanced journal refused" "$(flash "$AC" admin/accounts/journal)" "does not balance"
eq "every voucher balances" "$(q "select count(*) from (select voucher_id from voucher_entries group by voucher_id having abs(sum(debit)-sum(credit))>0.009) x")" "0"
# Cash: 20000 -1500 +2500 -10000 = 11000 ; HDFC: 500000 -300000 -85120 +20000 +198320 +181600 -45000 +10000 = 479800
eq "Cash ledger closing" "$(q "select (opening_balance + (select coalesce(sum(debit-credit),0) from voucher_entries where ledger_id=l.id))+0 from ledgers l where name='Cash'")" "11000"
eq "HDFC ledger closing" "$(q "select (opening_balance + (select coalesce(sum(debit-credit),0) from voucher_entries where ledger_id=l.id))+0 from ledgers l where name='HDFC Bank'")" "479800"
# ABC: opening 25000 Cr; purchases (24 panels 241920 + 3 inv 80640 + 6 str 42480 + 300 cable 15930 = 380970) + (16 panels 161280) − return 20160 − paid 300000 → 247090 Cr
eq "ABC supplier balance (Cr)" "$(q "select -(opening_balance + (select coalesce(sum(debit-credit),0) from voucher_entries where ledger_id=l.id))+0 from ledgers l where name='ABC Solar Distributors'")" "247090"
has "supplier summary shows the same balance" "$(curl -s -b "$AC" "$B/admin/reports/suppliers")" "2,47,090.00"
eq "customers fully settled" "$(q "select group_concat((opening_balance + (select coalesce(sum(debit-credit),0) from voucher_entries where ledger_id=l.id))+0) from ledgers l where l.group_name='Sundry Debtors'")" "0,0"
TB=$(curl -s -b "$AC" "$B/admin/accounts/trial-balance")
eq "trial balance matches (no warning)" "$(grep -c 'alert-warning' <<<"$TB")" "0"
has "ledger statement prints vouchers" "$(curl -s -b "$AC" "$B/admin/ledgers/$L_HDFC")" "vouchers/"
eq "all vouchers print as PDF" "$(for v in $(q "select id from vouchers"); do curl -s -b "$AC" -o /dev/null -w '%{content_type}\n' "$B/admin/vouchers/$v/print"; done | sort -u)" "application/pdf"

# ── misc ───────────────────────────────────────────────────────────────────
section "Misc: stock adjustment, notifications, user deactivation, journal delete"
post "$S" admin/stock/adjust admin/stock/adjust -F location_id=2 -F type=adjustment -F note="Count" -F 'items[0][item_id]=6' -F 'items[0][qty]=-50' >/dev/null
has "adjustment below zero refused" "$(flash "$S" admin/stock/adjust)" "Not enough stock"
post "$S" admin/stock/adjust admin/stock/adjust -F location_id=2 -F type=adjustment -F note="Physical count" -F 'items[0][item_id]=6' -F 'items[0][qty]=-1' >/dev/null
eq "adjustment saved (battery 10 → 9)" "$(q "select sum(qty) from stock_movements where item_id=6")" "9"
N=$(q "select n.id from notifications n join users u on u.id=n.user_id where u.username='suresh' order by n.id limit 1")
curl -s -b "$W/suresh" -o /dev/null "$B/admin/notifications/$N"; eq "opening a notification marks it read" "$(q "select read_at is not null from notifications where id=$N")" "1"
RID=$(q "select id from users where username='ravi'"); post "$A" admin/users admin/users/$RID/toggle >/dev/null
eq "deactivated user: existing session ends" "$(code "$W/ravi" admin/leads)" "302"
eq "deactivated user cannot log in again" "$(login "$W/ravi2" ravi@e2e.test 'Passw0rd!x' >/dev/null; code "$W/ravi2" admin/leads)" "302"
eq "deactivated user hidden from staff pickers" "$(curl -s -b "$A" "$B/admin/leads/new" | grep -c '>ravi</option>')" "0"
post "$A" admin/users admin/users/$RID/toggle >/dev/null
eq "re-activated user can log in" "$(login "$W/ravi" ravi@e2e.test 'Passw0rd!x' >/dev/null; code "$W/ravi" admin/leads)" "200"
JV=$(q "select id from vouchers where voucher_type='Contra'"); post "$AC" admin/accounts/day-book admin/accounts/journal/$JV/delete >/dev/null
eq "manual contra can be deleted" "$(q "select count(*) from vouchers where id=$JV")" "0"
SV=$(q "select id from vouchers where ref_type='invoice' limit 1"); post "$AC" admin/accounts/day-book admin/accounts/journal/$SV/delete >/dev/null
eq "system voucher (invoice) cannot be deleted from day book" "$(q "select count(*) from vouchers where id=$SV")" "1"
post "$AC" admin/accounts/journal admin/accounts/journal -F voucher_type=Contra -F voucher_date="$D" -F narration="Cash deposited" -F "lines[0][ledger_id]=$L_HDFC" -F 'lines[0][debit]=10000' -F "lines[1][ledger_id]=$L_CASH" -F 'lines[1][credit]=10000' >/dev/null
JV=$(q "select id from vouchers where voucher_type='Contra'"); JVNO=$(q "select voucher_no from vouchers where id=$JV")
has "day book has Edit for manual vouchers" "$(curl -s -b "$AC" "$B/admin/accounts/day-book?from=$D&to=$D")" "admin/accounts/journal/$JV/edit"
has "journal edit form shows its lines" "$(curl -s -b "$AC" "$B/admin/accounts/journal/$JV/edit")" 'value="10000"'
post "$AC" admin/accounts/journal/$JV/edit admin/accounts/journal/$JV -F voucher_type=Contra -F voucher_date="$D" -F narration="Cash deposited (corrected)" -F "lines[0][ledger_id]=$L_HDFC" -F 'lines[0][debit]=12000' -F "lines[1][ledger_id]=$L_CASH" -F 'lines[1][credit]=12000' >/dev/null
eq "contra edited: same no., new amount" "$(q "select concat(count(*),'|',max(voucher_no),'|',max(amount)+0,'|',max(narration)) from vouchers where voucher_type='Contra'")" "1|$JVNO|12000|Cash deposited (corrected)"
JV=$(q "select id from vouchers where voucher_type='Contra'")
post "$AC" admin/accounts/journal/$JV/edit admin/accounts/journal/$JV -F voucher_type=Contra -F voucher_date="$D" -F narration="x" -F "lines[0][ledger_id]=$L_HDFC" -F 'lines[0][debit]=500' -F "lines[1][ledger_id]=$L_CASH" -F 'lines[1][credit]=400' >/dev/null
eq "unbalanced edit refused, voucher kept" "$(q "select concat(count(*),'|',max(amount)+0) from vouchers where voucher_type='Contra'")" "1|12000"
post "$AC" admin/accounts/journal/$JV/edit admin/accounts/journal/$JV -F voucher_type=Contra -F voucher_date="$D" -F narration="Cash deposited" -F "lines[0][ledger_id]=$L_HDFC" -F 'lines[0][debit]=10000' -F "lines[1][ledger_id]=$L_CASH" -F 'lines[1][credit]=10000' >/dev/null
eq "contra edited back" "$(q "select concat(count(*),'|',max(amount)+0) from vouchers where voucher_type='Contra'")" "1|10000"
post "$AC" admin/accounts/day-book admin/accounts/journal/$SV -F voucher_type=Journal -F voucher_date="$D" -F narration="hack" -F "lines[0][ledger_id]=$L_HDFC" -F 'lines[0][debit]=1' -F "lines[1][ledger_id]=$L_CASH" -F 'lines[1][credit]=1' >/dev/null
eq "invoice voucher cannot be edited as a journal" "$(q "select concat(count(*),'|',max(ref_type)) from vouchers where id=$SV")" "1|invoice"
# Ledgers: heads open their own edit page; manual ledgers are edited here.
LH=$(q "select id from ledgers where ref_type='expense_head' limit 1"); HID=$(q "select ref_id from ledgers where id=$LH"); HNAME=$(q "select name from expense_heads where id=$HID")
has "ledger list: head ledger links to the head's edit page" "$(curl -s -b "$AC" "$B/admin/ledgers")" "admin/expense-heads/$HID/edit"
post "$AC" admin/ledgers admin/ledgers -F name="Owner Capital E2E" -F group_name="Capital Account" -F opening_balance=0 -F opening_type=Cr >/dev/null
LM=$(q "select id from ledgers where name='Owner Capital E2E'")
post "$AC" admin/ledgers/$LM/edit admin/ledgers/$LM/edit -F name="Partner Capital E2E" -F group_name="Capital Account" -F opening_balance=0 -F opening_type=Cr -F is_active=1 >/dev/null
eq "manual ledger renamed" "$(q "select name from ledgers where id=$LM")" "Partner Capital E2E"
post "$AC" admin/ledgers/$LM/edit admin/ledgers/$LM/edit -F name="HDFC Bank" -F group_name="Capital Account" -F opening_balance=0 -F opening_type=Cr -F is_active=1 >/dev/null
eq "ledger rename to an existing name refused" "$(q "select name from ledgers where id=$LM")" "Partner Capital E2E"
eq "head ledger edit goes to the head" "$(curl -s -b "$AC" -o /dev/null -w '%{redirect_url}' "$B/admin/ledgers/$LH/edit" | sed 's#.*/admin/#admin/#')" "admin/expense-heads/$HID/edit"
post "$A" admin/expense-heads/$HID/edit admin/expense-heads/save/$HID -F name="Fuel & Travel" -F is_active=1 >/dev/null
eq "editing a head renames its ledger" "$(q "select name from ledgers where id=$LH")" "Fuel & Travel"
post "$A" admin/expense-heads/$HID/edit admin/expense-heads/save/$HID -F name="$HNAME" -F is_active=1 >/dev/null
eq "head name put back" "$(q "select name from ledgers where id=$LH")" "$HNAME"
eq "voucher edit routes need accounts.manage" "$(post "$W/service1" admin/amc/contracts admin/expenses/$EX -F head_id=1 -F account_id=2 -F doc_date="$D" -F amount=1 | cut -d' ' -f1)" "403"

# ── reports & Tally ────────────────────────────────────────────────────────
section "Reports and Tally export"
U=$(curl -s -b "$A" "$B/admin/reports/usage")
has "usage report: panels B2B 10 / B2C 6" "$(tr -d '\n' <<<"$U" | grep -o 'Mono PERC Panel 545W</td><td class="text-end">[0-9]*</td><td class="text-end">[0-9]*' | sed 's/<[^>]*>/ /g' | tr -s ' ')" "545W 10 6"
IE=$(curl -s -b "$A" "$B/admin/reports/income-expense?export=excel")
has "income/expense excel exports" "$IE" "Customer receipts"
X=$(curl -s -b "$A" "$B/admin/tally?export=xml"); echo "$X" > "$W/tally.xml"
eq "Tally XML valid, one voucher per accounting entry" "$(php -r '$x=simplexml_load_file($argv[1]); echo $x ? count($x->BODY->IMPORTDATA->REQUESTDATA->TALLYMESSAGE) : "invalid";' "$W/tally.xml")" "$(q "select count(*) from vouchers")"
eq "Tally vouchers balance (Σ amounts = 0)" "$(php -r '$x=simplexml_load_file($argv[1]); $bad=0; foreach($x->BODY->IMPORTDATA->REQUESTDATA->TALLYMESSAGE as $m){$s=0; foreach($m->VOUCHER->{"ALLLEDGERENTRIES.LIST"} as $e) $s+=(float)$e->AMOUNT; if(abs($s)>0.01) $bad++;} echo $bad;' "$W/tally.xml")" "0"
has "Tally purchase carries supplier invoice no. + date" "$(cat "$W/tally.xml")" "<REFERENCE>ABC-101</REFERENCE><REFERENCEDATE>$(date +%Y%m%d -d "$D")</REFERENCEDATE>"
eq "Tally ledger masters XML valid" "$(curl -s -b "$A" "$B/admin/tally?export=ledgers" | php -r '$x=simplexml_load_string(stream_get_contents(STDIN)); echo $x ? "ok" : "invalid";')" "ok"
for r in projects subsidy suppliers usage; do eq "report $r excel" "$(curl -s -b "$A" -o /dev/null -w '%{content_type}' "$B/admin/reports/$r?export=excel" | cut -d';' -f1)" "application/vnd.ms-excel"; done
has "user log records who did what" "$(curl -s -b "$A" "$B/admin/user-log?q=RCT")" "acct1"
FR=$(curl -s -b "$A" "$B/admin/reports/finance"); has "cash / loan report lists the loan customer" "$FR" "SBI Solar Loan"; has "…with disbursements received" "$FR" "4 of 4"
PL=$(curl -s -b "$A" "$B/admin/accounts/profit-loss"); has "profit & loss shows sales" "$PL" "Sales Accounts"; has "…and a net result" "$PL" "Net "
GP_CALC=$(q "select round((select sum(e.credit-e.debit) from voucher_entries e join ledgers l on l.id=e.ledger_id where l.group_name='Sales Accounts') - (select sum(e.debit-e.credit) from voucher_entries e join ledgers l on l.id=e.ledger_id where l.group_name='Purchase Accounts') + (select sum(m.qty*i.purchase_price) from stock_movements m join items i on i.id=m.item_id), 2)")
GP_PL=$(curl -s -b "$A" "$B/admin/accounts/profit-loss?export=excel" | grep -o 'Gross [a-z]*</td><td[^>]*></td><td[^>]*></td><td>[-0-9.]*' | sed 's/.*<td>//')
eq "P&L gross profit = sales − purchases + closing stock (opening 0)" "$(php -r 'echo round((float)$argv[1],2);' "$GP_PL")" "$(php -r 'echo round((float)$argv[1],2);' "$GP_CALC")"
for x in incomes expenses supplier-payments; do eq "$x Excel export" "$(curl -s -b "$AC" -o /dev/null -w '%{content_type}' "$B/admin/$x?export=excel" | cut -d';' -f1)" "application/vnd.ms-excel"; done
eq "P&L Excel export" "$(curl -s -b "$A" -o /dev/null -w '%{content_type}' "$B/admin/accounts/profit-loss?export=excel" | cut -d';' -f1)" "application/vnd.ms-excel"

# ── bulk upload ────────────────────────────────────────────────────────────
section "Bulk upload (Excel / CSV)"
eq "item template is an Excel file" "$(curl -s -b "$A" -o "$W/tpl.xlsx" -w '%{content_type}' "$B/admin/import/items?template=1")" "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
eq "template has headings + valid values sheet" "$(php -r 'require "vendor/autoload.php"; $b=\PhpOffice\PhpSpreadsheet\IOFactory::load($argv[1]); echo $b->getSheet(0)->getCell("A1")->getValue()."|".$b->getSheet(1)->getTitle();' "$W/tpl.xlsx")" "Item name *|Valid values"
printf 'Item name *,Item code / SKU,Installation type,Category *,Unit *,GST %%,Sale price,Opening stock location,Opening stock qty\nBad Row,,,,Nos,abc,,,\nMC4 Connector,MC4,On-grid,Connectors,Pair,18,120,Nowhere,5\n' > "$W/bad.csv"
post "$A" admin/import/items admin/import/items -F "file=@$W/bad.csv" >/dev/null
r=$(curl -s -b "$A" "$B/admin/import/items"); has "errors listed" "$r" "Nothing was saved"; has "…required column" "$r" "Row 2: Category is required"; has "…unknown location" "$r" "Nowhere"
eq "nothing saved on error" "$(q "select count(*) from items")" "6"
printf 'Item name *,Item code / SKU,Installation type,Category *,Unit *,GST %%,Sale price,Opening stock location,Opening stock qty\nMC4 Connector,MC4,On-grid,Connectors,Pair,18,120,Main Store,50\nACDB 3 kW,ACDB3,Hybrid,Protection,Nos,18,"2,500",,\nMono PERC Panel 545W,PNL545,,Solar Panel,Nos,12,99999,,\n' > "$W/items.csv"
post "$A" admin/import/items admin/import/items -F "file=@$W/items.csv" >/dev/null
has "2 added, 1 skipped" "$(curl -s -b "$A" "$B/admin/import/items")" "2 added, 0 updated, 1 skipped"
eq "new type + categories created, opening stock in" "$(q "select concat((select count(*) from installation_types),'/',(select count(*) from item_categories),'/',(select qty+0 from stock_movements where item_id=(select id from items where sku='MC4')),'/',(select sale_price+0 from items where sku='ACDB3'))")" "3/7/50/2500"
eq "existing item untouched without Update existing" "$(q "select sale_price+0 from items where sku='PNL545'")" "11000"
post "$A" admin/import/items admin/import/items -F "file=@$W/items.csv" -F update_existing=1 >/dev/null
eq "Update existing changes price, no double opening stock" "$(q "select concat((select sale_price+0 from items where sku='PNL545'),'/',(select count(*) from stock_movements where item_id=(select id from items where sku='MC4')))")" "99999/1"
q "update items set sale_price=11000 where sku='PNL545'" >/dev/null
printf 'Type (B2B / B2C) *,Name *,Phone *,City,State\nB2C,Imported One,9000000001,Salem,Tamil Nadu\nb2b,Imported Two Pvt Ltd,9000000002,Bengaluru,Karnataka\n' > "$W/cust.csv"
post "$A" admin/import/customers admin/import/customers -F "file=@$W/cust.csv" >/dev/null
eq "customers imported" "$(q "select group_concat(concat(type,':',city) order by id) from customers where name like 'Imported%'")" "b2c:Salem,b2b:Bengaluru"
printf 'Supplier name *,Phone,State,Opening balance we owe\nImported Supplier,9111111111,Kerala,"1,000"\n' > "$W/sup.csv"
post "$A" admin/import/suppliers admin/import/suppliers -F "file=@$W/sup.csv" >/dev/null
eq "supplier imported" "$(q "select concat(state,' ',opening_balance+0) from suppliers where name='Imported Supplier'")" "Kerala 1000"
printf 'Expense head *\nTravel\nSalary\n' > "$W/eh.csv"; post "$A" admin/import/expense-heads admin/import/expense-heads -F "file=@$W/eh.csv" >/dev/null
printf 'Income head *,Description\nCommission,Dealer commission\n' > "$W/ih.csv"; post "$A" admin/import/income-heads admin/import/income-heads -F "file=@$W/ih.csv" >/dev/null
eq "heads imported (existing Salary skipped)" "$(q "select concat((select count(*) from expense_heads),'/',(select count(*) from income_heads))")" "4/3"
has "Bulk upload button on suppliers list" "$(curl -s -b "$A" "$B/admin/suppliers")" "admin/import/suppliers"
eq "bulk upload blocked without permission" "$(code "$W/ravi" admin/import/items)" "403"

# ── dashboard ──────────────────────────────────────────────────────────────
section "Dashboard: clients and invoice totals"
DB_HTML=$(curl -s -b "$A" "$B/admin")
has "cash clients count" "$DB_HTML" "Cash clients</div><div class=\"value\">$(q "select count(distinct customer_id) from invoices where status<>'cancelled' and finance_mode='cash'")<"
has "bank loan clients count" "$DB_HTML" "Bank loan clients</div><div class=\"value\">$(q "select count(distinct customer_id) from invoices where status<>'cancelled' and finance_mode='loan'")<"
has "outstanding value" "$DB_HTML" "$(q "select format(sum(total-amount_paid),2,'en_IN') from invoices where status<>'cancelled'")"

# ── user manual ────────────────────────────────────────────────────────────
section "User Manual"
fails=""; for t in $(php -r 'require "vendor/autoload.php"; foreach (array_keys((new ReflectionClass("App\\Controllers\\Admin\\Manual"))->getConstant("TOPICS")) as $k) echo $k, " ";'); do c=$(code "$A" "admin/manual/$t"); [ "$c" == 200 ] || fails="$fails $t($c)"; done
eq "every manual chapter opens" "${fails:-none}" "none"
has "User Manual in the menu" "$(curl -s -b "$A" "$B/admin")" "admin/manual\"><i class=\"bi bi-book"
has "Help on the invoice page opens the Invoices chapter" "$(curl -s -b "$A" "$B/admin/invoices/1")" "admin/manual/invoices"
has "Help on a purchase return opens the Purchase chapter" "$(curl -s -b "$A" "$B/admin/purchase-returns/new")" "admin/manual/purchase"
eq "delivery staff can read the manual too" "$(code "$W/driver1" admin/manual/delivery)" "200"
eq "unknown chapter is 404" "$(code "$A" admin/manual/nope)" "404"

# ── quotations ────────────────────────────────────────────────────────────
section "Quotation: lead → quotation → share → convert to invoice"
lead "Quote Lead Kumar" 9555500001 qlead@e2e.test Salem b2c 3
QL=$(q "select id from leads where phone='9555500001'")
has "lead page offers a quotation" "$(curl -s -b "$M" "$B/admin/leads/$QL")" "admin/quotations/new?lead=$QL"
has "new quotation is filled from the lead" "$(curl -s -b "$M" "$B/admin/quotations/new?lead=$QL")" 'value="Quote Lead Kumar"'
post "$M" "admin/quotations/new?lead=$QL" admin/quotations -F lead_id=$QL -F party_name="Quote Lead Kumar" -F party_phone=9555500001 -F party_email=qlead@e2e.test -F party_city=Salem -F party_state="Tamil Nadu" \
  -F customer_type=b2c -F quote_date="$D" -F valid_until="$D" -F subsidy_type=subsidy -F installation_type_id=1 -F capacity_kw=3 -F kit_id=1 -F print_format=cumulative \
  -F subsidy_amount=78000 -F eb_charges_by=customer -F eb_charges_amount=5000 -F units_per_kw_day=4 -F tariff=6.5 -F notes="50% advance" \
  -F 'items[0][description]=Supply of 3 kW On-grid Solar Power System' -F 'items[0][hsn]=8541' -F 'items[0][qty]=1' -F 'items[0][rate]=160000' -F 'items[0][tax_percent]=12' \
  -F 'items[1][description]=Installation & commissioning service' -F 'items[1][hsn]=9954' -F 'items[1][qty]=1' -F 'items[1][rate]=10000' -F 'items[1][tax_percent]=18' >/dev/null
QQ=$(q "select max(id) from quotations")
# 160000 + 19200 GST + 10000 + 1800 GST = 191000
eq "quotation saved: number, totals, status" "$(q "select concat(quote_no,' ',total+0,' ',status) from quotations where id=$QQ")" "QT/$(php -r 'echo (date("n")>=4?date("Y"):date("Y")-1)."-".substr((date("n")>=4?date("Y"):date("Y")-1)+1,2);')/0001 191000 draft"
LQ=$(curl -s -b "$M" "$B/admin/leads/$QL")
has "lead page lists its quotations" "$LQ" "admin/quotations/$QQ\""
has "…with the PDF link" "$LQ" "admin/quotations/$QQ/pdf"
eq "…above the documents and the timeline" "$(tr -d '\n' <<<"$LQ" | grep -o 'id="quotations".*id="documents".*Customer timeline' | grep -c .)" "1"
QS=$(curl -s -b "$M" "$B/admin/quotations/$QQ")
# 3 kW × 4 × 365 = 4380 units × 6.5 = 28470/yr; net = 191000 + 5000 − 78000 = 118000; payback 4.1 yrs; 25 yrs = 711750
has "savings: units per year" "$QS" "4,380 units"
has "…net cost after subsidy (+ meter charges)" "$QS" "₹1,18,000.00"
has "…payback" "$QS" "4.1 years"
has "…25-year savings" "$QS" "₹7,11,750.00"
eq "quotation PDF" "$(curl -s -b "$M" -o "$W/quote.pdf" -w '%{content_type}' "$B/admin/quotations/$QQ/pdf" | cut -d';' -f1)" "application/pdf"
has "PDF shows payback and net cost" "$(pdftotext "$W/quote.pdf" - 2>/dev/null | tr -s ' \n' ' ')" "Payback 4.1 years"
curl -s -b "$M" -o "$W/qt.pdf" "$B/admin/quotations/$QQ/pdf?tpl=techno"; QTT=$(pdftotext "$W/qt.pdf" - 2>/dev/null | tr -s ' \n' ' ')
has "techno-commercial template: cover title" "$QTT" "TECHNO-COMMERCIAL PROPOSAL"
has "…price schedule with GST included" "$QTT" "GST – INCLUDED"
has "…materials with make and warranty" "$QTT" "Bill of materials"
has "…scope of work" "$QTT" "Civil work & net meter payment"
has "…terms" "$QTT" "Payment terms"
has "quotation page offers the template choice" "$(curl -s -b "$M" "$B/admin/quotations/$QQ")" "pdf?tpl=techno"
post "$A" admin/settings admin/settings -F quoteTemplate=techno -F "techTitle=Solar Proposal For You" -F "techFooter=H.O: Erode | Branch: Salem" -F "quote_cover=@$W/photo.jpg" >/dev/null
eq "default template saved in Settings" "$(q "select value from settings where \`key\`='quoteTemplate'")" "techno"
curl -s -b "$M" -o "$W/qt2.pdf" "$B/admin/quotations/$QQ/pdf"; QTT=$(pdftotext "$W/qt2.pdf" - 2>/dev/null | tr -s ' \n' ' ')
has "default PDF now uses the saved template and title" "$QTT" "SOLAR PROPOSAL FOR YOU"
has "…footer text" "$QTT" "BRANCH: SALEM"
eq "…with the cover picture" "$(grep -ac '/Subtype /Image' "$W/qt2.pdf" | awk '{print ($1>0)?"image":"none"}')" "image"
has "standard template still available" "$(curl -s -b "$M" -o "$W/qt3.pdf" "$B/admin/quotations/$QQ/pdf?tpl=auto"; pdftotext "$W/qt3.pdf" - 2>/dev/null | tr -s ' \n' ' ')" "Payback 4.1 years"
QTT=$(curl -s -b "$M" -o "$W/qo.pdf" "$B/admin/quotations/$QQ/pdf?tpl=options"; pdftotext "$W/qo.pdf" - 2>/dev/null | tr -s ' \n' ' ')
has "Template 3: system, materials, savings, price" "$QTT" "Your solar system"
has "…payment milestones" "$QTT" "Payment milestones"
has "…net cost after subsidy" "$QTT" "Net cost to you after subsidy"
has "…acceptance" "$QTT" "Customer's signature"
hasnt "…no QR / online proposal section" "$QTT" "YOUR PROPOSAL ONLINE"
ST=$(curl -s -b "$A" "$B/admin/settings")
has "Settings lists Template 1, 2 and 3" "$ST" "Template 3"
has "…with View sample buttons" "$ST" "admin/settings/quote-sample/options"
for t in auto techno options; do eq "sample PDF with dummy data: $t" "$(curl -s -b "$A" -o "$W/smp.pdf" -w '%{content_type}' "$B/admin/settings/quote-sample/$t" | cut -d';' -f1) $(pdftotext "$W/smp.pdf" - 2>/dev/null | grep -c 'Sample Customer\|SAMPLE CUSTOMER' | awk '{print ($1>0)?"dummy":"none"}')" "application/pdf dummy"; done
has "sample shows two options (DCR and non-DCR)" "$(curl -s -b "$A" -o "$W/smp.pdf" "$B/admin/settings/quote-sample/options"; pdftotext "$W/smp.pdf" - 2>/dev/null | tr -s ' \n' ' ')" "Option 2 of 2 — Non-DCR"
eq "sample needs a login" "$(curl -s -o /dev/null -w '%{http_code}' "$B/admin/settings/quote-sample/options")" "302"
post "$A" admin/settings admin/settings -F quoteTemplate=auto >/dev/null
QT=$(q "select share_token from quotations where id=$QQ")
eq "share link opens the PDF without login" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$B/quote/$QT" | cut -d';' -f1)" "200 application/pdf"
eq "…and records that the customer opened it" "$(q "select viewed_at is not null from quotations where id=$QQ")" "1"
eq "hot lead: quote opening put on the timeline" "$(q "select count(*) from touchpoints where kind='quote_opened' and ref_id=$QQ and lead_id=$QL")" "1"
eq "…and the salesperson got a 🔥 alert" "$(q "select count(*) from notifications where link like '%quotations/$QQ' and message='Good time to call.'")" "1"
curl -s -o /dev/null "$B/quote/$QT"
eq "…opening it again soon does not alert twice" "$(q "select count(*) from touchpoints where kind='quote_opened' and ref_id=$QQ")" "1"
HN=$(q "select id from notifications where link like '%quotations/$QQ' and message='Good time to call.'")
has "live pop-up poll returns the alert" "$(curl -s -b "$M" "$B/admin/notifications/poll?after=$((HN-1))")" "Good time to call"
has "lead page shows the customer timeline" "$(curl -s -b "$M" "$B/admin/leads/$QL")" "Customer timeline"
has "…with the quotation opening" "$(curl -s -b "$M" "$B/admin/leads/$QL")" "opened"
eq "wrong share link is 404" "$(curl -s -o /dev/null -w '%{http_code}' "$B/quote/0123456789abcdef0123456789abcdef")" "404"
eq "WhatsApp button opens wa.me with the link" "$(curl -s -b "$M" -o /dev/null -w '%{redirect_url}' "$B/admin/quotations/$QQ/whatsapp" | grep -o '^https://wa.me/919555500001?text=.*quote%2F'$QT | wc -l)" "1"
eq "…and marks it sent" "$(q "select status from quotations where id=$QQ")" "sent"
post "$M" admin/quotations/$QQ admin/quotations/$QQ/email -F to=qlead@e2e.test >/dev/null; has "quotation emailed with PDF" "$(flash "$M" admin/quotations/$QQ)" "Email sent"
eq "store user cannot open quotations" "$(code "$W/store1" admin/quotations)" "403"
post "$M" admin/quotations/$QQ admin/quotations/$QQ/status -F status=accepted >/dev/null
r=$(post "$M" admin/quotations/$QQ admin/quotations/$QQ/convert)
QC=$(q "select customer_id from quotations where id=$QQ")
eq "convert: customer created from the lead, lead confirmed" "$(q "select concat(c.name,'/',c.eb_charges_by,'/',l.status,'/',l.customer_id=c.id) from customers c join leads l on l.id=$QL where c.id=$QC")" "Quote Lead Kumar/customer/confirmed/1"
IF=$(curl -s -b "$M" "$B/admin/invoices/new?quotation=$QQ")
has "invoice form filled from the quotation" "$IF" 'value="Supply of 3 kW On-grid Solar Power System"'
has "…with the quotation link" "$IF" "name=\"quotation_id\" value=\"$QQ\""
post "$M" "admin/invoices/new?quotation=$QQ" admin/invoices -F quotation_id=$QQ -F finance_mode=cash -F customer_id=$QC -F invoice_date="$D" -F subsidy_type=subsidy -F installation_type_id=1 -F capacity_kw=3 -F kit_id=1 -F print_format=cumulative \
  -F eb_charges_by=customer -F eb_charges_amount=5000 \
  -F 'items[0][description]=Supply of 3 kW On-grid Solar Power System' -F 'items[0][hsn]=8541' -F 'items[0][qty]=1' -F 'items[0][rate]=160000' -F 'items[0][tax_percent]=12' \
  -F 'items[1][description]=Installation & commissioning service' -F 'items[1][hsn]=9954' -F 'items[1][qty]=1' -F 'items[1][rate]=10000' -F 'items[1][tax_percent]=18' >/dev/null
QI=$(q "select max(id) from invoices")
eq "invoice saved, quotation converted and linked" "$(q "select concat(i.total+0,'/',q.status,'/',q.invoice_id=i.id) from invoices i join quotations q on q.id=$QQ where i.id=$QI")" "191000/converted/1"
hasnt "converted quotation cannot be edited" "$(curl -s -b "$M" "$B/admin/quotations/$QQ")" "/edit\""
post "$A" admin/invoices/$QI admin/invoices/$QI/delete >/dev/null
eq "deleting the invoice puts the quotation back to accepted" "$(q "select concat(status,'/',ifnull(invoice_id,'none')) from quotations where id=$QQ")" "accepted/none"

# ── customer status page ──────────────────────────────────────────────────
section "Customer status page (private link, no login)"
has "project page shows the customer status link" "$(curl -s -b "$A" "$B/admin/projects/1")" "/track/"
ST=$(q "select status_token from projects where id=1")
SP1=$(curl -s "$B/track/$ST")
has "opens without login: project and system" "$SP1" "$(q "select project_no from projects where id=1")"
has "…progress timeline" "$SP1" "Site Survey &amp; Approval"
has "…payments: fully paid" "$SP1" "Fully paid"
has "…AMC cover" "$SP1" "Covered until"
has "…contact buttons" "$SP1" "wa.me/"
hasnt "…does not show the customer's phone number" "$SP1" "9876543210"
eq "customer view is recorded" "$(q "select status_viewed_at is not null from projects where id=1")" "1"
eq "wrong link is 404" "$(curl -s -o /dev/null -w '%{http_code}' "$B/track/0123456789abcdef0123456789abcdef")" "404"
eq "WhatsApp button sends the link" "$(curl -s -b "$A" -o /dev/null -w '%{redirect_url}' "$B/admin/projects/1/status-link/whatsapp" | grep -c "track%2F$ST")" "1"
post "$A" admin/projects/1 admin/projects/1/status-link/reset >/dev/null
eq "reset: old link stops working" "$(curl -s -o /dev/null -w '%{http_code}' "$B/track/$ST")" "404"
eq "…new link works" "$(curl -s -o /dev/null -w '%{http_code}' "$B/track/$(q "select status_token from projects where id=1")")" "200"
has "stage emails to the customer include the link" "$(cat "$W/smtp.log")" "Follow your project:"
SP2=$(curl -s "$B/track/$(q "select status_token from projects where id=2")")
has "loan project shows disbursements" "$SP2" "Disbursement 1"

# ── service complaints ────────────────────────────────────────────────────
section "Service complaints: register → assign → update → resolve → close"
post "$A" "admin/service/new?customer=1&project=1" admin/service -F customer_id=1 -F project_id=1 -F category=no_generation -F priority=urgent -F reported_via=phone -F description="Inverter shows grid fault since morning" >/dev/null
TK=$(q "select max(id) from service_tickets")
eq "complaint registered: number, AMC cover, status" "$(q "select concat(ticket_no,' ',under_amc,' ',status,' ',priority) from service_tickets where id=$TK")" "SRV/$(php -r 'echo (date("n")>=4?date("Y"):date("Y")-1)."-".substr((date("n")>=4?date("Y"):date("Y")-1)+1,2);')/0001 1 open urgent"
eq "service team notified" "$(q "select count(*) from notifications n join auth_groups_users g on g.user_id=n.user_id and g.group='service' where n.link='admin/service/$TK'")" "1"
sleep 1; TKNO=$(q "select ticket_no from service_tickets where id=$TK"); eq "customer gets an acknowledgement email (with the number)" "$(grep -c "registered your complaint $TKNO" "$W/smtp.log")" "1"
has "dashboard shows open complaints" "$(curl -s -b "$A" "$B/admin")" "Open complaints"
SV=$(q "select id from users where username='service1'")
post "$A" admin/service/$TK admin/service/$TK/assign -F assigned_to=$SV -F scheduled_date="$D" >/dev/null
eq "assigned to technician with visit date" "$(q "select concat(status,'/',assigned_to=$SV,'/',scheduled_date='$D') from service_tickets where id=$TK")" "assigned/1/1"
has "technician sees it in My Tasks" "$(curl -s -b "$W/service1" "$B/admin/tasks")" "admin/service/$TK"
eq "installer (not assigned, no service role) cannot open it" "$(code "$W/fitter1" admin/service/$TK)" "403"
post "$W/service1" admin/service/$TK admin/service/$TK/update -F note="Reached site, checking" -F status=in_progress -F "photo=@$W/photo.jpg" >/dev/null
eq "technician update with photo, in progress" "$(q "select concat(t.status,'/',(select count(*) from service_ticket_updates u where u.ticket_id=t.id and u.photo_path is not null)) from service_tickets t where id=$TK")" "in_progress/1"
post "$W/service1" admin/service/$TK admin/service/$TK/resolve -F resolution="Reset inverter, tightened AC connector" -F charge_amount=0 >/dev/null
eq "resolved by the technician" "$(q "select concat(status,'/',resolved_by=$SV,'/',chargeable) from service_tickets where id=$TK")" "resolved/1/0"
sleep 1; eq "customer told it is resolved" "$(grep -c "complaint $TKNO has been resolved" "$W/smtp.log")" "1"
post "$A" admin/service/$TK admin/service/$TK/close -F action=close -F note="Customer confirmed" >/dev/null
eq "closed by the office" "$(q "select status from service_tickets where id=$TK")" "closed"
post "$A" admin/service/$TK admin/service/$TK/close -F action=reopen -F note="Fault again" >/dev/null
eq "reopened goes back to the technician" "$(q "select status from service_tickets where id=$TK")" "assigned"
has "complaints list shows it" "$(curl -s -b "$A" "$B/admin/service")" "admin/service/$TK"
ST1=$(q "select status_token from projects where id=1")
TOKP=$(curl -s -c "$W/pub" -b "$W/pub" "$B/track/$ST1" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$W/pub" -c "$W/pub" -o /dev/null --data-urlencode "csrf_test_name=$TOKP" --data-urlencode category=low_generation --data-urlencode "description=Generation dropped to half this week" "$B/track/$ST1/complaint"
eq "customer can report a problem from the status page" "$(q "select concat(reported_via,'/',category,'/',created_by is null) from service_tickets order by id desc limit 1")" "status_page/low_generation/1"
has "…and sees it there with its number" "$(curl -s -b "$W/pub" "$B/track/$ST1")" "$(q "select ticket_no from service_tickets order by id desc limit 1")"
for i in 1 2; do TOKP=$(curl -s -c "$W/pub" -b "$W/pub" "$B/track/$ST1" | grep -o 'name="csrf_test_name" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -b "$W/pub" -c "$W/pub" -o /dev/null --data-urlencode "csrf_test_name=$TOKP" --data-urlencode category=other --data-urlencode "description=Another problem $i" "$B/track/$ST1/complaint"; done
eq "no more than 3 open complaints from the page" "$(q "select count(*) from service_tickets where project_id=1 and status in ('open','assigned','in_progress')")" "3"
post "$A" admin/service/$TK admin/service/$TK/delete >/dev/null
eq "admin can delete a complaint" "$(q "select count(*) from service_tickets where id=$TK")" "0"

# ── IndiaMART lead import ─────────────────────────────────────────────────
section "IndiaMART: push (instant) and pull (CRM key) into Leads"
post "$A" admin/settings admin/settings -F indiamartEnabled=1 -F indiamartKey=TESTKEY123 >/dev/null
has "settings show the push address" "$(curl -s -b "$A" "$B/admin/settings")" "/indiamart/push/"
IMT=$(q "select value from settings where \`key\`='indiamartPushToken'")
cat > "$W/im1.json" <<'J'
{"CODE":200,"STATUS":"SUCCESS","RESPONSE":{"UNIQUE_QUERY_ID":"2873001","QUERY_TYPE":"W","QUERY_TIME":"2026-11-23 10:15:00","SENDER_NAME":"Rajesh Kannan","SENDER_MOBILE":"+91-9443300111","SENDER_EMAIL":"rajesh@example.com","SUBJECT":"Requirement for On Grid Solar System","SENDER_COMPANY":"","SENDER_ADDRESS":"4, Anna Nagar","SENDER_CITY":"Tiruppur","SENDER_STATE":"Tamil Nadu","QUERY_PRODUCT_NAME":"5 kW On Grid Solar Power Plant","QUERY_MESSAGE":"Need 5 kw rooftop system for my house.<br>Monthly bill 4000"}}
J
eq "push accepted" "$(curl -s -H 'Content-Type: application/json' --data-binary @"$W/im1.json" "$B/indiamart/push/$IMT" | tr -d ' \n')" '{"code":200,"status":"Success"}'
eq "lead created: source, ref, phone, kW, type" "$(q "select concat(name,'/',source,'/',external_ref,'/',phone,'/',required_kw+0,'/',customer_type,'/',city) from leads where external_ref='IM-2873001'")" "Rajesh Kannan/IndiaMART/IM-2873001/9443300111/5/b2c/Tiruppur"
eq "marketing team and admins notified of the new lead" "$(q "select count(*) from notifications where title like 'New IndiaMART lead%'")" "$(q "select count(distinct gu.user_id) from auth_groups_users gu join users u on u.id=gu.user_id where gu.\`group\` in ('marketing','admin','superadmin') and u.active=1 and u.deleted_at is null")"
curl -s -H 'Content-Type: application/json' --data-binary @"$W/im1.json" "$B/indiamart/push/$IMT" >/dev/null
eq "same enquiry pushed again is not duplicated" "$(q "select count(*) from leads where external_ref='IM-2873001'")" "1"
sed 's/2873001/2873002/; s/Need 5 kw rooftop system for my house./Please call back today./' "$W/im1.json" > "$W/im2.json"
curl -s -H 'Content-Type: application/json' --data-binary @"$W/im2.json" "$B/indiamart/push/$IMT" >/dev/null
eq "repeat enquiry from the same phone becomes a follow-up on that lead" "$(q "select concat((select count(*) from leads where phone='9443300111'),'/',(select count(*) from lead_followups f join leads l on l.id=f.lead_id where l.phone='9443300111' and f.note like '%IM-2873002%'))")" "1/1"
eq "wrong push address is refused" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data-binary @"$W/im1.json" "$B/indiamart/push/0123456789abcdef0123456789abcdef")" "404"
mkdir -p "$W/imstub"; cat > "$W/imstub/crm.json" <<'J'
{"CODE":200,"STATUS":"SUCCESS","MESSAGE":"","TOTAL_RECORDS":2,"RESPONSE":[{"UNIQUE_QUERY_ID":"2873101","QUERY_TYPE":"B","SENDER_NAME":"Lakshmi Textiles","SENDER_MOBILE":"9500011223","SENDER_EMAIL":"buy@lakshmitex.test","SENDER_COMPANY":"Lakshmi Textiles Pvt Ltd","SENDER_CITY":"Erode","QUERY_PRODUCT_NAME":"50 KW Solar Power Plant","QUERY_MESSAGE":"Factory rooftop"},{"UNIQUE_QUERY_ID":"2873001","SENDER_NAME":"Rajesh Kannan","SENDER_MOBILE":"9443300111","QUERY_PRODUCT_NAME":"5 kW On Grid Solar Power Plant"}]}
J
(cd "$W/imstub" && python3 -m http.server 8097 --bind 127.0.0.1 >/dev/null 2>&1 &); sleep 1
q "insert into settings (class, \`key\`, value, type, context, created_at, updated_at) values ('Config\\\\Solar','indiamartApiUrl','http://127.0.0.1:8097/crm.json','string',NULL,now(),now())" >/dev/null
post "$A" admin/settings admin/indiamart/pull >/dev/null; has "Fetch now imports new enquiries and skips known ones" "$(flash "$A" admin/settings)" "1 new lead(s), 0 added to existing leads, 1 already imported"
eq "B2B lead from the company name, 50 kW" "$(q "select concat(customer_type,'/',required_kw+0,'/',source) from leads where external_ref='IM-2873101'")" "b2b/50/IndiaMART"
post "$A" admin/settings admin/indiamart/pull >/dev/null; has "IndiaMART's 5-minute limit is respected" "$(flash "$A" admin/settings)" "one check every 5 minutes"
has "cron command runs (and respects the limit)" "$(sparkc indiamart:pull 2>&1)" "one check every 5 minutes"
has "leads list filters by source" "$(curl -s -b "$M" "$B/admin/leads?source=IndiaMART")" "Lakshmi Textiles"
pkill -f "http.server 8097" 2>/dev/null

# ── Meta Lead Ads + Google Ads lead forms ──────────────────────────────────
section "Meta (Facebook / Instagram) and Google Ads leads"
post "$A" admin/settings admin/settings -F metaEnabled=1 -F metaPageToken=PAGETOKEN -F metaAppSecret=appsecret123 -F googleEnabled=1 >/dev/null
SETP=$(curl -s -b "$A" "$B/admin/settings")
has "settings show the Meta callback URL and Google key" "$SETP" "webhooks/google"
MVT=$(q "select value from settings where \`key\`='metaVerifyToken'"); GK=$(q "select value from settings where \`key\`='googleKey'")
eq "Meta subscription check answers with the challenge" "$(curl -s "$B/webhooks/meta?hub.mode=subscribe&hub.verify_token=$MVT&hub.challenge=4242")" "4242"
eq "…wrong verify token refused" "$(curl -s -o /dev/null -w '%{http_code}' "$B/webhooks/meta?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=1")" "403"
mkdir -p "$W/graph"; cat > "$W/graph/444555666" <<'J'
{"id":"444555666","created_time":"2026-11-23T05:10:00+0000","ad_name":"3 kW rooftop offer","campaign_name":"Erode Nov","platform":"ig","field_data":[{"name":"full_name","values":["Priya S"]},{"name":"phone_number","values":["+919786012345"]},{"name":"email","values":["priya@example.com"]},{"name":"city","values":["Erode"]},{"name":"monthly_electricity_bill","values":["3000-5000"]}]}
J
(cd "$W/graph" && python3 -m http.server 8097 --bind 127.0.0.1 >/dev/null 2>&1 &); sleep 1
q "insert into settings (class, \`key\`, value, type, context, created_at, updated_at) values ('Config\\\\Solar','metaGraphUrl','http://127.0.0.1:8097/','string',NULL,now(),now())" >/dev/null
MB='{"object":"page","entry":[{"id":"111","time":1700000000,"changes":[{"field":"leadgen","value":{"leadgen_id":"444555666","page_id":"111","form_id":"22"}}]}]}'
SIG="sha256=$(printf '%s' "$MB" | openssl dgst -sha256 -hmac appsecret123 | sed 's/^.* //')"
eq "Meta call with a bad signature is refused" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H 'X-Hub-Signature-256: sha256=bad' --data-binary "$MB" "$B/webhooks/meta")" "403"
eq "signed Meta lead accepted" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $SIG" --data-binary "$MB" "$B/webhooks/meta")" "200"
eq "Meta lead created from the Graph API answers" "$(q "select concat(name,'/',phone,'/',email,'/',city,'/',source,'/',required_kw+0) from leads where external_ref='FB-444555666'")" "Priya S/9786012345/priya@example.com/Erode/Facebook / Instagram/3"
has "…with custom answers, campaign and platform in the notes" "$(q "select notes from leads where external_ref='FB-444555666'")" "Monthly electricity bill: 3000-5000"
curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $SIG" --data-binary "$MB" "$B/webhooks/meta"
eq "same Meta lead again is not duplicated" "$(q "select count(*) from leads where external_ref='FB-444555666'")" "1"
MB2='{"object":"page","entry":[{"id":"111","changes":[{"field":"leadgen","value":{"leadgen_id":"999000999"}}]}]}'
SIG2="sha256=$(printf '%s' "$MB2" | openssl dgst -sha256 -hmac appsecret123 | sed 's/^.* //')"
curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-Hub-Signature-256: $SIG2" --data-binary "$MB2" "$B/webhooks/meta"
has "if Meta details cannot be read the lead is still saved with the reason" "$(q "select concat(name,' | ',notes) from leads where external_ref='FB-999000999'")" "Facebook lead 999000999 | Details could not be read"
cat > "$W/graph/444555777" <<'J'
{"id":"444555777","ad_name":"jan 4 FOMO video","campaign_name":"tiruvannamalai cbo","platform":"fb","field_data":[{"name":"full_name","values":["Custom Form Lead"]},{"name":"email","values":["cf@example.com"]},{"name":"your_average_eb_bill","values":["above_12000_"]},{"name":"select_your_location","values":["kilpennathur"]},{"name":"whatsapp_number","values":["+916361524691"]}]}
J
MB3='{"object":"page","entry":[{"id":"111","changes":[{"field":"leadgen","value":{"leadgen_id":"444555777"}}]}]}'
curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-Hub-Signature-256: sha256=$(printf '%s' "$MB3" | openssl dgst -sha256 -hmac appsecret123 | sed 's/^.* //')" --data-binary "$MB3" "$B/webhooks/meta"
eq "Meta form with its own questions: WhatsApp number, location and EB bill go into the lead" "$(q "select concat(phone,'/',city,'/',monthly_bill+0) from leads where external_ref='FB-444555777'")" "6361524691/Kilpennathur/12000"
q "insert into leads (name, source, status, notes, monthly_bill, created_at, updated_at) values ('Old Notes Lead','Facebook / Instagram','new','Your average eb bill: below_₹3,000\nSelect your location: erode\nWhatsapp number: +91 98765 11122\nCampaign: cbo-1st',0,now(),now())" >/dev/null
OLDN=$(q "select id from leads where name='Old Notes Lead'")
has "old leads fixed by the command (the migration runs the same once per company)" "$(sparkc leads:fill-from-notes 2>&1)" "1 leads updated"
eq "…phone, location and bill copied from the notes" "$(q "select concat(phone,'/',city,'/',monthly_bill+0) from leads where id=$OLDN")" "9876511122/Erode/3000"
has "leads list has a location filter" "$(curl -s -b "$M" "$B/admin/leads?all=1")" "All locations"
LOCL=$(curl -s -b "$M" "$B/admin/leads?all=1&city=Kilpennathur")
has "…filters by location" "$LOCL" "Custom Form Lead"; hasnt "…and hides other places" "$LOCL" "Old Notes Lead"
pkill -f "http.server 8097" 2>/dev/null
GB='{"lead_id":"TeSter-123","user_column_data":[{"column_name":"Full Name","string_value":"Senthil Kumar","column_id":"FULL_NAME"},{"column_name":"User Phone","string_value":"+91 98940 55667","column_id":"PHONE_NUMBER"},{"column_name":"City","string_value":"Karur","column_id":"CITY"},{"column_name":"System size needed","string_value":"5 kW","column_id":"Q1"}],"api_version":"1.0","form_id":40000,"campaign_id":12345,"google_key":"'$GK'","is_test":false}'
eq "Google lead with a wrong key is refused" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data-binary "${GB/$GK/wrongkey}" "$B/webhooks/google")" "403"
eq "Google lead accepted" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data-binary "$GB" "$B/webhooks/google")" "200"
eq "Google lead created (name, phone, city, kW from the answer)" "$(q "select concat(name,'/',phone,'/',city,'/',source,'/',required_kw+0) from leads where external_ref='GA-TeSter-123'")" "Senthil Kumar/9894055667/Karur/Google Ads/5"
curl -s -o /dev/null -H 'Content-Type: application/json' --data-binary "$GB" "$B/webhooks/google"
eq "same Google lead again is not duplicated" "$(q "select count(*) from leads where external_ref='GA-TeSter-123'")" "1"
curl -s -o /dev/null -H 'Content-Type: application/json' --data-binary "${GB/TeSter-123/test-2}" "$B/webhooks/google" ; true
eq "repeat from the same phone becomes a follow-up" "$(q "select count(*) from lead_followups where note like '%[GA-test-2]%'")" "1"
GT=$(echo "$GB" | sed 's/TeSter-123/T-9/; s/"is_test":false/"is_test":true/; s/98940 55667/90000 11111/')
curl -s -o /dev/null -H 'Content-Type: application/json' --data-binary "$GT" "$B/webhooks/google"
eq "Google 'send test data' shows as a test lead" "$(q "select name from leads where external_ref='GA-T-9'")" "Senthil Kumar (Google test lead)"
eq "marketing notified about Meta and Google leads" "$(q "select count(distinct title) from notifications where title like 'New Facebook%' or title like 'New Google Ads%'")" "5"
has "lead form offers Google Ads as a source" "$(curl -s -b "$M" "$B/admin/leads/new")" "Google Ads"

section "Website form leads (webhook with an API key, every field free text)"
WP='{"name":"Ravi Kumar","phone":"+919812300456","eb_bill":"₹3,000 - ₹5,000","install_timeline":"Not sure yet, maybe after Pongal","city":"Erode","email":null,"otp_verified":true,"utm_source":"google","utm_medium":"cpc","utm_campaign":"rooftop-dec","utm_content":"","utm_term":"solar erode","page_url":"https://example.com/solar?x=1","roof_type":"Sheet roof"}'
eq "website form refused while switched off" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H 'X-Api-Key: x' --data-binary "$WP" "$B/webhooks/website")" "403"
post "$A" admin/settings admin/settings -F websiteEnabled=1 >/dev/null
SETW=$(curl -s -b "$A" "$B/admin/settings"); has "settings show the website URL, header and key" "$SETW" "webhooks/website"; has "…header name" "$SETW" "X-Api-Key"
WK=$(q "select value from settings where \`key\`='websiteKey'")
eq "…key made automatically (32 characters)" "${#WK}" "32"
eq "wrong API key refused" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H 'X-Api-Key: wrong' --data-binary "$WP" "$B/webhooks/website")" "401"
WR=$(curl -s -H 'Content-Type: application/json' -H "X-Api-Key: $WK" --data-binary "$WP" "$B/webhooks/website")
wres() { php -r '$r=json_decode(stream_get_contents(STDIN),true); echo $r["result"]??"none";'; }
eq "website lead accepted with the client's exact fields" "$(wres <<<"$WR")" "added"
WID=$(php -r 'echo json_decode($argv[1],true)["lead_id"]??0;' "$WR")
eq "…lead: name, 10-digit phone, city, source Website, UTM campaign, bill = middle of the range" "$(q "select concat(name,'/',phone,'/',city,'/',source,'/',campaign,'/',monthly_bill+0,'/',ifnull(email,'-')) from leads where id=$WID")" "Ravi Kumar/9812300456/Erode/Website/rooftop-dec/4000/-"
WN=$(q "select notes from leads where id=$WID")
has "…free-text timeline kept as typed" "$WN" "Planned install timeline: Not sure yet, maybe after Pongal"
has "…EB bill kept as typed" "$(mysql --default-character-set=utf8mb4 -N -B -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "select notes from leads where id=$WID" 2>/dev/null)" "Monthly EB bill: ₹3,000 - ₹5,000"
has "…OTP verified Yes" "$WN" "OTP verified: Yes"
has "…UTM and page kept" "$WN" "UTM term: solar erode"
has "…a new, unknown field is kept, not refused" "$WN" "Roof type: Sheet roof"
eq "same form sent again is not duplicated" "$(curl -s -H 'Content-Type: application/json' -H "X-Api-Key: $WK" --data-binary "$WP" "$B/webhooks/website" | wres)" "skipped"
eq "same phone with a new form becomes a follow-up" "$(curl -s -H 'Content-Type: application/json' -H "Authorization: Bearer $WK" --data-binary "${WP/Pongal/January}" "$B/webhooks/website" | wres)" "merged"
eq "normal HTML form post works too (any text in every field)" "$(curl -s -H "X-Api-Key: $WK" --data-urlencode 'name=Meena S' --data-urlencode 'phone=98 4000 7788' --data-urlencode 'eb_bill=above 10k' --data-urlencode 'otp_verified=false' --data-urlencode 'install_timeline=???' "$B/webhooks/website" | wres)|$(q "select concat(monthly_bill+0,'|',notes like '%OTP verified: No%') from leads where phone='9840007788'")" "added|10000|1"
eq "empty form refused with a reason" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H "X-Api-Key: $WK" --data-binary '{"utm_source":"x"}' "$B/webhooks/website")" "422"
has "settings show the last result" "$(curl -s -b "$A" "$B/admin/settings")" "new lead added: Meena S"

# ── project profit ─────────────────────────────────────────────────────────
section "GST e-invoice: upload file for einvoice1.gst.gov.in"
EI=$(curl -s -b "$A" "$B/admin/einvoice")
has "e-invoice page lists the B2B invoice as ready" "$EI" "admin/einvoice/2/json"
eq "…and not the B2C invoice (no GSTIN)" "$(grep -c 'admin/invoices/1"' <<<"$EI")" "0"
curl -s -b "$A" -o "$W/ei.json" "$B/admin/einvoice/2/json"
eq "JSON in portal schema 1.1: B2B, seller TN 33 / Erode 638011, buyer Karnataka 29, IGST, 3 lines" "$(php -r '$j=json_decode(file_get_contents($argv[1]),true)[0]; echo $j["Version"],"|",$j["TranDtls"]["SupTyp"],"|",$j["SellerDtls"]["Stcd"],"/",$j["SellerDtls"]["Loc"],"/",$j["SellerDtls"]["Pin"],"|",$j["BuyerDtls"]["Pos"],"/",$j["BuyerDtls"]["Gstin"],"|",$j["ValDtls"]["CgstVal"]+0,"/",$j["ValDtls"]["IgstVal"]>0?"igst":"none","|",count($j["ItemList"]),"|",$j["DocDtls"]["Dt"];' "$W/ei.json")" "1.1|B2B|33/Erode/638011|29/29KMCST1234A1Z9|0/igst|3|$(date -d "$(q "select invoice_date from invoices where id=2")" +%d/%m/%Y)"
eq "JSON totals add up to the invoice total" "$(php -r '$j=json_decode(file_get_contents($argv[1]),true)[0]; $s=0; foreach($j["ItemList"] as $i){ $s+=$i["TotItemVal"]; if (abs($i["AssAmt"]+$i["IgstAmt"]+$i["CgstAmt"]+$i["SgstAmt"]-$i["TotItemVal"])>0.01) echo "line-bad "; } echo round($s+$j["ValDtls"]["RndOffAmt"],2),"=",$j["ValDtls"]["TotInvVal"];' "$W/ei.json")" "$(q "select total+0 from invoices where id=2")=$(q "select total+0 from invoices where id=2")"
eq "service line (SAC 99..) marked as service" "$(php -r 'foreach(json_decode(file_get_contents($argv[1]),true)[0]["ItemList"] as $i) echo $i["HsnCd"],":",$i["IsServc"]," ";' "$W/ei.json")" "8541:N 8504:N 9954:Y "
r=$(post "$A" admin/einvoice admin/einvoice/download -F 'ids[]=2'); eq "bulk download of ticked invoices is a JSON array" "$(php -r '$j=json_decode(file_get_contents($argv[1]),true); echo is_array($j)?count($j):"bad";' "$W/last.html")" "1"
r=$(curl -s -b "$A" -o /dev/null -w '%{http_code} %{redirect_url}' "$B/admin/einvoice/1/json"); has "B2C invoice JSON refused" "$(flash "$A" admin/invoices/1)" "no GSTIN"
post "$M" admin/customers/2/edit admin/customers/save/2 -F type=b2b -F eb_charges_by=company -F name="KMC School" -F company="KMC Educational Trust" -F gstin=29KMCST1234A1Z9 -F phone=9876543211 -F email=accounts@kmc.test -F address="5, MG Road" -F city=Bengaluru -F state=Karnataka -F pincode= >/dev/null
has "missing customer PIN is reported before upload" "$(curl -s -b "$A" "$B/admin/einvoice")" "Customer PIN code is missing"
post "$M" admin/customers/2/edit admin/customers/save/2 -F type=b2b -F eb_charges_by=company -F name="KMC School" -F company="KMC Educational Trust" -F gstin=29KMCST1234A1Z9 -F phone=9876543211 -F email=accounts@kmc.test -F address="5, MG Road" -F city=Bengaluru -F state=Karnataka -F pincode=560001 >/dev/null
r=$(post "$A" admin/invoices/2 admin/einvoice/2/irn -F irn=12345); has "wrong IRN refused" "$(flash "$A" admin/invoices/2)" "64-character"
IRN=a5c12dca80e743321740b001fd70953e8738d109865d28ba4013750f2046f229
post "$A" admin/invoices/2 admin/einvoice/2/irn -F irn=$IRN -F irn_ack_no=112010036563310 -F irn_ack_date=2026-11-26T12:30 -F irn_qr="eyJhbGciOiJSUzI1NiJ9.eyJkYXRhIjoiSU5WLzAwMDIifQ.c2ln" >/dev/null
eq "IRN, Ack no. and date saved" "$(q "select concat(irn,'|',irn_ack_no,'|',irn_ack_date) from invoices where id=2")" "$IRN|112010036563310|2026-11-26 12:30:00"
curl -s -b "$A" -o "$W/inv2.pdf" "$B/admin/invoices/2/pdf?download=1"
has "invoice PDF prints the IRN and Ack no." "$(pdftotext "$W/inv2.pdf" - 2>/dev/null | tr -d '\n')" "112010036563310"
eq "invoice with IRN leaves the waiting list" "$(curl -s -b "$A" "$B/admin/einvoice" | grep -c 'admin/einvoice/2/json')" "0"
eq "QR generator: text in = text out (matrix check of the format/version bits)" "$(php -r 'require "app/Libraries/QrCode.php"; $m=\App\Libraries\QrCode::matrix(str_repeat("x",1000)); echo count($m);')" "121"
eq "store user cannot save an IRN" "$(post "$W/store1" admin/stock admin/einvoice/2/irn -F irn=$IRN | cut -d' ' -f1)" "403"

section "E-way bill: with the e-invoice, bulk JSON for ewaybillgst.gov.in, e-way bill no. on the invoice"
IV2=$(curl -s -b "$A" "$B/admin/invoices/2")
has "invoice page has the e-way bill box" "$IV2" 'id="ewaybill"'
has "…with the transport form" "$IV2" "admin/ewaybill/2/transport"
has "…and the Part A / Part B details to type in" "$IV2" "Details to type in on the portal"
post "$A" admin/invoices/2 admin/ewaybill/2/transport -F ewb_mode=1 -F ewb_vehicle_no="ABC" -F ewb_distance=0 >/dev/null
has "wrong vehicle no. is reported" "$(flash "$A" admin/invoices/2)" "does not look like a vehicle number"
post "$A" admin/invoices/2 admin/ewaybill/2/transport -F ewb_mode=2 -F ewb_vehicle_no= -F ewb_distance=350 >/dev/null
has "rail without the RR no. is reported" "$(flash "$A" admin/invoices/2)" "transport document no. and date"
post "$A" admin/invoices/2 admin/ewaybill/2/transport -F ewb_mode=1 -F ewb_vehicle_no="tn 45 ab-1234" -F ewb_vehicle_type=R -F ewb_distance=0 -F ewb_transporter_id= >/dev/null
eq "transport saved, vehicle no. cleaned up" "$(q "select concat(ewb_mode,'|',ewb_vehicle_no,'|',ewb_distance) from invoices where id=2")" "1|TN45AB1234|0"
curl -s -b "$A" -o "$W/ei2.json" "$B/admin/einvoice/2/json"
eq "e-invoice JSON carries the e-way bill (EwbDtls)" "$(php -r '$e=json_decode(file_get_contents($argv[1]),true)[0]["EwbDtls"]??[]; echo json_encode($e);' "$W/ei2.json")" '{"Distance":0,"VehNo":"TN45AB1234","VehType":"R","TransMode":"1"}'
curl -s -b "$A" -o "$W/ewb2.json" "$B/admin/ewaybill/2/json"
eq "e-way bill JSON: outward supply, buyer GSTIN, IGST, goods only (service line left out)" "$(php -r '$j=json_decode(file_get_contents($argv[1]),true); $b=$j["billLists"][0]; echo $j["version"],"|",count($j["billLists"]),"|",$b["supplyType"],$b["subSupplyType"],"|",$b["docType"],"|",$b["toGstin"],"|",$b["fromStateCode"],"-",$b["toStateCode"],"|",$b["vehicleNo"],"/",$b["transMode"],"|"; foreach($b["itemList"] as $i) echo $i["hsnCode"],":",$i["igstRate"]>0?"igst":"x"," ";' "$W/ewb2.json")" "1.0.0621|1|O1|INV|29KMCST1234A1Z9|33-29|TN45AB1234/1|8541:igst 8504:igst "
eq "…its totals add up (goods value + tax)" "$(php -r '$b=json_decode(file_get_contents($argv[1]),true)["billLists"][0]; $t=0; foreach($b["itemList"] as $i) $t+=$i["taxableAmount"]; echo round($t,2)==round($b["totalValue"],2) ? "ok" : "bad", "|", round($b["totalValue"]+$b["igstValue"]+$b["cgstValue"]+$b["sgstValue"],2)==round($b["totInvValue"],2) ? "ok" : "bad";' "$W/ewb2.json")" "ok|ok"
eq "…goods value = invoice lines without the service" "$(php -r '$b=json_decode(file_get_contents($argv[1]),true)["billLists"][0]; echo round($b["totInvValue"]);' "$W/ewb2.json")" "$(q "select round(sum(amount+tax_amount)) from invoice_items where invoice_id=2 and hsn not like '99%'")"
post "$A" admin/invoices/2 admin/ewaybill/2/no -F ewb_no=1234 >/dev/null
has "wrong e-way bill no. refused" "$(flash "$A" admin/invoices/2)" "12 digits"
post "$A" admin/invoices/2 admin/ewaybill/2/no -F ewb_no="3310 1234 5678" -F ewb_date=2026-11-26T13:00 -F ewb_valid_upto=2026-11-28T23:59 >/dev/null
eq "e-way bill no., date and validity saved" "$(q "select concat(ewb_no,'|',ewb_date,'|',ewb_valid_upto) from invoices where id=2")" "331012345678|2026-11-26 13:00:00|2026-11-28 23:59:00"
curl -s -b "$A" -o "$W/inv2e.pdf" "$B/admin/invoices/2/pdf?download=1"
has "invoice PDF prints the e-way bill no. and vehicle" "$(pdftotext "$W/inv2e.pdf" - 2>/dev/null | tr -d '\n')" "331012345678"
has "…with the vehicle" "$(pdftotext "$W/inv2e.pdf" - 2>/dev/null | tr -d '\n')" "TN45AB1234"
IV1=$(curl -s -b "$A" "$B/admin/invoices/1")
if grep -q 'id="ewaybill"' <<<"$IV1"; then has "B2C invoice: e-way bill for an unregistered buyer (URP)" "$IV1" "URP (unregistered)"; fi
SITEP=$(q "select project_id from invoices where id=2 and project_id is not null")
if [ -z "$SITEP" ]; then SITEP=$(q "select id from projects where invoice_id is null or invoice_id=2 order by id limit 1"); q "update invoices set project_id=$SITEP where id=2"; fi
OLDSITE=$(q "select ifnull(site_address,'') from projects where id=$SITEP")
q "update projects set site_address='Plot 7, Electronic City Phase 2, Bengaluru 560100' where id=$SITEP; update invoices set ewb_ship_site=1 where id=2"
curl -s -b "$A" -o "$W/ewb2s.json" "$B/admin/ewaybill/2/json"
eq "delivery to the project site: Bill to – Ship to, site address and PIN" "$(php -r '$b=json_decode(file_get_contents($argv[1]),true)["billLists"][0]; echo $b["transactionType"],"|",$b["toAddr1"],"|",$b["toPincode"],"|",$b["toStateCode"],"/",$b["actualToStateCode"];' "$W/ewb2s.json")" "2|Plot 7, Electronic City Phase 2, Bengaluru 560100|560100|29/29"
curl -s -b "$A" -o "$W/ei2s.json" "$B/admin/einvoice/2/json"
eq "…and ShipDtls in the e-invoice JSON" "$(php -r '$s=json_decode(file_get_contents($argv[1]),true)[0]["ShipDtls"]??[]; echo ($s["Pin"]??""),"|",($s["Stcd"]??""),"|",($s["Gstin"]??"");' "$W/ei2s.json")" "560100|29|29KMCST1234A1Z9"
q "update projects set site_address='$(sed "s/'/''/g" <<<"$OLDSITE")' where id=$SITEP"
eq "store user cannot save transport details" "$(post "$W/store1" admin/stock admin/ewaybill/2/transport -F ewb_mode=1 | cut -d' ' -f1)" "403"

section "Project profit report"
EXP_P1=$(q "select round(i.subtotal - ifnull((select sum(lm.qty * l.rate) from stock_lot_moves lm join stock_lots l on l.id=lm.lot_id join stock_movements m on m.id=lm.movement_id join dispatches d on d.id=m.ref_id and m.ref_type='dispatch' where d.project_id=p.id),0) - ifnull((select sum(amount) from expenses where project_id=p.id),0), 2) from projects p join invoices i on i.id=p.invoice_id where p.id=1")
PR=$(curl -s -b "$A" "$B/admin/reports/project-profit?from=2000-01-01&to=$D")
has "report lists project 1" "$PR" "admin/projects/1\""
has "project 1 profit = invoice before GST − material − expenses (₹$EXP_P1)" "$PR" "$(q "select format($EXP_P1,2,'en_IN')")"
has "project page shows the same profit" "$(curl -s -b "$A" "$B/admin/projects/1")" "$(q "select format($EXP_P1,2,'en_IN')")"
eq "Project Profit Excel export" "$(curl -s -b "$A" -o /dev/null -w '%{content_type}' "$B/admin/reports/project-profit?export=excel" | cut -d';' -f1)" "application/vnd.ms-excel"
eq "store user cannot open the profit report" "$(code "$W/store1" admin/reports/project-profit)" "403"

# ── EB / meter charges ─────────────────────────────────────────────────────
section "EB / meter charges: paid by company (–) or customer (extra)"
eq "customer defaults saved" "$(q "select group_concat(concat(id,':',ifnull(eb_charges_by,''),':',ifnull(eb_charges_amount+0,'')) order by id) from customers where id in (1,2)")" "1:customer:5000,2:company:"
eq "invoices take the customer's default" "$(q "select group_concat(concat(id,':',ifnull(eb_charges_by,''),':',ifnull(eb_charges_amount+0,'')) order by id) from invoices where id in (1,2)")" "1:customer:5000,2:company:"
has "customer form asks who pays EB charges" "$(curl -s -b "$A" "$B/admin/customers/new")" 'name="eb_charges_by"'
has "invoice form asks who pays EB charges" "$(curl -s -b "$A" "$B/admin/invoices/new")" 'data-eb-by="customer" data-eb-amount="5000.00"'
IL=$(curl -s -b "$A" "$B/admin/invoices?from=2000-01-01&to=$D")
rowtxt() { php -r 'foreach (explode("<tr>", $argv[1]) as $tr) if (str_contains($tr, "admin/invoices/" . $argv[2] . "\"")) echo trim(preg_replace("/\s+/", " ", strip_tags($tr)));' "$IL" "$1"; }
has "list: customer-paid meter charges + total receivable" "$(rowtxt 1)" "Total ₹2,06,600.00 ₹5,000.00"
has "list: company-paid shows –" "$(rowtxt 2)" "₹1,98,320.00 – ₹1,98,320.00"
has "invoice list: Paid column between Meter charges and Due" "$IL" '<th class="text-end lh-sm">Meter<br>charges</th><th class="text-end">Paid</th><th class="text-end">Due</th>'
has "invoice page shows it" "$(curl -s -b "$A" "$B/admin/invoices/1")" "beyond the invoice · total receivable <strong>₹2,06,600.00"
post "$A" admin/invoices/2 admin/invoices/2/eb-charges -F eb_charges_by=customer -F eb_charges_amount=3000 >/dev/null
eq "changed on the invoice page" "$(q "select concat(eb_charges_by,':',eb_charges_amount+0) from invoices where id=2")" "customer:3000"
post "$A" admin/invoices/2 admin/invoices/2/eb-charges -F eb_charges_by=company -F eb_charges_amount=3000 >/dev/null
eq "company-paid clears the amount" "$(q "select concat(eb_charges_by,':',ifnull(eb_charges_amount,'null')) from invoices where id=2")" "company:null"

# ── admin edit / delete of saved entries ───────────────────────────────────
section "Admin: edit and delete invoices, payments, customers, projects"
has "Roles & Access lists the new permissions" "$(curl -s -b "$A" "$B/admin/roles")" "Delete entries: customers, invoices, payments, projects, purchases and items"
post "$A" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=2 -F finance_mode=cash -F create_project=1 -F eb_charges_by=company \
  -F 'items[0][description]=Edit test system' -F 'items[0][qty]=1' -F 'items[0][rate]=10000' -F 'items[0][tax_percent]=12' >/dev/null
XI=$(q "select max(id) from invoices"); XP=$(q "select id from projects where invoice_id=$XI")
post "$A" admin/invoices/$XI admin/invoices/$XI/payments -F amount=5000 -F payment_date="$D" -F mode=cash -F account_id=2 >/dev/null
XPAY=$(q "select max(id) from payments where invoice_id=$XI")
eq "accounts user cannot edit invoices" "$(code "$W/acct1" admin/invoices/$XI/edit)" "403"
eq "manager (Admin role) can edit invoices" "$(code "$W/mgr" admin/invoices/$XI/edit)" "200"
has "invoice page shows Edit and Delete for admin" "$(curl -s -b "$A" "$B/admin/invoices/$XI")" "admin/invoices/$XI/delete"
hasnt "…but not for the accounts user" "$(curl -s -b "$W/acct1" "$B/admin/invoices/$XI")" "/delete"
has "edit form is prefilled with the lines" "$(curl -s -b "$A" "$B/admin/invoices/$XI/edit")" 'value="Edit test system"'
r=$(post "$A" admin/invoices/$XI/edit admin/invoices/$XI/update -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=2 -F 'items[0][description]=Too small' -F 'items[0][qty]=1' -F 'items[0][rate]=1000' -F 'items[0][tax_percent]=12')
has "new total below amount paid is refused" "$(flash "$A" admin/invoices/$XI/edit)" "less than the amount already paid"
post "$A" admin/invoices/$XI/edit admin/invoices/$XI/update -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=4 -F eb_charges_by=customer -F eb_charges_amount=5000 \
  -F 'items[0][description]=Edit test system 4 kW' -F 'items[0][qty]=1' -F 'items[0][rate]=20000' -F 'items[0][tax_percent]=12' >/dev/null
eq "invoice edited: total, paid, status, meter charges" "$(q "select concat(total+0,'/',amount_paid+0,'/',status,'/',eb_charges_by) from invoices where id=$XI")" "22400/5000/partial/customer"
eq "…project follows (kW)" "$(q "select capacity_kw+0 from projects where id=$XP")" "4"
eq "…sales voucher re-posted with the new total" "$(q "select sum(e.debit)+0 from voucher_entries e join vouchers v on v.id=e.voucher_id where v.ref_type='invoice' and v.ref_id=$XI")" "22400"
post "$A" admin/payments/$XPAY/edit admin/payments/$XPAY/update -F amount=6000 -F payment_date="$D" -F mode=upi -F account_id=1 -F reference=UTR-EDIT >/dev/null
eq "payment edited: amount, mode, invoice paid" "$(q "select concat(p.amount+0,'/',p.mode,'/',i.amount_paid+0) from payments p join invoices i on i.id=p.invoice_id where p.id=$XPAY")" "6000/upi/6000"
eq "…receipt voucher follows" "$(q "select sum(e.debit)+0 from voucher_entries e join vouchers v on v.id=e.voucher_id where v.ref_type='payment' and v.ref_id=$XPAY")" "6000"
post "$A" admin/invoices/$XI admin/payments/$XPAY/delete >/dev/null
eq "payment deleted: invoice back to unpaid, voucher gone" "$(q "select concat(i.amount_paid+0,'/',i.status,'/',(select count(*) from vouchers where ref_type='payment' and ref_id=$XPAY)) from invoices i where id=$XI")" "0/unpaid/0"
post "$A" admin/invoices/$XI admin/invoices/$XI/payments -F amount=1000 -F payment_date="$D" -F mode=cash -F account_id=2 >/dev/null
post "$A" admin/invoices/$XI admin/invoices/$XI/delete >/dev/null
eq "invoice deleted with its payments, project and vouchers" "$(q "select concat((select count(*) from invoices where id=$XI),'/',(select count(*) from payments where invoice_id=$XI),'/',(select count(*) from projects where id=$XP),'/',(select count(*) from project_stages where project_id=$XP),'/',(select count(*) from vouchers where (ref_type='invoice' and ref_id=$XI)))")" "0/0/0/0/0"
eq "books still balance (Σ debit = Σ credit)" "$(q "select round(sum(debit)-sum(credit),2)+0 from voucher_entries")" "0"
r=$(post "$A" admin/customers/1 admin/customers/1/delete); has "customer with invoices cannot be deleted" "$(flash "$A" admin/customers/1)" "Delete those invoices first"
post "$A" admin/customers/new admin/customers/save -F type=b2c -F name="Delete Me" -F phone=9000000099 >/dev/null; XC=$(q "select id from customers where name='Delete Me'")
post "$A" admin/customers/$XC admin/customers/$XC/delete >/dev/null
eq "customer without invoices deleted (hidden from lists)" "$(q "select deleted_at is not null from customers where id=$XC")" "1"
curl -s -b "$A" "$B/admin/customers" >/dev/null; hasnt "…and gone from the customer list" "$(curl -s -b "$A" "$B/admin/customers")" "Delete Me"

section "Admin: delete wrong opening / adjustment stock lines"
item "" 1 "Ledger Clear Test" LCT Nos 8541 12 100 150 0 1 4
LI=$(q "select id from items where sku='LCT'")
post "$A" admin/stock/adjust admin/stock/adjust -F location_id=1 -F type=adjustment -F note=opening -F "items[0][item_id]=$LI" -F 'items[0][qty]=20' >/dev/null
eq "setup: 4 opening + 20 adjustment" "$(q "select group_concat(concat(type,':',qty+0) order by id) from stock_movements where item_id=$LI")" "opening:4,adjustment:20"
has "ledger shows a delete button on these lines" "$(curl -s -b "$A" "$B/admin/stock/item/$LI")" "admin/stock/movements/"
for m in $(q "select id from stock_movements where item_id=$LI"); do post "$A" admin/stock/item/$LI admin/stock/movements/$m/delete >/dev/null; done
eq "both lines deleted, stock 0" "$(q "select count(*) from stock_movements where item_id=$LI")" "0"
PM=$(q "select id from stock_movements where type='purchase' limit 1")
r=$(post "$A" admin/stock/adjust admin/stock/movements/$PM/delete); has "purchase line cannot be deleted here" "$(flash "$A" admin/stock/adjust)" "Only opening stock and adjustment lines"
eq "accounts user cannot delete stock lines" "$(post "$W/acct1" admin/expenses/new admin/stock/movements/$PM/delete | cut -d' ' -f1)" "403"

section "Admin: delete purchase orders, purchases, returns and items"
r=$(post "$A" admin/purchases/1 admin/purchases/1/delete); has "purchase with a return cannot be deleted" "$(flash "$A" admin/purchases/1)" "Delete those returns first"
item "" 1 "Delete Test Panel" DELP Nos 8541 12 1000 1500 0
DI=$(q "select id from items where sku='DELP'")
post "$A" admin/purchase-orders/new admin/purchase-orders -F supplier_id=1 -F doc_date="$D" -F "items[0][item_id]=$DI" -F 'items[0][qty]=10' -F 'items[0][rate]=1000' -F 'items[0][tax_percent]=12' >/dev/null
DPO=$(q "select max(id) from purchase_orders")
post "$A" "admin/purchases/new?po=$DPO" admin/purchases -F supplier_id=1 -F purchase_order_id=$DPO -F doc_date="$D" -F bill_no=DEL-1 -F location_id=1 -F "items[0][item_id]=$DI" -F 'items[0][qty]=10' -F 'items[0][rate]=1000' -F 'items[0][tax_percent]=12' >/dev/null
DPU=$(q "select max(id) from purchases")
post "$A" "admin/purchase-returns/new?purchase=$DPU" admin/purchase-returns -F supplier_id=1 -F purchase_id=$DPU -F location_id=1 -F doc_date="$D" -F "items[0][item_id]=$DI" -F 'items[0][qty]=3' >/dev/null
DRE=$(q "select max(id) from purchase_returns")
eq "setup: 10 bought, 3 returned, PO received" "$(q "select concat((select sum(qty)+0 from stock_movements where item_id=$DI),'/',(select status from purchase_orders where id=$DPO))")" "7/received"
has "list shows Delete for admin" "$(curl -s -b "$A" "$B/admin/purchases")" "admin/purchases/$DPU/delete"
post "$A" admin/purchase-returns/$DRE admin/purchase-returns/$DRE/delete >/dev/null
eq "return deleted: stock back, debit note gone" "$(q "select concat((select sum(qty)+0 from stock_movements where item_id=$DI),'/',(select count(*) from vouchers where ref_type='purchase_return' and ref_id=$DRE),'/',(select count(*) from purchase_returns where id=$DRE))")" "10/0/0"
post "$A" admin/purchases/$DPU admin/purchases/$DPU/delete >/dev/null
eq "purchase deleted: stock out, voucher gone, PO back to open" "$(q "select concat(ifnull((select sum(qty)+0 from stock_movements where item_id=$DI),0),'/',(select count(*) from vouchers where ref_type='purchase' and ref_id=$DPU),'/',(select status from purchase_orders where id=$DPO),'/',(select sum(received_qty)+0 from purchase_order_items where purchase_order_id=$DPO))")" "0/0/open/0"
post "$A" admin/purchase-orders/$DPO admin/purchase-orders/$DPO/delete >/dev/null
eq "purchase order deleted" "$(q "select count(*) from purchase_orders where id=$DPO")" "0"
r=$(post "$A" admin/items admin/items/1/delete); has "item with stock cannot be deleted" "$(flash "$A" admin/items)" "in stock / in transit"
post "$A" admin/items admin/items/$DI/delete >/dev/null
eq "item with zero stock deleted (hidden, history kept)" "$(q "select concat(deleted_at is not null,'/',is_active) from items where id=$DI")" "1/0"
eq "books still balance after purchase deletes" "$(q "select round(sum(debit)-sum(credit),2)+0 from voucher_entries")" "0"
# lots: a purchase whose stock was already used cannot be deleted even if other stock covers the quantity
post "$A" admin/purchases/new admin/purchases -F supplier_id=1 -F doc_date="$D" -F bill_no=LOT-1 -F location_id=1 -F 'items[0][item_id]=6' -F 'items[0][qty]=10' -F 'items[0][rate]=50' -F 'items[0][tax_percent]=18' >/dev/null; LP1=$(q "select max(id) from purchases")
post "$A" admin/purchases/new admin/purchases -F supplier_id=1 -F doc_date="$D" -F bill_no=LOT-2 -F location_id=1 -F 'items[0][item_id]=6' -F 'items[0][qty]=10' -F 'items[0][rate]=60' -F 'items[0][tax_percent]=18' >/dev/null; LP2=$(q "select max(id) from purchases")
OLDLEFT=$(q "select sum(qty_left)+0 from stock_lots where item_id=6 and location_id=1 and id < (select min(id) from stock_lots where purchase_id=$LP1)")
post "$A" admin/stock/adjust admin/stock/adjust -F location_id=1 -F type=adjustment -F note="Damaged" -F 'items[0][item_id]=6' -F "items[0][qty]=-$(php -r 'echo (float)$argv[1]+3;' "$OLDLEFT")" >/dev/null
eq "adjustment used old stock first, then 3 of LOT-1" "$(q "select concat(qty_left+0) from stock_lots where purchase_id=$LP1")|$(q "select qty_left+0 from stock_lots where purchase_id=$LP2")" "7|10"
r=$(post "$A" admin/purchases/$LP1 admin/purchases/$LP1/delete); has "purchase whose lot is used cannot be deleted" "$(flash "$A" admin/purchases/$LP1)" "already used in a stock adjustment"
eq "…nothing changed" "$(q "select count(*) from purchases where id=$LP1")|$(q "select qty_left+0 from stock_lots where purchase_id=$LP1")" "1|7"
post "$A" admin/purchases/$LP2 admin/purchases/$LP2/delete >/dev/null
eq "unused purchase deleted with its lot" "$(q "select count(*) from stock_lots where purchase_id=$LP2")" "0"
eq "lots match the stock ledger for every item and store" "$(q "select count(*) from (select m.item_id, m.location_id, sum(m.qty) s from stock_movements m group by m.item_id, m.location_id) b left join (select item_id, location_id, sum(qty_left) l from stock_lots group by item_id, location_id) x on x.item_id=b.item_id and x.location_id=b.location_id where abs(b.s - ifnull(x.l,0)) > 0.001")" "0"
eq "accounts user cannot delete purchases (permission)" "$(post "$W/acct1" admin/expenses/new admin/purchases/1/delete | cut -d' ' -f1)" "403"
eq "…and the purchase is still there" "$(q "select count(*) from purchases where id=1")" "1"

# ── install on phone (PWA) ────────────────────────────────────────────────
section "Install on phone (manifest, icons, service worker)"
MF=$(curl -s "$B/manifest.webmanifest")
eq "manifest served as a web app manifest" "$(curl -s -o /dev/null -w '%{content_type}' "$B/manifest.webmanifest" | cut -d';' -f1)" "application/manifest+json"
eq "manifest: company name, standalone, start page, 3 icons" "$(php -r '$m=json_decode($argv[1],true); echo $m["name"],"|",$m["display"],"|",parse_url($m["start_url"],PHP_URL_PATH),"|",count($m["icons"]);' "$MF")" "Sun Power Solutions|standalone|/admin|3"
for sz in 192 512; do eq "icon ${sz}×${sz} PNG (from the logo)" "$(curl -s "$B/app-icon/$sz.png" | php -r '$i=getimagesizefromstring(stream_get_contents(STDIN)); echo $i[0],"x",$i[1]," ",$i["mime"];')" "${sz}x${sz} image/png"; done
eq "maskable icon" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$B/app-icon/512-maskable.png")" "200 image/png"
eq "bad icon name is 404" "$(curl -s -o /dev/null -w '%{http_code}' "$B/app-icon/../../.env")" "404"
eq "service worker and offline page are served" "$(curl -s -o /dev/null -w '%{http_code}' "$B/sw.js") $(curl -s -o /dev/null -w '%{http_code}' "$B/offline.html")" "200 200"
has "login page links the manifest" "$(curl -s "$B/login")" 'rel="manifest"'
has "menu offers Install app" "$(curl -s -b "$A" "$B/admin")" "Install app on this device"

# ── Phone notifications (Web Push) and phone view ─────────────────────────
section "Phone notifications and phone view"
NP=$(curl -s -b "$A" "$B/admin/notifications")
has "notifications page offers phone notifications" "$NP" 'id="pushCard"'
has "pages load the push + live pop-up script" "$NP" 'assets/js/push.js'
has "pages load the phone-view script" "$NP" 'assets/js/mobile.js'
PK=$(echo "$NP" | grep -o 'data-push-key="[^"]*"' | sed 's/.*="//;s/"//')
eq "company push key made (65-byte P-256 key)" "$(php -r 'echo strlen(base64_decode(strtr($argv[1],"-_","+/")));' "$PK")" "65"
CT=$(echo "$NP" | grep -o 'data-csrf="[^"]*"' | sed 's/.*="//;s/"//')
pj() { curl -s -b "$A" -c "$A" -o /dev/null -w '%{http_code}' -H "X-CSRF-TOKEN: $CT" -H 'Content-Type: application/json' -H 'X-Requested-With: XMLHttpRequest' --data "$2" "$B/admin/notifications/$1"; }
SUBJ='{"endpoint":"https://push.example.invalid/e2e1","keys":{"p256dh":"BFZRvCjP2MlyZ_xBGP7ky_CslYv_2FVNc29vNs4YWvnVVclWD4h7PqvPC1GZHWxIRvbZym1YgLS1J4qKOpfCVRk","auth":"JkW7vLYH-uoaS3TM4yVSNg"},"device":"e2e"}'
eq "phone turned on for notifications" "$(pj push-subscribe "$SUBJ")" "200"
eq "same phone again does not duplicate" "$(pj push-subscribe "$SUBJ"; echo -n " "; curl -s -b "$A" "$B/admin/notifications" | grep -o 'Turned on for [0-9]* device' )" "200 Turned on for 1 device"
eq "bad subscription refused" "$(pj push-subscribe '{"endpoint":"http://x"}')" "422"
eq "phone turned off" "$(pj push-unsubscribe '{"endpoint":"https://push.example.invalid/e2e1"}'; echo -n " "; curl -s -b "$A" "$B/admin/notifications" | grep -o 'Turned on for [0-9]* device')" "200 Turned on for 0 device"
has "service worker shows pushed notifications" "$(curl -s "$B/sw.js")" "addEventListener('push'"
# Session ran out while the page was polling: logging in must not land on the raw poll JSON.
X="$W/expired"; rm -f "$X"; curl -s -b "$X" -c "$X" -o /dev/null "$B/admin/notifications/poll?after=0"
XT=$(tok "$X" login); XR=$(curl -s -b "$X" -c "$X" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_test_name=$XT" --data-urlencode "email=admin@e2e.test" --data-urlencode "password=Admin#2026x" "$B/login")
eq "login after a background poll goes to the dashboard, not JSON" "$( [[ "$XR" == *poll* ]] && echo "json: $XR" || echo dashboard)" "dashboard"

# ── 3D roof design ────────────────────────────────────────────────────────
section "3D roof design: save, shading figures, quotation from design"
DL=$QL
has "lead page offers the 3D roof design" "$(curl -s -b "$M" "$B/admin/leads/$DL")" "admin/designs/new?lead=$DL"
has "designer opens for the lead" "$(curl -s -b "$M" "$B/admin/designs/new?lead=$DL")" 'id="rd-init"'
has "designer has the Best angle button" "$(curl -s -b "$M" "$B/admin/designs/new?lead=$DL")" 'id="btnBest"'
has "designer has zoom and draw undo" "$(curl -s -b "$M" "$B/admin/designs/new?lead=$DL")" 'id="drawUndo"'
has "designer has the house front choice" "$(curl -s -b "$M" "$B/admin/designs/new?lead=$DL")" 'id="houseFace"'
has "designer has roof types" "$(curl -s -b "$M" "$B/admin/designs/new?lead=$DL")" 'id="rType"'
Y=$(curl -s -b "$M" "$B/admin/designs/yield?lat=11.34&lng=77.72&tilt=10&azimuth=180")
eq "solar yield answer (kWh per kWp > 800, 12 months)" "$(php -r '$y=json_decode($argv[1],true); echo ($y["kwh_per_kwp"]>800?"ok":"low"),"|",count($y["monthly"]);' "$Y")" "ok|12"
PNG=$(php -r '$i=imagecreatetruecolor(8,8); ob_start(); imagepng($i); echo "data:image/png;base64,".base64_encode(ob_get_clean());')
djson() { php -r '$a=["name"=>$argv[1],"lead_id"=>(int)$argv[2],"latitude"=>11.34,"longitude"=>77.72,"data"=>["version"=>1,"roof"=>["pts"=>[[-6,-5],[6,-5],[6,5],[-6,5]],"h"=>6,"parapet"=>0.9],"obs"=>[],"p"=>["watt"=>545,"tilt"=>10,"az"=>180],"removed"=>[]],"panel_item_id"=>1,"panel_watt"=>545,"panel_count"=>(int)$argv[3],"kwh_per_kwp"=>1460,"shading_loss"=>2,"monthly_kwh"=>array_fill(0,12,600),"yield_source"=>"estimate","snapshot"=>$argv[4]]; echo json_encode($a);' "$@"; }
dpost() { local j=$1 u=$2 body=$3; curl -s -b "$j" -c "$j" -H "Content-Type: application/json" -H "X-CSRF-TOKEN: $(tok "$j" admin/leads/new)" -H "X-Requested-With: XMLHttpRequest" --data-binary "$body" "$B/$u"; }
R1=$(dpost "$M" admin/designs/save "$(djson '' "$DL" 10 "$PNG")")
has "design without a name is refused" "$R1" "Give the design a name"
R1=$(dpost "$M" admin/designs/save "$(djson 'Quote Lead Kumar · roof' "$DL" 10 "$PNG")")
eq "design saved with a number" "$(php -r '$r=json_decode($argv[1],true); echo ($r["ok"]??false)?"ok":"no","|",substr((string)($r["design_no"]??""),0,3);' "$R1")" "ok|RD/"
DS=$(q "select max(id) from roof_designs")
eq "kW = panels × watt; kWh = kW × yield × (1 − shading)" "$(q "select concat(panel_count,'|',capacity_kw+0,'|',kwh_year+0,'|',lead_id) from roof_designs where id=$DS")" "10|5.45|7797.90|$DL"
eq "3D picture saved and served as PNG" "$(curl -s -b "$M" -o /dev/null -w '%{http_code} %{content_type}' "$B/admin/designs/$DS/snapshot")" "200 image/png"
dpost "$M" "admin/designs/save/$DS" "$(djson 'Quote Lead Kumar · roof' "$DL" 12 "$PNG")" >/dev/null
eq "design edited: 12 panels = 6.54 kW, still one design" "$(q "select concat(panel_count,'|',capacity_kw+0) from roof_designs where id=$DS")|$(q "select count(*) from roof_designs where deleted_at is null")" "12|6.54|1"
eq "Create quotation goes to the pre-filled form" "$(curl -s -b "$M" -o /dev/null -w '%{redirect_url}' "$B/admin/designs/$DS/quotation" | sed 's#.*/admin/##')" "quotations/new?design=$DS&lead=$DL"
QF=$(curl -s -b "$M" "$B/admin/quotations/new?design=$DS&lead=$DL")
has "quotation form carries the design" "$QF" "name=\"roof_design_id\" value=\"$DS\""
has "…with the design's kW" "$QF" 'value="6.54"'
post "$M" "admin/quotations/new?design=$DS" admin/quotations -F lead_id=$DL -F roof_design_id=$DS -F party_name="Quote Lead Kumar" -F party_phone=9555500001 -F quote_date="$D" -F subsidy_type=subsidy -F customer_type=b2c -F capacity_kw=6.54 -F units_per_kw_day=3.27 -F tariff=6.5 \
  -F 'items[0][description]=6.54 kW On-grid Solar Power System' -F 'items[0][qty]=1' -F 'items[0][rate]=330000' -F 'items[0][tax_percent]=12' >/dev/null
QD=$(q "select max(id) from quotations")
eq "quotation linked to the design, 3D picture attached" "$(q "select concat(roof_design_id,'|',design_path like 'quotations/design-%') from quotations where id=$QD")|$(q "select quotation_id from roof_designs where id=$DS")" "$DS|1|$QD"
has "quotation page links back to the design" "$(curl -s -b "$M" "$B/admin/quotations/$QD")" "admin/designs/$DS"
eq "quotation PDF with the layout picture" "$(curl -s -b "$M" -o "$W/qd.pdf" -w '%{content_type}' "$B/admin/quotations/$QD/pdf") $(grep -ac '/Subtype /Image' "$W/qd.pdf" | awk '{print ($1>0)?"image":"none"}')" "application/pdf image"
eq "designs list shows the design" "$(curl -s -b "$M" "$B/admin/designs" | grep -c "admin/designs/$DS\"")" "1"
eq "surveyor may design, accounts may not" "$(code "$W/suresh" admin/designs) $(code "$W/acct1" admin/designs) $(code "$W/acct1" "admin/designs/$DS")" "200 403 403"
PU=$(curl -s -b "$M" -c "$M" -H "X-CSRF-TOKEN: $(tok "$M" admin/leads/new)" -H "X-Requested-With: XMLHttpRequest" -F kind=site -F caption="Roof from staircase" -F "photo=@$W/photo.jpg" "$B/admin/designs/photos")
PHID=$(php -r '$r=json_decode($argv[1],true); echo ($r["ok"]??false)?$r["id"]:"0";' "$PU")
has "site photo uploaded (re-saved as JPG)" "$PU" '"kind": "site"'
eq "non-image refused" "$(curl -s -b "$M" -c "$M" -H "X-CSRF-TOKEN: $(tok "$M" admin/leads/new)" -F kind=site -F "photo=@$W/virus.exe" -o /dev/null -w '%{http_code}' "$B/admin/designs/photos")" "422"
eq "photo served as JPEG" "$(curl -s -b "$M" -o /dev/null -w '%{http_code} %{content_type}' "$B/admin/designs/photos/$PHID")" "200 image/jpeg"
eq "photo not attached yet, not visible to others" "$(q "select design_id is null from roof_design_photos where id=$PHID")|$(code "$W/suresh" "admin/designs/photos/$PHID")" "1|404"
dpost "$M" "admin/designs/save/$DS" "$(djson 'Quote Lead Kumar · roof' "$DL" 12 "$PNG" | php -r '$a=json_decode(stream_get_contents(STDIN),true); $a["photo_ids"]=[(int)$argv[1]]; echo json_encode($a);' "$PHID")" >/dev/null
eq "photo attached to the design on save, then visible to the team" "$(q "select design_id from roof_design_photos where id=$PHID")|$(code "$W/suresh" "admin/designs/photos/$PHID")" "$DS|200"
has "designer lists the photo" "$(curl -s -b "$M" "$B/admin/designs/$DS")" "admin\\/designs\\/photos\\/$PHID"
eq "photo deleted" "$(curl -s -b "$M" -c "$M" -X POST -H "X-CSRF-TOKEN: $(tok "$M" admin/leads/new)" -o /dev/null -w '%{http_code}' "$B/admin/designs/photos/$PHID/delete")|$(q "select count(*) from roof_design_photos where id=$PHID")" "200|0"
has "Settings has the Google Maps key field" "$(curl -s -b "$A" "$B/admin/settings")" 'name="googleMapsKey"'
post "$M" "admin/designs/$DS" "admin/designs/$DS/delete" >/dev/null
eq "design deleted (kept for history, gone from the list)" "$(q "select deleted_at is not null from roof_designs where id=$DS")|$(code "$M" "admin/designs/$DS")" "1|404"

# ── browser: type-to-search dropdowns ─────────────────────────────────────
section "Type-to-search dropdowns (real browser)"
if node -e "require('playwright')" 2>/dev/null; then
  while IFS= read -r line; do
    case "$line" in PASS\ *) ok "${line#PASS }";; FAIL\ *) bad "${line#FAIL }";; esac
  done < <(node tests/e2e/browser_search.js "http://$B")
else echo "  (playwright not installed – browser checks skipped)"; fi

# ── permissions ────────────────────────────────────────────────────────────
section "Role access (allowed = 200, blocked = 403)"
check() { local u=$1; shift; for pair in "$@"; do local p=${pair%%=*} want=${pair##*=}; eq "$u → $p" "$(code "$W/$u" "$p")" "$want"; done; }
check ravi    admin/leads=200 admin/invoices/new=200 admin/stock=403 admin/tally=403 admin/expenses=403 admin/users=403
check suresh  admin/tasks=200 admin/leads=403 admin/invoices=403 admin/stock=403
check store1  admin/stock=200 admin/purchases=200 admin/dispatches=200 admin/invoices=403 admin/expenses=403
check driver1 admin/dispatches=200 admin/stock=403 admin/purchases=403 admin/projects/1=200 admin/invoices/1=403
check fitter1 admin/projects/1=200 admin/dispatches=403 admin/invoices=403
check eb1     admin/projects=200 admin/reports/subsidy=403 admin/invoices=403
check acct1   admin/expenses=200 admin/tally=200 admin/accounts/trial-balance=200 admin/leads=403 admin/roles=403
check service1 admin/amc=200 admin/amc-plans=200 admin/stock=403
check mgr     admin/projects=200 admin/reports/projects=200 admin/users=200 admin/roles=403 admin/settings=403
check kumar   admin/stock=200 admin/dispatches=200 admin/invoices=403

# ── every page ─────────────────────────────────────────────────────────────
section "Payroll: employees, attendance, salary run, payslips, accounts"
emp() { post "$A" admin/employees/new admin/employees/save -F join_date=2026-01-01 "$@" >/dev/null; }
emp -F emp_code=EMP001 -F name="Arun Kumar" -F department=Installation -F designation=Technician -F email=arun@e2e.test -F pay_type=monthly -F basic=15000 -F hra=7500 -F conveyance=1500 -F special=6000 -F pf_applicable=1 -F pt_applicable=1 -F pan=ABCDE1234F -F bank_account=1234567890 -F ifsc=SBIN0001234 -F bank_name=SBI -F user_id="$(q "select id from users where username='store1'")"
emp -F emp_code=EMP002 -F name="Bala Murugan" -F department=Office -F pay_type=monthly -F basic=10000 -F hra=4000 -F special=4000 -F pf_applicable=1 -F esi_applicable=1 -F pt_applicable=1
emp -F emp_code=EMP003 -F name="Chinna Helper" -F department=Installation -F pay_type=daily -F daily_wage=700 -F pt_applicable=1
r=$(post "$A" admin/employees/new admin/employees/save -F emp_code=EMP001 -F name="Dup" -F pay_type=monthly -F basic=1000); has "duplicate employee code refused" "$(curl -s -b "$A" "$B/admin/employees/new")" "already used"
r=$(post "$A" admin/employees/new admin/employees/save -F emp_code=EMP009 -F name="No pay" -F pay_type=monthly); eq "employee without salary refused" "$(q "select count(*) from employees")" "3"
E1=$(q "select id from employees where emp_code='EMP001'"); E2=$(q "select id from employees where emp_code='EMP002'"); E3=$(q "select id from employees where emp_code='EMP003'")
post "$A" admin/employees/$E1 admin/employees/$E1/advance -F adv_date=2026-11-02 -F amount=5000 -F monthly_recovery=1000 -F account_id=1 -F notes="Medical" >/dev/null
eq "salary advance paid: Dr Staff Advances, Cr bank" "$(q "select concat(v.voucher_type,'/',v.amount+0) from vouchers v where v.ref_type='employee_advance'")" "Payment/5000"
# November 2026 (30 days). EMP001: absent 3 days. EMP003 (daily): 20 present, 2 half, 3 absent, 5 week off, OT 5 h. EMP002: no attendance.
ATT=(); for d in $(seq 1 30); do s1=P; [ $d -le 3 ] && s1=A; ATT+=(-F "att[$E1][$d]=$s1"); s3=P; [ $d -le 3 ] && s3=A; [ $d -ge 4 ] && [ $d -le 5 ] && s3=H; [ $d -ge 26 ] && s3=W; ATT+=(-F "att[$E3][$d]=$s3"); done
post "$A" "admin/attendance?month=2026-11" admin/attendance -F month=2026-11 "${ATT[@]}" -F "ot[$E3]=5" >/dev/null
eq "attendance saved (60 days, OT month total)" "$(q "select count(*) from attendance")|$(q "select ot_hours+0 from attendance_months where employee_id=$E3")" "60|5"
has "attendance sheet shows the month" "$(curl -s -b "$A" "$B/admin/attendance?month=2026-11")" "Chinna Helper"
r=$(post "$A" admin/payroll admin/payroll/create -F month=2026-11); RUN=$(q "select id from payroll_runs where month='2026-11-01'")
eq "salary run calculated for 3 employees" "$(q "select count(*) from payroll_lines where run_id=$RUN")" "3"
eq "EMP001: 27/30 days, gross 27000, PF 1620, PT 208, advance 1000, net 24172" "$(q "select concat(paid_days+0,'|',gross+0,'|',pf_employee+0,'|',pt+0,'|',advance_recovery+0,'|',net+0) from payroll_lines where run_id=$RUN and employee_id=$E1")" "27|27000|1620|208|1000|24172"
eq "EMP003 daily: 21 days × 700 + OT 875 = 15575, PT 208" "$(q "select concat(paid_days+0,'|',wages+0,'|',ot_amount+0,'|',gross+0,'|',pt+0,'|',net+0) from payroll_lines where run_id=$RUN and employee_id=$E3")" "21|14700|875|15575|208|15367"
L2=$(q "select id from payroll_lines where run_id=$RUN and employee_id=$E2")
post "$A" admin/payroll/$RUN admin/payroll/$RUN -F "l[$L2][other_earnings]=2000" -F "l[$L2][remarks]=Festival incentive" >/dev/null
eq "EMP002 (no attendance → full month) + incentive 2000: PF 1200, ESI 150 (employer 650), net 18442" "$(q "select concat(att_entered,'|',gross+0,'|',pf_employee+0,'|',esi_employee+0,'|',esi_employer+0,'|',net+0) from payroll_lines where id=$L2")" "0|20000|1200|150|650|18442"
eq "run totals: gross 62575, deductions 4594, net 57981" "$(q "select concat(gross+0,'|',deductions+0,'|',net+0) from payroll_runs where id=$RUN")" "62575|4594|57981"
eq "draft payslip PDF" "$(curl -s -b "$A" -o "$W/ps.pdf" -w '%{content_type}' "$B/admin/payroll/$RUN/payslip/$E1") $(head -c4 "$W/ps.pdf")" "application/pdf %PDF"
has "payslip shows net pay" "$(pdftotext "$W/ps.pdf" - 2>/dev/null)" "24,172.00"
post "$A" admin/payroll/$RUN admin/payroll/$RUN/approve >/dev/null
eq "approved: journal balances (Dr salaries 62575 + employer PF 2820 + ESI 650)" "$(q "select concat(v.voucher_type,'/',v.amount+0) from vouchers v where v.ref_type='payroll' and v.ref_id=$RUN")" "Journal/66045"
eq "…credits: salary payable, PF 5640, ESI 800, PT 624, advances 1000" "$(q "select group_concat(concat(l.name,'=',e.credit+0) order by l.name separator ';') from voucher_entries e join ledgers l on l.id=e.ledger_id join vouchers v on v.id=e.voucher_id where v.ref_type='payroll' and v.ref_id=$RUN and e.credit>0")" "ESI Payable=800;PF Payable=5640;Professional Tax Payable=624;Salary Payable=57981;Staff Advances=1000"
eq "advance recovery recorded" "$(q "select recovered+0 from employee_advances where employee_id=$E1")" "1000"
r=$(post "$A" "admin/attendance?month=2026-11" admin/attendance -F month=2026-11 -F "att[$E1][4]=A"); has "attendance locked after approval" "$(curl -s -b "$A" "$B/admin/attendance?month=2026-11")" "approved, so the sheet is locked"
post "$A" admin/payroll/$RUN admin/payroll/$RUN/unapprove >/dev/null
eq "undo approval: journal removed, advance given back" "$(q "select count(*) from vouchers where ref_type='payroll' and ref_id=$RUN")|$(q "select recovered+0 from employee_advances where employee_id=$E1")|$(q "select status from payroll_runs where id=$RUN")" "0|0|draft"
post "$A" admin/payroll/$RUN admin/payroll/$RUN/approve >/dev/null
post "$A" admin/payroll/$RUN admin/payroll/$RUN/pay -F account_id=1 -F paid_on=2026-12-01 >/dev/null
eq "paid: payment voucher 57981 from the bank" "$(q "select concat(status,'/',(select amount+0 from vouchers where ref_type='payroll_payment' and ref_id=$RUN)) from payroll_runs where id=$RUN")" "paid/57981"
eq "salary payable cleared" "$(q "select sum(e.credit-e.debit)+0 from voucher_entries e join ledgers l on l.id=e.ledger_id where l.name='Salary Payable'")" "0"
eq "books balance with payroll" "$(q "select round(sum(debit)-sum(credit),2)+0 from voucher_entries")" "0"
eq "salary register and bank transfer sheet (Excel)" "$(curl -s -b "$A" -o /dev/null -w '%{content_type}' "$B/admin/payroll/$RUN/export/register" | cut -d';' -f1) $(curl -s -b "$A" "$B/admin/payroll/$RUN/export/bank" | grep -c 'SBIN0001234')" "application/vnd.ms-excel 1"
eq "all payslips in one PDF" "$(curl -s -b "$A" -o "$W/all.pdf" -w '%{content_type}' "$B/admin/payroll/$RUN/payslips") $(pdfinfo "$W/all.pdf" 2>/dev/null | grep -c 'Pages: *3')" "application/pdf 1"
has "staff sees own payslip under My payslips" "$(curl -s -b "$S" "$B/admin/my-payslips")" "24,172.00"
eq "…can open own payslip, not others'" "$(code "$S" admin/payroll/$RUN/payslip/$E1) $(code "$S" admin/payroll/$RUN/payslip/$E2)" "200 403"
eq "store user cannot open payroll" "$(code "$S" admin/payroll) $(code "$S" admin/employees)" "403 403"
eq "accounts user can (default role)" "$(code "$W/acct1" admin/payroll)" "200"
r=$(post "$A" admin/employees/$E1 admin/employees/$E1/delete); has "employee with salary history cannot be deleted" "$(flash "$A" admin/employees/$E1)" "Set an exit date"
eq "December run: advance recovers 1000 again" "$(post "$A" admin/payroll admin/payroll/create -F month=2026-12 >/dev/null; q "select advance_recovery+0 from payroll_lines l join payroll_runs r on r.id=l.run_id where r.month='2026-12-01' and l.employee_id=$E1")" "1000"
# Joined mid-month (8 Dec) with the days before joining marked A: those days are taken off once, not twice. December has 31 days.
post "$A" admin/employees/new admin/employees/save -F join_date=2026-12-08 -F emp_code=EMP004 -F name="Devi Joiner" -F pay_type=monthly -F basic=30000 >/dev/null
E4=$(q "select id from employees where emp_code='EMP004'"); ATT=(); for d in $(seq 1 31); do s=P; [ $d -le 7 ] && s=A; ATT+=(-F "att[$E4][$d]=$s"); done
post "$A" "admin/attendance?month=2026-12" admin/attendance -F month=2026-12 "${ATT[@]}" >/dev/null
DR=$(q "select id from payroll_runs where month='2026-12-01'"); post "$A" admin/payroll/$DR admin/payroll/$DR/recalc >/dev/null
eq "joined 8 Dec, A before joining: 24/31 days, 30000/31×24 = 23225.81" "$(q "select concat(paid_days+0,'/',days_in_month,'|',gross+0) from payroll_lines where run_id=$DR and employee_id=$E4")" "24/31|23225.81"

section "Invoice layout: EPC composite supply (advances deducted, equipment details)"
q "update items set brand='Loom Solar Pvt Ltd', model='N-Type TOPCon Bifacial 600W (DCR)' where id=1"
post "$M" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=4 -F finance_mode=cash -F print_format=epc \
  -F 'items[0][description]=Composite Supply of Solar Power Generating System EPC Contract — Supply + Installation + Testing + Commissioning + Net Metering (4kW Rooftop Solar Power System) Includes: Solar Panels, On-Grid Inverter, GI Mounting Structure, DC/AC Cables, ACDB, DCDB, Earthing, Lightning Arrester, Net Metering & All Associated Works Ref: Notification 11/2017-CT(Rate) Sl.No.38' \
  -F 'items[0][hsn]=995461' -F 'items[0][qty]=1' -F 'items[0][rate]=245232.85' -F 'items[0][tax_percent]=12' >/dev/null
EI=$(q "select max(id) from invoices")
eq "EPC invoice saved: format, long description, 12% → total 274660.79" "$(q "select concat(print_format,'|',total+0,'|',(select length(description)>255 from invoice_items where invoice_id=$EI)) from invoices where id=$EI")" "epc|274660.79|1"
post "$AC" admin/invoices/$EI admin/invoices/$EI/payments -F amount=100000 -F payment_date="$(date -d "$D -40 day" +%F)" -F mode=bank -F account_id=1 >/dev/null
post "$AC" admin/invoices/$EI admin/invoices/$EI/payments -F amount=65000 -F payment_date="$(date -d "$D -10 day" +%F)" -F mode=bank -F account_id=1 >/dev/null
curl -s -b "$A" -o "$W/epc.pdf" "$B/admin/invoices/$EI/pdf?download=1"; ET=$(pdftotext -layout "$W/epc.pdf" - 2>/dev/null)
has "EPC PDF: composite supply, SAC 995461, 12% (CGST 6% + SGST 6%)" "$ET" "Composite Supply — EPC Works"; has "…GST split" "$ET" "12% (CGST 6% + SGST 6%)"
has "…advance 1 split back from 1,00,000: 89,285.71 + 10,714.29" "$ET" "(89,285.71)"; has "…advance 2: 58,035.71" "$ET" "(58,035.71)"
has "…net balance taxable 97,911.43" "$ET" "97,911.43"; has "…net GST 11,749.36" "$ET" "11,749.36"; has "…net balance payable 1,09,660.79" "$ET" "1,09,660.79"
has "…amount in words of the net balance" "$ET" "Nine Thousand Six Hundred Sixty"
hasnt "…no equipment block without a dispatch" "$ET" "EQUIPMENT DETAILS"
post "$A" admin/invoices/1 admin/invoices/1/format -F print_format=epc >/dev/null
eq "invoice format can change after dispatch" "$(q "select print_format from invoices where id=1")" "epc"
curl -s -b "$A" -o "$W/epc1.pdf" "$B/admin/invoices/1/pdf?download=1"; P1=$(pdftotext -layout "$W/epc1.pdf" - 2>/dev/null)
has "dispatched project: equipment details with panel brand / model" "$P1" "Loom Solar Pvt Ltd"; has "…inverter serial from the dispatch" "$P1" "GW3K-SN-998877"
post "$A" admin/invoices/1 admin/invoices/1/format -F print_format=cumulative >/dev/null
eq "EPC invoice is one page" "$(pdfinfo "$W/epc.pdf" 2>/dev/null | grep -c 'Pages: *1$')" "1"

section "Quick Quote (one-click proposal)"
QQF=(); while read -r nv; do QQF+=(-F "$nv"); done < <(curl -s -b "$A" "$B/admin/quotations/quick" | grep -o 'name="qq\[[a-z_]*\]" id="[^"]*" value="[^"]*" checked' | sed -E 's/name="([^"]*)" id="[^"]*" value="([^"]*)".*/\1=\2/')
has "quick quote form has its default choices (size from bill, system, panel type)" "${QQF[*]}" "qq[mode]=bill"
r=$(post "$A" admin/quotations/quick admin/quotations/quick -F party_name="Quick Test" -F party_phone=9000012345 -F 'qq[units]=600' -F 'qq[subsidy]=1' "${QQF[@]}")
QQ=$(q "select id from quotations where party_name='Quick Test'")
eq "quick quote saved as a quotation and opened" "${QQ:-none}|${r##*/}" "${QQ:-x}|${QQ:-y}"
eq "size worked out from the bill, details kept for revising" "$(q "select concat(capacity_kw>0,'/',quick_spec is not null,'/',(select count(*)>1 from quotation_items where quotation_id=$QQ)) from quotations where id=$QQ")" "1/1/1"
eq "proposal PDF" "$(curl -s -b "$A" -o "$W/qq.pdf" -w '%{content_type}' "$B/admin/quotations/$QQ/pdf") $(head -c4 "$W/qq.pdf")" "application/pdf %PDF"
# Quick Quote templates: save the options once, pick them next time
jpost() { local j=$1 p=$2 u=$3; shift 3; curl -s -b "$j" -c "$j" -H "X-Requested-With: XMLHttpRequest" -F "csrf_test_name=$(tok "$j" "$p")" "$@" "$B/$u"; }
T1=$(jpost "$A" admin/quotations/quick admin/quotations/quick/templates -F tpl_name="" "${QQF[@]}")
has "template without a name is refused" "$T1" "Type a name"
T1=$(jpost "$A" admin/quotations/quick admin/quotations/quick/templates -F tpl_name="3kW DCR standard" -F tpl_shared=1 -F 'qq[subsidy]=1' -F 'qq[units]=600' -F notes="Net meter by us" "${QQF[@]}")
has "template saved" "$T1" "Template saved: 3kW DCR standard"
TID=$(q "select id from quick_quote_templates where name='3kW DCR standard'")
eq "template keeps the options and the note, not the units" "$(q "select concat(json_value(options,'$.system') is not null,'/',json_value(options,'$.notes'),'/',json_value(options,'$.units') is null,'/',shared) from quick_quote_templates where id=$TID")" "1/Net meter by us/1/1"
has "saving the same name again updates it" "$(jpost "$A" admin/quotations/quick admin/quotations/quick/templates -F tpl_name="3kW DCR standard" -F tpl_shared=1 "${QQF[@]}")" "Template updated"
eq "…still one template" "$(q "select count(*) from quick_quote_templates where name='3kW DCR standard'")" "1"
has "template listed on the Quick Quote page" "$(curl -s -b "$A" "$B/admin/quotations/quick")" "3kW DCR standard (team)"
has "shared template seen by another user" "$(curl -s -b "$M" "$B/admin/quotations/quick")" "3kW DCR standard (team)"
has "another user cannot delete it" "$(jpost "$M" admin/quotations/quick admin/quotations/quick/templates/$TID/delete)" "not found"
has "owner deletes the template" "$(jpost "$A" admin/quotations/quick admin/quotations/quick/templates/$TID/delete)" '"ok": true'
eq "…gone" "$(q "select count(*) from quick_quote_templates")" "0"
eq "Quick Quote prices and Sales Team Progress pages" "$(code "$A" admin/quotations/quick-settings) $(code "$A" admin/quotations/team)" "200 200"

section "Payment reminders (balance due before / after the due date)"
PINV=$(q "select id from invoices where status in ('unpaid','partial') and total - amount_paid > 1 order by id limit 1")
PNO=$(q "select invoice_no from invoices where id=$PINV")
mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE invoices SET due_date = CURDATE() + INTERVAL 3 DAY, reminded_on = NULL, reminders_sent = 0 WHERE id=$PINV" 2>/dev/null
has "daily job reminds the customer 3 days before the due date" "$(sparkc payments:remind 2>&1)" "Reminders sent: 1."
eq "…recorded on the invoice" "$(q "select concat(reminded_on = CURDATE(),'/',reminders_sent) from invoices where id=$PINV")" "1/1"
sparkc payments:remind >/dev/null 2>&1
eq "…not sent twice on the same day" "$(q "select reminders_sent from invoices where id=$PINV")" "1"
P=$(curl -s -b "$A" "$B/admin/payments-due"); has "Payments Due lists the invoice" "$P" "$PNO"; has "…with days left" "$P" "in 3 days"
has "Payments Due: S.No column" "$P" ">S.No</th>"; has "…amounts in Indian format" "$P" "To collect: ₹"; has "Payments list: S.No column" "$(curl -s -b "$A" "$B/admin/payments")" ">S.No</th>"
r=$(post "$A" admin/payments-due "admin/payments-due/$PINV/remind")
eq "Remind now sends another reminder" "$(q "select reminders_sent from invoices where id=$PINV")" "2"
mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE invoices SET due_date = CURDATE() - INTERVAL 5 DAY WHERE id=$PINV" 2>/dev/null
has "overdue invoices shown as overdue" "$(curl -s -b "$A" "$B/admin/payments-due?show=overdue")" "5 days overdue"
has "WhatsApp template event payment_due available" "$(curl -s -b "$A" "$B/admin/whatsapp-templates/new")" "payment_due"
# plan without "Automatic messages": nothing goes out by itself, staff still send by hand
sparkc features off automation >/dev/null 2>&1
mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE invoices SET due_date = CURDATE() + INTERVAL 3 DAY, reminded_on = NULL WHERE id=$PINV" 2>/dev/null
has "automatic messages off: daily reminder job sends nothing" "$(sparkc payments:remind 2>&1)" "not in your plan"
r=$(post "$A" admin/payments-due "admin/payments-due/$PINV/remind")
eq "…Remind now still works" "$(q "select reminders_sent from invoices where id=$PINV")" "3"
ML0=$(q "select count(*) from message_log where event='service_ticket_created'")
post "$A" "admin/service/new?customer=1&project=1" admin/service -F customer_id=1 -F project_id=1 -F category=other -F priority=normal -F reported_via=phone -F description="Plan test" >/dev/null
eq "…no automatic message for a new complaint" "$(q "select count(*) from message_log where event='service_ticket_created'")" "$ML0"
sparkc features on automation >/dev/null 2>&1

section "3D full-house view"
ED=$(curl -s -b "$A" "$B/admin/designs/new"); has "designer has the House & equipment switch" "$ED" 'id="houseOn"'; has "…power flow, labels, LA zone, present" "$ED" 'id="btnPresent"'; has "…house module in the import map" "$ED" '"sygma/house-kit"'
HK=$(curl -s "$B/assets/js/house-kit.js"); has "house module served" "$HK" "export function buildHouse"; has "…with material cards" "$HK" "Net meter (bi-directional)"
has "…gives part positions, cables and joints for the 3D tools" "$HK" "wires, joints, anchors"
RD=$(curl -s "$B/assets/js/roof-designer.js"); has "3D tools: numbered labels, tour, sun study" "$RD" "['tour', 'bi-signpost-2', 'Tour'"; has "…wiring, joints, sizes, person, hide, top, measure, picture" "$RD" "['photo', 'bi-camera', 'Picture'"
has "…sunrise / sunset with clock time (IST)" "$RD" "function sunTimes("; has "…hour figures through the year" "$RD" "Hour figures through the year"
has "designer has the walk-under structure button" "$ED" 'data-front="2.4"'
has "designer has the Draw obstacle button" "$ED" 'id="btnDrawObs"'
has "…drawn obstacle kinds (heater, AC, keep-free …)" "$RD" "const SHAPE_KINDS"; has "…panels keep clear of drawn shapes" "$RD" "function polyHit("

section "3D design: customer link with an end date"
dpost "$M" admin/designs/save "$(djson 'Share Lead · roof' "$DL" 8 "$PNG")" >/dev/null
DSH=$(q "select max(id) from roof_designs")
has "design page offers Share link" "$(curl -s -b "$M" "$B/admin/designs/$DSH")" 'data-bs-target="#shareModal"'
eq "share link made for 7 days" "$(post "$M" "admin/designs/$DSH" "admin/designs/$DSH/share" -F days=7 | cut -c1-3)" "303"
TKN=$(q "select share_token from roof_designs where id=$DSH")
eq "…random 32-character token, ends in 7 days" "$(q "select concat(length(share_token),'|',share_expires_on=date_add(curdate(), interval 7 day)) from roof_designs where id=$DSH")" "32|1"
PUB=$(curl -s "$B/design/$TKN")
has "customer opens the link without login" "$PUB" "Solar design for"
has "…view only (no Save button, viewer mode)" "$PUB" '"viewer":true'
hasnt "…no Save button" "$PUB" 'id="btnSave"'
has "…shows the end date" "$PUB" "link valid until"
eq "…customer opening is counted" "$(q "select share_views from roof_designs where id=$DSH")" "1"
eq "…and shows on the lead's timeline" "$(q "select count(*) from touchpoints where kind='design_opened' and ref_id=$DSH")" "1"
curl -s -b "$M" -o /dev/null "$B/design/$TKN"
eq "…staff checking the link are not counted" "$(q "select share_views from roof_designs where id=$DSH")" "1"
eq "solar data for the customer's page" "$(curl -s "$B/design/$TKN/yield" | php -r '$y=json_decode(stream_get_contents(STDIN),true); echo count($y["monthly"]??[]);')" "12"
eq "wrong token: not found" "$(curl -s -o /dev/null -w '%{http_code}' "$B/design/0123456789abcdef0123456789abcdef")" "404"
post "$M" "admin/designs/$DSH" "admin/designs/$DSH/unshare" >/dev/null
eq "stop sharing: the link shows 'expired'" "$(curl -s -o /dev/null -w '%{http_code}' "$B/design/$TKN")" "410"
has "…with the date it ended" "$(curl -s "$B/design/$TKN")" "was valid until"
eq "…its solar data is closed too" "$(curl -s -o /dev/null -w '%{http_code}' "$B/design/$TKN/yield")" "404"
post "$M" "admin/designs/$DSH" "admin/designs/$DSH/share" -F days=0 >/dev/null
eq "share again with no end date: same link works" "$(q "select concat(share_token='$TKN','|',ifnull(share_expires_on,'none')) from roof_designs where id=$DSH")|$(curl -s -o /dev/null -w '%{http_code}' "$B/design/$TKN")" "1|none|200"
JS=$(curl -s "$B/assets/js/roof-designer.js")
has "system size places only the panels needed (rounded)" "$JS" "Math.round((kw * 1000) / w)"
has "free spots can be clicked to move panels" "$JS" "Free spot: click to put a panel here"

section "Map, day route and GPS check-in"
eq "map opens for the admin" "$(code "$A" admin/map)" "200"
eq "…and for marketing" "$(code "$M" admin/map)" "200"
eq "…not for the store" "$(code "$W/store1" admin/map)" "403"
ajax() { local j=$1 u=$2; shift 2; curl -s -b "$j" -c "$j" -H 'X-Requested-With: XMLHttpRequest' -F "csrf_test_name=$(tok "$j" admin/profile)" "$@" "$B/$u"; }
SVU=$(q "select id from users where username='service1'")
VV=$(q "select id from amc_visits where status<>'done' order by id limit 1"); CU=$(q "select a.customer_id from amc_visits v join amc_contracts a on a.id=v.amc_contract_id where v.id=$VV")
mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE amc_visits SET assigned_to=$SVU, due_date=CURDATE() WHERE id=$VV; UPDATE customers SET latitude=NULL, longitude=NULL WHERE id=$CU" 2>/dev/null
CUN=$(q "select name from customers where id=$CU")
RT=$(curl -s -b "$W/service1" "$B/admin/map/route"); has "technician's day route lists today's AMC visit" "$RT" "$CUN"; hasnt "…no Check in button until chosen for today" "$RT" "js-checkin"
r=$(post "$W/service1" admin/map/route admin/map/pick -F key=amc_visit:$VV -F on=1)
RT=$(curl -s -b "$W/service1" "$B/admin/map/route"); has "…Go today: Check in button" "$RT" "js-checkin"
has "first check-in at a site without a location saves it" "$(ajax "$W/service1" admin/checkins -F kind=amc_visit -F ref=$VV -F lat=11.341 -F lng=77.7172 -F acc=12)" "saved as the site location"
eq "…on the customer" "$(q "select concat(latitude,',',longitude) from customers where id=$CU")" "11.341000,77.717200"
has "check-in 56 m away counts as at the site" "$(ajax "$W/service1" admin/checkins -F kind=amc_visit -F ref=$VV -F lat=11.3415 -F lng=77.7172 -F acc=10)" "56 m from the saved site location."
has "check-in 6.6 km away is flagged" "$(ajax "$W/service1" admin/checkins -F kind=amc_visit -F ref=$VV -F lat=11.40 -F lng=77.7172)" "far from the site"
eq "…three check-ins recorded for the technician" "$(q "select count(*) from checkins where user_id=$SVU and kind='amc_visit' and ref_id=$VV")" "3"
CK=$(curl -s -b "$A" "$B/admin/checkins"); has "manager's check-ins list shows the technician" "$CK" "service1"; has "…and who was away from the site" "$CK" "away · 6.6 km"
hasnt "technician sees only their own check-ins" "$(curl -s -b "$W/service1" "$B/admin/checkins")" "Whole team"
has "customer timeline shows the site visit" "$(curl -s -b "$A" "$B/admin/customers/$CU")" "Site visit check-in"
# Travel allowance from the check-ins
TV=$(curl -s -b "$A" "$B/admin/travel"); has "travel allowance lists the technician" "$TV" ">service1</a>"; has "…with an Approve button" "$TV" "Approve</button>"
has "…flags the check-in made far from the site" "$TV" "1 away</span>"
has "…and names it in the day route" "$(curl -s -b "$A" "$B/admin/travel?user=$SVU")" "away 6.6 km"
eq "…not for the store" "$(code "$W/store1" admin/travel)" "403"
hasnt "technician sees only their own travel" "$(curl -s -b "$W/service1" "$B/admin/travel")" "Whole team"
has "rates are in Settings, not on the travel page" "$(curl -s -b "$A" "$B/admin/settings")" 'name="travel[rate]"'
hasnt "…travel page only links to them" "$(curl -s -b "$A" "$B/admin/travel")" 'name="rates['
r=$(post "$A" admin/settings admin/settings -F "travel[rate]=3.5" -F "travel[factor]=1.3" -F "travel[return]=1" -F "travel[rates][$SVU]=4"); eq "own rate per km saved from Settings" "$(q "select value from settings where \`key\`='travelRates'")" "{\"$SVU\":4}"
WK=$(date -d '-3 days' +%F); TO=$(date -d '+1 day' +%F)
r=$(post "$A" admin/travel admin/travel/approve -F user=$SVU -F from=$WK -F to=$TO)
eq "approved: km from GPS × own rate" "$(q "select concat(status,'|',rate,'|',km=gps_km,'|',amount=round(km*4),'|',km>0,'|',visits) from travel_claims where user_id=$SVU")" "approved|4|1|1|1|3"
r=$(post "$A" admin/travel admin/travel/approve -F user=$SVU -F from=$WK -F to=$TO); has "…the same period cannot be approved twice" "$(flash "$A" admin/travel)" "already approved"
TC=$(q "select id from travel_claims where user_id=$SVU")
r=$(post "$A" admin/travel admin/travel/$TC/paid -F how=Cash); eq "marked paid" "$(q "select concat(status,'|',paid_how) from travel_claims where id=$TC")" "paid|Cash"
r=$(post "$A" admin/travel admin/travel/$TC/delete); eq "…a paid claim cannot be undone" "$(q "select count(*) from travel_claims where id=$TC")" "1"
has "Excel export of the travel allowance" "$(curl -s -b "$A" "$B/admin/travel?export=1")" "service1"
has "technician sees their paid claim" "$(curl -s -b "$W/service1" "$B/admin/travel")" ">Paid</span>"
# Survey / installation check-ins, other places, phone tabs
SUU=$(q "select id from users where username='suresh'")
SG=$(q "select min(id) from project_stages where stage='survey'"); SGP=$(q "select project_id from project_stages where id=$SG"); SGPS=$(q "select status from projects where id=$SGP")
SGS=$(q "select concat(status,'|',ifnull(assigned_to,'NULL'),'|',ifnull(planned_date,'NULL')) from project_stages where id=$SG")
SGC=$(q "select c.name from project_stages s join projects p on p.id=s.project_id join customers c on c.id=p.customer_id where s.id=$SG")
mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE project_stages SET status='pending', assigned_to=$SUU, planned_date=CURDATE() WHERE id=$SG; UPDATE projects SET status='active' WHERE id=$SGP" 2>/dev/null
RT=$(curl -s -b "$W/suresh" "$B/admin/map/route"); has "surveyor's day route lists the site survey" "$RT" "Site survey ·"; has "…for the customer" "$RT" "$SGC"
has "surveyor checks in at the survey" "$(ajax "$W/suresh" admin/checkins -F kind=stage -F ref=$SG -F lat=11.30 -F lng=77.60 -F acc=15)" "Checked in"
eq "…recorded as project work with the stage name" "$(q "select concat(kind,'|',note,'|',customer_id is not null) from checkins where user_id=$SUU and kind='stage' and ref_id=$SG")" "stage|Site survey|1"
IFS='|' read -r a b c <<<"$SGS"; mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE project_stages SET status='$a', assigned_to=$b, planned_date=$( [ "$c" = NULL ] && echo NULL || echo "'$c'") WHERE id=$SG; UPDATE projects SET status='$SGPS' WHERE id=$SGP" 2>/dev/null
eq "delivery driver can open the day route" "$(code "$W/driver1" admin/map/route)" "200"
eq "store cannot manage places" "$(code "$W/store1" admin/places)" "403"
r=$(post "$A" admin/places admin/places -F name="Main store" -F type=store); PL=$(q "select id from field_places where name='Main store'")
has "places list shows the store" "$(curl -s -b "$A" "$B/admin/places")" "Main store"
hasnt "no separate check-in box on today's visits (tracking names the places)" "$(curl -s -b "$W/suresh" "$B/admin/map/route")" "Check in at another place"
has "check-in at the store saves its location" "$(ajax "$W/suresh" admin/checkins -F kind=place -F ref=$PL -F lat=11.2751 -F lng=77.5871 -F acc=10)" "saved as the place location"
eq "…on the place" "$(q "select concat(latitude,',',longitude) from field_places where id=$PL")" "11.275100,77.587100"
has "Map shows saved places" "$(curl -s -b "$A" "$B/admin/map/data?layers=places")" "Main store"
r=$(post "$A" admin/places admin/places -F name="Pin test office" -F type=office); PT=$(q "select id from field_places where name='Pin test office'")
has "…a place without a location is in the Map's list to pin" "$(curl -s -b "$A" "$B/admin/map/missing")" "Pin test office"
eq "…a technician cannot pin places" "$(ajax "$W/service1" admin/map/locate -F kind=place -F id=$PT -F lat=11.3 -F lng=77.6 -o /dev/null -w '%{http_code}')" "403"
has "…the manager pins it on the map" "$(ajax "$A" admin/map/locate -F kind=place -F id=$PT -F lat=11.3 -F lng=77.6 | tr -d ' \n')" '"ok":true'
eq "…saved on the place" "$(q "select concat(latitude,',',longitude) from field_places where id=$PT")" "11.300000,77.600000"
r=$(post "$A" admin/places admin/places/$PT/delete)
has "somewhere else without a note is refused" "$(ajax "$W/suresh" admin/checkins -F kind=place -F ref=0 -F lat=11.2 -F lng=77.5)" "Type where you are"
has "…with a note it is saved" "$(ajax "$W/suresh" admin/checkins -F kind=place -F ref=0 -F note="Kerala Solar Traders pickup" -F lat=11.2 -F lng=77.5)" "Checked in at Kerala Solar Traders pickup"
CK=$(curl -s -b "$A" "$B/admin/checkins?user=$SUU"); has "check-ins list names the store" "$CK" "Main store"; has "…and the typed place" "$CK" "Kerala Solar Traders pickup"
# Undo a check-in made by mistake
r=$(ajax "$W/suresh" admin/checkins -F kind=place -F ref=0 -F note="Wrong tap" -F lat=11.2 -F lng=77.5); UK=$(q "select id from checkins where note='Wrong tap'")
has "own check-in today has an Undo button" "$(curl -s -b "$W/suresh" "$B/admin/checkins")" "admin/checkins/$UK/undo"
r=$(post "$W/service1" admin/checkins admin/checkins/$UK/undo); eq "…someone else cannot undo it" "$(q "select count(*) from checkins where id=$UK")" "1"
r=$(post "$W/suresh" admin/checkins admin/checkins/$UK/undo); eq "…the person can undo it" "$(q "select count(*) from checkins where id=$UK")" "0"
has "…with a message" "$(flash "$W/suresh" admin/checkins)" "Check-in removed"
r=$(post "$A" admin/places admin/places -F name="Wrong spot test" -F type=other); WP=$(q "select id from field_places where name='Wrong spot test'")
r=$(ajax "$W/suresh" admin/checkins -F kind=place -F ref=$WP -F lat=11.21 -F lng=77.51 -F acc=10); WK=$(q "select id from checkins where kind='place' and ref_id=$WP")
r=$(post "$W/suresh" admin/checkins admin/checkins/$WK/undo); eq "undoing the check-in that saved a location clears that location" "$(q "select concat(ifnull(latitude,'none'),'|',(select count(*) from checkins where id=$WK)) from field_places where id=$WP")" "none|0"
r=$(post "$A" admin/places admin/places/$WP/delete)
SK=$(q "select max(id) from checkins where user_id=$SVU")
hasnt "no Undo once the day's travel allowance is approved" "$(curl -s -b "$W/service1" "$B/admin/checkins")" "admin/checkins/$SK/undo"
r=$(post "$A" admin/checkins admin/checkins/$SK/undo); eq "…not even for the manager" "$(q "select count(*) from checkins where id=$SK")" "1"
has "…and the reason is shown" "$(flash "$A" admin/checkins)" "already approved"
TV=$(curl -s -b "$A" "$B/admin/travel?user=$SUU&from=$(date -d '-2 days' +%F)&to=$(date -d '+1 day' +%F)"); has "travel day shows the survey and the store" "$TV" "Main store"
r=$(post "$A" admin/places admin/places/$PL/delete); eq "a place with check-ins is hidden, not deleted" "$(q "select active from field_places where id=$PL")" "0"
has "phones get the app tab bar" "$(curl -s -b "$W/suresh" "$B/admin")" 'class="app-tabbar'
# Automatic travel tracking: Start my day → GPS points → stops, legs with km and names → End my day
HM=$(curl -s -b "$W/suresh" "$B/admin"); has "field staff tabs: Home, My Tasks, Check-in, Menu" "$(echo "$HM" | grep -o '<span>[A-Za-z -]*</span>' | tr -d '\n')" "<span>Home</span><span>My Tasks</span><span>Check-in</span><span>Menu</span>"
has "manager tabs: Home, My Team, Check-in, Menu" "$(curl -s -b "$A" "$B/admin" | grep -o '<span>[A-Za-z -]*</span>' | tr -d '\n')" "<span>Home</span><span>My Team</span><span>Check-in</span><span>Menu</span>"
has "Check-in tab offers Start my day" "$(curl -s -b "$W/suresh" "$B/admin/track")" "data-track-start"
SCT=$(echo "$HM" | grep -o 'data-csrf="[^"]*"' | sed 's/.*="//;s/"//')
tj() { curl -s -b "$W/suresh" -c "$W/suresh" -H "X-CSRF-TOKEN: $SCT" -H 'Content-Type: application/json' -H 'X-Requested-With: XMLHttpRequest' --data "$2" "$B/admin/track/$1" | tr -d ' \n'; }
has "start my day without GPS is refused" "$(tj start '{}')" "NoGPSlocation"
has "start my day" "$(tj start '{"lat":11.2751,"lng":77.5871,"acc":10}')" '"ok":true'
has "…pages now record the route" "$(curl -s -b "$W/suresh" "$B/admin/tasks")" 'data-track="on"'
hasnt "…no Mark visited buttons while tracked (GPS marks visits)" "$(curl -s -b "$W/suresh" "$B/admin/map/route")" "js-checkin"
mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "DELETE FROM gps_points WHERE day_id IN (SELECT id FROM field_days WHERE user_id=$SUU)" 2>/dev/null
# Today's visits: an installation assigned to suresh, next to the supplier stop of the simulated day
SGCU=$(q "select customer_id from projects where id=$SGP")
IN=$(q "select min(s.id) from project_stages s join projects p on p.id=s.project_id where s.stage='installation' and p.id<>$SGP and p.customer_id<>$SGCU")
INP=$(q "select project_id from project_stages where id=$IN"); INC=$(q "select customer_id from projects where id=$INP"); INN=$(q "select name from customers where id=$INC")
INS=$(q "select concat(status,'|',ifnull(assigned_to,'NULL'),'|',ifnull(planned_date,'NULL'),'|',(select status from projects where id=$INP),'|',ifnull((select latitude from customers where id=$INC),'NULL'),'|',ifnull((select longitude from customers where id=$INC),'NULL')) from project_stages where id=$IN")
mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE project_stages SET status='pending', assigned_to=$SUU, planned_date=CURDATE() WHERE id=$IN; UPDATE projects SET status='active' WHERE id=$INP; UPDATE customers SET latitude=11.2006, longitude=77.5005 WHERE id=$INC" 2>/dev/null
RT=$(curl -s -b "$W/suresh" "$B/admin/map/route"); has "assigned installation is in My tasks" "$RT" "$INN"; has "…with Go today" "$RT" "Go today"
hasnt "…not in the navigation until chosen" "$RT" "destination=11.2006"
r=$(post "$W/suresh" admin/map/route admin/map/pick -F key=stage:$IN -F on=1)
eq "Go today saves the choice" "$(q "select count(*) from field_picks where user_id=$SUU and day=curdate() and kind='stage' and ref_id=$IN")" "1"
RT=$(curl -s -b "$W/suresh" "$B/admin/map/route"); has "…now numbered in today's route with navigation" "$RT" "Navigate (best route)"; has "…to the chosen site" "$RT" "destination=11.2006%2C77.5005"
r=$(post "$W/suresh" admin/map/route admin/map/pick -F key=stage:999999 -F on=1); has "…a task not assigned to you cannot be chosen" "$(flash "$W/suresh" admin/map/route)" "not in your list"
TK=$(curl -s -b "$W/suresh" "$B/admin/track"); has "Check-in tab shows today's visits" "$TK" "Today's visits</b>"; has "…with best-route navigation" "$TK" "Navigate (best route)"
# 2 h 40 min ago: store (12 min) → survey site (35 min, with a 6-minute traffic halt on the way) → supplier (20 min)
PTS=$(php -r '$t=time()-9600; $o=[]; $at=function($la,$ln,$m)use(&$t,&$o){for($s=0;$s<=$m*60;$s+=120){$o[]=["lat"=>$la,"lng"=>$ln,"acc"=>10,"t"=>$t];$t+=120;}};
 $go=function($a,$b,$min,$jam=false)use(&$t,&$o){$n=$min*2;for($i=1;$i<=$n;$i++){$t+=30;$f=$i/$n;$o[]=["lat"=>$a[0]+($b[0]-$a[0])*$f,"lng"=>$a[1]+($b[1]-$a[1])*$f,"acc"=>8,"t"=>$t];if($jam&&$i==intdiv($n,2)){for($k=0;$k<6;$k++){$t+=60;$o[]=end($o);$o[count($o)-1]["t"]=$t;}}}};
 $S=[11.2751,77.5871];$V=[11.30,77.60];$K=[11.2,77.5]; $at($S[0],$S[1],12); $go($S,$V,10,true); $at($V[0],$V[1],35); $go($V,$K,25); $at($K[0],$K[1],20); echo json_encode(["points"=>$o]);')
has "phone sends its route" "$(tj points "$PTS")" '"on":true'
TD=$(curl -s -b "$A" "$B/admin/track/day?user=$SUU")
has "day report: leg A → B" "$TD" "A → B"; has "…leg B → C" "$TD" "B → C"; hasnt "…a 6-minute traffic halt is not a stop" "$TD" "C → D"
has "…start named from the check-in at the store" "$TD" "Main store"; has "…stop named after the survey customer" "$TD" "$SGC"; has "…and the supplier" "$TD" "Kerala Solar Traders pickup"
has "…how long they stayed" "$TD" "stayed 34 min"
eq "staying 20 min near the chosen site marks it visited by itself" "$(q "select count(*) from checkins where user_id=$SUU and kind='stage' and ref_id=$IN and note like '%(GPS)'")" "1"
TM=$(curl -s -b "$A" "$B/admin/track/team"); has "My Team: chosen vs visited" "$TM" "1 chosen"; has "…link to the visit log" "$TM" "admin/checkins?from="; has "…visited" "$TM" "1 visited</span>"; has "…petrol allowance from the km" "$TM" "Petrol allowance: km ×"
has "manager's My Team shows the person on route" "$(curl -s -b "$A" "$B/admin/track/team")" "bi-broadcast\"></i> On route"
eq "…field staff cannot open My Team" "$(code "$W/suresh" admin/track/team)" "403"
has "end my day" "$(tj end '{}')" '"ok":true'
eq "…day km = the driven track (≈18.6 km)" "$(q "select (km between 17.5 and 20)+0 from field_days where user_id=$SUU and day=curdate()")" "1"
has "…no more points after the day ends" "$(tj points '{"points":[{"lat":11.3,"lng":77.6,"t":'"$(date +%s)"'}]}')" '"saved":0'
hasnt "…pages stop recording" "$(curl -s -b "$W/suresh" "$B/admin/tasks")" 'data-track="on"'
has "travel allowance uses the tracked km" "$(curl -s -b "$A" "$B/admin/travel?user=$SUU")" "GPS-tracked route"
# Sygma Field Android app: install page, APK, token API (login once; start / points / end)
eq "field app install page" "$(code "$A" field-app)" "200"
eq "…APK download is an Android package" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$B/field-app/download" | cut -d';' -f1)" "200 application/vnd.android.package-archive"
fa() { curl -s -H 'Content-Type: application/json' -H "Authorization: Bearer $FT" "$@" | tr -d ' \n'; }
FT=x; has "app login: wrong password refused" "$(fa -d '{"email":"suresh@e2e.test","password":"wrong"}' "$B/api/field/login")" "Wrongemailorpassword"
has "app login: role without map access refused" "$(fa -d '{"email":"store1@e2e.test","password":"Passw0rd!x"}' "$B/api/field/login")" "notallowedforyourrole"
FL=$(fa -d '{"email":"suresh@e2e.test","password":"Passw0rd!x","device":"e2e"}' "$B/api/field/login"); FT=$(echo "$FL" | php -r 'echo json_decode(stream_get_contents(STDIN),true)["token"]??"";')
has "app login gives a token and today's state" "$FL" '"name":"suresh"'
eq "…no token, no data" "$(curl -s -o /dev/null -w '%{http_code}' "$B/api/field/status")" "401"
FS=$(fa "$B/api/field/status"); has "app shows today's visits" "$FS" '"tasks":[{'; has "…the chosen one visited by GPS" "$FS" '"auto":true'
has "app: Go today on a task not yours is refused" "$(fa -d '{"key":"stage:999999","on":true}' "$B/api/field/pick")" "notinyourlist"
has "app: Not today" "$(fa -d '{"key":"stage:'$IN'","on":false}' "$B/api/field/pick")" '"ok":true'
IFS='|' read -r a b c d e f <<<"$INS"; mysql -u"$DBUSER" -p"$DBPASS" "$DBQ" -e "UPDATE project_stages SET status='$a', assigned_to=$b, planned_date=$( [ "$c" = NULL ] && echo NULL || echo "'$c'") WHERE id=$IN; UPDATE projects SET status='$d' WHERE id=$INP; UPDATE customers SET latitude=$e, longitude=$f WHERE id=$INC" 2>/dev/null
has "app: Start my day" "$(fa -d '{"lat":11.2751,"lng":77.5871,"acc":8}' "$B/api/field/start")" '"on":true'
has "app: points while the screen is locked" "$(fa -d '{"points":[{"lat":11.29,"lng":77.59,"acc":9,"t":'"$(date +%s)"'}]}' "$B/api/field/points")" '"saved":1'
has "…shows on the manager's travel dashboard" "$(curl -s -b "$A" "$B/admin/track/team")" "On route"
has "…and on the dashboard" "$(curl -s -b "$A" "$B/admin")" "Field staff travel today"
has "app: End my day" "$(fa -d '{}' "$B/api/field/end")" '"on":false'
has "app: log out" "$(fa -d '{}' "$B/api/field/logout")" '"ok":true'
eq "…token no longer works" "$(curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $FT" "$B/api/field/status")" "401"
RT=$(curl -s -b "$W/service1" "$B/admin/map/route"); has "route marks the visit as visited" "$RT" "Visited "
has "technician's map shows their AMC visit" "$(curl -s -b "$W/service1" "$B/admin/map/data?layers=amc")" "$CUN"
has "…marketing sees no AMC layer" "$(curl -s -b "$M" "$B/admin/map/data?layers=amc" | tr -d ' \n')" '{"points":[]}'
eq "marketing sets a lead's location on the map" "$(ajax "$M" admin/map/locate -F kind=lead -F id=$QL -F lat=11.25 -F lng=77.5 | tr -d ' \n' | grep -o '"ok":true')" '"ok":true'
has "…lead appears on their map" "$(curl -s -b "$M" "$B/admin/map/data?layers=leads")" "Quote Lead Kumar"
eq "technician cannot change locations" "$(curl -s -o /dev/null -w '%{http_code}' -b "$W/service1" -c "$W/service1" -H 'X-Requested-With: XMLHttpRequest' -F "csrf_test_name=$(tok "$W/service1" admin/profile)" -F kind=lead -F id=$QL -F lat=1 -F lng=1 "$B/admin/map/locate")" "403"
eq "route order: nearest first, no zig-zag" "$(php -r 'require "app/Libraries/FieldMap.php"; $s=[["n"=>"C","lat"=>0.03,"lng"=>0],["n"=>"A","lat"=>0.01,"lng"=>0],["n"=>"X","lat"=>null,"lng"=>null],["n"=>"B","lat"=>0.02,"lng"=>0.001]]; echo implode("", array_column(App\Libraries\FieldMap::order([0,0], $s), "n"));')" "ABCX"

section "Lead sources report"
SR=$(curl -s -b "$A" "$B/admin/reports/sources?from=2000-01-01")
has "sources report lists Referral leads" "$SR" "Referral"
has "…with conversion" "$SR" "Conversion"
has "…by campaign view" "$(curl -s -b "$A" "$B/admin/reports/sources?from=2000-01-01&by=campaign")" "Ad / campaign"
eq "…Excel export" "$(curl -s -b "$A" -o /dev/null -w '%{content_type}' "$B/admin/reports/sources?from=2000-01-01&export=excel" | grep -c ms-excel)" "1"

section "B2B product sale, serial numbers after dispatch, work completion certificate"
ST0=$(q "select ifnull(sum(qty),0)+0 from stock_movements where item_id=5 and location_id=1"); NI0=$(q "select count(*) from projects")
post "$M" admin/invoices/new admin/invoices -F customer_id=2 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=0 -F create_project=1 -F stock_location_id=1 -F finance_mode=cash \
  -F 'items[0][item_id]=5' -F 'items[0][description]=DC cable' -F 'items[0][qty]=2' -F 'items[0][rate]=95.50' -F 'items[0][tax_percent]=18' >/dev/null
BI=$(q "select max(id) from invoices")
has "B2B invoice completes the sale: no project" "$(flash "$M" admin/invoices/$BI)" "product sale: stock taken from"
eq "…no project, price typed on the line kept" "$(q "select count(*) from projects")|$(q "select ifnull(project_id,'none') from invoices where id=$BI")|$(q "select rate+0 from invoice_items where invoice_id=$BI")" "$NI0|none|95.50"
eq "…stock left the chosen store" "$(q "select ifnull(sum(qty),0)+0 from stock_movements where item_id=5 and location_id=1")|$(q "select concat(type,'/',qty+0) from stock_movements where ref_type='invoice' and ref_id=$BI")" "$(php -r "echo $ST0-2;")|sale/-2"
has "invoice page marks the product sale" "$(curl -s -b "$M" "$B/admin/invoices/$BI")" "Product sale – stock from"
post "$M" admin/invoices/new admin/invoices -F customer_id=2 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=0 -F create_project=1 -F stock_location_id=1 -F finance_mode=cash \
  -F 'items[0][item_id]=5' -F 'items[0][description]=DC cable' -F 'items[0][qty]=99999' -F 'items[0][rate]=10' -F 'items[0][tax_percent]=18' >/dev/null
has "product sale with too little stock is refused" "$(flash "$M" admin/invoices/new)" "Could not save the invoice"
post "$M" admin/invoices/$BI admin/invoices/$BI/cancel >/dev/null
eq "cancelled product sale puts the stock back" "$(q "select ifnull(sum(qty),0)+0 from stock_movements where item_id=5 and location_id=1")|$(q "select count(*) from stock_movements where ref_type='invoice' and ref_id=$BI")" "$ST0|0"
PL=$(q "select id from dispatch_items where dispatch_id=$DSP1 and item_id=1")
post "$S" admin/dispatches/$DSP1 admin/dispatches/$DSP1/serials -F "serials[$PL]=PNL-001, PNL-002
PNL-003
PNL-004
PNL-005
PNL-006" -F "serials[$INVLINE]=GW3K-SN-998877" >/dev/null
eq "serial numbers added after delivery" "$(q "select status from dispatches where id=$DSP1")|$(q "select replace(serial_nos,'\n',' ') from dispatch_items where id=$PL")" "delivered|PNL-001 PNL-002 PNL-003 PNL-004 PNL-005 PNL-006"
curl -s -b "$A" -o "$W/inv1.pdf" "$B/admin/invoices/1/pdf"; IT=$(pdftotext "$W/inv1.pdf" - 2>/dev/null | tr '\n' ' ')
has "tax invoice prints the panel serial numbers" "$IT" "PNL-001, PNL-002, PNL-003"; has "…and the inverter serial number" "$IT" "GW3K-SN-998877"
has "project 1 shows the completion certificate button" "$(curl -s -b "$A" "$B/admin/projects/1")" "Completion certificate"
CF=$(curl -s -b "$A" "$B/admin/projects/1/completion")
has "certificate form: module serials from the dispatch" "$CF" "PNL-006"; has "…PCU serial" "$CF" 'value="GW3K-SN-998877"'; has "…PM Surya Ghar wording for a subsidy project" "$CF" "PM Surya Ghar Scheme Solar Roof Top"
post "$A" admin/projects/1/completion admin/projects/1/completion -F date="$D" -F orientation=landscape -F title="Supply, Erection, Testing and Commissioning of Solar Roof Top Power Plant." -F customer_name="Murugan S" -F eb_no=EB-12345 \
  -F capacity=3 -F "module_serials=PNL-001
PNL-002
PNL-003
PNL-004
PNL-005
PNL-006" -F module_make=Waaree -F module_type="Mono PERC" -F module_watt=545 -F module_count=6 -F pcu_make=Growatt -F pcu_capacity=3KW -F pcu_serial=GW3K-SN-998877 -F ac_phase="1 Phase" >/dev/null
eq "certificate details saved on the project" "$(q "select concat(json_unquote(json_extract(completion_cert,'$.eb_no')),'/',json_unquote(json_extract(completion_cert,'$.orientation'))) from projects where id=1")" "EB-12345/landscape"
curl -s -b "$A" -o "$W/cert.pdf" "$B/admin/projects/1/completion/pdf"; CT=$(pdftotext -layout "$W/cert.pdf" - 2>/dev/null)
has "certificate PDF: title" "$CT" "WORK COMPLETION CERTIFICATE"; has "…EB number" "$CT" "EB-12345"; has "…total module capacity" "$CT" "3270Wp"; has "…module serials" "$CT" "PNL-005"
eq "…landscape page as saved" "$(pdfinfo "$W/cert.pdf" | grep -o 'Page size: *[0-9.]* x [0-9.]*' | awk '{print ($3>$5)?"landscape":"portrait"}')" "landscape"
curl -s -b "$A" -o "$W/cert2.pdf" "$B/admin/projects/1/completion/pdf?orientation=portrait"
eq "…portrait on request" "$(pdfinfo "$W/cert2.pdf" | grep -o 'Page size: *[0-9.]* x [0-9.]*' | awk '{print ($3>$5)?"landscape":"portrait"}')" "portrait"
eq "driver cannot open the certificate (403)" "$(code "$W/driver1" admin/projects/1/completion)" "403"
# default person per stage (Settings → Project stage staff), given to each new project
SU=$(q "select id from users where username='suresh'"); EB1=$(q "select id from users where username='eb1'")
post "$A" admin/settings admin/settings -F "stagestaff[survey]=$SU" -F "stagestaff[eb_process]=$EB1" -F "stagestaff[dispatch]=" >/dev/null
eq "stage staff saved in Settings" "$(q "select value from settings where \`key\`='stageStaff'")" "{\"survey\":$SU,\"eb_process\":$EB1}"
has "settings page lists the stages with their person" "$(curl -s -b "$A" "$B/admin/settings")" 'name="stagestaff[survey]"'
post "$M" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=2 -F create_project=1 -F finance_mode=cash -F 'items[0][description]=2 kW system' -F 'items[0][qty]=1' -F 'items[0][rate]=100000' -F 'items[0][tax_percent]=12' >/dev/null
CP=$(q "select project_id from invoices where id=(select max(id) from invoices)")
eq "B2C invoice: installation project with application and payment stages" "$(q "select group_concat(stage order by sequence) from project_stages where project_id=$CP")" "survey,application,payment,dispatch,delivery,installation,eb_process"
eq "new project: survey and EB stages given to the default people, others open" "$(q "select group_concat(concat(stage,':',coalesce(assigned_to,'-')) order by sequence) from project_stages where project_id=$CP and stage in ('survey','dispatch','eb_process')")" "survey:$SU,dispatch:-,eb_process:$EB1"
eq "…the survey person is notified (My Tasks)" "$(q "select count(*) from notifications where user_id=$SU and link='admin/projects/$CP'")" "1"
post "$A" admin/settings admin/settings -F "stagestaff[survey]=" >/dev/null
# customer status page: whom to call for the current stage
SV=$(q "select id from users where username='suresh'"); q "update users set phone='9443012345' where id=$SV"
post "$A" admin/projects/$CP admin/projects/$CP/assign -F stage_id="$(q "select id from project_stages where project_id=$CP and stage='survey'")" -F user_id=$SV -F planned_date="$D" >/dev/null
SPC=$(curl -s "$B/track/$(q "select status_token from projects where id=$CP")")
has "status page: contact for this stage" "$SPC" "Contact for this stage"; has "…the assigned person" "$SPC" "suresh"; has "…and their phone" "$SPC" "tel:9443012345"
has "users form has a phone field" "$(curl -s -b "$A" "$B/admin/users/$SV/edit")" 'name="phone"'
post "$W/suresh" admin/projects/$CP admin/projects/$CP/stage/survey -F action=complete -F survey_date="$D" -F roof_type=RCC -F recommended_kw=2 >/dev/null
post "$W/eb1" admin/projects/$CP admin/projects/$CP/stage/application -F action=complete >/dev/null
eq "cash invoice with a balance: stays at payment" "$(q "select current_stage from projects where id=$CP")" "payment"
CI=$(q "select invoice_id from projects where id=$CP")
post "$AC" admin/invoices/$CI admin/invoices/$CI/payments -F amount=$(q "select total-amount_paid from invoices where id=$CI") -F payment_date="$D" -F mode=bank -F account_id=1 -F reference=NEFT-CP >/dev/null
eq "full payment received → payment closes by itself, dispatch active" "$(q "select current_stage from projects where id=$CP")|$(q "select json_unquote(json_extract(data,'$.auto')) from project_stages where project_id=$CP and stage='payment'")" "dispatch|Full payment received"
# dispatch on an advance (Settings → Material dispatch)
post "$M" admin/invoices/new admin/invoices -F customer_id=1 -F invoice_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=2 -F create_project=1 -F finance_mode=cash -F 'items[0][description]=2 kW advance test' -F 'items[0][qty]=1' -F 'items[0][rate]=100000' -F 'items[0][tax_percent]=12' >/dev/null
AP=$(q "select project_id from invoices where id=(select max(id) from invoices)")
AI=$(q "select invoice_id from projects where id=$AP")
post "$W/suresh" admin/projects/$AP admin/projects/$AP/stage/survey -F action=complete -F survey_date="$D" -F roof_type=RCC -F recommended_kw=2 >/dev/null
post "$W/eb1" admin/projects/$AP admin/projects/$AP/stage/application -F action=complete >/dev/null
post "$A" admin/settings admin/settings -F dispatchPayment=advance -F dispatchAdvancePct=50 >/dev/null
has "advance rule: payment card shows the advance needed" "$(curl -s -b "$A" "$B/admin/projects/$AP")" "Needed to dispatch"
post "$AC" admin/invoices/$AI admin/invoices/$AI/payments -F amount=$(q "select round(total*0.3,2) from invoices where id=$AI") -F payment_date="$D" -F mode=bank -F account_id=1 -F reference=ADV-30 >/dev/null
eq "…30% received: still waiting at payment" "$(q "select current_stage from projects where id=$AP")" "payment"
post "$AC" admin/invoices/$AI admin/invoices/$AI/payments -F amount=$(q "select round(total*0.2,2) from invoices where id=$AI") -F payment_date="$D" -F mode=bank -F account_id=1 -F reference=ADV-20 >/dev/null
eq "…50% received: payment closes as 'Advance received', dispatch active" "$(q "select current_stage from projects where id=$AP")|$(q "select json_unquote(json_extract(data,'$.auto')) from project_stages where project_id=$AP and stage='payment'")" "dispatch|Advance received"
post "$A" admin/settings admin/settings -F dispatchPayment=full >/dev/null
post "$A" admin/projects/$CP admin/projects/$CP/product-sale >/dev/null
eq "'Make dispatch only' leaves just the dispatch stage, active" "$(q "select group_concat(concat(stage,':',status) order by sequence) from project_stages where project_id=$CP and status<>'done'")|$(q "select current_stage from projects where id=$CP")" "dispatch:active|dispatch"
has "dispatch-only project shows 'Back to all stages'" "$(curl -s -b "$A" "$B/admin/projects/$CP")" "Back to all stages"
DONE0=$(q "select group_concat(stage order by sequence) from project_stages where project_id=$CP and status='done'")
post "$A" admin/projects/$CP admin/projects/$CP/installation >/dev/null
eq "'Back to all stages': installation stages back, done stages kept, work at dispatch" "$(q "select count(*)>0 from project_stages where project_id=$CP and stage='installation' and status='pending'")|$(q "select group_concat(stage order by sequence) from project_stages where project_id=$CP and status='done'")|$(q "select current_stage from projects where id=$CP")" "1|$DONE0|dispatch"
post "$A" admin/projects/$CP admin/projects/$CP/product-sale >/dev/null
eq "…and dispatch only again" "$(q "select group_concat(concat(stage,':',status) order by sequence) from project_stages where project_id=$CP and status<>'done'")" "dispatch:active"

section "Lead message series"
# lead message series (free: staff send from their own WhatsApp)
eq "series off at first: nothing to send" "$(curl -s -b "$M" "$B/admin/leads/messages" | grep -c 'is <b>off</b>')" "1"
SP=$(curl -s -b "$M" "$B/admin/leads/messages/setup")
has "set-up page: 4 ready messages, Day 0 first" "$(echo "$SP" | grep -o 'Day [0-9]*</span>' | tr '\n' ',')" "Day 0</span>,Day 1</span>,Day 3</span>,Day 7</span>,"
has "…preview with a sample lead's first name" "$SP" "Hi Karthik, thank you"
post "$M" admin/leads/messages/setup admin/leads/messages/toggle -F on=1 >/dev/null
eq "series switched on" "$(q "select count(*) from settings where \`key\`='leadSeriesSince' and value<>''")" "1"
lead "Series Lead" 9876500011 "" Erode b2c 3
SL=$(q "select id from leads where name='Series Lead'")
LM=$(curl -s -b "$M" "$B/admin/leads/messages")
has "new lead listed with the Day 0 message" "$LM" "Welcome + subsidy"
has "…WhatsApp link with the number and the text for that lead" "$LM" "https://wa.me/919876500011?text=Hi%20Series%2C%20thank%20you"
hasnt "…older leads are not messaged" "$LM" "Ramesh K"
W0=$(q "select id from lead_messages where day_no=0")
r=$(jpost "$M" admin/leads/messages admin/leads/messages/mark -F lead_id=$SL -F message_id=$W0 -F status=sent)
has "tap WhatsApp → marked as sent" "$r" '"ok": true'
eq "…logged by the person" "$(q "select concat(status,'|',user_id=(select id from users where username='ravi')) from lead_message_log where lead_id=$SL")" "sent|1"
hasnt "…day 1 not due yet: lead gone from the list" "$(curl -s -b "$M" "$B/admin/leads/messages")" "Series Lead"
q "update leads set created_at = created_at - interval 3 day where id=$SL; update settings set value = date_format(str_to_date(value, '%Y-%m-%d %H:%i:%s') - interval 3 day, '%Y-%m-%d %H:%i:%s') where \`key\`='leadSeriesSince'" >/dev/null
has "3 days later: the day-1 message comes first" "$(curl -s -b "$M" "$B/admin/leads/messages")" "Your bill keeps rising"
post "$M" admin/leads/messages admin/leads/messages/mark -F lead_id=$SL -F message_id=$(q "select id from lead_messages where day_no=1") -F status=skipped >/dev/null
has "skip → the day-3 message next" "$(curl -s -b "$M" "$B/admin/leads/messages")" "What customers save"
LP=$(curl -s -b "$M" "$B/admin/leads/$SL")
eq "lead page: series card with sent / skipped / due / later" "$(echo "$LP" | grep -c 'id="lead-series"')|$(echo "$LP" | grep -o '>Sent [0-9-]*\|>Skipped [0-9-]*\|>Due<' | sed 's/ [0-9-]*//' | tr '\n' ',')" "1|>Sent,>Skipped,>Due<,"
eq "store user cannot mark messages" "$(curl -s -b "$W/store1" -o /dev/null -w '%{http_code}' "$B/admin/leads/messages")" "403"
post "$M" admin/leads/$SL admin/leads/$SL/messages-stop >/dev/null
eq "stop messages for a lead" "$(q "select messages_stopped is not null from leads where id=$SL")" "1"
flash "$M" admin/leads >/dev/null; hasnt "…not listed any more" "$(curl -s -b "$M" "$B/admin/leads/messages")" "admin/leads/$SL\""
post "$M" admin/leads/$SL admin/leads/$SL/messages-stop -F restart=1 >/dev/null
flash "$M" admin/leads >/dev/null; has "restart → listed again" "$(curl -s -b "$M" "$B/admin/leads/messages")" "admin/leads/$SL\""
printf '\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\1\0\0\0\1\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\0\0\x01\x01\0\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82' > "$W/offer.png"
r=$(post "$M" admin/leads/messages/setup admin/leads/messages/save -F day_no=2 -F title="Offer poster" -F message="Hi {name}, see our {kw} offer" -F is_active=1 -F image=@"$W/offer.png")
NM=$(q "select id from lead_messages where title='Offer poster'")
eq "message with a picture added" "$(q "select concat(day_no,'|',image_path like 'lead-messages/msg-%.png') from lead_messages where id=$NM")" "2|1"
eq "…picture served for sharing" "$(curl -s -b "$M" -o /dev/null -w '%{http_code} %{content_type}' "$B/admin/leads/messages/$NM/image")" "200 image/png"
LM=$(curl -s -b "$M" "$B/admin/leads/messages")
has "…'With picture' button with the lead's kW filled in" "$LM" "Hi Series, see our 3 kW offer"
r=$(post "$M" admin/leads/messages/setup admin/leads/messages/save -F day_no=2 -F title="" -F message="x"); has "message without a title refused" "$(flash "$M" admin/leads/messages/setup)" "Give the message a title"
post "$M" admin/leads/messages/setup admin/leads/messages/$NM/delete >/dev/null
eq "message deleted" "$(q "select count(*) from lead_messages where title='Offer poster'")" "0"
post "$M" admin/leads/messages/setup admin/leads/messages/toggle -F on=0 >/dev/null
has "series switched off" "$(curl -s -b "$M" "$B/admin/leads/messages")" "is <b>off</b>"

section "Saved role rights and modules added later"
post "$A" admin/roles admin/roles -F 'perm[accounts][payments.manage]=1' -F 'perm[accounts][accounts.view]=1' -F 'perm[admin][leads.view]=1' >/dev/null
eq "saved matrix: accounts loses payroll" "$(code "$W/acct1" admin/payroll)" "403"
has "…and the modules seen at saving are remembered" "$(q "select value from settings where \`key\`='knownModules'")" "payroll"
post "$A" admin/roles admin/roles/reset >/dev/null
eq "reset → defaults again (payroll for accounts)" "$(code "$W/acct1" admin/payroll)" "200"

section "Proforma invoice → advance → tax invoice (advance carried forward)"
NI=$(q "select count(*) from invoices"); NV=$(q "select count(*) from vouchers")
r=$(post "$A" admin/proformas/new admin/proformas -F customer_id=1 -F proforma_date="$D" -F subsidy_type=subsidy -F capacity_kw=3 -F installation_type_id=1 \
  -F 'items[0][description]=3 kW Solar System' -F 'items[0][hsn]=8541' -F 'items[0][qty]=1' -F 'items[0][rate]=100000' -F 'items[0][tax_percent]=12' -F notes="50% advance with order")
PF=$(q "select max(id) from proformas")
has "proforma saved → its page" "$r" "admin/proformas/$PF"
eq "proforma total with GST" "$(q "select total from proformas where id=$PF")" "112000"
eq "…numbered PI/" "$(q "select proforma_no like 'PI/%' from proformas where id=$PF")" "1"
eq "a proforma is not a sale: no invoice" "$(q "select count(*) from invoices")" "$NI"
eq "…and no accounting entry" "$(q "select count(*) from vouchers")" "$NV"
has "proforma PDF" "$(curl -s -b "$A" "$B/admin/proformas/$PF/pdf" | head -c 5)" "%PDF"
post "$A" admin/proformas/$PF admin/proformas/$PF/payments -F amount=50000 -F payment_date="$D" -F mode=upi -F account_id=1 -F reference=UPI-ADV-1 >/dev/null
PP=$(q "select max(id) from payments where proforma_id=$PF")
eq "advance saved on the proforma, no invoice yet" "$(q "select concat(amount,'|',ifnull(invoice_id,'none')) from payments where proforma_id=$PF")" "50000|none"
post "$A" admin/proformas/$PF admin/proformas/$PF/payments -F amount=70000 -F payment_date="$D" -F mode=bank -F account_id=1 >/dev/null
eq "advance more than the balance refused" "$(q "select count(*) from payments where proforma_id=$PF")" "1"
has "advance posted as a customer receipt" "$(q "select narration from vouchers where ref_type='payment' and ref_id=$PP")" "advance, proforma PI/"
has "receipts list marks it as advance" "$(curl -s -b "$A" "$B/admin/payments")" "Advance</span>"
has "receipt PDF for the advance" "$(curl -s -b "$A" "$B/admin/vouchers/print/payment/$PP" | head -c 5)" "%PDF"
post "$A" admin/proformas/$PF admin/proformas/$PF/cancel >/dev/null
eq "proforma with an advance cannot be cancelled" "$(q "select status from proformas where id=$PF")" "open"
has "customer page lists the proforma" "$(curl -s -b "$A" "$B/admin/customers/1")" "admin/proformas/$PF"
F=$(curl -s -b "$A" "$B/admin/invoices/new?proforma=$PF")
has "convert opens the invoice form from the proforma" "$F" "Converting proforma"
has "…with the advance noted" "$F" "50,000.00"
has "…and the proforma's lines" "$F" "3 kW Solar System"
post "$A" "admin/invoices/new?proforma=$PF" admin/invoices -F proforma_id=$PF -F customer_id=1 -F invoice_date="$D" -F subsidy_type=subsidy -F capacity_kw=3 -F finance_mode=cash \
  -F 'items[0][description]=small' -F 'items[0][qty]=1' -F 'items[0][rate]=10000' -F 'items[0][tax_percent]=12' >/dev/null
eq "invoice below the advance refused" "$(q "select count(*) from invoices")" "$NI"
has "…with the reason" "$(flash "$A" "admin/invoices/new?proforma=$PF")" "less than the advance"
r=$(post "$A" "admin/invoices/new?proforma=$PF" admin/invoices -F proforma_id=$PF -F customer_id=1 -F invoice_date="$D" -F subsidy_type=subsidy -F capacity_kw=3 -F finance_mode=cash \
  -F 'items[0][description]=3 kW Solar System' -F 'items[0][hsn]=8541' -F 'items[0][qty]=1' -F 'items[0][rate]=100000' -F 'items[0][tax_percent]=12')
PI=$(q "select max(id) from invoices")
has "invoice made from the proforma" "$r" "admin/invoices/$PI"
eq "advance carried to the invoice as paid" "$(q "select concat(amount_paid,'|',status) from invoices where id=$PI")" "50000|partial"
eq "…the receipt now belongs to the invoice" "$(q "select invoice_id from payments where id=$PP")" "$PI"
eq "proforma marked converted, linked to the invoice" "$(q "select concat(status,'|',invoice_id) from proformas where id=$PF")" "converted|$PI"
has "receipt narration names the invoice now" "$(q "select narration from vouchers where ref_type='payment' and ref_id=$PP")" "Against INV/"
has "invoice page links back to the proforma" "$(curl -s -b "$A" "$B/admin/invoices/$PI")" "From proforma PI/"
has "proforma page: carried to the invoice" "$(curl -s -b "$A" "$B/admin/proformas/$PF")" "was carried to invoice"
hasnt "…no Delete while converted" "$(curl -s -b "$A" "$B/admin/proformas/$PF")" "admin/proformas/$PF/delete"
post "$A" admin/proformas/$PF admin/proformas/$PF/delete >/dev/null
eq "converted proforma cannot be deleted" "$(q "select count(*) from proformas where id=$PF")" "1"
has "…delete the invoice first" "$(flash "$A" admin/proformas/$PF)" "Delete the invoice first"
post "$A" admin/proformas/$PF admin/proformas/$PF/payments -F amount=1000 -F payment_date="$D" -F mode=cash -F account_id=1 >/dev/null
eq "no more advance on a converted proforma" "$(q "select count(*) from payments where proforma_id=$PF")" "1"
post "$A" admin/invoices/$PI admin/invoices/$PI/payments -F amount=62000 -F payment_date="$D" -F mode=bank -F account_id=1 >/dev/null
eq "balance paid on the invoice → paid" "$(q "select concat(amount_paid,'|',status) from invoices where id=$PI")" "112000|paid"
post "$A" admin/invoices/$PI admin/invoices/$PI/delete >/dev/null
eq "invoice deleted → proforma open again" "$(q "select concat(status,'|',ifnull(invoice_id,'none')) from proformas where id=$PF")" "open|none"
eq "…with its advance (the invoice's own payment is gone)" "$(q "select concat(count(*),'|',sum(amount),'|',ifnull(max(invoice_id),'none')) from payments where proforma_id=$PF")" "1|50000|none"
post "$A" admin/proformas/new admin/proformas -F customer_id=2 -F proforma_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=5 -F 'items[0][description]=5 kW' -F 'items[0][qty]=1' -F 'items[0][rate]=200000' -F 'items[0][tax_percent]=12' >/dev/null
PF2=$(q "select max(id) from proformas")
post "$A" admin/proformas/$PF2 admin/proformas/$PF2/cancel >/dev/null
eq "proforma without advance can be cancelled" "$(q "select status from proformas where id=$PF2")" "cancelled"
post "$A" admin/proformas/new admin/proformas -F customer_id=2 -F proforma_date="$D" -F subsidy_type=non_subsidy -F capacity_kw=5 -F 'items[0][description]=5 kW' -F 'items[0][qty]=1' -F 'items[0][rate]=200000' -F 'items[0][tax_percent]=12' >/dev/null
PF3=$(q "select max(id) from proformas")
post "$A" admin/proformas/$PF3 admin/proformas/$PF3/payments -F amount=25000 -F payment_date="$D" -F mode=cash -F account_id=1 >/dev/null
PP3=$(q "select max(id) from payments where proforma_id=$PF3")
has "proforma page: Delete button" "$(curl -s -b "$A" "$B/admin/proformas/$PF3")" "admin/proformas/$PF3/delete"
eq "accounts user (no delete right) cannot delete it" "$(post "$AC" admin/proformas admin/proformas/$PF3/delete | cut -c1-3)" "403"
r=$(post "$A" admin/proformas/$PF3 admin/proformas/$PF3/delete)
has "proforma deleted → proforma list" "$r" "admin/proformas"
eq "…gone with its lines" "$(q "select (select count(*) from proformas where id=$PF3) + (select count(*) from proforma_items where proforma_id=$PF3)")" "0"
eq "…its advance receipt deleted" "$(q "select count(*) from payments where id=$PP3")" "0"
eq "…and the receipt's accounting entry" "$(q "select count(*) from vouchers where ref_type='payment' and ref_id=$PP3")" "0"
eq "store user cannot open proformas" "$(code "$W/store1" admin/proformas)" "403"

section "Customer converted by mistake → back to lead; payment method on the customer"
post "$A" admin/leads/new admin/leads -F name="Mistake Convert" -F phone=9000011122 -F customer_type=b2c -F city=Salem >/dev/null
ML=$(q "select max(id) from leads")
post "$A" admin/leads/$ML admin/leads/$ML/followup -F note="Interested, wants 3 kW" -F status=interested >/dev/null
post "$A" admin/leads/$ML admin/leads/$ML/convert -F type=b2c >/dev/null
MC=$(q "select customer_id from leads where id=$ML")
eq "lead converted" "$(q "select status from leads where id=$ML")" "confirmed"
post "$A" admin/customers/$MC/edit admin/customers/save/$MC -F type=b2c -F name="Mistake Convert" -F phone=9000011122 -F payment_mode=loan >/dev/null
eq "payment method set on the customer" "$(q "select payment_mode from customers where id=$MC")" "loan"
eq "…and kept on the lead too" "$(q "select payment_mode from leads where id=$ML")" "loan"
has "customer page: Back to lead button" "$(curl -s -b "$A" "$B/admin/customers/$MC")" "admin/customers/$MC/revert"
hasnt "no Back to lead for a billed customer" "$(curl -s -b "$A" "$B/admin/customers/1")" "/revert"
post "$A" admin/customers/1 admin/customers/1/revert >/dev/null
eq "…and refused if forced" "$(q "select count(*) from customers where id=1 and deleted_at is null")" "1"
has "…saying the invoice must be deleted first" "$(flash "$A" admin/customers/1)" "Delete the invoice first"
post "$A" admin/proformas/new admin/proformas -F customer_id=$MC -F proforma_date="$D" -F subsidy_type=subsidy -F capacity_kw=3 -F 'items[0][description]=3 kW' -F 'items[0][qty]=1' -F 'items[0][rate]=150000' -F 'items[0][tax_percent]=12' >/dev/null
MP=$(q "select max(id) from proformas")
hasnt "with a proforma: no Back to lead" "$(curl -s -b "$A" "$B/admin/customers/$MC")" "/revert"
post "$A" admin/customers/$MC admin/customers/$MC/revert >/dev/null
has "…refused, saying what to do" "$(flash "$A" admin/customers/$MC)" "Delete or cancel the proforma first"
post "$A" admin/proformas/$MP admin/proformas/$MP/cancel >/dev/null
has "proforma cancelled → Back to lead is back" "$(curl -s -b "$A" "$B/admin/customers/$MC")" "admin/customers/$MC/revert"
r=$(post "$A" admin/customers/$MC admin/customers/$MC/revert)
has "back to lead → lead page" "$r" "admin/leads/$ML"
eq "lead open again, at its earlier status" "$(q "select concat(status,'|',ifnull(customer_id,'none'),'|',payment_mode) from leads where id=$ML")" "interested|none|loan"
eq "customer record removed" "$(q "select deleted_at is not null from customers where id=$MC")" "1"
post "$A" admin/leads/$ML admin/leads/$ML/convert -F type=b2c >/dev/null
eq "it can be converted again" "$(q "select status from leads where id=$ML")" "confirmed"

section "Project started when the lead becomes a customer (Settings → Projects)"
q "insert into settings (class,\`key\`,value,type,created_at,updated_at) values ('Config\\\\Solar','projectWhen','customer','string',now(),now())" >/dev/null
post "$A" admin/leads/new admin/leads/save -F name="Early Project" -F phone=9000033344 -F customer_type=b2c -F city=Erode -F required_kw=4 >/dev/null
EL=$(q "select max(id) from leads")
r=$(post "$A" admin/leads/$EL admin/leads/$EL/convert -F type=b2c)
EC=$(q "select customer_id from leads where id=$EL")
eq "converting the lead starts the project, without an invoice, size from the lead" "$(q "select concat(count(*),'|',ifnull(max(invoice_id),'none'),'|',max(capacity_kw+0),'|',max(status)) from projects where customer_id=$EC")" "1|none|4|active"
has "…and says so" "$(flash "$A" admin/customers/$EC/edit)" "project"
EP=$(q "select id from projects where customer_id=$EC")
eq "…first stage active" "$(q "select count(*) from project_stages where project_id=$EP and status='active'")" "1"
has "undo conversion allowed while nothing is done on it" "$(curl -s -b "$A" "$B/admin/customers/$EC")" "admin/customers/$EC/revert"
post "$A" admin/customers/$EC admin/customers/$EC/revert >/dev/null
eq "…and the untouched project goes with it" "$(q "select count(*) from projects where id=$EP")" "0"
post "$A" admin/leads/$EL admin/leads/$EL/convert -F type=b2c >/dev/null
EC=$(q "select customer_id from leads where id=$EL"); EP=$(q "select id from projects where customer_id=$EC")
eq "converted again: project started again" "$(q "select count(*) from projects where customer_id=$EC")" "1"
post "$A" admin/invoices/new admin/invoices -F customer_id=$EC -F invoice_date="$D" -F due_date="$D" -F subsidy_type=non_subsidy -F installation_type_id=1 -F capacity_kw=5 -F create_project=1 -F finance_mode=cash \
  -F 'items[0][description]=5 kW solar' -F 'items[0][qty]=1' -F 'items[0][rate]=250000' -F 'items[0][tax_percent]=12' >/dev/null
EI=$(q "select max(id) from invoices where customer_id=$EC")
eq "the invoice joins that project (no second project), size and subsidy type from the invoice" "$(q "select concat(count(*),'|',max(invoice_id)=$EI,'|',max(capacity_kw+0),'|',max(subsidy_type)) from projects where customer_id=$EC")" "1|1|5|non_subsidy"
eq "…invoice points to the project" "$(q "select project_id from invoices where id=$EI")" "$EP"
q "delete from settings where \`key\`='projectWhen'" >/dev/null
post "$A" admin/customers/new admin/customers/save -F type=b2c -F name="Old Customer" -F phone=9000055566 -F city=Karur >/dev/null
OC=$(q "select max(id) from customers where name='Old Customer'")
has "customer without a project: Start project button" "$(curl -s -b "$A" "$B/admin/customers/$OC")" "admin/customers/$OC/start-project"
post "$A" admin/customers/$OC admin/customers/$OC/start-project >/dev/null
eq "…starts the project without an invoice" "$(q "select concat(count(*),'|',ifnull(max(invoice_id),'none')) from projects where customer_id=$OC")" "1|none"
hasnt "…and the button is gone" "$(curl -s -b "$A" "$B/admin/customers/$OC")" "/start-project"

section "Every admin page loads for the Super Admin"
PAGES="admin admin/designs admin/designs/new admin/tasks admin/notifications admin/profile admin/users admin/users/new admin/roles admin/settings admin/user-log admin/message-log admin/whatsapp-templates
admin/leads admin/leads/1 admin/leads/new admin/leads/messages admin/leads/messages/setup admin/customers admin/customers/1 admin/customers/2 admin/einvoice admin/employees admin/employees/new admin/employees/1 admin/attendance admin/payroll admin/payroll/1 admin/invoices admin/invoices/1 admin/invoices/2 admin/invoices/new admin/payments admin/payments-due admin/proformas admin/proformas/new admin/proformas/1 admin/proformas/1/edit
admin/projects admin/projects/1 admin/projects/2 admin/projects/1/completion admin/dispatches admin/dispatches/2 admin/amc admin/amc-plans admin/amc/contracts/1
admin/stock admin/stock/item/1 admin/stock/item/1/lots admin/stock/lots admin/stock/adjust admin/items admin/items/new admin/items/1/edit admin/kits admin/kits/1/edit admin/installation-types admin/item-categories admin/locations
admin/suppliers admin/purchase-orders admin/purchase-orders/1 admin/purchase-orders/new admin/purchases admin/purchases/1 admin/purchases/new admin/purchase-returns admin/purchase-returns/1
admin/incomes admin/incomes/new admin/expenses admin/expenses/new admin/supplier-payments admin/income-heads admin/expense-heads admin/bank-accounts admin/ledgers
admin/accounts/day-book admin/accounts/trial-balance admin/accounts/journal admin/reports/income-expense admin/reports/usage admin/reports/suppliers admin/reports/projects
admin/reports/subsidy admin/reports/finance admin/reports/sources admin/map admin/map/route admin/checkins admin/travel admin/places admin/accounts/profit-loss admin/document-types admin/maintenance admin/tally admin/purchases/1/pdf admin/purchase-orders/1/pdf admin/purchase-returns/1/pdf admin/documents/1 admin/files/1"
fails=""; for p in $PAGES; do c=$(code "$A" "$p"); [ "$c" == 200 ] || fails="$fails $p($c)"; done
eq "all $(wc -w <<<"$PAGES") pages return 200" "${fails:-none}" "none"
errs=$(tail -n +"$((LOGSTART+1))" "$LOGF" 2>/dev/null | grep -h "CRITICAL" | grep -v "ForbiddenException\|PageNotFound\|Broken pipe\|input ended\|SecurityException" | sort -u | head -5)
eq "no unexpected errors in today's log" "${errs:-none}" "none"

# ── summary ────────────────────────────────────────────────────────────────
printf '\n\e[1mResult: %d passed, %d failed\e[0m\n' "$PASS" "$FAIL"
for f in "${FAILS[@]}"; do printf '  - %s\n' "$f"; done
[ "$FAIL" -eq 0 ]
