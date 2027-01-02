#!/usr/bin/env bash
# End-to-end smoke test for Mendly.
#
# Hits every page as a guest, a customer, an expert and an admin, and fails
# if any page returns the wrong status, redirects somewhere unexpected, or
# prints a PHP error/warning/deprecation. Also checks the main access-control
# rules (guests and the wrong role get bounced).
#
# Usage:  tests/smoke-test.sh [base-url]
# Needs a freshly seeded database (database/mendly-schema.sql + mendly-data.sql),
# the app served at base-url (default http://127.0.0.1:8000) with APP_ENV=development,
# and php to reach that database with the same settings (.env). What is different on a
# site that is online is in tests/production-test.sh.

set -uo pipefail

BASE="${1:-http://127.0.0.1:8000}"
ROOT="$(dirname "$0")/.."
PASSWORD='ChangeMe!2026'   # demo password for every seed account
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

failures=0
checks=0

# Note: with pipefail on, `curl ... | grep -q` can report a failure even when
# grep finds a match (grep exits early and curl gets cut off), so content
# checks save the page into a variable first and then look inside it.

fail() {
  echo "  FAIL: $*"
  failures=$((failures + 1))
}

# expect <jar> <path> <status> [redirect-substring]
expect() {
  local jar="$1" path="$2" want_status="$3" want_redirect="${4:-}"
  local body="$WORK/body" result status redirect inline
  checks=$((checks + 1))

  result=$(curl -s -b "$jar" -c "$jar" -D "$WORK/headers" -o "$body" -w '%{http_code} %{redirect_url}' "$BASE/$path")
  status="${result%% *}"
  redirect="${result#* }"

  if [[ "$status" != "$want_status" ]]; then
    fail "$path -> HTTP $status (expected $want_status)"
    return
  fi
  if [[ -n "$want_redirect" && "$redirect" != *"$want_redirect"* ]]; then
    fail "$path -> redirected to '$redirect' (expected *$want_redirect*)"
    return
  fi
  # PHP diagnostics, with or without html_errors/Xdebug formatting
  if grep -qE '(Fatal error|Parse error|Warning|Deprecated|Notice)(</b>)?: |Uncaught ' "$body"; then
    fail "$path printed a PHP error: $(grep -oE '(Fatal error|Parse error|Warning|Deprecated|Notice)(</b>)?: [^<]{0,120}' "$body" | head -1)"
  fi
  # The browser only runs our own script files (Content-Security-Policy in
  # includes/helpers.php), so a script written into the page would be dead
  grep -qi "^content-security-policy: .*script-src 'self';" "$WORK/headers" \
    || fail "$path is sent without the Content-Security-Policy"
  inline=$(tr '\n' ' ' < "$body" | grep -oE '<script[^>]*>|<[a-z][^<>]* on[a-z]+="[^"]*"' \
    | grep -vE '^<script[^>]* src=' | head -1)
  [[ -z "$inline" ]] || fail "$path has a script written into the page: $inline"
  # A form's button starts grey, and only assets/js/forms.js gives it its colour
  if grep -q 'aria-disabled="true"' "$body" && ! grep -q 'assets/js/forms\.js' "$body"; then
    fail "$path has a grey button that nothing turns on"
  fi
}

# CSRF token for this cookie jar's session, read from a page.
# Pages expose it in <meta name="csrf-token">, admin pages in a hidden field.
token() {
  local jar="$1" page="$2"
  curl -s -b "$jar" -c "$jar" "$BASE/$page" \
    | grep -oE '(name="csrf-token" content|name="csrf_token" value)="[a-f0-9]{64}"' \
    | grep -oE '[a-f0-9]{64}' | head -1
}

# login <jar> <email> [password] [1 for "Remember me"]
login() {
  local jar="$1" email="$2" password="${3:-$PASSWORD}" remember="${4:-}"
  curl -s -c "$jar" -b "$jar" -o /dev/null \
    --data-urlencode "email=$email" --data-urlencode "password=$password" -d "remember=$remember" \
    --data-urlencode "csrf_token=$(token "$jar" pages/login.php)" \
    "$BASE/actions/process-login.php"
}

echo "== Guest"
G="$WORK/guest"
for page in index.php pages/browse-services.php "pages/browse-services.php?category%5B%5D=4" \
            "pages/browse-services.php?expert=2&sort=price_low" "pages/browse-services.php?search%5B%5D=x&location%5B%5D=x" \
            pages/experts.php "pages/experts.php?category=leather" \
            "pages/service-details.php?id=1" "pages/expert-profile.php?id=1" "pages/expert-review.php?expert_id=1" pages/about.php pages/contact.php \
            pages/login.php pages/create-account.php pages/register-customer.php pages/register-expert.php \
            pages/terms.php pages/forgot-password.php "pages/reset-password.php?token=invalid" "pages/confirm-email.php?token=invalid" \
            admin/login.php; do
  expect "$G" "$page" 200
done
for page in pages/my-requests.php pages/wishlist.php pages/review.php pages/dashboard.php pages/my-services.php pages/my-requests-expert.php pages/my-reviews.php \
            "pages/messages.php?request=1" pages/add-service.php pages/profile.php "pages/submit-request.php?service=1"; do
  expect "$G" "$page" 302 login.php
done
expect "$G" admin/inquiries.php 302 admin/login.php
expect "$G" "pages/service-details.php?id=99999" 302 browse-services.php

# The location filter goes by state, and each card shows the city with it
checks=$((checks + 1))
page=$(curl -s "$BASE/pages/browse-services.php?location=Penang")
[[ "$page" == *'George Town, Penang'* && "$page" != *', Johor'* ]] || fail "the location filter doesn't find the experts of a state"

echo "== Search"
# finds <address>: Browse Services shows at least one service there
finds() {
  checks=$((checks + 1))
  page=$(curl -s -g "$BASE/$1")
  [[ "$page" == *'service-details.php?id='* ]] || fail "$1 shows no service"
}
# suggestions <what is typed, as part of an address>: where the suggestions for it lead
suggestions() {
  curl -s "$BASE/api/search-suggestions.php?q=$1" | grep -oE '"url":"[^"]+' | sed -E 's/^"url":"//; s#\\/#/#g'
}

# The home page shows the eight crafts, and its links lead to services
checks=$((checks + 1))
home=$(curl -s "$BASE/index.php")
[[ $(grep -c 'class="craft"' <<< "$home") == 8 ]] || fail "the home page doesn't show the eight crafts"
while read -r link; do finds "$link"; done \
  < <(grep -oE 'pages/browse-services\.php\?(category\[\]|search)=[^"]+' <<< "$home" | sort -u)
# Then four different services, none of them by an expert who isn't approved yet,
# the steps that "How it works" in the footer leads to, and the invitation for new experts. "Home" comes
# first in the header.
checks=$((checks + 2))
featured=$(grep -oE 'pages/service-details\.php\?id=[0-9]+' <<< "$home" | sort -u)
[[ $(grep -c 'class="featured-card"' <<< "$home") == 4 && $(wc -l <<< "$featured") == 4 && "$home" != *Songket* ]] \
  || fail "the home page doesn't show four different services of approved experts"
while read -r link; do expect "$G" "$link" 200; done <<< "$featured"
[[ "$home" == *'<li><a href="index.php" aria-current="page">Home</a></li>'*'id="craftsButton"'*'id="how-it-works"'*'class="join"'*'href="index.php#how-it-works"'* ]] \
  || fail "the home page lacks 'Home', 'How it works' or the invitation for experts"

# Suggestions: what people look for comes first, and none of them leads to an empty page
checks=$((checks + 1))
reply=$(curl -s "$BASE/api/search-suggestions.php?q=bag")
[[ "$reply" == '{"suggestions":[{"label":"Bag repair",'*'"Bag zipper replacement"'*'"Leather restoration"'* ]] \
  || fail "the suggestions for 'bag' are $reply"
for typed in al zip teddy 'photo&location=Penang' 'shoe&location=Johor'; do
  links=$(suggestions "$typed")
  checks=$((checks + 1))
  [[ -n "$links" ]] || fail "there are no suggestions for '$typed'"
  while read -r link; do finds "$link"; done <<< "$links"
done
checks=$((checks + 2))
[[ -z "$(suggestions 'bag&location=Penang')" ]] || fail "suggestions ignore the location"
code=$(curl -s -g -o /dev/null -w '%{http_code}' "$BASE/api/search-suggestions.php?q[]=bag")
[[ "$code" == 400 ]] || fail "suggestions for a list of words -> HTTP $code (expected 400)"

# Each word of a search counts, in any order, and "%" is a sign like any other
finds 'pages/browse-services.php?search=leather+wallet+repair'
finds 'pages/browse-services.php?search=repair+my+old+teddy+bears'
checks=$((checks + 1))
page=$(curl -s "$BASE/pages/browse-services.php?search=%25")
[[ "$page" != *'service-details.php?id='* ]] || fail "a search for % finds everything"

# When a filter changes, Browse Services asks for its results again: the same services as
# on the page, an address that leaves out what isn't possible, and how many there are
checks=$((checks + 2))
choice='category%5B%5D=7&category%5B%5D=5&min_price=100&max_price=20&location=Atlantis&sort=price_low'
shown() { grep -oE 'service-details\.php\?id=[0-9]+'; }
page=$(curl -s "$BASE/pages/browse-services.php?$choice" | shown)
reply=$(curl -s "$BASE/api/browse-services.php?$choice")
found=$(wc -l <<< "$page")
[[ -n "$page" && "$(shown <<< "$reply")" == "$page" && "$reply" == '{"url":"pages\/browse-services.php?category%5B%5D=5&category%5B%5D=7&min_price=20&max_price=100&sort=price_low","count":'"$found,"* ]] \
  || fail "Browse Services gets different results after a change: ${reply:0:300}"
reply=$(curl -s "$BASE/api/browse-services.php?only=count&$choice")
[[ "$reply" == "{\"count\":$found}" ]] || fail "Browse Services finds $found services, but counts $reply"

# Every service is there once, also without reviews. A number of stars finds only those that
# really have them, and the price slider keeps its ends, whatever is chosen.
checks=$((checks + 3))
page=$(curl -s "$BASE/pages/browse-services.php")
[[ $(grep -oE 'id="service[0-9]+"' <<< "$page" | sort -u | wc -l) == $(grep -c 'class="result"' <<< "$page") && "$page" == *'No reviews yet'* ]] \
  || fail "Browse Services shows a service twice, or leaves out those without reviews"
four=$(curl -s "$BASE/api/browse-services.php?rating=4")
five=$(curl -s "$BASE/api/browse-services.php?rating=5")
[[ "$four" == *'"count":5,'*'(1 review)'* && "$five" == *'"count":4,'* && "$four$five" != *'No reviews yet'* ]] \
  || fail "the minimum rating doesn't go by the reviews: ${four:0:120} ${five:0:120}"
slider=$(curl -s "$BASE/pages/browse-services.php?min_price=50&max_price=60" | grep -oE 'type="range" min="[0-9]+" max="[0-9]+"' | sort -u)
[[ "$slider" == 'type="range" min="35" max="120"' ]] || fail "the price slider doesn't go from the lowest to the highest price: $slider"

# Where a state has none, it offers the rest of Malaysia, and only if there are some
checks=$((checks + 1))
page=$(curl -s "$BASE/pages/browse-services.php?search=book&location=Johor")
none=$(curl -s "$BASE/pages/browse-services.php?search=qqqq&location=Johor")
[[ "$page" == *'href="pages/browse-services.php?search=book"'*'Search all Malaysia'* && "$none" != *'Search all Malaysia'* ]] \
  || fail "'Search all Malaysia' is missing, or leads to nothing"

# Service Details leads back to the list as it was
checks=$((checks + 1))
page=$(curl -s -g -e "$BASE/pages/browse-services.php?search=bag&category[]=7" "$BASE/pages/service-details.php?id=1")
[[ "$page" == *'href="pages/browse-services.php?search=bag&amp;category%5B%5D=7"'* ]] || fail "Service Details forgets the search it was found with"

# Its buttons belong to this service, and one without reviews says so instead of showing 0
checks=$((checks + 1))
page=$(curl -s "$BASE/pages/service-details.php?id=6")
[[ "$page" == *'"pages/submit-request.php?service=6"'* && "$page" == *'"pages/login.php?service=6&amp;then=chat"'* \
  && "$page" == *'No reviews yet'* && "$page" == *'No reviews for this service yet.'* && "$page" != *'class="stars'* ]] \
  || fail "Service Details has the buttons of another service, or a rating nobody gave"

echo "== Find experts"
# who <what the address asks for>: the first names of the experts, in their order
who() { curl -s "$BASE/pages/experts.php?$1" | grep -oE 'data-name="[^" ]+' | sed 's/.*"//' | tr '\n' ' '; }
checks=$((checks + 3))
[[ "$(who 'search=zip&category=leather')" == 'Daniel Alex ' ]] || fail "Find experts doesn't go by the search and the category together"
[[ "$(who 'near=George+Town%2C+Penang')" == 'Jason '* && "$(who 'near=Johor+Bahru%2C+Johor')" == 'Grace Nur '* ]] \
  || fail "Find experts doesn't put the nearest first"
[[ "$(who sort=rating)" == *'Daniel ' ]] || fail "Find experts doesn't put an expert without reviews last"

