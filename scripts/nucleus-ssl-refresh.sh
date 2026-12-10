#!/usr/bin/env bash
# Nucleus — shared local TLS certificate refresher
#
# The whole estate shares one mkcert-issued certificate at
# /home/zorin/.2ti/config/ssl/2ti_local.crt. Adding a vhost (or a project
# sub-domain such as tech.worldmonitor.local) does NOT automatically add a SAN,
# and a *.local wildcard only matches ONE label — so <a>.<b>.local silently
# fails hostname verification until the certificate is re-issued.
#
#   nucleus-ssl-refresh.sh            check: list ServerNames the cert misses
#   nucleus-ssl-refresh.sh --apply    re-issue with every ServerName + reload apache
#
# Safe to re-run: it keeps the same mkcert CA (so browser trust is unchanged)
# and backs up the previous cert/key before replacing them.
set -euo pipefail

SSL_DIR="${NUCLEUS_SSL_DIR:-$HOME/.2ti/config/ssl}"
CRT="$SSL_DIR/2ti_local.crt"
KEY="$SSL_DIR/2ti_local.key"
MKCERT="${MKCERT_BIN:-$(command -v mkcert || echo "$HOME/.2ti/bin/mkcert")}"
VHOSTS_DIR="${NUCLEUS_VHOSTS_DIR:-/etc/apache2/sites-enabled}"
APPLY=false
[ "${1:-}" = "--apply" ] && APPLY=true

[ -x "$MKCERT" ] || { echo "mkcert not found at $MKCERT" >&2; exit 1; }
[ -f "$CRT" ] || { echo "certificate not found at $CRT" >&2; exit 1; }

# Every ServerName / ServerAlias served over TLS, plus the shared basics.
mapfile -t WANTED < <(
    {
        grep -rhoE "Server(Name|Alias)[[:space:]]+[^[:space:]]+" "$VHOSTS_DIR"/*.conf 2>/dev/null \
            | awk '{print $2}' | grep -vE '^www\.' || true
        printf '%s\n' '*.local' 'localhost'
    } | sed 's/[[:space:]]*$//' | sort -u
)

# Names already covered by the certificate.
mapfile -t HAVE < <(
    openssl x509 -in "$CRT" -noout -ext subjectAltName 2>/dev/null \
        | tr ',' '\n' | sed 's/^ *//;s/^DNS://' | grep -vE '^(IP Address|$)' | sort -u
)

missing=()
for name in "${WANTED[@]}"; do
    [ -n "$name" ] || continue
    hit=false
    for have in "${HAVE[@]}"; do
        [ "$name" = "$have" ] && { hit=true; break; }
        # *.root matches exactly one extra label: tech.root yes, a.b.root no.
        case "$have" in
            # A wildcard matches exactly one extra label (RFC 6125): *.root
            # covers tech.root but never a.b.root.
            '*.'*) [ "${name#*.}" = "${have#\*.}" ] && { hit=true; break; } ;;
        esac
    done
    $hit || missing+=("$name")
done

if [ "${#missing[@]}" -eq 0 ]; then
    echo "certificate covers every vhost ServerName (${#HAVE[@]} SANs, ${#WANTED[@]} names checked)"
    exit 0
fi

echo "certificate is missing ${#missing[@]} ServerName(s):"
printf '  - %s\n' "${missing[@]}"

if ! $APPLY; then
    echo
    echo "re-run with --apply to re-issue the certificate and reload apache"
    exit 1
fi

stamp="$(date +%Y%m%d-%H%M%S)"
sudo cp -a "$CRT" "$CRT.bak-$stamp"
sudo cp -a "$KEY" "$KEY.bak-$stamp"
echo "backed up previous cert as $CRT.bak-$stamp"

all_names=()
for have in "${HAVE[@]}"; do
    case "$have" in *'*'*) all_names+=("$have") ;; *) all_names+=("$have") ;; esac
done
for name in "${missing[@]}"; do
    all_names+=("$name")
done
mapfile -t all_names < <(printf '%s\n' "${all_names[@]}" | grep -vE '^(127\.0\.0\.1|::1)$' | sort -u)

"$MKCERT" -cert-file /tmp/nucleus-ssl.crt -key-file /tmp/nucleus-ssl.key \
    "${all_names[@]}" 127.0.0.1 ::1 >/tmp/nucleus-ssl.log 2>&1 \
    || { tail -5 /tmp/nucleus-ssl.log; echo "mkcert failed" >&2; exit 1; }

sudo install -m 0644 -o root -g www-data /tmp/nucleus-ssl.crt "$CRT"
sudo install -m 0640 -o root -g www-data /tmp/nucleus-ssl.key "$KEY"
rm -f /tmp/nucleus-ssl.crt /tmp/nucleus-ssl.key

sudo apache2ctl configtest >/dev/null && sudo systemctl reload apache2
echo "certificate re-issued with $(openssl x509 -in "$CRT" -noout -ext subjectAltName | tr ',' '\n' | wc -l) SANs; apache reloaded"
