#!/usr/bin/env bash
# What Mendly does when it is online: the settings of .env.example with "Online:" filled in, and a
# database from database/mendly-init.sql. tests/smoke-test.sh is about everything else.
#
# Usage:  tests/production-test.sh
# Needs php, the mysql client, and a server where DB_USERNAME may make databases (DB_HOST, DB_PORT,
# DB_USERNAME and DB_PASSWORD, or else root on 127.0.0.1 without a password). It makes two databases
# with names of its own and deletes only those. Its sites run on port 8091 (or PORT) and the next ones.

set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
export DB_HOST="${DB_HOST:-127.0.0.1}" DB_PORT="${DB_PORT:-3306}" DB_USERNAME="${DB_USERNAME:-root}" DB_PASSWORD="${DB_PASSWORD:-}"
PORT="${PORT:-8091}"
SITE="mendly_test_${$}_$RANDOM"
LOCAL="${SITE}_local"
DEMO='ChangeMe!2026'
WORK="$(mktemp -d)"
servers=()
made=()
failures=0
checks=0

sql() { # <database, or ''> [statement]: without a statement it reads a file
  MYSQL_PWD="$DB_PASSWORD" mysql --no-defaults --protocol=tcp -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" \
    --default-character-set=utf8mb4 -N -B ${2:+-e "$2"} $1
}
finish() {
  (( ${#servers[@]} )) && kill "${servers[@]}" 2> /dev/null
  for name in "${made[@]}"; do sql '' "DROP DATABASE $name"; done
  rm -rf "$WORK"
}
trap finish EXIT
fail() {
  echo "  FAIL: $*"
  failures=$((failures + 1))
}

# serve <NAME=value>...: a site with these settings. Its address is in $BASE then. What isn't given
# here is empty, whatever a .env file says.
serve() {
  env APP_ENV= APP_URL= MAIL_HOST= MAIL_FROM= TRUST_PROXY= SOCIAL_LOGIN_PREVIEW= GEMINI_API_KEY= DB_NAME="$SITE" "$@" \
    php -d display_errors=1 -d error_reporting=-1 -S "127.0.0.1:$PORT" -t "$ROOT" > "$WORK/server-$PORT.log" 2>&1 &
  servers+=($!)
  BASE="http://127.0.0.1:$PORT"
  PORT=$((PORT + 1))
  for _ in {1..50}; do curl -s -o /dev/null "$BASE/assets/css/base.css" && return; sleep 0.1; done
  fail "no site at $BASE"
}
jar() { mktemp "$WORK/jar-XXXXXX"; }
token() { curl -s -b "$1" -c "$1" "$BASE/$2" | grep -oE '(name="csrf-token" content|name="csrf_token" value)="[a-f0-9]{64}"' | grep -oE '[a-f0-9]{64}' | head -1; }
post() { # <jar> <page with a form> <where it goes> <field=value>...: the answer and where it leads
  local jar="$1" page="$2" path="$3" fields=() field
  shift 3
  for field in "$@"; do fields+=(--data-urlencode "$field"); done
  curl -s -w ' > %{http_code} %{redirect_url}' -b "$jar" -c "$jar" -d "csrf_token=$(token "$jar" "$page")" "${fields[@]}" "$BASE/$path"
}
admin() { post "$1" admin/login.php admin/login.php "username=$2" "password=$3"; }

echo "== The database"
sql '' "CREATE DATABASE $SITE CHARACTER SET latin1" && made+=("$SITE") || exit 1
sql '' "CREATE DATABASE $LOCAL" && made+=("$LOCAL") || exit 1
sql "$SITE" < "$ROOT/database/mendly-init.sql" || fail "mendly-init.sql can't be imported"

# Twice does no harm, and it has the same tables as the one for your own computer
checks=$((checks + 1))
sql "$SITE" "INSERT INTO admins (username, password) VALUES ('before', 'x'); UPDATE categories SET category_name = 'Ours' WHERE category_id = 8"
sql "$SITE" < "$ROOT/database/mendly-init.sql" || fail "mendly-init.sql can't be imported twice"
[[ "$(sql "$SITE" "SELECT (SELECT COUNT(*) FROM admins), (SELECT COUNT(*) FROM categories), (SELECT category_name FROM categories WHERE category_id = 8),
  (SELECT COUNT(*) FROM customers) + (SELECT COUNT(*) FROM experts)")" == $'1\t8\tOurs\t0' ]] || fail "mendly-init.sql changes what is there, or brings accounts"
sql "$SITE" "DELETE FROM admins"
checks=$((checks + 1))
grep -qiE '^ *(DROP|DELETE|TRUNCATE|ALTER|UPDATE|USE|CREATE DATABASE)\b' "$ROOT/database/mendly-init.sql" && fail "mendly-init.sql can delete something"
checks=$((checks + 1))
sed "s/mendly_db/$LOCAL/g" "$ROOT/database/mendly-schema.sql" | sql ''
tables() { for table in $(sql "$1" 'SHOW TABLES'); do sql "$1" "SHOW CREATE TABLE $table"; done | sed -E 's/ AUTO_INCREMENT=[0-9]+//'; }
diff <(tables "$LOCAL") <(tables "$SITE") > "$WORK/diff" && [[ -n "$(tables "$SITE")" ]] \
  || fail "mendly-init.sql and mendly-schema.sql make different tables: $(head -c 600 "$WORK/diff")"

echo "== The first admin"
create_admin() { printf '%s\n%s\n' "$2" "${3-$2}" | DB_NAME="$SITE" php "$ROOT/database/create-admin.php" $1 2>&1; }
checks=$((checks + 1))
answers="$(create_admin anna "$DEMO")$(create_admin anna short)$(create_admin anna anna1234)$(create_admin anna 'first red kettle' 'other red kettle')$(create_admin "o'b" 'first red kettle')"
[[ "$(sql "$SITE" 'SELECT COUNT(*) FROM admins')" == 0 && "$answers" == *'Everybody knows it'*'at least 8 characters'*'Nothing is saved'*'Use it like this'* ]] \
  || fail "create-admin.php takes a password that it should refuse: $answers"
create_admin anna 'first red kettle' > /dev/null
create_admin 'ben --sql' 'second red kettle' | grep '^INSERT' | sql "$SITE"
# The demo admin, as somebody would have them who imports the demo data too
grep -oE "^\('admin', '[^']+'\)" "$ROOT/database/mendly-data.sql" | sed 's/^/INSERT INTO admins (username, password) VALUES /' | sql "$SITE"

echo "== A new site, without email settings"
serve
checks=$((checks + 1))
[[ "$(sql "$SITE" 'SELECT GROUP_CONCAT(username ORDER BY username) FROM admins')" == admin,anna,ben \
   && "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/database/create-admin.php")" == 404 ]] || fail "the admins are wrong, or a browser can open create-admin.php"
G=$(jar)
for path in index.php pages/browse-services.php 'pages/browse-services.php?search=bag' pages/experts.php pages/about.php pages/contact.php pages/terms.php \
  pages/login.php pages/register-customer.php pages/register-expert.php pages/forgot-password.php admin/login.php; do
  checks=$((checks + 1))
  page=$(curl -s -w ' %{http_code}' -b "$G" -c "$G" "$BASE/$path")
  [[ "$page" == *' 200' && ! "$page" =~ (Warning|Notice|Deprecated|Fatal\ error)(\</b\>)?: && "$page" != *'class="social"'* ]] || fail "$path doesn't work without any expert yet"
done

checks=$((checks + 1))
A=$(jar)
demo=$(admin "$(jar)" admin "$DEMO")
anna=$(admin "$A" anna 'first red kettle')
ben=$(admin "$(jar)" ben 'second red kettle')
[[ "$demo" == *'The demo password only works on your own computer'*' > 200 ' && "$anna" == *' > 302 '*inquiries.php && "$ben" == *' > 302 '*inquiries.php ]] \
  || fail "the demo admin can log in, or a real one can't"
for path in admin/inquiries.php admin/experts.php admin/reviews.php; do
  checks=$((checks + 1))
  [[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$A" "$BASE/$path")" == 200 ]] || fail "$path doesn't work on a new site"
done

# Nobody gets a link on the page, and the answer is the same for every email
checks=$((checks + 1))
C=$(jar)
post "$C" pages/register-customer.php actions/save-customer.php 'fullName=Aina Lee' email=aina@example.com 'phone=12 345 6789' state=Selangor \
  'city=Petaling Jaya' 'password=first red kettle' 'confirmPassword=first red kettle' terms=on > /dev/null
post "$C" pages/login.php actions/process-login.php email=aina@example.com 'password=first red kettle' > /dev/null
no_links() { # the answers about an email with an account, and about one without
  local known unknown change
  known="$(post "$G" pages/forgot-password.php actions/send-reset-link.php email=aina@example.com "$@")"
  unknown="$(post "$G" pages/forgot-password.php actions/send-reset-link.php email=nobody@example.com "$@")"
  page="$known$(curl -s -b "$G" "$BASE/pages/forgot-password.php?error=no_email")$(curl -s -b "$G" "$BASE/pages/forgot-password.php?sent=1")"
  change="$(post "$C" pages/profile.php actions/update-contact.php step=email newEmail=new@example.com 'emailPassword=first red kettle')$(curl -s -b "$C" "$BASE/pages/profile.php")"
  [[ "$known" == *error=no_email && "$known" == "$unknown" && "$page" == *'We can’t send emails at the moment'* && "$page$change" != *'?token='* \
     && "$change" == *'We can’t send emails at the moment. Your email stays the same.'* && "$(sql "$SITE" 'SELECT (SELECT COUNT(*) FROM password_resets) + (SELECT COUNT(*) FROM customer_email_changes)')" == 0 ]]
}
no_links || fail "a site without email settings shows a link, or says who has an account"

# What goes wrong inside isn't for visitors
checks=$((checks + 1))
sql "$SITE" 'RENAME TABLE services TO services_gone'
broken="$(curl -s -w ' %{http_code}' "$BASE/pages/service-details.php?id=1") $(curl -s -w ' %{http_code}' -H 'Accept: application/json' "$BASE/api/browse-services.php?search=bag")"
sql "$SITE" 'RENAME TABLE services_gone TO services'
[[ "$broken" == *'Something went wrong'* && "$broken" != *services* && "$broken" != *"$SITE"* && "$broken" != *"$ROOT"* && "$broken" != *'.php:'* ]] \
  || fail "a visitor sees what is wrong in the database: $(head -c 400 <<< "$broken")"

checks=$((checks + 1))
serve DB_PASSWORD=wrong DB_USERNAME=mendly_nobody
page="$(curl -s -w ' %{http_code}' "$BASE/index.php")$(curl -s -w ' %{http_code}' "$BASE/api/browse-services.php?search=bag")"
[[ "$page" == *'taking a short break'*' 503{"error":"'*' 503' && "$page" != *mendly_nobody* && "$page" != *denied* && "$page" != *schema* ]] \
  || fail "without its database the site says too much: $(head -c 400 <<< "$page")"

echo "== Half of the settings"
# An email server without APP_URL: the links would begin with the address that the browser has sent
checks=$((checks + 1))
serve MAIL_HOST=127.0.0.1 MAIL_PORT=9 MAIL_FROM=hello@example.com
no_links || fail "a link in an email can begin with an address that a stranger has sent"
# A forgotten APP_ENV=development, behind a proxy or with an address for the public
checks=$((checks + 1))
serve APP_ENV=development
page=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$G" -c "$G" -H 'X-Forwarded-For: 203.0.113.9' -d "csrf_token=$(token "$G" pages/forgot-password.php)" \
  -d email=aina@example.com "$BASE/actions/send-reset-link.php")
[[ "$page" == *error=no_email ]] || fail "APP_ENV=development shows links to visitors from outside: $page"

echo "== Behind a proxy, and with https"
seen_as() { post "$G" pages/login.php actions/process-login.php email=who@example.com password=wrong > /dev/null; sql "$SITE" 'SELECT ip_address FROM login_attempts ORDER BY attempt_id DESC LIMIT 1'; }
try() { curl -s -o /dev/null -b "$G" -c "$G" -H 'X-Forwarded-For: 198.51.100.7, 203.0.113.9' -d "csrf_token=$(token "$G" pages/login.php)" -d email=who@example.com -d password=wrong "$BASE/actions/process-login.php"
  sql "$SITE" "SELECT ip_address FROM login_attempts WHERE identifier = 'who@example.com' ORDER BY attempted_at DESC, attempt_id DESC LIMIT 1"; }
checks=$((checks + 1))
alone=$(try)
serve TRUST_PROXY=1
[[ "$alone $(try)" == '127.0.0.1 203.0.113.9' ]] || fail "visitors behind a proxy are counted wrong: $alone"

checks=$((checks + 1))
serve APP_URL=https://mendly.example.com
head_of() { curl -s -o /dev/null -D - "$@" | tr -d '\r'; }
plain=$(head_of "$BASE/pages/login.php?a=1")
plain2=$(head_of -H 'X-Forwarded-Proto: http' "$BASE/index.php")
secure=$(head_of -H 'X-Forwarded-Proto: https' "$BASE/pages/login.php")
again=$(head_of -H 'Cookie: mendly_https=1' "$BASE/index.php")
[[ "$plain" == *' 302 '*'Location: https://mendly.example.com/pages/login.php?a=1'* && "$plain2" == *' 302 '*'Location: https://mendly.example.com/index.php'* \
   && "$secure" == *' 200 '*'Strict-Transport-Security: max-age='* && "$again" == *' 200 '* ]] || fail "visitors don't get from http to https, or in a circle"
checks=$((checks + 1))
cookie=$(grep -i '^set-cookie: mendly_session=' <<< "$secure")
[[ "${cookie,,}" == *'; secure'*'; httponly'*'; samesite=lax'* ]] || fail "the login cookie isn't only for https: $cookie"

echo
if (( failures > 0 )); then
  echo "$failures of $checks checks failed."
  exit 1
fi
echo "All $checks checks passed."