echo "== What a visitor wanted before the login"
# wish <service or expert> <word> [email]: the page after logging in for it
wish() {
  local jar="$WORK/wish"
  rm -f "$jar"
  curl -s -o /dev/null -w '%{redirect_url}' -c "$jar" -b "$jar" \
    --data-urlencode "email=${3:-michael@gmail.com}" --data-urlencode "password=$PASSWORD" \
    --data-urlencode "csrf_token=$(token "$jar" "pages/login.php?service=$1&expert=$1&then=$2")" \
    "$BASE/actions/process-login.php"
}
checks=$((checks + 5))
[[ "$(wish 6 request)" == */pages/submit-request.php?service=6 ]] || fail "a login doesn't lead on to the repair request"
[[ "$(wish 6 chat)" == */pages/service-details.php?id=6#chat ]] || fail "a login doesn't lead on to the chat with the expert"
[[ "$(wish 6 save)" == */pages/service-details.php?id=6 \
  && "$(curl -s -b "$WORK/wish" "$BASE/pages/service-details.php?id=6")" == *'data-service-id="6"'*'aria-pressed="true"'* ]] \
  || fail "a login doesn't save the service that was chosen"
[[ "$(wish 6 request alex@mendly.com)" == */pages/service-details.php?id=6 ]] || fail "an expert's login doesn't lead back to the service"
[[ "$(wish 6 https://example.com)" == */index.php ]] || fail "a link can choose the page after the login"
checks=$((checks + 1))   # an expert who didn't want anything starts with their work
[[ "$(wish 6 https://example.com alex@mendly.com)" == */pages/dashboard.php ]] || fail "an expert's login doesn't lead to the Dashboard"
checks=$((checks + 1))   # the same from the profile of an expert
[[ "$(wish 6 book)" == *'/pages/submit-request.php?service=6&from=expert' && "$(wish 6 message)" == */pages/messages.php?service=6 \
   && "$(wish 6 message alex@mendly.com)" == */pages/expert-profile.php?id=6 ]] || fail "a login doesn't lead on from a profile"
# The heart of an expert: their list comes back with the expert saved, and says so once
checks=$((checks + 1))
jar="$WORK/heart"
next=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$jar" -b "$jar" -d save=4 --data-urlencode 'list=pages/experts.php?search=doll' \
  --data-urlencode "csrf_token=$(token "$jar" pages/experts.php)" "$BASE/actions/favorite-expert.php")
list=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$jar" -b "$jar" -d email=michael@gmail.com --data-urlencode "password=$PASSWORD" \
  --data-urlencode "csrf_token=$(token "$jar" "${next#"$BASE"/}")" "$BASE/actions/process-login.php")
page=$(curl -s -b "$jar" -c "$jar" "$list")
[[ "$list" == */pages/experts.php?search=doll && "$page" == *data-saved=*'name="unsave" value="4"'* \
   && "$(curl -s -b "$jar" "$list")" != *data-saved=* ]] || fail "a login doesn't save the expert that was chosen: $next $list"

echo "== Customer"
C="$WORK/customer"
login "$C" emily@gmail.com
for page in index.php pages/my-requests.php "pages/my-requests.php?tab=active&search=bear&sort=oldest" \
            pages/wishlist.php pages/profile.php pages/messages.php \
            "pages/messages.php?request=4" "pages/messages.php?service=3&tab=unread&search=bear" "pages/messages.php?request=99999" \
            "pages/submit-request.php?service=3" "pages/service-details.php?id=1"; do
  expect "$C" "$page" 200
done
expect "$C" pages/dashboard.php 302 index.php
expect "$C" pages/my-services.php 302 index.php
expect "$C" pages/my-requests-expert.php 302 index.php
expect "$C" pages/review.php 302 'pages/my-requests.php?tab=completed&review='   # older links to a review
CT=$(token "$C" pages/my-requests.php)
checks=$((checks + 1))
reply=$(curl -s -b "$C" -H "X-CSRF-Token: $CT" -H 'Content-Type: application/json' \
  -d '{"request":1,"text":"Smoke test message"}' "$BASE/api/chat-send.php")
[[ "$reply" == '{"message":{"id":'* ]] \
  || fail "api/chat-send.php rejected a JSON message with a valid CSRF token: $reply"
checks=$((checks + 1))
reply=$(curl -s -b "$C" -H "X-CSRF-Token: $CT" -d service_id=3 "$BASE/api/toggle-favorite.php")
[[ "$reply" == *'"favorited"'* ]] \
  || fail "api/toggle-favorite.php rejected a request with a valid CSRF token"
# The hearts on the home page show it, and customers aren't invited to become experts
checks=$((checks + 1))
saved=$(grep -oE 'true|false' <<< "$reply" | head -1)
page=$(curl -s -b "$C" "$BASE/index.php" | tr -s '[:space:]' ' ')
[[ "$page" == *"aria-pressed=\"$saved\" data-service-id=\"3\""* && "$page" == *'aria-pressed="true" data-service-id="1"'* \
   && "$page" != *'class="join"'* ]] || fail "the home page doesn't show what a customer has saved"
# Saving an expert: twice is once, and only customers can, for somebody who is approved (7 isn't yet)
heart() { # <jar> <token> <what to do>
  curl -s -w ' %{http_code} ' -b "$1" -H 'Accept: application/json' -H "X-CSRF-Token: $2" -d "$3" "$BASE/actions/favorite-expert.php"
}
checks=$((checks + 1))
reply="$(heart "$C" "$CT" save=2)$(heart "$C" "$CT" save=2)$(heart "$C" "$CT" unsave=2)"
reply+="$(heart "$C" "$CT" save=7)$(heart "$C" wrong save=2)$(heart "$G" "$(token "$G" pages/experts.php)" save=2)"
[[ "$reply" == '{"saved":true} 200 {"saved":true} 200 {"saved":false} 200 '*' 404 '*' 403 '*' 401 ' ]] \
  || fail "an expert can't be saved, or by somebody who mustn't: $reply"
# Saved: a heart says what should be true afterwards, so the same twice is once. Undo brings a service
# back into its old place, and nobody can save one that customers don't see (10).
mark() { curl -s -w ' %{http_code} ' -b "$C" -H "X-CSRF-Token: $CT" -d "$1" "$BASE/api/toggle-favorite.php"; }
checks=$((checks + 1))
saved() { curl -s -b "$C" "$BASE/pages/wishlist.php${1:-}" | tr -s '[:space:]' ' '; }
order() { saved | grep -oE 'data-id="[0-9]+" data-saved="[0-9]+"' | tr '\n' ' '; }
before=$(order)
reply="$(mark 'service_id=1&save=1')$(mark 'service_id=1&save=0')$(mark 'service_id=1&save=0')$(saved | grep -c 'data-id="1"') "
reply+="$(mark 'service_id=1&save=1&undo=1')$(mark 'service_id=1&save=1&undo=1')$(mark 'service_id=10&save=1&undo=1')"
[[ "$reply" == '{"favorited":true} 200 {"favorited":false} 200 {"favorited":false} 200 0 {"favorited":true} 200 {"favorited":true} 200 '*' 404 ' \
   && -n "$before" && "$(order)" == "$before" ]] || fail "a service can't be saved, removed and put back: $reply"
# Both tabs, and what the buttons lead to. An expert and their services are saved apart.
checks=$((checks + 1))
number=$(saved | grep -oE 'data-id=' | wc -l | tr -d ' ')
heart "$C" "$CT" save=1 > "$WORK/body"
page=$(saved)
[[ "$page" == *">Services <span data-count=\"services\">$number</span>"*'data-count="experts">1</span>'*'href="pages/submit-request.php?service=1"'* \
   && "$(saved '?tab=experts')" == *'data-count="services">'"$number"'</span>'*'data-name="Alex Tan"'*'href="pages/login.php?expert=1&amp;then=message"'* ]] \
  || fail "Saved doesn't show what a customer has saved"
expect "$C" 'pages/login.php?expert=1&then=message' 302 'pages/messages.php?service='
checks=$((checks + 1))
page=$(curl -s -b "$C" "$BASE/api/chat-fetch.php?action=list")
[[ "$page" == *'"key":"request-1","title":"Louis Vuitton Bag"'*'"preview":"You: Smoke test message"'* ]] \
  || fail "api/chat-fetch.php doesn't list the conversations of a customer: ${page:0:300}"
# Both headers have the question before "Log out", and only for somebody who is logged in
checks=$((checks + 1))
for page in index.php pages/terms.php; do
  [[ "$(curl -s -b "$C" "$BASE/$page")" == *'id="logoutDialog"'*'<a href="actions/logout.php" class="btn btn-main">Log out</a>'* \
     && "$(curl -s "$BASE/$page")" != *logoutDialog* ]] || fail "$page doesn't ask before somebody logs out, or asks a guest"
done
# The chat of a service: for customers beside it, for everybody else a way there or none
checks=$((checks + 1))
page=$(curl -s -b "$C" "$BASE/pages/service-details.php?id=6")
[[ "$page" == *'data-chat="{&quot;key&quot;:&quot;service-6&quot;'*'href="pages/messages.php?service=6"'*'id="conversation"'*service-chat.js* \
   && "$(curl -s "$BASE/pages/service-details.php?id=6")" != *service-chat.js* ]] || fail "Service Details has no chat for a customer, or one for a guest"

echo "== Expert"
E="$WORK/expert"
login "$E" alex@mendly.com
for page in index.php pages/dashboard.php pages/my-services.php pages/my-requests-expert.php pages/add-service.php \
            pages/messages.php "pages/messages.php?request=12&quote=1" \
            "pages/add-service.php?id=1" pages/profile.php "pages/profile.php?tab=security" "pages/expert-profile.php?id=1" \
            "pages/expert-review.php?expert_id=1" pages/my-reviews.php "pages/my-reviews.php?show=unanswered&sort=lowest&page=9&review=x"; do
  expect "$E" "$page" 200
done
expect "$E" "pages/add-service.php?id=2" 302 my-services.php   # another expert's service
checks=$((checks + 1))   # the number of open requests on My services leads to exactly those
open=$(curl -s -b "$E" "$BASE/pages/my-services.php" | grep -oE 'service=1&amp;status=open"><span>[0-9]+' | grep -oE '[0-9]+$')
rows=$(curl -s -b "$E" "$BASE/pages/my-requests-expert.php?service=1&status=open" | grep -c 'id="request-[0-9]')
[[ "${open:-0}" -gt 0 && "$open" == "$rows" ]] || fail "a service has '$open' open requests, but the list shows $rows"
expect "$E" pages/my-requests.php 302 index.php
expect "$E" pages/review.php 302 pages/profile.php
expect "$E" "pages/submit-request.php?service=2" 302 service-details.php
checks=$((checks + 1))   # only customers have favorites
page=$(curl -s -b "$E" "$BASE/index.php")
[[ "$page" == *'class="featured-card"'* && "$page" != *wishlist-heart* && "$page" != *'class="join"'* ]] \
  || fail "the home page shows an expert hearts or the invitation to become one"
checks=$((checks + 1))
ET=$(token "$E" pages/my-requests-expert.php)
reply=$(curl -s -b "$E" -H "X-CSRF-Token: $ET" -d request_id=1 -d status=Completed "$BASE/api/update-request-status.php")
[[ "$reply" == *"t be moved to Completed"* ]] \
  || fail "api/update-request-status.php allowed skipping straight to Completed"

echo "== Expert profile"
expect "$G" pages/expert-profile.php 302 pages/experts.php
expect "$G" "pages/expert-profile.php?id=7" 404   # she isn't approved yet
# While an expert takes a break nobody can send them a request, whichever way they try
pause() { curl -s -o /dev/null -w '%{redirect_url}' -b "$E" -d "action=$1" -d "csrf_token=$ET" "$BASE/actions/service-action.php"; }
checks=$((checks + 1))
reply=$(pause pause)
expect "$C" "pages/submit-request.php?service=1" 302 "pages/expert-profile.php?id=1"
page=$(curl -s "$BASE/pages/expert-profile.php?id=1")
kept=$(saved)
reply+=$(curl -s -w ' %{http_code} ' -b "$C" -H 'Accept: application/json' -H "X-CSRF-Token: $CT" -d item_name=Bag -d repair_description=Torn \
  -d handover_method=chat "$BASE/pages/submit-request.php?service=1")
reply+=$(pause resume)
[[ "$reply" == *'msg=paused{"errors":{"form":"Alex isn'*' new requests right now."}} 422 '*msg=resumed \
   && "$page" == *'Not taking new requests'*'Find similar experts'* && "$page" != *profile-bar* ]] || fail "an expert gets requests during a break: $reply"
# On Saved such a service stays, and so does one that isn't offered any more. Neither can be requested.
checks=$((checks + 1))
shown() { curl -s -o /dev/null -b "$E" -d "action=$1" -d service_id=1 -d "csrf_token=$ET" "$BASE/actions/service-action.php"; }
shown deactivate
page=$(saved)
shown activate
[[ "$kept$page" != *'submit-request.php?service=1"'* && "$kept" == *'Not taking new requests'*'href="pages/messages.php?service=1"'* \
   && "$page" == *'Alex no longer offers this.'*'href="pages/expert-profile.php?id=1"><span>See Alex’s profile'* && "$(saved)" == *'submit-request.php?service=1"'* ]] \
  || fail "Saved doesn't say that a service can't be requested"

echo "== Admin"
A="$WORK/admin"
curl -s -c "$A" -b "$A" -o /dev/null -d username=admin --data-urlencode "password=$PASSWORD" \
  --data-urlencode "csrf_token=$(token "$A" admin/login.php)" "$BASE/admin/login.php"
expect "$A" admin/inquiries.php 200
expect "$A" "admin/inquiries.php?type=Question" 200

# An inquiry waits until an admin resolves it. Who it was is kept, and it can be taken back.
AT=$(token "$A" admin/inquiries.php)
decide() { # <jar> <token> <field=value>...
  local jar="$1" token="$2" fields=() field
  shift 2
  for field in "$@"; do fields+=(--data-urlencode "$field"); done
  curl -s -w ' HTTP %{http_code}' -b "$jar" -H 'Accept: application/json' -H "X-CSRF-Token: $token" "${fields[@]}" "$BASE/admin/inquiries.php"
}
inquiries() { curl -s -b "$A" "$BASE/admin/inquiries.php?$1" | tr -s '[:space:]' ' '; }
number() { grep -oE '"decision":[0-9]+' <<< "$1" | grep -oE '[0-9]+'; }
key=$(printf 'a%.0s' {1..32})

checks=$((checks + 1))
reply=$(decide "$G" "$(token "$G" index.php)" action=resolve id=1; decide "$C" "$CT" action=resolve id=1; decide "$A" "${AT/?????/00000}" action=resolve id=1
  decide "$A" "$AT" action=confirm id=1 "reply= " send_key="$key"; decide "$A" "$AT" action=reply id=1 reply=Hello send_key="$key"; decide "$A" "$AT" action=resolve id=999999)
[[ "$reply" == *'HTTP 401{'*'HTTP 401{'*'HTTP 403{'*'Write a reply first.'*'HTTP 422{'*'HTTP 409{'*'HTTP 404' ]] || fail "an inquiry can be decided by anybody, or without a reply: $reply"

checks=$((checks + 1))
reply=$(decide "$A" "$AT" action=confirm id=1 "reply=Hello <b>Emily</b>" send_key="$key")
again=$(decide "$A" "$AT" action=confirm id=1 "reply=Hello <b>Emily</b>" send_key="$key")
page=$(inquiries id=1)
[[ "$reply" == *'"said":"Emily\u2019s inquiry resolved"'*'HTTP 200' && "$again" == "$reply" && "$reply" != *@* \
   && "$page" == *'Replied from an email app, inquiry resolved</strong> <span>admin, '*'Hello &lt;b&gt;Emily&lt;/b&gt;</p>'*'Reopen inquiry'* ]] \
  || fail "an inquiry isn't resolved with its reply, or twice: $reply $again"

checks=$((checks + 1))
reply=$(decide "$A" "$AT" action=undo id=1 decision="$(number "$reply")")
again=$(decide "$A" "$AT" action=resolve id=1)
late=$(decide "$A" "$AT" action=undo id=1 decision=1)
[[ "$reply" == *'is waiting again"'*'HTTP 200' && "$late" == *'"isLate":true'*'HTTP 409' && "$(inquiries 'id=1')" == *'Resolving undone</strong>'* ]] \
  || fail "a decision can't be taken back, or somebody else's can: $reply $late"
decide "$A" "$AT" action=reopen id=1 decision="$(number "$again")" > /dev/null

# All the words of a search count, and a search that finds nothing says so
checks=$((checks + 1))
[[ "$(inquiries 'search=pickup+emily%40')" == *'1 found'*'<strong>Emily Tan</strong>'* && "$(inquiries 'search=zebra%25')" == *'No inquiries about “zebra%”'*'Clear search'* \
   && "$(inquiries '')" =~ Inquiries\ \<span\>([0-9]+)\<.*Waiting\ ([0-9]+)\</a\> && "${BASH_REMATCH[1]}" == "${BASH_REMATCH[2]}" ]] || fail "the queue of inquiries or its number is wrong"

echo "== CSRF"
# Requests without this session's token must be refused, even when logged in
checks=$((checks + 1))
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$C" -d service_id=1 "$BASE/api/toggle-favorite.php")
[[ "$code" == "403" ]] || fail "api/toggle-favorite.php accepted a POST without a CSRF token (HTTP $code)"
checks=$((checks + 1))
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$C" -H "X-CSRF-Token: wrong" -d service_id=1 "$BASE/api/toggle-favorite.php")
[[ "$code" == "403" ]] || fail "api/toggle-favorite.php accepted a wrong CSRF token (HTTP $code)"
checks=$((checks + 1))
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$E" -d service_id=10 -d action=delete "$BASE/actions/service-action.php")
[[ "$code" == "403" ]] || fail "actions/service-action.php accepted a form without a CSRF token (HTTP $code)"
checks=$((checks + 1))
code=$(curl -s -o /dev/null -w '%{http_code}' -d email=emily@gmail.com --data-urlencode "password=$PASSWORD" "$BASE/actions/process-login.php")
[[ "$code" == "403" ]] || fail "actions/process-login.php accepted a login without a CSRF token (HTTP $code)"

echo "== Help assistant (no AI key: built-in search + FAQ)"
GT=$(token "$G" index.php)
checks=$((checks + 1))
reply=$(curl -s -b "$G" -c "$G" -H "X-CSRF-Token: $GT" -H 'Content-Type: application/json' \
  -d '{"messages":[{"role":"user","text":"my teddy bear arm is torn"}]}' "$BASE/api/assistant.php")
[[ "$reply" == *'"source":"faq"'* && "$reply" == *'(service:4)'* ]] \
  || fail "api/assistant.php didn't suggest the plushie service: $reply"
checks=$((checks + 1))
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$G" -H 'Content-Type: application/json' \
  -d '{"messages":[{"role":"user","text":"hi"}]}' "$BASE/api/assistant.php")
[[ "$code" == "403" ]] || fail "api/assistant.php accepted a request without a CSRF token (HTTP $code)"

echo "== Expert approval"
# Farah Aziz signed up but hasn't been approved: customers must not see her
F="$WORK/farah"
login "$F" farah@mendly.com
farah_service=$(curl -s -b "$F" "$BASE/pages/my-services.php" | grep -oE 'add-service\.php\?id=[0-9]+' | head -1 | grep -oE '[0-9]+$')
checks=$((checks + 1))
page=$(curl -s -b "$F" "$BASE/pages/my-services.php")
[[ "$page" == *'being reviewed'* ]] || fail "a pending expert doesn't see the 'being reviewed' banner"
expect "$F" "pages/service-details.php?id=$farah_service" 200        # she can preview her own listing
expect "$G" "pages/service-details.php?id=$farah_service" 302 browse-services.php
checks=$((checks + 1))
page=$(curl -s "$BASE/pages/experts.php" "$BASE/pages/browse-services.php" "$BASE/api/browse-services.php")
[[ "$page" == *Farah* || "$page" == *Songket* ]] && fail "a pending expert is visible on the Experts or Browse pages"
checks=$((checks + 1))
page=$(curl -s -b "$F" "$BASE/pages/my-services.php?msg=added&service=$farah_service" "$BASE/pages/my-services.php?msg=activated")
[[ "$page" == *'once your profile is approved'* && "$page" != *'Customers can now see it'* ]] \
  || fail "a pending expert is told that customers see a service"

# A customer can ask about the services of approved experts, and an expert only
# writes in what a customer has started. A refusal is the same whether or not
# there is such a conversation, so nobody finds out who writes to whom.
write() { # <jar> <what it is about, as JSON> [text]
  curl -s -w ' HTTP %{http_code}' -b "$1" -H "X-CSRF-Token: $(token "$1" index.php)" \
    -H 'Content-Type: application/json' -d "{$2,\"text\":\"${3:-Smoke test hello}\"}" "$BASE/api/chat-send.php"
}
fetch() { curl -s -w ' HTTP %{http_code}' -b "$1" "$BASE/api/chat-fetch.php?$2"; } # <jar> <question>
refused=$(write "$E" '"request":99999')
checks=$((checks + 1))
[[ "$refused" == *'HTTP 403' && "$(write "$F" '"request":4')" == "$refused" && "$(write "$F" '"conversation":1')" == "$refused" \
   && "$(fetch "$F" action=list)" == '{"list":{"rows":[],'* ]] || fail "a pending expert can write to a customer"
checks=$((checks + 1))
[[ "$(write "$E" '"request":4')" == "$refused" && "$(write "$E" '"service":1')" == "$refused" && "$(write "$E" '"service":2')" == "$refused" ]] \
  || fail "an expert can write to a customer who never sent them anything"
checks=$((checks + 1))
[[ "$(write "$C" "\"service\":$farah_service")" == "$refused" && "$(write "$C" '"service":99999')" == "$refused" ]] \
  || fail "a customer can write to an expert who isn't approved"

expect "$F" pages/my-services.php 200        # nobody has asked for her service yet, so it can be deleted

# An admin decides about her. What is missing is asked for first, and her answer opens it again.
expect "$A" admin/experts.php 200
farah_id=$(curl -s -b "$A" "$BASE/admin/experts.php" | grep -oE 'data-id="[0-9]+"' | head -1 | grep -oE '[0-9]+')
apply() { # <jar> <token> <field=value>...: the same as decide(), about an expert
  local jar="$1" token="$2" fields=() field
  shift 2
  for field in "$@"; do fields+=(--data-urlencode "$field"); done
  curl -s -w ' HTTP %{http_code}' -b "$jar" -H 'Accept: application/json' -H "X-CSRF-Token: $token" "${fields[@]}" "$BASE/admin/experts.php"
}
applications() { curl -s -b "$A" "$BASE/admin/experts.php?$1" | tr -s '[:space:]' ' '; }
step() { applications "id=$1" | grep -oE 'name="(seen|decision)" value="[0-9]+' | head -1 | grep -oE '[0-9]+$'; }
details() { # <jar> <field>...: what an expert sends
  curl -s -w ' HTTP %{http_code}' -b "$1" -H 'Accept: application/json' -H "X-CSRF-Token: $(token "$1" index.php)" "${@:2}" "$BASE/actions/send-details.php"
}

checks=$((checks + 1))
reply=$(apply "$G" "$(token "$G" index.php)" action=approve id="$farah_id"; apply "$F" "$(token "$F" index.php)" action=approve id="$farah_id"
  apply "$A" "${AT/?????/00000}" action=approve id="$farah_id"; apply "$A" "$AT" action=reject id="$farah_id" "note=  "
  apply "$A" "$AT" action=reject id="$farah_id" "note=$(printf 'a%.0s' {1..256})"; apply "$A" "$AT" action=approve id=1 seen=9; apply "$A" "$AT" action=approve id=999999)
[[ "$reply" == *'HTTP 401{'*'HTTP 401{'*'HTTP 403{'*'Add a reason. Farah will see it.'*'HTTP 422{'*'Use 255 characters at most.'*'HTTP 422{'*'HTTP 404{'*'HTTP 404' ]] \
  || fail "an application can be decided by anybody, or without a reason: $reply"

checks=$((checks + 1))
png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
base64 -d <<< "$png" > "$WORK/detail.png"
reply=$(apply "$A" "$AT" action=ask id="$farah_id" seen=0 'note=Photos of <b>batik</b>?'; apply "$A" "$AT" action=ask id="$farah_id" seen="$(step "$farah_id")" note=Again)
asked=$(step "$farah_id")
page="$(curl -s -b "$F" "$BASE/pages/dashboard.php" "$BASE/pages/application.php")"
wrong="$(details "$F" -d request="$asked" -d answer=)$(details "$E" -d request="$asked" -d answer=Mine)"
answer=$(details "$F" -F request="$asked" -F 'answer=Here they are' -F "photos[]=@$WORK/detail.png")
late=$(apply "$A" "$AT" action=approve id="$farah_id" seen="$asked")
photo=$(applications "id=$farah_id" | grep -oE 'api/application-photo.php\?id=[0-9]+' | head -1)
codes=$(for jar in "$A" "$F" "$E" "$C" "$G"; do curl -s -o /dev/null -w '%{http_code} ' -b "$jar" "$BASE/$photo"; done)
[[ "$reply" == *'Sent to Farah'*'HTTP 200{'*'Already asked'*'HTTP 409' && "$page" == *'Photos of &lt;b&gt;batik&lt;/b&gt;?'*'Send details'*'Submit details'* \
   && "$wrong" == *'HTTP 422{'*'HTTP 409'* && "$answer" == *'"success":true'*'HTTP 200' && "$late" == *'New details from Farah'*'HTTP 409' \
   && "$codes" == '200 200 404 404 404 ' && "$(curl -s "$BASE/pages/experts.php")" != *Farah* ]] \
  || fail "asking for details doesn't work: $reply $wrong $answer $late $codes"

checks=$((checks + 1))
reply=$(apply "$A" "$AT" action=reject id="$farah_id" seen="$(step "$farah_id")" 'note=No <i>photos</i>')
page="$(curl -s -b "$F" "$BASE/pages/dashboard.php") $(applications show=done)"
late=$(apply "$A" "$AT" action=approve id="$farah_id" seen="$(number "$reply")")
back=$(apply "$A" "$AT" action=undo id="$farah_id" decision=1; apply "$A" "$AT" action=undo id="$farah_id" decision="$(number "$reply")")
[[ "$reply" == *'"said":"Farah rejected"'*'HTTP 200' && "$page" == *'No &lt;i&gt;photos&lt;/i&gt;'*'Rejected: No &lt;i&gt;photos&lt;/i&gt;'* && "$late" == *'Already rejected'*'HTTP 409' \
   && "$back" == *'HTTP 409{'*'Farah is waiting again'*'HTTP 200' && "$(applications 'search=batik+melaka')" == *'1 found'*'Farah Aziz'* \
   && "$(applications '')" =~ applications\ \<span\>([0-9]+)\<.*Waiting\ ([0-9]+)\</a\> && "${BASH_REMATCH[1]}" == "${BASH_REMATCH[2]}" ]] \
  || fail "an application can't be rejected and taken back: $reply $late $back"

# The admin approves her...
apply "$A" "$AT" action=approve id="$farah_id" seen="$(step "$farah_id")" > "$WORK/body"
# ...and now customers can see her
checks=$((checks + 1))
page=$(curl -s "$BASE/pages/experts.php")
[[ "$page" == *Farah* ]] || fail "an approved expert doesn't appear on the Experts page"
checks=$((checks + 1))
page=$(curl -s -b "$F" "$BASE/pages/my-services.php?msg=added&service=$farah_service")
[[ "$page" == *"Customers can now see it <a href=\"pages/service-details.php?id=$farah_service\">"* ]] \
  || fail "an approved expert isn't told that customers see a new service"
expect "$G" "pages/service-details.php?id=$farah_service" 200
# The About page must count the experts and services that customers can see now
checks=$((checks + 1))
experts=$(curl -s "$BASE/pages/experts.php" | grep -c '<li class="expert"')
services=$(curl -s "$BASE/pages/browse-services.php" | grep -oE 'id="resultCount"[^>]*>[0-9]+' | grep -oE '[0-9]+$')
figures=$(curl -s "$BASE/pages/about.php" | grep -oE 'php"><strong>[0-9]+' | sed 's/.*>//' | tr '\n' ' ')
[[ "$figures" == "$experts $services " ]] \
  || fail "the About page counts '$figures', but customers can see $experts experts and $services services"

echo "== Messages"
# Siti asks Sarah about a service. That starts a conversation, but only with the first message, and never a request.
T="$WORK/siti"
S="$WORK/sarah"
login "$T" siti@gmail.com
login "$S" sarah@mendly.com
TT=$(token "$T" pages/my-requests.php)
its() { grep -oE "\"$2\":\"?[^\",}]+" <<< "$1" | head -1 | sed -E 's/^"[a-z_]+":"?//'; } # <answer> <name>: the first value with it
question() { # <jar> <token> <file> [key]: a photo of the lace of service 2, and words to it
  curl -s -w ' HTTP %{http_code}' -b "$1" -H "X-CSRF-Token: $2" -F service=2 --form-string 'text=Can you keep <this> lace?' \
    --form-string "send_key=${4:-}" -F "attachment=@$3;type=image/png" "$BASE/api/chat-upload.php"
}
number_of_requests() { curl -s -b "$T" "$BASE/pages/my-requests.php" | grep -c '<article class="request-card"'; }
before=$(number_of_requests)
curl -s -o "$WORK/lace.png" "$BASE/assets/images/x.png"
printf 'This is not a photo.' > "$WORK/words.png"
checks=$((checks + 1))
page=$(fetch "$T" 'action=messages&service=2')
[[ "$page" == *'"messages":[]'*'"started":false'*'"price":"From RM'*'120"'*'"questions":["'* && "$(fetch "$T" 'action=list')" != *service-2* ]] \
  || fail "a conversation is there before its first message: ${page:0:300}"
checks=$((checks + 1))
[[ "$(question "$T" "$TT" "$WORK/words.png")" == *'HTTP 422' && "$(write "$T" '"service":2' ' ')" == *'HTTP 422' && "$(question "$T" wrong "$WORK/lace.png")" == *'HTTP 403' \
   && "$(fetch "$T" 'action=list')" != *service-2* ]] || fail "a message without words, a wrong file or a wrong token starts a conversation"
# The same message sent twice arrives once, with its photo and its words
key=$(printf 'cd%.0s' {1..16})
checks=$((checks + 1))
reply=$(question "$T" "$TT" "$WORK/lace.png" "$key")
photo=$(its "$reply" file | tr -d '\\')
again=$(question "$T" "$TT" "$WORK/lace.png" "$key")
page=$(fetch "$S" action=list)
[[ "$reply" == *'"text":"Can you keep <this> lace?"'*'HTTP 200' && "$again" == "$reply" && "$photo" == api/chat-file.php* \
   && "$page" == *'"person":"Siti Aminah","preview":"Can you keep <this> lace?"'*'"unread":1'* && "$(number_of_requests)" == "$before" ]] \
  || fail "a question about a service doesn't arrive, arrives twice, or makes a request: $reply"
# Only the two of them get the photo, and see or answer what they write
checks=$((checks + 1))
seen=""
for jar in "$T" "$S" "$E" "$C" "$WORK/nobody"; do
  seen="$seen$(curl -s -o "$WORK/got" -w '%{http_code}' -b "$jar" "$BASE/$photo")$(cmp -s "$WORK/got" "$WORK/lace.png" && echo ' it') "
done
[[ "$seen" == '200 it 200 it 404 404 401 ' ]] || fail "the photo of a message goes to: $seen"
talk="${page%%\",\"title*}"        # the first one in Sarah's list: conversation-12
talk="conversation=${talk##*-}"
last=$(its "$reply" id)
checks=$((checks + 1))
seen=""
for jar in "$E" "$C" "$WORK/nobody"; do
  seen="$seen$(fetch "$jar" "action=messages&$talk" | grep -oE '[0-9]+$') $(fetch "$jar" "action=poll&after=0&$talk" | grep -oE '[0-9]+$') $(write "$jar" "\"${talk/=/\":}" | grep -oE '[0-9]+$') "
done
[[ "$seen" == '403 403 403 403 403 403 401 401 401 ' ]] || fail "a conversation is open to others: $seen"
# Read is what the other one has seen, and nothing else: not what was only fetched
read_up_to() { curl -s -w ' HTTP %{http_code}' -b "$1" -H "X-CSRF-Token: $(token "$1" index.php)" -d "$talk" -d "up_to=$last" "$BASE/api/chat-read.php"; }
unread() { curl -s -b "$1" "$BASE/index.php" | grep -oE 'data-unread( hidden)?><b>[0-9]+' | head -1 | grep -oE '[0-9]+$'; }
checks=$((checks + 1))
new=$(unread "$S")
fetch "$S" "action=messages&$talk" > /dev/null
[[ "$(unread "$S")" == "$new" && "$(read_up_to "$E")" == *'HTTP 403' && "$(fetch "$T" 'action=messages&service=2')" == *'"read":0'* \
   && "$(read_up_to "$S")" == "{\"unread\":$((new - 1))} HTTP 200" && "$(unread "$S")" == $((new - 1)) && "$(fetch "$T" 'action=messages&service=2')" == *"\"read\":$last"* ]] \
  || fail "a message counts as read before it was seen, or never does"
# The answer comes with the next question of the page, and only what is new
checks=$((checks + 1))
new=$(unread "$T")
write "$S" "\"${talk/=/\":}" 'Yes, I can.' > /dev/null
page=$(fetch "$T" "action=poll&service=2&after=$last")
[[ "$page" == *'"text":"Yes, I can."'*"\"unread\":$((new + 1))"* && "$page" != *'<this> lace'* ]] || fail "the answer of an expert doesn't arrive by itself: ${page:0:300}"
# Older ones come when somebody looks for them
checks=$((checks + 1))
for i in {1..30}; do
  curl -s -o /dev/null -b "$T" -H "X-CSRF-Token: $TT" -H 'Content-Type: application/json' -d "{\"service\":2,\"text\":\"Number $i.\"}" "$BASE/api/chat-send.php"
done
page=$(fetch "$T" 'action=messages&service=2')
older=$(fetch "$T" "action=messages&service=2&before=$(its "$page" id)")
[[ "$(grep -o '"text":' <<< "$page" | wc -l)" == 30 && "$page" == *'Number 1.'*'Number 30.'*'"more":true'* && "$(grep -o '"text":' <<< "$older" | wc -l)" == 2 && "$older" == *'"more":false'* ]] \
  || fail "a long conversation doesn't come in parts, or loses something in between"
# Two repairs with the same expert stay apart
checks=$((checks + 1))
write "$C" '"request":4' 'Only about the bear.' > /dev/null
[[ "$(fetch "$C" 'action=messages&request=4')" == *'Only about the bear.'* && "$(fetch "$C" 'action=messages&request=15')" != *'Only about the bear.'* ]] \
  || fail "two requests to the same expert share a conversation"
# The search looks at people, items, services and messages, and "%" is a sign like any other
checks=$((checks + 1))
found() { fetch "$C" "action=list&search=$1" | grep -oE '"key":"[a-z]+-[0-9]+' | sed 's/.*"//' | sort | tr '\n' ' '; }
[[ "$(found 'grace+teddy')" == 'request-4 ' && "$(found 'only+about+bear')" == 'request-4 ' && "$(found sarah)" == 'service-2 ' && "$(found '%25')" == '' ]] \
  || fail "the search in Messages finds the wrong conversations: $(found 'grace+teddy') $(found 'only+about+bear') $(found sarah) $(found '%25')"

echo "== Repair requests"
# ask <field=value>...: sends the form of service 1 as the customer. With ACCEPT=application/json it
# prints the answer that the page's script gets, otherwise where the form goes.
ask() {
  local fields=() field
  for field in "$@"; do fields+=(--form-string "$field"); done
  curl -s -w '%{redirect_url}' -b "$C" -H "Accept: ${ACCEPT:-text/html}" --form-string "csrf_token=$CT" "${fields[@]}" \
    "${PHOTOS[@]}" "$BASE/pages/submit-request.php?service=1"
}
# My requests with the newest first (it begins with what needs an answer otherwise), and its first card
requests() { curl -s -b "$C" "$BASE/pages/my-requests.php?sort=newest"; }
first_card() {
  local page="${1#*'<article class="request-card"'}"
  printf '%s' "${page%%'</article>'*}"
}
PHOTOS=()

# Newest and oldest go by the time a request was sent, and by its number if that is the same
sent() {
  curl -s -b "$C" "$BASE/pages/my-requests.php?sort=$1" | grep -oE 'data-sent="[0-9]+" data-number="[0-9]+"' | tr -cs '0-9\n' ' '
}
checks=$((checks + 1))
page=$(sent newest)
[[ -n "$page" && "$page" == "$(sort -k1,1nr -k2,2nr <<< "$page")" && "$(sent oldest)" == "$(sort -k1,1n -k2,2n <<< "$page")" ]] \
  || fail "My requests isn't in the order in which the requests were sent"

# What is missing or can't be is refused, field by field, and nothing is saved
before=$(requests | grep -c '<article class="request-card"')
checks=$((checks + 1))
reply=$(ACCEPT=application/json ask "item_name= " repair_description= "brand=$(printf 'x%.0s' {1..101})" \
  preferred_date=2020-02-29 handover_method=drone)
[[ "$reply" == '{"errors":{'*'"brand":'*'"item_name":'*'"repair_description":'*'"preferred_date":'*'"handover_method":'* ]] \
  || fail "a request with five mistakes is answered with: $reply"
checks=$((checks + 1))
reply=$(ACCEPT=application/json ask "item_name=Bag" "repair_description=Torn" preferred_date=2999-02-29)
[[ "$reply" == *'"preferred_date":'* ]] || fail "a repair can be asked for on a day that isn't in the calendar: $reply"
# A browser without scripts gets the page again, with the words that were typed
checks=$((checks + 1))
page=$(ask "item_name=Bag <b>" repair_description=)
[[ "$page" == *'value="Bag &lt;b&gt;"'*'Please describe what needs fixing.'* ]] || fail "the form loses what was typed after a mistake"
checks=$((checks + 1))
cp "$0" "$WORK/script.png"
PHOTOS=(-F "reference_images[]=@$WORK/script.png")
reply=$(ACCEPT=application/json ask "item_name=Bag" "repair_description=Torn")
[[ "$reply" == *'"reference_images":"script.png '* ]] || fail "a file that only calls itself a photo is answered with: $reply"
checks=$((checks + 1))
[[ "$(requests | grep -c '<article class="request-card"')" == "$before" ]] || fail "a request with mistakes was saved"

# A customer sends five photos: the expert must get every one, in that order,
# and other experts none
PHOTOS=()
for name in x facebook instagram facebook-colored instagram-colored; do
  curl -s -o "$WORK/$name.png" "$BASE/assets/images/$name.png"
  cat "$WORK/$name.png" >> "$WORK/photos-sent"
  PHOTOS+=(-F "reference_images[]=@$WORK/$name.png")
done
soon=$(php -r 'echo date("Y-m-d", strtotime("+40 days"));')
soon_in_words=$(php -r 'echo date("j F Y", strtotime("+40 days"));')
soon_in_short=$(php -r 'echo date("j M Y", strtotime("+40 days"));')
request=("item_name=Smoke test bag" "brand=Smoke & Sons" "repair_description=The strap is torn."
         "preferred_date=$soon" handover_method=courier)
checks=$((checks + 1))
where=$(ask "${request[@]}")
[[ "$where" == */pages/my-requests.php ]] || fail "a request with five photos wasn't accepted (went to '$where')"
# It is the first one on My requests, which says once that it was sent
checks=$((checks + 1))
page=$(requests)
first=$(first_card "$page")
[[ "$page" == *'class="request-sent"'*'Alex will review your request'* && "$first" == *'Smoke test bag'*'Awaiting quote'* \
   && "$first" == *Courier* && "$first" == *'Smoke &amp; Sons'* && "$first" == *"$soon_in_words"* && "$first" == *photo=request-* \
   && "$first" != *'data-act="review"'* ]] || fail "My requests doesn't show the new request with its details"
checks=$((checks + 1))
[[ "$(requests)" != *'class="request-sent"'* ]] || fail "My requests says again that a request was sent"
# A second click, or a reload, sends the same request
checks=$((checks + 1))
reply=$(ACCEPT=application/json ask "${request[@]}")
[[ "$reply" == *'"next":'*'my-requests.php'* && "$(requests | grep -c '<article class="request-card"')" == $((before + 1)) ]] \
  || fail "the same request can be sent twice: $reply"

checks=$((checks + 1))
page=$(curl -s -b "$E" "$BASE/pages/my-requests-expert.php")
for path in $(grep -oE 'api/photo.php\?photo=request-[0-9]+' <<< "$page" | awk '!seen[$0]++'); do
  curl -s -b "$E" "$BASE/$path" >> "$WORK/photos-shown"
done
cmp -s "$WORK/photos-sent" "$WORK/photos-shown" \
  || fail "the expert doesn't see the five photos of a request, in the customer's order"
checks=$((checks + 1))
[[ "$page" == *'Smoke test bag'*Courier*"$soon_in_short"* ]] || fail "the expert doesn't see the preferred date and the handover"
checks=$((checks + 1))
O="$WORK/other-expert"
login "$O" sarah@mendly.com
page=$(curl -s -b "$O" "$BASE/pages/my-requests-expert.php")
[[ "$page" == *request-row* && "$page" != *photo=request-* && "$(curl -s -o /dev/null -w '%{http_code}' -b "$O" "$BASE/$path") $(curl -s -o /dev/null -w '%{http_code}' "$BASE/$path")" == '404 404' ]] \
  || fail "an expert sees photos that were sent to someone else"

# Only the customer can cancel it, only once, and the expert is told in the chat
cancel() { curl -s -o /dev/null -w '%{redirect_url}' -b "$1" -d request_id="$request_id" -d csrf_token="$2" "$BASE/actions/cancel-request.php"; }
request_id=$(grep -oE 'name="request_id" value="[0-9]+"' <<< "$first" | grep -oE '[0-9]+' | head -1)
M="$WORK/michael"
login "$M" michael@gmail.com
MT=$(token "$M" pages/my-requests.php)
checks=$((checks + 1))
[[ "$(cancel "$M" "$MT")" == *cancel_error=1 && "$(cancel "$C" "$CT")" == *cancelled=1 && "$(cancel "$C" "$CT")" == *cancel_error=1 ]] \
  || fail "a request can be cancelled by someone else, not at all, or twice"
checks=$((checks + 1))
first=$(first_card "$(requests)")
[[ "$first" == *'Smoke test bag'*badge-cancelled* && "$first" != *cancel-form* && "$first" != *'class="stages"'* ]] || fail "a cancelled request isn't shown as cancelled"
checks=$((checks + 1))
page=$(fetch "$E" action=list)
[[ "$page" == *"\"key\":\"request-$request_id\",\"title\":\"Smoke test bag\""*'"preview":"Request cancelled"'* ]] || fail "the expert isn't told that a request was cancelled"

echo "== Quotations and collection"
# change <jar> <token> <endpoint> <field=value>...: prints the answer and its status
change() {
  local jar="$1" token="$2" endpoint="$3" fields=() field
  shift 3
  for field in "$@"; do fields+=(--form-string "$field"); done
  curl -s -w ' HTTP %{http_code}' -b "$jar" -H "X-CSRF-Token: $token" "${fields[@]}" "${PHOTOS[@]}" "$BASE/api/$endpoint.php"
}
# quote <jar> <token> <the version it follows> <amount>: two parts, and a total that isn't theirs
quote() {
  change "$1" "$2" send-quotation request_id="$purse" based_on="$3" "estimated_duration=3-5 days" total=1 \
    "description[]=New zip" "amount[]=$4" "description[]=Clean <b>" "amount[]=RM 15.50"
}
answer() { change "$1" "$2" answer-quotation request_id="$purse" quotation_id="$3" answer="$4" "reason=${5:-}"; }
step() { change "$E" "$ET" update-request-status request_id="$purse" status="$1"; }
collect() {
  change "$C" "$CT" arrange-collection request_id="$purse" based_on=0 method=courier preferred_date="$soon" "message=Courier for the purse, please" send_key="$(printf 'ab%.0s' {1..16})"
}
arrange() { change "$1" "$2" arrange-collection request_id="$purse" based_on="$plan" step="$3" "courier_name=Pos Laju" "tracking_number=${4-EN 123 MY}"; }
its_quotation() { grep -oE '&quot;quotation&quot;:[0-9]+' <<< "$first" | grep -oE '[0-9]+'; }
OT=$(token "$O" pages/my-requests-expert.php)
# An expert can say no to a request, once and with a reason that the customer reads
refuse() { change "$1" "$2" update-request-status request_id="$3" status=Cancelled from="$4" reason="$5"; }
PHOTOS=()
ask "item_name=Smoke test scarf" "repair_description=It is torn." > /dev/null
scarf=$(first_card "$(requests)" | grep -oE 'id="request-[0-9]+"' | grep -oE '[0-9]+' | head -1)
checks=$((checks + 1))
[[ "$(refuse "$O" "$OT" "$scarf" Pending No)" == *'HTTP 403' && "$(refuse "$E" "$ET" "$scarf" Pending ' ')" == *'"reason":'*'HTTP 422' \
   && "$(refuse "$E" "$ET" "$scarf" Accepted No)" == *'HTTP 409' && "$(refuse "$E" "$ET" "$scarf" Pending 'Fully <booked>')" == *'"success":true'* \
   && "$(refuse "$E" "$ET" "$scarf" Pending Again)" == *'HTTP 409' \
   && "$(first_card "$(requests)")" == *badge-cancelled*'Alex declined this request'*'Fully &lt;booked&gt;'* ]] \
  || fail "an expert can't decline a request with a reason, or somebody else can"
PHOTOS=(-F "reference_images[]=@$WORK/x.png" -F "reference_images[]=@$WORK/facebook.png")
ask "item_name=Smoke test purse" "repair_description=The zip is stuck." > /dev/null
PHOTOS=()
purse=$(first_card "$(requests)" | grep -oE 'id="request-[0-9]+"' | grep -oE '[0-9]+' | head -1)

checks=$((checks + 1))
[[ -n "$purse" && "$(step Accepted)" == *'HTTP 409' && "$(step 'In Progress')" == *'HTTP 409' ]] \
  || fail "a repair can begin before the customer has accepted a quotation"
checks=$((checks + 1))
[[ "$(quote "$O" "$OT" 0 45)" == *'HTTP 403' && "$(quote "$C" "$CT" 0 45)" == *'HTTP 401' && "$(quote "$E" wrong 0 45)" == *'HTTP 403' \
   && "$(quote "$E" "$ET" 0 45.555)" == *'"amount-0":'*'HTTP 422' ]] || fail "somebody else can send a quotation, or one with a wrong amount"
# What the expert has typed so far is kept as it is, for nobody else, until the quotation is sent
draft() { change "$1" "$2" quotation-draft request_id="$purse" based_on=0 "description[]=Half a zip" "amount[]=4."; }
kept() { curl -s -w ' HTTP %{http_code}' -b "$1" "$BASE/api/quotation-draft.php?request=$purse"; }
checks=$((checks + 1))
[[ "$(draft "$O" "$OT")" == *'HTTP 403' && "$(draft "$C" "$CT")" == *'HTTP 401' && "$(draft "$E" "$ET")" == *'"success":true'* && "$(kept "$O")" == *'HTTP 403' \
   && "$(kept "$E")" == *'"is_draft":true,"items":[{"description":"Half a zip","amount":"4."}]'* && "$(first_card "$(requests)")" != *'Half a zip'* ]] || fail "a draft isn't kept, or somebody else gets it"
checks=$((checks + 1))
[[ "$(change "$O" "$OT" quotation-draft request_id="$purse" delete=1)" == *'HTTP 403' && "$(kept "$E")" == *'"is_draft":true'* \
   && "$(change "$E" "$ET" quotation-draft request_id="$purse" delete=1)" == *'"success":true'* && "$(kept "$E")" == *'"is_draft":false'* ]] || fail "a draft can't be deleted, or by somebody else"
# The server adds it up, and the customer can answer it
checks=$((checks + 1))
reply=$(quote "$E" "$ET" 0 1,045)
[[ "$(kept "$E")" == *'"is_draft":false,"items":[{"description":"New zip","amount":"1045"}'* ]] || fail "a draft is still there after its quotation was sent"
first=$(first_card "$(requests)")
[[ "$reply" == *'"success":true'* && "$first" == *'Clean &lt;b&gt;'*15.50*'&quot;state&quot;:&quot;open&quot;'*'Quote ready'*'Review quote'*'Current quote'*1,060.50* && -n "$(its_quotation)" ]] \
  || fail "the customer doesn't see the quotation of RM 1,060.50 (the expert got: $reply)"
# A no leaves the request open, and the expert reads why
checks=$((checks + 1))
old=$(its_quotation)
[[ "$(answer "$M" "$MT" "$old" accept)" == *'HTTP 403' && "$(answer "$C" "$CT" "$old" decline 'Too much <for> me')" == *'"success":true'* \
   && "$(first_card "$(requests)")" == *'Awaiting quote'*'Earlier quotes'*Declined*1,060.50* && "$(curl -s -b "$E" "$BASE/pages/my-requests-expert.php")" == *'Too much &lt;for&gt; me'* ]] \
  || fail "a quotation can be answered by someone else, or the customer can't decline it"
# The next one takes its place, below the starting price: the old one can't be accepted any more, the new one only once
checks=$((checks + 1))
[[ "$(quote "$E" "$ET" 0 45)" == *'HTTP 409' && "$(quote "$E" "$ET" 1 45)" == *'"success":true'* ]] || fail "a new quotation can't follow, or one from an old page can"
first=$(first_card "$(requests)")
new=$(its_quotation)
checks=$((checks + 1))
[[ "$(answer "$C" "$CT" "$old" accept)" == *'HTTP 409' && "$(answer "$C" "$CT" "$new" accept)" == *'"success":true'* \
   && "$(answer "$C" "$CT" "$new" decline)" == *'HTTP 409' && "$(quote "$E" "$ET" 2 60)" == *'HTTP 409' ]] || fail "an old quotation can be accepted, the last one can't, or it can change after that"
checks=$((checks + 1))
request_id="$purse"
first=$(first_card "$(requests)")
[[ "$first" == *badge-accepted*'Agreed quote'*60.50*'Earlier quotes'* && "$first" != *'Current quote'* && "$first" != *cancel-form* && "$(cancel "$C" "$CT")" == *cancel_error=1 ]] || fail "an accepted request isn't shown as accepted, or can still be cancelled"
# Only what is ready can be collected, and what has begun can't be cancelled. The same message sent twice arrives once,
# about that request.
checks=$((checks + 1))
[[ "$(collect)" == *'HTTP 409' && "$(step 'In Progress')" == *'"success":true'* && "$(refuse "$E" "$ET" "$purse" Accepted 'Too late')" == *'HTTP 409' \
   && "$(step 'Ready for Collection')" == *'"success":true'* ]] || fail "a repair can be collected before it is ready, cancelled after it has begun, or never gets there"
checks=$((checks + 1))
reply="$(collect) $(collect)"
page=$(fetch "$E" "action=messages&request=$purse")
plan=$(its "$page" arrangement)
[[ "$reply" == *'"success":true'*'"success":true'* && "$(grep -o 'Courier for the purse, please' <<< "$page" | wc -l)" -eq 1 && -n "$plan" \
   && "$(curl -s -b "$E" "$BASE/pages/my-requests-expert.php")" == *"Courier, $soon_in_short"* && "$(first_card "$(requests)")" == *badge-ready* ]] \
  || fail "the expert doesn't get the message about the collection, or more than once: $reply"
# The expert says yes to it, not the customer, and nobody to an older one. Then it can go to the courier. It stays ready.
checks=$((checks + 1))
[[ "$(arrange "$C" "$CT" confirm)" == *'HTTP 409' && "$(arrange "$O" "$OT" confirm)" == *'HTTP 403' \
   && "$(plan=0 arrange "$E" "$ET" confirm)" == *'HTTP 409' && "$(arrange "$E" "$ET" confirm)" == *'"success":true'* && "$(arrange "$C" "$CT" dispatch)" == *'HTTP 401' \
   && "$(arrange "$E" "$ET" dispatch '')" == *'"tracking_number":'*'HTTP 422' && "$(arrange "$E" "$ET" dispatch)" == *'"success":true'* && "$(first_card "$(requests)")" == *badge-ready* ]] \
  || fail "an arrangement can be confirmed or sent by the wrong one, or completes the repair"
checks=$((checks + 1))   # expert 2 has nothing to do with the purse
[[ "$(write "$O" "\"request\":$purse")" == "$refused" && "$(step Completed)" == *'"success":true'* && "$(first_card "$(requests)")" == *'data-act="review"'*'Write a review'* ]] \
  || fail "another expert can write about a request, or a finished repair can't be reviewed"
# Its conversation has every step, each of them once
checks=$((checks + 1))
steps=$(fetch "$C" "action=messages&request=$purse" | grep -oE '"id":[0-9]+,"type":"[a-z]+' | sed 's/.*"//' | tr '\n' ' ')
[[ "$steps" == 'request quotation declined quotation accepted started ready collection confirmed dispatched completed ' ]] || fail "the conversation of a repair has the steps: $steps"

echo "== Reviews"
# review <jar> <token> <field=value>...: writes the review of the purse, or changes it. PHOTOS go with it.
review() { change "$1" "$2" submit-review request_id="$purse" "${@:3}"; }
delete_review() { change "$1" "$2" delete-review request_id="$purse" review_id="$number"; }
public() { curl -s "$BASE/$1" | tr -s '[:space:]' ' '; }   # a page as everybody sees it
its_photos() { grep -oE "src=\"api/photo.php\?photo=$1-[0-9]+" <<< "$first" | cut -d'"' -f2; }   # those on its card: request or review
code_of() { curl -s -o /dev/null -w '%{http_code}' -b "${2:-$G}" "$BASE/$1"; }   # for a guest, or with the login of somebody
words=(rating=2 "comment= Slow <but> neat " "tags[]=Value")

# Only the customer writes it, once the repair is finished
checks=$((checks + 1))
reply="$(review "$M" "$MT" "${words[@]}") $(review "$E" "$ET" "${words[@]}") $(review "$C" wrong "${words[@]}") $(change "$C" "$CT" submit-review request_id=4 "${words[@]}")"
[[ "$reply" == *'HTTP 403 '*'HTTP 401 '*'HTTP 403 '*'HTTP 409' ]] || fail "somebody else can review a repair, or one that isn't finished: $reply"
# What is missing or can't be used is named at its field, and nothing is saved yet
checks=$((checks + 1))
reply="$(review "$C" "$CT" rating=6 'comment= ') $(review "$C" "$CT" rating=5 "comment=$(printf 'x%.0s' {1..2001})")"
[[ "$reply" == *'"errors":{"rating":"Choose a rating","comment":"Write a short review"}'*'HTTP 422 '*'"errors":{"comment":'*'2,000'*'HTTP 422' ]] \
  || fail "a review without a rating or words, or with too many, is answered with: $reply"
checks=$((checks + 1))
printf '\0\0\0\024ftypqt  \0\0\0\0qt  ' > "$WORK/kitchen.mov"   # the first bytes of an iPhone video
reply=""
for files in kitchen.mov script.png "x.png facebook.png instagram.png facebook-colored.png"; do
  PHOTOS=()
  for name in $files; do PHOTOS+=(-F "media[]=@$WORK/$name"); done
  reply="$reply $(review "$C" "$CT" "${words[@]}")"
done
PHOTOS=()
[[ "$reply" == *'"media":"kitchen.mov '*'HTTP 422 '*'"media":"script.png '*'HTTP 422 '*'"media":"You can add up to 3 photos."'*'HTTP 422' ]] \
  || fail "a review can have files that are no photos, or four of them: $reply"
checks=$((checks + 1))
PHOTOS=(-F "media[]=@$WORK/instagram.png")
reply="$(review "$C" "$CT" "${words[@]}" before=assets/images/x.png) $(review "$C" "$CT" "${words[@]}" "tags[]=Speed")"
[[ "$reply" == *'HTTP 422 '*'HTTP 422' && "$(first_card "$(requests)")" == *'Write a review'* ]] \
  || fail "a review can show any file as \"Before\", or have tags of its own: $reply"

# It is there for everybody at once, its photos in their order, but never one of the request without being asked
checks=$((checks + 1))
PHOTOS=(-F "media[]=@$WORK/instagram.png" -F "media[]=@$WORK/facebook-colored.png" -F "media[]=@$WORK/instagram-colored.png")
reply=$(review "$C" "$CT" "${words[@]}")
number=$(grep -oE '"review_id":[0-9]+' <<< "$reply" | grep -oE '[0-9]+$')
first=$(first_card "$(requests)")
while read -r path; do curl -s "$BASE/$path"; done < <(its_photos review) > "$WORK/review-shown"
cat "$WORK"/{instagram,facebook-colored,instagram-colored}.png > "$WORK/review-sent"
[[ -n "$number" && "$first" == *'View your review'*'Needs improvement'*Value*'Slow &lt;but&gt; neat'* ]] && cmp -s "$WORK/review-sent" "$WORK/review-shown" \
  || fail "My requests doesn't show the review with its photos: $reply"
checks=$((checks + 1))
page="$(public 'pages/service-details.php?id=1') $(public 'pages/expert-review.php?expert_id=1')"
[[ "$page" == *'Slow &lt;but&gt; neat'*'Slow &lt;but&gt; neat'* && "$page" == *'Emily T.'*'Smoke test purse'*'Emily T.'*'Smoke test purse'* \
   && "$page" != *'Emily Tan'* && "$page" != *photo=request-* && "$page" != *'The zip is stuck'* ]] \
  || fail "a review isn't on the pages of its service and expert, or shows what belongs to the request"
# A rating of 5 and one of 2. Browse Services, which goes by them as well, leaves the service out from 4 stars.
checks=$((checks + 1))
rated() { [[ "$(public 'pages/service-details.php?id=1')" == *"<b>$1</b>"*"($2)"* && "$(public 'pages/expert-review.php?expert_id=1')" == *">$1</strong>"*"<p>$2</p>"* && "$(public pages/experts.php)" == *"<strong>$1</strong>"*"(${2% *}<"* ]]; }
rated 3.5 '2 reviews' && [[ "$(public 'api/browse-services.php?rating=4')" != *'id=1\"'* && "$(public 'api/browse-services.php?rating=3')" == *'id=1\"'* ]] \
  || fail "a new review doesn't change the ratings everywhere"
# The same sent twice is one review, and another one doesn't take its place by accident
checks=$((checks + 1))
reply="$(review "$C" "$CT" "${words[@]}") $(review "$C" "$CT" rating=4 comment=Another)"
[[ "$reply" == *"\"review_id\":$number}"*'HTTP 200 '*'HTTP 409' ]] && rated 3.5 '2 reviews' || fail "a repair can have two reviews: $reply"
# The expert hears of it
checks=$((checks + 1))
page=$(fetch "$E" "action=messages&request=$purse")
[[ "$(grep -o '"type":"reviewed"' <<< "$page" | wc -l)" == 1 && "$(fetch "$E" action=list)" == *'reviewed'* ]] || fail "the expert isn't told about a review"

# A change keeps the second photo and shows one of the request, now that the customer has agreed. What is taken out is gone.
checks=$((checks + 1))
PHOTOS=()
stamp=$(grep -oE 'stamp&quot;:&quot;[0-9a-f]{32}' <<< "$first" | grep -oE '[0-9a-f]{32}')
second=$(grep -oE 'id&quot;:[0-9]+,&quot;file&quot;:&quot;api' <<< "$first" | grep -oE '[0-9]+' | sed -n 2p)
mapfile -t photos < <(its_photos review)
mapfile -t private < <(its_photos request | sort -u)
change_review() { review "$C" "$CT" based_on="$stamp" rating=5 "comment=Neat after all" "tags[]=Craftsmanship" "keep[]=$second" before="${private[1]}"; }
reply="$(change_review) $(review "$C" "$CT" based_on="$stamp" rating=1 comment=Older)"
page=$(public 'pages/service-details.php?id=1')
[[ "$reply" == *"\"review_id\":$number}"*'HTTP 200 '*'HTTP 409' && "$page" == *'Neat after all'*"${private[1]}"*Before*"${photos[1]}"*After* && "$page" != *"${private[0]}"* \
   && "$(code_of "${photos[0]}") $(code_of "${photos[1]}") $(code_of "${photos[2]}")" == '404 200 404' \
   && "$(code_of "${private[0]}") $(code_of "${private[0]}" "$M") $(code_of "${private[0]}" "$C") $(code_of "${private[0]}" "$E") $(code_of "${private[1]}")" == '404 404 200 200 200' ]] && rated 5.0 '2 reviews' \
  || fail "a review isn't changed, or an older page can undo that: $reply"
# Deleted by its customer, it is gone everywhere. The photos of the request stay, for its two people, and there can be a new one.
checks=$((checks + 1))
reply="$(delete_review "$M" "$MT") $(delete_review "$E" "$ET") $(delete_review "$C" "$CT")"
[[ "$reply" == *'HTTP 403 '*'HTTP 401 '*'"success":true'* && "$(first_card "$(requests)")" == *'Write a review'* && "$(code_of "${photos[1]}") $(code_of "${private[1]}") $(code_of "${private[1]}" "$C")" == '404 404 200' \
   && "$(fetch "$E" "action=messages&request=$purse")" != *'"type":"reviewed"'* ]] && rated 5.0 '1 review' || fail "a review can't be deleted, or somebody else can: $reply"
checks=$((checks + 1))
reply=$(review "$C" "$CT" rating=4 "comment=Once more")
number=$(grep -oE '"review_id":[0-9]+' <<< "$reply" | grep -oE '[0-9]+$')
[[ "$reply" == *'"success":true'* ]] && rated 4.5 '2 reviews' || fail "there can't be another review after the first one was deleted"

# Only the expert of the repair replies to it, and the customer hears of that
checks=$((checks + 1))
FT=$(token "$F" pages/my-requests-expert.php)
answer() { change "$1" "$2" reply-review review_id="$number" "reply=$3"; }
reply="$(answer "$C" "$CT" Mine) $(answer "$F" "$FT" Mine) $(answer "$E" "$ET" ' ') $(answer "$E" "$ET" 'Thank <you>')"
[[ "$reply" == *'HTTP 401 '*'HTTP 403 '*'HTTP 422 '*'"success":true'* && "$(public 'pages/expert-review.php?expert_id=1')" == *'Reply from Alex'*'Thank &lt;you&gt;'* \
   && "$(fetch "$C" "action=messages&request=$purse")" == *'"type":"replied"'* ]] || fail "somebody else can reply to a review, or its expert can't: $reply"
# An older page doesn't write over that reply. Taken back, it is gone for everybody, and the review waits for one again.
checks=$((checks + 1))
mine() { curl -s -b "$E" "$BASE/pages/my-reviews.php${1:-}" | tr -s '[:space:]' ' '; }
take_back() { change "$1" "$2" delete-reply review_id="$number"; }
page=$(mine '?show=unanswered')
reply="$(answer "$E" "$ET" Another) $(take_back "$C" "$CT") $(take_back "$F" "$FT") $(take_back "$E" "$ET") $(take_back "$E" "$ET")"
[[ "$page" == *'No reply yet 1<'* && "$page" != *"review-$number"* && "$reply" == *'HTTP 409 '*'HTTP 401 '*'HTTP 403 '*'"success":true'*'No reply yet 2'*'"success":true'* \
   && "$(mine '?show=unanswered')" == *"review-$number"* && "$(public 'pages/expert-review.php?expert_id=1')" != *'Reply from Alex'* \
   && "$(fetch "$C" "action=messages&request=$purse")" != *'"type":"replied"'* ]] && rated 4.5 '2 reviews' || fail "a reply can't be taken back, or somebody else can: $reply"
checks=$((checks + 1))
[[ "$(answer "$E" "$ET" 'Thank <you>')" == *'"success":true'* && "$(mine)" == *'Your reply'*'Thank &lt;you&gt;'* && "$(fetch "$C" "action=messages&request=$purse")" == *'"type":"replied"'* ]] \
  || fail "there can't be another reply after the first one was deleted"
# Others can report it, once, and that alone changes nothing
checks=$((checks + 1))
report() { change "$1" "$2" report-review review_id="$number" "reason=$3"; }
reply="$(report "$C" "$CT" fake) $(report "$M" "$MT" nonsense) $(report "$M" "$MT" fake) $(report "$M" "$MT" other)"
[[ "$reply" == *'HTTP 403 '*'HTTP 422 '*'"success":true'*'HTTP 409' ]] && rated 4.5 '2 reviews' || fail "a review can't be reported, or more than once: $reply"
# Its expert has a reason more, and sees that Mendly is checking it
checks=$((checks + 1))
reply="$(report "$M" "$MT" repair) $(report "$E" "$ET" repair) $(report "$E" "$ET" other)"
[[ "$reply" == *'HTTP 422 '*'"success":true'*'HTTP 409' && "$(mine)" == *'You reported this review'* ]] && rated 4.5 '2 reviews' || fail "an expert can't report a review of their own: $reply"
# An admin hides it: it is gone with its stars and its reply. Shown again, everything is as before.
checks=$((checks + 1))
case_page() { curl -s -b "$A" "$BASE/admin/reviews.php$1"; }
first_case() { case_page "$1" | grep -oE 'data-id="-?[0-9]+"' | head -1 | cut -d'"' -f2; }   # the one on top of the queue
case_print() { case_page "?id=$1" | grep -oE 'name="seen" value="[^"]+' | tail -1 | cut -d'"' -f4; }   # what an admin has read of it
decide() { # <jar> <token> <case> <action> [print of the case, or the number of a decision]
  curl -s -b "$1" -H 'Accept: application/json' -w ' HTTP %{http_code}' --data-urlencode "csrf_token=$2" \
    -d "id=$3" -d "action=$4" -d "seen=${5:-$(case_print "$3")}" -d "decision=${5:-}" -d confirmed=1 "$BASE/admin/reviews.php"
}
AT=$(token "$A" admin/reviews.php)
case=$(first_case '')
reply="$(decide "$C" "$CT" "$case" hide) $(rated 4.5 '2 reviews' && echo same) $(decide "$A" "$AT" "$case" hide)"
[[ "$reply" == *'HTTP 401 same '*'"said":"Review hidden"'* && "$(public 'pages/expert-review.php?expert_id=1')" != *'Thank &lt;you&gt;'* && "$(case_page '')" == *'Nothing waiting'* ]] && rated 5.0 '1 review' \
  && [[ "$(decide "$A" "$AT" "$case" show)" == *'"said":"Review shown again"'* ]] && rated 4.5 '2 reviews' || fail "a hidden review still counts, or somebody else can hide one: $reply"

# Somebody reports one photo of it, and an admin hides only that one. Everything else of the review stays.
checks=$((checks + 1))
its_stamp() { first=$(first_card "$(requests)"); grep -oE 'stamp&quot;:&quot;[0-9a-f]{32}' <<< "$first" | grep -oE '[0-9a-f]{32}'; }
report_photo() { change "$M" "$MT" report-review review_id="$number" reason=personal "photo=$1"; }
PHOTOS=(-F "media[]=@$WORK/instagram.png" -F "media[]=@$WORK/facebook-colored.png")
review "$C" "$CT" based_on="$(its_stamp)" rating=4 "comment=Once more" > "$WORK/answer"
PHOTOS=()
its_stamp > "$WORK/stamp"
first=$(first_card "$(requests)")
mapfile -t photos < <(its_photos review)
old=""
for file in "$ROOT/uploads/reviews/review_${number}_"*; do cmp -s "$file" "$WORK/instagram.png" && [[ -z "$old" || "$file" -nt "$ROOT/$old" ]] && old="uploads/reviews/${file##*/}"; done
reply="$(report_photo review-1) $(report_photo "${photos[0]#*=}")"
case=$(first_case '')
print=$(case_print "$case")
reply="$reply $(decide "$A" "$AT" "$case" hide-photo)"
page=$(public 'pages/expert-review.php?expert_id=1')
[[ "$reply" == *'HTTP 409 '*'"success":true'*'"said":"Photo hidden"'* && "$page" == *"${photos[1]}\""* && "$page" != *"${photos[0]}\""* && "$page" == *'Once more'* ]] \
  && rated 4.5 '2 reviews' || fail "one photo of a review can't be hidden, or takes more with it: $reply"
# Nobody else gets it any more, also not with an address from before. Its customer and the admins do.
checks=$((checks + 1))
codes="$(code_of "${photos[0]}") $(code_of "${photos[0]}" "$M") $(code_of "${photos[0]}" "$E") $(code_of "${photos[1]}") $(code_of "${photos[0]}" "$C") $(code_of "${photos[0]}" "$A")"
[[ "$codes" == '404 404 404 200 200 200' && -n "$old" && "$(code_of "$old")" != 200 ]] || fail "a hidden photo can still be seen: $codes, and ${old:-none} $(code_of "$old")"
# An older page can't decide again. Taken out and added again, it stays hidden, and so it does when the whole review comes back.
checks=$((checks + 1))
PHOTOS=(-F "media[]=@$WORK/instagram.png")
reply="$(decide "$A" "$AT" "$case" keep "$print") $(review "$C" "$CT" based_on="$(its_stamp)" rating=4 "comment=And once more" "keep[]=${photos[1]##*-}")"
PHOTOS=()
first=$(first_card "$(requests)")
mapfile -t photos < <(its_photos review)
reply="$reply $(decide "$A" "$AT" "$case" hide) $(rated 5.0 '1 review' && echo gone) $(decide "$A" "$AT" "$case" show)"
[[ "$reply" == *'HTTP 409 '*'"success":true'*'"said":"Review hidden"'*' gone '*'"said":"Review shown again"'* && ${#photos[@]} == 2 \
   && "$(code_of "${photos[0]}") $(code_of "${photos[1]}") $(code_of "${photos[1]}" "$C")" == '200 404 200' ]] && rated 4.5 '2 reviews' \
  || fail "a hidden photo comes back by itself: $reply"
# Shown again, and hidden once more by taking that back
checks=$((checks + 1))
reply=$(decide "$A" "$AT" "$case" show-photo)
reply="$reply $(code_of "${photos[1]}") $(decide "$A" "$AT" "$case" undo "$(grep -oE '"decision":[0-9]+' <<< "$reply" | grep -oE '[0-9]+')") $(code_of "${photos[1]}")"
[[ "$reply" == *'"said":"Photo shown again"'*'HTTP 200 200 '*'"said":"Photo hidden again"'*'HTTP 200 404' ]] || fail "a hidden photo can't be shown again, or that can't be undone: $reply"

echo "== Sign-up, passwords and open logins"
# One new password of each kind that must be refused, and the answers in that order
REFUSED=(kettle7 123456789012345 'Password Password' orange12 'Example.com 2026' "$(printf 'red kettle %.0s' {1..8})")
ANSWERS='*error=short_password*error=pattern_password*error=common_password*error=common_password*error=personal_password*error=long_password*'

# sign_up <customer|expert> <email> <password> [phone] [city] [name] [business] [password again]: prints where the
# form goes. With ACCEPT=application/json it prints the answer that the expert page's script gets. PHOTO is a file.
# EXPERIENCE and DESCRIPTION are only for an expert.
sign_up() {
  local photo=()
  [[ -n "${PHOTO:-}" ]] && photo=(-F "businessPhoto=@$PHOTO")
  curl -s -w '%{redirect_url}' -b "$G" -H "Accept: ${ACCEPT:-text/html}" --form-string "csrf_token=$GT" \
    --form-string state=Perak --form-string "city=${5-Ipoh}" --form-string "experience=${EXPERIENCE-3-5}" \
    --form-string "terms=${TERMS-on}" --form-string "description=${DESCRIPTION-I sew and mend by hand.}" \
    --form-string "fullName=${6:-Muthu A/L Raman}" --form-string "businessName=${7:-99 Shoe Repair}" \
    --form-string "phone=${4:-+60 12-345 6789}" --form-string "email=$2" --form-string "password=$3" \
    --form-string "confirmPassword=${8-$3}" ${photo[@]+"${photo[@]}"} \
    "$BASE/actions/save-$1.php"
}
for kind in customer expert; do
  phone='12 345 6789' # both forms have a fixed +60, so nobody has to type the 0

  checks=$((checks + 1))
  where=""
  for password in "${REFUSED[@]}"; do
    where="$where $(sign_up $kind new-$kind@example.com "$password")"
  done
  [[ "$where" == $ANSWERS ]] || fail "a new $kind can have a password that is easy to guess (went to $where)"

  # The second password is missing, or not the same
  checks=$((checks + 1))
  where="$(sign_up $kind new-$kind@example.com 'first red kettle' '' Ipoh '' '' '')"
  where="$where $(sign_up $kind new-$kind@example.com 'first red kettle' '' Ipoh '' '' 'first red kettles')"
  [[ "$where" == *error=missing_fields*error=password_mismatch ]] \
    || fail "a new $kind isn't told that the passwords differ (went to $where)"

  checks=$((checks + 1))
  where="$(sign_up $kind notanemail 'first red kettle') $(sign_up $kind new-$kind@gmail.c 'first red kettle')"
  where="$where $(sign_up $kind new-$kind@gmail.co 'first red kettle')"
  # No city, and a city of another state
  where="$where $(sign_up $kind new-$kind@example.com 'first red kettle' '' '') $(sign_up $kind new-$kind@example.com 'first red kettle' '' Muar)"
  where="$where $(sign_up $kind new-$kind@example.com 'first red kettle' "$phone")"
  [[ "$where" == *error=invalid_email*error=invalid_email*error=invalid_email*error=missing_fields*error=invalid_location*login.php?registered=* ]] \
    || fail "sign-up as a new $kind went wrong (went to $where)"

  # What isn't a name, and phone numbers with a wrong start or number of digits
  checks=$((checks + 1))
  where=""
  for name in 123 @ A 'Emily @' emily@gmail.com; do
    where="$where $(sign_up $kind other-$kind@example.com 'first red kettle' '' Ipoh "$name")"
  done
  for phone in abcdefghi 01234567 01234567890 0111111111 1234567890; do
    where="$where $(sign_up $kind other-$kind@example.com 'first red kettle' $phone)"
  done
  names=$(grep -o 'error=invalid_name' <<< "$where" | wc -l)
  phones=$(grep -o 'error=invalid_phone' <<< "$where" | wc -l)
  (( names == 5 && phones == 5 )) || fail "a new $kind can have a wrong name or phone number (went to $where)"

  # 13 states and 3 federal territories, and a group of cities for each
  checks=$((checks + 1))
  page=$(curl -s "$BASE/pages/register-$kind.php")
  states=$(sed -n '/id="state"/,/<\/select>/p' <<< "$page" | grep -o '<option>' | wc -l)
  cities=$(sed -n '/id="city"/,/<\/select>/p' <<< "$page" | grep -c '<optgroup')
  (( states == 16 && cities == 16 )) || fail "register-$kind.php offers $states states, and cities for $cities"
done

# A customer signs up in two steps and an expert in three, and each needs its circle and its button
for form in 'customer 2' 'expert 3'; do
  read -r kind want <<< "$form"
  checks=$((checks + 1))
  page=$(curl -s -b "$G" "$BASE/pages/register-$kind.php")
  steps=$(grep -c 'class="step"' <<< "$page")
  circles=$(grep -c 'class="stepper-mark"' <<< "$page")
  buttons=$(grep -c 'type="submit"' <<< "$page")
  [[ "$steps $circles $buttons" == "$want $want $want" ]] \
    || fail "register-$kind.php has $steps steps, $circles circles and $buttons buttons instead of $want"
done

# Nobody signs up without agreeing to the terms. After a refusal the details are
# in the form again, but never the password, and a new visit starts empty.
checks=$((checks + 1))
where=$(TERMS='' sign_up customer other-customer@example.com 'first red kettle')
page=$(curl -s -b "$G" "$BASE/pages/register-customer.php?error=missing_terms")
later=$(curl -s -b "$G" "$BASE/pages/register-customer.php")
[[ "$where" == *error=missing_terms \
  && "$page" == *'value="Muthu A/L Raman"'*'value="other-customer@example.com"'*'<option selected>Ipoh<'* \
  && "$page" != *'first red kettle'* && "$later" != *Muthu* ]] \
  || fail "a customer who forgets the terms doesn't get the form back as it was (went to $where)"

checks=$((checks + 1))
where=$(sign_up expert other-expert@example.com 'first red kettle' '' Ipoh '' 99)
[[ "$where" == *error=invalid_business ]] || fail "a business can be called 99 (went to $where)"

# An expert gets everything back too, and the message stands in the step it is about: the address in the first, the
# photo in the second, the terms in the third
printf 'This is not a photo.' > "$WORK/photo.jpg"
message_step() { # <error code>
  curl -s -b "$G" "$BASE/pages/register-expert.php?error=$1" | tee "$WORK/form" \
    | awk '/class="step"/ { step++ } /message-error" role="alert">[^<]/ { print step }'
}
checks=$((checks + 1))
where="$(sign_up expert emily@gmail.com 'first red kettle') $(message_step duplicate_email)"
where="$where $(PHOTO="$WORK/photo.jpg" sign_up expert other-expert@example.com 'first red kettle') $(message_step photo_invalid_type)"
where="$where $(TERMS='' sign_up expert other-expert@example.com 'first red kettle') $(message_step missing_terms)"
page=$(< "$WORK/form")
[[ "$where" == *error=duplicate_email' 1 '*error=photo_invalid_type' 2 '*error=missing_terms' 3' \
  && "$page" == *'value="other-expert@example.com"'*'value="99 Shoe Repair"'*'value="3-5" selected'*'<option selected>Ipoh<'*'I sew and mend by hand.'* \
  && "$page" != *'first red kettle'* ]] || fail "an expert's mistake isn't shown in its step (went to $where)"

# The experience is one of the page's answers, and the description has 20 to 300 characters. A line break is one of
# them, although the browser sends two. Without the terms, a good description gets no further than to the next message.
text=$(printf 'x%.0s' {1..298})
describe() { DESCRIPTION="$1" TERMS='' sign_up expert other-expert@example.com 'first red kettle'; }
checks=$((checks + 1))
where="$(EXPERIENCE=7 sign_up expert other-expert@example.com 'first red kettle') $(message_step invalid_experience)"
where="$where $(describe '') $(describe "${text:0:19}") $(describe "${text}xxx") $(message_step invalid_description)"
where="$where $(describe "${text:0:20}") $(describe "$text"$'\r\n'x)"
[[ "$where" == *error=invalid_experience' 2 '*error=missing_fields*error=invalid_description*error=invalid_description' 2 '*error=missing_terms*error=missing_terms ]] \
  || fail "a new expert's experience or description isn't checked (went to $where)"

# The page's script gets the same answers without leaving the page, and needs the CSRF token like everybody else
checks=$((checks + 1))
reply="$(ACCEPT=application/json sign_up expert emily@gmail.com 'first red kettle')"
reply="$reply $(ACCEPT=application/json GT=wrong sign_up expert other-expert@example.com 'first red kettle')"
reply="$reply $(ACCEPT=application/json PHOTO="$WORK/x.png" sign_up expert photo-expert@example.com 'first red kettle')"
[[ "$reply" == '{"code":"duplicate_email"'*'"field":"email"} {"error":"Your session has expired'*'"} {"next":'*'login.php?registered=expert"}' ]] \
  || fail "the expert page's script gets a wrong answer: $reply"

# After the first step the page asks if an email is taken, by a customer or an expert, in capitals too. One address can
# only ask 30 times in 15 minutes, and that is no wrong password for anybody.
taken() { # <email> [CSRF token]
  curl -s -w ' %{http_code};' -b "$G" --data-urlencode "email=$1" -d "csrf_token=${2-$GT}" "$BASE/api/check-email.php"
}
checks=$((checks + 1))
reply="$(taken emily@gmail.com)$(taken Sarah@Mendly.com)$(taken nobody-yet@example.com)$(taken 'emily@gmail')$(taken emily@gmail.com wrong)"
[[ "$reply" == '{"isTaken":true} 200;{"isTaken":true} 200;{"isTaken":false} 200;{"error":'*' 422;{"error":'*' 403;' ]] \
  || fail "the sign-up page gets a wrong answer about an email: $reply"
checks=$((checks + 1))
reply=$(for _ in {1..28}; do taken emily@gmail.com; done | grep -o ' [0-9]*;' | sort | uniq -c | tr -s ' \n' ' ')
[[ "$reply" == ' 27 200; 1 429; ' ]] || fail "somebody can ask about any number of emails: $reply"

# The new expert has their photo, waits for approval, and only the admin knows about them
checks=$((checks + 1))
P="$WORK/photo-expert"
login "$P" photo-expert@example.com 'first red kettle'
own_photo=$(curl -s -b "$P" "$BASE/pages/profile.php" | grep -oE 'api/my-photo\.php\?v=[a-f0-9]{8}' | head -1)
curl -s -b "$P" -o "$WORK/own-photo" "$BASE/$own_photo"
page="$(curl -s -b "$P" "$BASE/pages/profile.php" "$BASE/pages/my-services.php")"
queue=$(applications search=photo-expert%40example.com)
public=$(curl -s "$BASE/pages/experts.php" "$BASE/pages/browse-services.php")
cmp -s "$WORK/x.png" "$WORK/own-photo" || fail "a new expert doesn't see their own photo ($own_photo)"
[[ "$page" == *'being reviewed'* && "$(curl -s -o /dev/null -w '%{http_code}' -b "$G" "$BASE/$own_photo")" == 404 && "$queue" == *'1 found'*'<dd>photo-expert@example.com</dd>'* && "$public" != *'99 Shoe Repair'* && "$public" != *Muthu* ]] \
  || fail "a new expert's photo is missing, or they don't wait for approval"

# My Account of an expert takes the same answers as the sign-up form, and the year they began instead of their
# experience. The earlier answer counts until there is a year, and nobody can take a year back.
account() { # <jar> <form handler> <field>...: what the script of the page gets, and the status
  curl -s -w ' %{http_code} ' -b "$1" -c "$1" -H 'Accept: application/json' -H "X-CSRF-Token: $(token "$1" index.php)" \
    "${@:3}" "$BASE/actions/$2.php"
}
save_business() { # <year> <description>
  account "$P" update-profile --data-urlencode 'fullName=Muthu A/L Raman' -d state=Perak -d city=Ipoh \
    --data-urlencode 'businessName=99 Shoe Repair' -d "repairingSince=$1" --data-urlencode "description=$2"
}
checks=$((checks + 1))
reply="$(save_business 1800 "$text")$(save_business '' '')$(save_business '' "${text:0:19}")$(save_business '' "${text}xxx")"
reply="$reply$(save_business '' "$text"$'\r\n'x)"
page=$(curl -s -b "$P" "$BASE/pages/profile.php")
reply="$reply$(save_business $(($(TZ=Asia/Kuala_Lumpur date +%Y) - 4)) "$text")$(save_business '' "$text")"
later=$(curl -s -b "$P" "$BASE/pages/profile.php")
[[ "$reply" == *'"repairingSince":'*' 422 '*'"description":'*' 422 '*'"description":'*' 422 '*'"description":'*' 422 {"success":true,'*' 200 {"success":true,'*' 200 '*'"repairingSince":'*' 422 ' \
  && "$page" == *'>3–5 years of experience</p>'* && "$later" == *'>4 years of experience</p>'* ]] \
  || fail "an expert's year or description isn't checked in My Account: $reply"

# The other tab is private. A phone number can be typed in any way. A new email has to be free, and it only counts
# once the button behind its link is pressed: some mail programs open every link by themselves.
checks=$((checks + 1))
kettle='first red kettle'
reply="$(account "$P" update-contact -d step=phone -d phone=01234567)$(account "$P" update-contact -d step=phone --data-urlencode 'phone=+60 3-2123 4567')"
for try in muthu@example.com/wrong "emily@gmail.com/$kettle" "muthu@example.com/$kettle"; do
  reply="$reply$(account "$P" update-contact -d step=email --data-urlencode "newEmail=${try%/*}" --data-urlencode "emailPassword=${try#*/}")"
done
reply="$reply$(account "$P" update-contact -d step=again)$(account "$C" update-contact -d step=phone -d phone=0123456789)"
page=$(curl -s -b "$P" "$BASE/pages/profile.php?tab=security")
[[ "$reply" == *'"phone":'*' 422 {"success":true,'*' 200 '*'"emailPassword":'*' 422 '*'"newEmail":'*' 422 {"success":true,'*' 200 '*' 429 '*' 400 ' \
  && "$page" == *'<p>photo-expert@example.com</p>'*muthu@example.com*'<p id="phoneNow">+60 3-2123 4567</p>'* ]] \
  || fail "a new phone number or email went wrong in My Account: $reply"
link=$(grep -oE 'confirm-email\.php\?token=[a-f0-9]{64}' <<< "$page" | head -1)
confirm_email() {
  curl -s -o /dev/null -b "$G" -c "$G" -d "csrf_token=$GT" -d "token=${link#*=}" "$BASE/actions/confirm-email.php"
  curl -s -b "$G" -c "$G" "$BASE/pages/confirm-email.php?done=1"
}
P2="$WORK/photo-expert2"
expect "$G" "pages/$link" 200
login "$P2" muthu@example.com "$kettle"
expect "$P2" pages/profile.php 302 login.php
checks=$((checks + 1))
[[ "$(confirm_email)" == *'Your new email is ready'* && "$(confirm_email)" == *'no longer valid'* ]] || fail "the link for a new email doesn't work, or works twice"
login "$P2" muthu@example.com "$kettle"
expect "$P2" pages/profile.php 200

# A new password needs the one from before, and logs out every other browser
checks=$((checks + 1))
reply=''
for try in 'wrong red kettle/second blue kettle' "$kettle/short" "$kettle/second blue kettle"; do
  reply="$reply$(account "$P" update-password --data-urlencode "currentPassword=${try%/*}" --data-urlencode "newPassword=${try#*/}")"
done
[[ "$reply" == *'"currentPassword":'*' 422 '*'"newPassword":'*' 422 {"success":true,'*' 200 ' ]] || fail "an expert's new password went wrong: $reply"
expect "$P" pages/profile.php 200
expect "$P2" pages/profile.php 302 login.php

# The contact form takes the same names and emails, and a message of up to 1000 characters. What is
# sent twice is saved once. Somebody who is logged in is what their login says, not their email.
contact() { # <jar> <token> <name> <email> <topic> <message>
  curl -s -w ' %{http_code} ' -b "$1" -H 'Accept: application/json' -d "csrf_token=$2" --data-urlencode "full_name=$3" \
    --data-urlencode "email=$4" -d "subject_type=$5" --data-urlencode "message=$6" "$BASE/actions/process-inquiry.php"
}
checks=$((checks + 1))
long=$(printf 'é%.0s' $(seq 1000))
reply="$(contact "$G" "$GT" 123 emily@gmail.c Praise '  ')$(contact "$G" "$GT" 'Emily Tan' emily@gmail.com Question "${long}é")"
[[ "$reply" == *'"full_name":'*'"email":'*'"subject_type":'*'"message":'*' 422 '*'"errors":{"message":"Keep your message within 1,000 characters."}} 422 ' ]] \
  || fail "the contact form takes what it shouldn't: $reply"
checks=$((checks + 1))
reply="$(contact "$G" "$GT" 'Kettle Guest' kettle@example.com Question "$long")$(contact "$G" "$GT" 'Kettle Guest' kettle@example.com Question "$long")"
reply="$reply$(contact "$E" "$(token "$E" pages/contact.php)" 'Kettle Expert' emily@gmail.com Suggestion Hello)"
found=$(curl -s -b "$A" "$BASE/admin/inquiries.php?search=kettle" | tr -s '[:space:]' ' ')
[[ "$reply" == '{"success":true,"email":"kettle@example.com"} 200 {"success":true,"email":"kettle@example.com"} 200 {"success":true,'*' 200 ' \
   && "$found" == *'2 found'* && "$found" == *'Guest, question'* && "$found" == *'Expert, suggestion'* ]] || fail "the contact form went wrong: $reply"

# One account, open in two browsers. Changing the password in the first must
# throw out the second, "Remember me" included.
B1="$WORK/browser1"
B2="$WORK/browser2"
login "$B1" new-customer@example.com 'first red kettle'
login "$B2" new-customer@example.com 'first red kettle' 1
expect "$B1" pages/profile.php 200
expect "$B2" pages/profile.php 200

# My account shows what came from the sign-up form ("12 345 6789" after the +60 is 0123456789), and changes it
# by the same rules. An email that comes along changes nothing.
save_details() {
  account "$B1" update-profile --data-urlencode "fullName=$1" --data-urlencode "phone=$2" -d "state=$3" -d "city=$4" -d email=other@example.com
}
checks=$((checks + 1))
page=$(curl -s -b "$B1" "$BASE/pages/profile.php")
[[ "$page" == *'> 012-345 6789</span>'*'> Ipoh, Perak</span>'*'<p>new-customer@example.com</p>'*'value="Muthu A/L Raman"'*'<option selected>Perak<'*'<option selected>Ipoh<'* ]] \
  || fail "My account doesn't show what the sign-up form was filled in with"
checks=$((checks + 1))
reply="$(save_details 123 0123456789 Johor Muar)$(save_details 'Lim Mei @ May' 012-345 Johor Muar)"
reply="$reply$(save_details 'Lim Mei @ May' 0123456789 Johor Ipoh)$(save_details 'Lim Mei @ May' '03-2123 4567' Johor Muar)"
page=$(curl -s -b "$B1" "$BASE/pages/profile.php")
[[ "$reply" == *'"fullName":'*' 422 '*'"phone":"This number is too short."'*' 422 '*'"city":'*' 422 {"success":true,'*' 200 ' \
  && "$page" == *'>Lim Mei @ May</h2>'*'> 03-2123 4567</span>'*'> Muar, Johor</span>'*'<p>new-customer@example.com</p>'* ]] \
  || fail "changing the details in My account went wrong: $reply"

# A new email of a customer counts once its link is opened, and that works once. Nobody else's can be taken.
B3="$WORK/browser3"
sign_up customer old-email@example.com 'first red kettle' > "$WORK/body"
login "$B3" old-email@example.com 'first red kettle'
checks=$((checks + 1))
reply=""
for try in new-email@example.com/wrong "alex@mendly.com/first red kettle" "new-email@example.com/first red kettle"; do
  reply="$reply$(account "$B3" update-contact -d step=email --data-urlencode "newEmail=${try%/*}" --data-urlencode "emailPassword=${try#*/}")"
done
page=$(curl -s -b "$B3" "$BASE/pages/profile.php")
link=$(grep -oE 'confirm-email\.php\?token=[a-f0-9]{64}' <<< "$page" | head -1)
confirmed="$(confirm_email)$(confirm_email)"
after=$(curl -s -b "$B3" "$BASE/pages/profile.php")
[[ "$reply" == *'"emailPassword":'*' 422 '*'"newEmail":'*' 422 {"success":true,'*' 200 ' && "$page" == *'<p>old-email@example.com</p>'* \
  && "$confirmed" == *'Your new email is ready'*'no longer valid'* && "$after" == *'<p>new-email@example.com</p>'* ]] \
  || fail "a new email of a customer went wrong: $reply"

change_password() {
  account "$B1" update-password --data-urlencode 'currentPassword=first red kettle' --data-urlencode "newPassword=$1"
}
checks=$((checks + 1))
reply=""
for password in "${REFUSED[@]}"; do
  reply="$reply$(change_password "$password")"
done
refused=$(grep -o '"errors":{"newPassword":' <<< "$reply" | wc -l)
reply="$reply$(change_password 'second red kettle')"
[[ "$refused" == "${#REFUSED[@]}" && "$reply" == *'"Use at least 8 characters."'*'{"success":true,"done":"Password changed"} 200 ' ]] \
  || fail "changing a password went wrong: $reply"
expect "$B1" pages/profile.php 200
expect "$B2" pages/profile.php 302 login.php

# The reset link is shown on the page, because there are no email settings here
ask_reset() { # <email>: prints where that leads
  curl -s -o /dev/null -w '%{redirect_url}' -b "$G" -c "$G" -d "csrf_token=$GT" --data-urlencode "email=$1" \
    "$BASE/actions/send-reset-link.php"
}
sent_page() { curl -s -b "$G" -c "$G" "$BASE/pages/forgot-password.php?sent=1"; }
link_token() { sent_page | grep -oE 'token=[a-f0-9]{64}' | cut -d= -f2; }
use_token() {
  curl -s -o /dev/null -w '%{redirect_url}' -b "$G" -c "$G" -d "csrf_token=$GT" -d "token=$1" \
    --data-urlencode "newPassword=$2" --data-urlencode "confirmNewPassword=${3-$2}" "$BASE/actions/update-reset-password.php"
}
checks=$((checks + 1))
where=$(ask_reset 'half@address')
[[ "$where" == *error=invalid_email ]] || fail "a reset link goes to half an address (went to $where)"

# Somebody with an account and somebody without one get the same answer
answer() { # <email>: the page without what is always different: the address, the link and the seconds
  ask_reset "$1" > /dev/null
  sent_page | sed -E "s/$1//; s/token=[a-f0-9]{64}//; s/data-wait=\"[0-9]+\"|[0-9]+s\)//"
}
checks=$((checks + 1))
page=$(answer stranger@example.com)
[[ "$page" == *'Check your email'* && "$(answer new-customer@example.com)" == "$page" ]] \
  || fail "asking for a reset link shows who has an account"

# Another link for the same email takes a minute. Only the database can make it pass at once.
first=$(link_token)
ask_reset new-customer@example.com > /dev/null
checks=$((checks + 1))
page=$(sent_page)
[[ -n "$first" && "$(link_token)" == "$first" && "$page" == *disabled*'Resend email ('*'s)'* ]] \
  || fail "another reset link doesn't take a minute"
php -r 'require $argv[1]; mysqli_query($conn, "UPDATE login_attempts SET attempted_at = attempted_at - INTERVAL 1 MINUTE");' \
  "$ROOT/includes/db.php"
ask_reset new-customer@example.com > /dev/null
second=$(link_token)

# In the database is only a hash of the link. Whoever reads it there can't use it.
checks=$((checks + 1))
stored=$(php -r 'require $argv[1]; echo mysqli_fetch_row(mysqli_query($conn, "SELECT token FROM password_resets ORDER BY reset_id DESC LIMIT 1"))[0];' "$ROOT/includes/db.php")
[[ ${#stored} == 64 && "$stored" != "$second" && "$(curl -s "$BASE/pages/reset-password.php?token=$stored")" == *'Request a new link'* ]] \
  || fail "a reset link can be read in the database"

# Now two links are waiting. Using one must switch off the other, and end open logins.
# The page behind the link knows whose password it is. A wrong link gets no form.
checks=$((checks + 1))
page=$(curl -s "$BASE/pages/reset-password.php?token=$second")
wrong=$(curl -s "$BASE/pages/reset-password.php?token=invalid")
[[ "$page" == *new-customer@example.com*'name="newPassword"'* && "$wrong" == *'Request a new link'* && "$wrong" != *'name="newPassword"'* ]] \
  || fail "the Reset Password page is wrong for a valid or for an invalid link"
checks=$((checks + 1))
where=""
for password in "${REFUSED[@]}"; do
  where="$where $(use_token "$second" "$password")"
done
where="$where $(use_token "$second" 'third red kettle' 'fourth red kettle') $(use_token "$second" 'third red kettle')"
[[ "$where" == $ANSWERS*error=password_mismatch*reset-password.php?done=1 ]] \
  || fail "resetting a password went wrong (went to $where)"
checks=$((checks + 1))
where="$(use_token "$first" 'fourth red kettle') $(use_token "$second" 'fourth red kettle')"
[[ "$first" != "$second" && "$where" == *error=invalid_token*error=invalid_token ]] \
  || fail "an older or a used reset link still works after a reset (went to $where)"
# "You're all set" is for whoever has just done it, and they aren't logged in by it
checks=$((checks + 1))
page=$(curl -s -b "$G" "$BASE/pages/reset-password.php?done=1")
[[ "$page" == *'You’re all set!'* ]] || fail "there is no last page after a password reset"
expect "$WORK/nobody" "pages/reset-password.php?done=1" 302 login.php
expect "$G" pages/profile.php 302 login.php
expect "$B1" pages/profile.php 302 login.php

# "Remember me" logs in a browser whose session has ended, whichever page it
# opens first
R="$WORK/remembered"
for path in admin/login.php pages/my-requests.php; do
  login "$R" emily@gmail.com "$PASSWORD" 1
  grep mendly_remember "$R" > "$R.cookie"
  expect "$R.cookie" "$path" 200
done

echo "== Uploaded files"
# What is deleted takes its files along, and only its own. A new expert has two services with a photo each, and a new
# customer sends one photo to this expert and one to Alex.
K="$WORK/chat-customer"
save_service() { # <service, or 0 for a new one> [number of its photo, which the form doesn't keep]
  curl -s -o /dev/null -b "$P" -F "csrf_token=$(token "$P" pages/add-service.php)" -F "serviceId=$1" -F categoryId=1 \
    -F 'title=New soles' -F 'description=Both of them.' -F startingPrice=30 -F 'estimatedDuration=2–3 days' -F "known[]=${2:-0}" \
    -F "servicePhotos[]=@$WORK/x.png" "$BASE/actions/save-service.php"
}
service_photo() { curl -s -b "$P" "$BASE/pages/add-service.php?id=$1" | grep -oE 'uploads/services/[^"]+' | sort -u; }
send_photo() { # <service>: prints where the photo is. The site doesn't say that, only the database knows.
  local reply
  reply=$(curl -s -b "$K" -H "X-CSRF-Token: $(token "$K" index.php)" -F "service=$1" -F "attachment=@$WORK/x.png" "$BASE/api/chat-upload.php")
  php -r 'require $argv[1]; echo mysqli_fetch_row(mysqli_query($conn, "SELECT attachment_path FROM messages WHERE message_id = " . (int) $argv[2]))[0];' \
    "$ROOT/includes/db.php" "$(its "$reply" id)"
}
delete_account() { # <jar> <password>
  curl -s -o /dev/null -w '%{redirect_url} ' -b "$1" -c "$1" -d "csrf_token=$(token "$1" pages/profile.php)" \
    --data-urlencode "deletePassword=$2" "$BASE/actions/delete-account.php"
}
files() { # <path>...: 200 for a file that is there, 404 for one that is gone. Those of messages have no address.
  local path
  for path in "$@"; do
    case "$path" in
      uploads/chat/*) [[ -f "$ROOT/$path" ]] && printf '200 ' || printf '404 ' ;;
      *) curl -s -o /dev/null -w '%{http_code} ' "$BASE/$path" ;;
    esac
  done
}

save_service 0
save_service 0
read -r first second <<< "$(curl -s -b "$P" "$BASE/pages/my-services.php" \
  | grep -oE 'add-service\.php\?id=[0-9]+' | grep -oE '[0-9]+$' | sort -nu | tr '\n' ' ')"
replaced=$(service_photo "$first")
deleted=$(service_photo "$second")
save_service "$first" "$(curl -s -b "$P" "$BASE/pages/add-service.php?id=$first" \
  | grep -oE 'known\[\]" value="[0-9]+' | grep -oE '[0-9]+$')"
curl -s -o /dev/null -b "$P" -d "csrf_token=$(token "$P" pages/my-services.php)" -d action=delete -d "service_id=$second" \
  "$BASE/actions/service-action.php"
kept=$(service_photo "$first")
checks=$((checks + 1))
[[ "$(files "$replaced" "$deleted" "$kept")" == '404 404 200 ' ]] \
  || fail "the wrong files are gone after a photo was replaced and a service deleted: $(files "$replaced" "$deleted" "$kept")"

# The script of the form uploads each photo first, and then names it. The same form twice is one service.
service() { # <address> <field>...
  curl -s -w ' %{http_code} ' -b "$E" -H 'Accept: application/json' -H "X-CSRF-Token: $(token "$E" index.php)" "${@:2}" "$BASE/$1"
}
draft=$(its "$(service api/service-photo.php -F "photo[]=@$WORK/x.png")" photo)
form=(--data-urlencode 'title=Zip & <b>strap</b>' -d categoryId=1 -d description=New -d startingPrice=15.50 -d 'estimatedDuration=1 day'
  -d "photos[]=$draft" -d "send_key=${draft:8:16}${draft:8:16}")
reply="$(service api/service-photo.php -F "photo[]=@$WORK/script.png")$(service actions/save-service.php "${form[@]}")"
zip=$(grep -oE 'service=[0-9]+' <<< "$reply" | grep -oE '[0-9]+')
page=$(curl -s "$BASE/pages/service-details.php?id=$zip")
checks=$((checks + 1))
[[ "$reply" == *' 422 {"success":true,'*' 200 ' && "$(service actions/save-service.php "${form[@]}")" == *"service=$zip\"} 200 " \
   && "$page" == *'Zip &amp; &lt;b&gt;strap&lt;/b&gt;'*'15.50'* ]] || fail "adding a service with its script doesn't work: $reply"

# Hidden means hidden from customers, and saving it again doesn't change that
service actions/service-action.php -d action=deactivate -d "service_id=$zip" > "$WORK/body"
service actions/save-service.php "${form[@]}" > "$WORK/body"
expect "$E" "pages/service-details.php?id=$zip" 200
expect "$G" "pages/service-details.php?id=$zip" 302 browse-services.php
expect "$C" "pages/submit-request.php?service=$zip" 302 "pages/expert-profile.php?id=1"

# One that had a request stays, and so does that of somebody else
checks=$((checks + 1))
photo="uploads/services/service_${zip}_${draft:8}"
reply="$(files "$photo")$(for id in 1 2 "$zip"; do service actions/service-action.php -d action=delete -d "service_id=$id"; done)$(files "$photo" uploads/services/$draft)"
[[ "$reply" == '200 {'*' 409 {'*' 404 {"success":true} 200 404 404 ' ]] || fail "the wrong services can be deleted: $reply"

expert=$(applications '' | grep -oE 'href="admin/experts.php\?id=[0-9]+' | grep -oE '[0-9]+$' | sort -n | tail -1)
apply "$A" "$AT" action=approve id="$expert" seen="$(step "$expert")" > "$WORK/body"
sign_up customer chat-customer@example.com 'first red kettle' > "$WORK/body"
login "$K" chat-customer@example.com 'first red kettle'
to_expert=$(send_photo "$first")
to_alex=$(send_photo 1)
checks=$((checks + 1))
seen="$(files "$kept" "$to_expert" "$to_alex")"
seen="$seen$(delete_account "$P" 'wrong red kettle')$(files "$kept" "$to_expert")"
seen="$seen$(delete_account "$P" 'second blue kettle')$(files "$kept" "$to_expert" "$to_alex")"
seen="$seen$(delete_account "$K" 'first red kettle')$(files "$to_alex")"
[[ "$seen" == '200 200 200 '*'profile.php?tab=security 200 200 '*'login.php?deleted=1 404 404 200 '*'login.php?deleted=1 404 ' ]] \
  || fail "deleting an account leaves its files, or takes the wrong ones: $seen"

# An account can't go while something is open, of a customer or of an expert
photo=$(curl -s -b "$E" "$BASE/pages/my-requests-expert.php" | grep -oE 'api/photo.php\?photo=request-[0-9]+' | head -1)
checks=$((checks + 1))
seen="$(account "$C" delete-account --data-urlencode "deletePassword=$PASSWORD")"
seen="$seen$(account "$E" delete-account --data-urlencode "deletePassword=$PASSWORD")$(code_of "$photo" "$E") "
[[ "$seen" == *'"blocked":{"title":"'*'open","text":"'*' 409 '*'"blocked":{"title":"You have open requests","text":"Answer 1 request, then '*' 409 200 ' ]] \
  || fail "an account with open requests can be deleted: $seen"

# Once Michael's repairs are over, Sarah keeps them without his name, and he can't log in any more
complete() { # <condition>: the repairs for which it is true are done
  php -r 'require $argv[1]; mysqli_query($conn, "UPDATE repair_requests SET status = \"Completed\", completed_at = NOW() WHERE " . $argv[2]);' \
    "$ROOT/includes/db.php" "$1"
}
M="$WORK/michael"
login "$M" michael@gmail.com
checks=$((checks + 1))
complete 'customer_id = 2 AND item_name <> "Wedding Dress"'
seen="$(account "$M" delete-account -d check=1)"
complete 'customer_id = 2'
seen="$seen$(account "$M" delete-account -d deletePassword=wrong)$(account "$M" delete-account --data-urlencode "deletePassword=$PASSWORD")"
S2="$WORK/sarah-after"
login "$S2" sarah@mendly.com
page=$(curl -s -b "$S2" "$BASE/pages/my-requests-expert.php?status=all")
[[ "$seen" == '{"success":true,"blocked":{"title":"One repair is open","text":"Sarah Lim has accepted your wedding dress. Finish or cancel that repair first."'*' 200 '*'"deletePassword":'*' 422 {"success":true,"next":'*' 200 ' \
  && "$page" == *'Wedding Dress'* && "$page" == *'Former customer'* && "$page" != *Michael* ]] \
  || fail "deleting the account of a customer went wrong: $seen"
expect "$M" pages/profile.php 302 login.php

# Daniel has finished everything. His customers keep their requests, without his name.
D="$WORK/daniel"
login "$D" daniel@mendly.com
checks=$((checks + 1))
seen="$(account "$D" delete-account -d check=1)$(account "$D" delete-account -d deletePassword=wrong)"
seen="$seen$(account "$D" delete-account --data-urlencode "deletePassword=$PASSWORD")"
page=$(curl -s -b "$C" "$BASE/pages/my-requests.php?tab=all")
[[ "$seen" == '{"success":true,"blocked":null} 200 '*'"deletePassword":'*' 422 {"success":true,"next":'*' 200 ' \
  && "$page" == *'Bifold Leather Wallet'* && "$page" == *'Former expert'* && "$page" != *Daniel* ]] \
  || fail "deleting the account of an expert went wrong: $seen"
expect "$D" pages/dashboard.php 302 login.php
expect "$G" "pages/expert-profile.php?id=6" 404
expect "$G" "pages/service-details.php?id=6" 302 browse-services.php

echo "== Login protection"
L="$WORK/lockout"
for i in 1 2 3 4 5; do
  curl -s -c "$L" -b "$L" -o /dev/null --data-urlencode "email=sarah@mendly.com" --data-urlencode "password=wrong$i" \
    --data-urlencode "csrf_token=$(token "$L" pages/login.php)" "$BASE/actions/process-login.php"
done
checks=$((checks + 1))
where=$(curl -s -c "$L" -b "$L" -o /dev/null -w '%{redirect_url}' --data-urlencode "email=sarah@mendly.com" \
  --data-urlencode "password=$PASSWORD" --data-urlencode "csrf_token=$(token "$L" pages/login.php)" "$BASE/actions/process-login.php")
[[ "$where" == *"error=locked"* ]] || fail "6th login after 5 wrong passwords wasn't locked (went to $where)"

# After a mistake the email is still in its field, never the password. Opened anew, the page is empty.
checks=$((checks + 1))
seen=$(curl -s -c "$L" -b "$L" "$where")
[[ "$seen" == *'value="sarah@mendly.com"'* && "$seen" != *"$PASSWORD"* \
  && "$(curl -s -c "$L" -b "$L" "$BASE/pages/login.php")" != *sarah@mendly.com* ]] || fail "the login page keeps too much or too little after a mistake"

# Nobody may find out who has an account: a wrong password gets the same answer
# after about the same time (less than twice as long), whether or not the
# account exists. So does something that isn't a password ("password[]=...").
# wrong_login <script> <name field> <name> <password field>: prints the answer
# and the time of the quickest of three tries, in microseconds
wrong_login() {
  local answer took best=999999999
  for _ in 1 2 3; do
    answer=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url} %{time_total}' -b "$G" -d "csrf_token=$GT" \
      --data-urlencode "$2=$3" -d "$4=wrong" "$BASE/$1")
    took=${answer##* }
    took=$((10#${took/[.,]/}))
    if (( took < best )); then best=$took; fi
  done
  echo "${answer% *} $best"
}
while read -r script field known unknown password; do
  checks=$((checks + 1))
  with=$(wrong_login "$script" "$field" "$known" "$password")
  without=$(wrong_login "$script" "$field" "$unknown" "$password")
  a=${with##* }
  b=${without##* }
  if [[ "${with% *}" != "${without% *}" ]] || (( a > 2 * b || b > 2 * a )); then
    fail "$script gives away who has an account ($password for $known: $with, for $unknown: $without)"
  fi
done <<'LOGINS'
actions/process-login.php email siti@gmail.com nobody1@example.com password
actions/process-login.php email jason@mendly.com nobody2@example.com password[]
admin/login.php username admin nobody password
LOGINS

echo "== Wrong input"
# "email[]=x" arrives as a list where a page expects a word. That is a mistake in a form like any other.
W="$WORK/wrong"
while read -r page path fields; do
  checks=$((checks + 1))
  data=()
  for field in $fields; do data+=(-d "$field[x]=1"); done
  reply=$(curl -s -w ' > %{http_code} %{redirect_url}' -b "$W" -c "$W" -d "csrf_token=$(token "$W" "$page")" "${data[@]}" "$BASE/$path")
  [[ "${reply##* > }" =~ ^(200|302) && "$reply" != *'Fatal error'* && "$reply" != *Warning* && "$reply" != *Uncaught* ]] || fail "$path can't deal with lists: $(tail -c 300 <<< "$reply")"
done <<'FORMS'
pages/login.php actions/process-login.php email password remember
admin/login.php admin/login.php username password
pages/register-customer.php actions/save-customer.php fullName email phone state city password confirmPassword terms
pages/register-expert.php actions/save-expert.php fullName email phone state city password confirmPassword terms businessName experience description
pages/forgot-password.php actions/send-reset-link.php email
pages/reset-password.php actions/update-reset-password.php token newPassword confirmNewPassword
FORMS
for path in login register-customer register-expert forgot-password reset-password; do
  expect "$W" "pages/$path.php?error%5Bx%5D=1&registered%5Bx%5D=1&wait%5Bx%5D=1&token%5Bx%5D=1" 200
done
checks=$((checks + 1))
login "$W" emily@gmail.com
[[ "$(curl -s -w ' %{http_code}' -b "$W" "$BASE/api/chat-file.php?of%5Bx%5D=request&number=1")" == 'This file isn’t available. 404' ]] || fail "api/chat-file.php can't deal with a list"

# One email is one account, also if both forms are sent at the same moment
checks=$((checks + 1))
for n in 1 2 3; do
  for kind in customer expert customer expert; do
    (GT=$(token "$WORK/twin-$n-$kind" index.php); curl -s -o /dev/null -b "$WORK/twin-$n-$kind" --data-urlencode "csrf_token=$GT" --data-urlencode 'fullName=Aina Twin' \
      -d "email=twin$n@example.com" -d 'phone=12 345 6789' -d state=Selangor --data-urlencode 'city=Petaling Jaya' -d 'password=first red kettle' -d 'confirmPassword=first red kettle' \
      -d terms=on -d 'businessName=Twin Repairs' -d experience=1-3 -d 'description=I repair everything that is torn.' "$BASE/actions/save-$kind.php") &
  done
  wait
done
twins=$(php -r 'require $argv[1]; echo mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM (SELECT email FROM customers UNION ALL SELECT email FROM experts) a WHERE email LIKE \"twin_@example.com\""))[0];' "$ROOT/includes/db.php")
[[ "$twins" == 3 ]] || fail "three emails have $twins accounts when forms are sent at the same moment"

echo "== Browser protection"
# The login cookie is out of reach for scripts and other sites, and a session ID
# that somebody made up is replaced by a real one
checks=$((checks + 1))
cookie=$(curl -s -o /dev/null -D - -H "Cookie: mendly_session=madeup$RANDOM$RANDOM$RANDOM" "$BASE/index.php" | grep -i '^set-cookie: mendly_session=')
grep -qi '; httponly' <<< "$cookie" && grep -qi '; samesite=lax' <<< "$cookie" \
  || fail "the session cookie isn't protected: '$cookie'"

# Pages, form handlers, the admin area and JSON answers all carry the headers
for path in index.php actions/update-password.php admin/login.php api/chat-fetch.php; do
  checks=$((checks + 1))
  headers=$(curl -s -o /dev/null -D - "$BASE/$path")
  for header in "Content-Security-Policy: default-src 'self'" 'X-Content-Type-Options: nosniff' \
                'X-Frame-Options: DENY' 'Referrer-Policy: strict-origin-when-cross-origin'; do
    grep -qi "^$header" <<< "$headers" || fail "$path is sent without '$header'"
  done
  grep -qi '^X-Powered-By:' <<< "$headers" && fail "$path tells which PHP version runs the site"
done

echo "== Links"
# Every page sets <base href> to the project root, so relative links are
# resolved from there. Collect the links, form actions, scripts, styles and
# images on the main pages (as guest, customer and expert) and make sure none
# of them 404.
collect_links() {
  local jar="$1"; shift
  for page in "$@"; do
    curl -s -b "$jar" "$BASE/$page" \
      | grep -oE '(href|action|src)="[^"#?:]+\.(php|css|js|jpg|jpeg|png|webp)' \
      | sed -E 's/^[a-z]+="//' | grep -v '^api/photo.php'   # it needs a name, and not everybody may see each
  done
}
{
  collect_links "$G" index.php pages/browse-services.php "pages/service-details.php?id=1" pages/experts.php "pages/expert-profile.php?id=2" "pages/expert-review.php?expert_id=1" \
    pages/login.php pages/contact.php pages/about.php pages/register-expert.php pages/register-customer.php pages/terms.php
  collect_links "$C" index.php pages/my-requests.php pages/wishlist.php pages/profile.php pages/messages.php \
    "pages/service-details.php?id=1"
  collect_links "$E" pages/my-services.php pages/my-reviews.php pages/my-requests-expert.php pages/add-service.php pages/messages.php \
    pages/profile.php "pages/profile.php?tab=security"
} | sed 's#^/##' | sort -u > "$WORK/links"

while read -r link; do
  checks=$((checks + 1))
  code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/$link")
  [[ "$code" == "404" ]] && fail "broken link: $link"
done < "$WORK/links"
echo "  checked $(wc -l < "$WORK/links" | tr -d ' ') unique links"

echo
if (( failures > 0 )); then
  echo "$failures of $checks checks failed."
  exit 1
fi
echo "All $checks checks passed."
