#!/usr/bin/env bash
# Nucleus - hosts / vhosts sync service
#
# Keeps /etc/hosts and Apache vhosts (HTTP + HTTPS) in sync with the actual
# project directories under the Nucleus web root. Run as root (systemd timer
# or manually). Idempotent: safe to run repeatedly.
#
#   - Adds a <name>.local hosts entry + HTTP/SSL vhost for each project dir
#   - Prunes vhosts and hosts entries for projects that were removed/renamed
#   - Never touches infrastructure dirs or existing service/proxy vhosts
#
# Install:
#   sudo install -m 0755 scripts/nucleus-sync-hosts.sh /usr/local/bin/
#   sudo cp scripts/nucleus-sync.service scripts/nucleus-sync.timer /etc/systemd/system/
#   sudo systemctl daemon-reload && sudo systemctl enable --now nucleus-sync.timer

set -euo pipefail

# Every path is overridable so the script can be reused outside this workstation.
WEBROOT="${NUCLEUS_WEBROOT:-/var/www/html}"
CERT="${NUCLEUS_SSL_CERT:-$HOME/.2ti/config/ssl/2ti_local.crt}"
KEY="${NUCLEUS_SSL_KEY:-$HOME/.2ti/config/ssl/2ti_local.key}"
HOSTS_FILE="${NUCLEUS_HOSTS_FILE:-/etc/hosts}"
VHOSTS_DIR="${NUCLEUS_VHOSTS_DIR:-/etc/apache2/sites-enabled}"
DOMAIN_SUFFIX="${NUCLEUS_DOMAIN_SUFFIX:-.local}"

# Sub-domains served from a subdirectory of a project: "host|project|subdir".
# Each entry gets a hosts line, an HTTP redirect and an HTTPS vhost whose
# DocumentRoot is <WEBROOT>/<project>/<subdir>, so an app that references
# absolute asset paths ("/assets/…") still works under its own hostname.
# Pruning keeps these, exactly like project vhosts.
# Local example — replace with your own "<sub>.<root>|<project>|<subdir>" rows,
# or point NUCLEUS_SUBDOMAINS_CONF at a file containing one row per line.
PROJECT_SUBDOMAINS=(
    "tech.worldmonitor|worldmonitor|tech"
    "finance.worldmonitor|worldmonitor|finance"
    "commodity.worldmonitor|worldmonitor|commodity"
    "happy.worldmonitor|worldmonitor|happy"
    "energy.worldmonitor|worldmonitor|energy"
)

if [ -n "${NUCLEUS_SUBDOMAINS_CONF:-}" ] && [ -r "$NUCLEUS_SUBDOMAINS_CONF" ]; then
    mapfile -t PROJECT_SUBDOMAINS < <(grep -vE '^\s*(#|$)' "$NUCLEUS_SUBDOMAINS_CONF")
fi

log() { echo "[nucleus-sync] $*"; }

extra_root() { # $1 = host without the domain suffix -> docroot on stdout
    local want="$1" entry host project sub
    for entry in "${PROJECT_SUBDOMAINS[@]}"; do
        IFS='|' read -r host project sub <<<"$entry"
        if [ "$host" = "$want" ]; then
            printf '%s\n' "$WEBROOT/$project/$sub"
            return 0
        fi
    done
    return 1
}

is_extra_domain() { extra_root "$1" >/dev/null 2>&1; }

# Directories that are Nucleus infrastructure, never treated as projects.
INFRA="laragon laragon-dashboard dashboard assets build includes partials pages api i18n cache data logs phpmyadmin adminer phppgadmin html nucleus-logo node_modules vendor .git backups temp admin filemanager demo divorce scripts"

# Service / explicit vhosts (proxy or custom) that this script must never
# create or remove.
SERVICES="dashboard projects zorin-dashboard 2ti-orchestrator 2tinteractive eventbus comfyui voxcpm demucs wan n8n ollama gitea"

# Engine services listed in the shared registry (the same one the 2ti-heal job
# reads) have vhosts but no project directory. Without this the prune below
# deletes them, the heal job recreates them, and the two fight forever.
REGISTRY="/var/www/html/data/services_registry.json"
REGISTRY_NAMES=()
if [ -r "$REGISTRY" ] && command -v python3 >/dev/null 2>&1; then
    while IFS= read -r _reg_name; do
        if [ -n "$_reg_name" ]; then
            SERVICES="$SERVICES $_reg_name"
            REGISTRY_NAMES+=("$_reg_name")
        fi
    done < <(python3 - "$REGISTRY" <<'PY' 2>/dev/null || true
import json, sys
try:
    services = json.load(open(sys.argv[1])).get("services", [])
except Exception:
    raise SystemExit(0)
for svc in services:
    vhost = (svc.get("vhost") or "").strip()
    name = vhost.removesuffix(".local").removeprefix("www.")
    if name:
        print(name)
PY
)
fi

# Engine/proxy vhosts from the 2ti-heal catalogue also live in sites-enabled.
# They have no project directory, so without this the 15-minute sync prunes
# them while the 3-minute heal re-enables them: a permanent tug-of-war that
# leaves engine hosts briefly unreachable. Treat the catalogue as managed.
VHOST_CATALOG="${NUCLEUS_VHOST_CATALOG:-/home/zorin/.2ti/config/apache_vhosts}"
CATALOGUE_FILES=()
if [ -d "$VHOST_CATALOG" ]; then
    for _catalog_file in "$VHOST_CATALOG"/*.conf; do
        [ -e "$_catalog_file" ] || continue
        _catalog_name="$(basename "$_catalog_file" .conf)"
        _catalog_name="${_catalog_name%_ssl}"
        _catalog_name="${_catalog_name%.local}"
        if [ -n "$_catalog_name" ]; then
            SERVICES="$SERVICES $_catalog_name"
            CATALOGUE_FILES+=("$(basename "$_catalog_file")")
        fi
    done
fi

# --- discover project dirs -------------------------------------------------
PROJECTS=()
for d in "$WEBROOT"/*; do
    [ -e "$d" ] || continue
    [ -d "$d" ] || continue
    name="$(basename "$d")"
    case "$name" in .*) continue ;; esac
    case " $INFRA " in *" $name "*) continue ;; esac
    # Reasonable blockage: only plain [a-z0-9][a-z0-9-]* names become
    # vhosts/domains; a dir already named "<x>.local" would become
    # "<x>.local.local" and is refused.
    case "$name" in
        *[!a-z0-9-]*) continue ;;
        *local|*test) case "$name" in *.local|*.test) continue ;; esac ;;
    esac
    case "$name" in
        [a-z0-9]) ;;
        [a-z0-9]*[a-z0-9]) ;;
        *) continue ;;
    esac
    PROJECTS+=("$name")
done

# --- helpers ----------------------------------------------------------------
is_next_static() {
    local name="$1"
    [ -f "$WEBROOT/$name/out/index.html" ] && [ -f "$WEBROOT/$name/package.json" ] \
        && grep -q '"next"' "$WEBROOT/$name/package.json" 2>/dev/null
}

docroot() {
    local name="$1"
    if [ -f "$WEBROOT/$name/artisan" ] && [ -d "$WEBROOT/$name/public" ]; then
        echo "$WEBROOT/$name/public"
    elif is_next_static "$name"; then
        echo "$WEBROOT/$name/out"
    else
        echo "$WEBROOT/$name"
    fi
}

protect() { # $1 = name -> 0 if protected (infra/service), 1 otherwise
    local name="$1"
    case " $INFRA $SERVICES " in *" $name "*) return 0 ;; esac
    return 1
}

is_service() { # $1 = name -> 0 if an existing service/proxy host
    local name="$1"
    case " $SERVICES " in *" $name "*) return 0 ;; esac
    return 1
}

in_projects() { # $1 = name -> 0 if project exists
    local name="$1"
    for p in "${PROJECTS[@]}"; do
        [ "$p" = "$name" ] && return 0
    done
    return 1
}

ensure_host_entry() {
    local domain="$1"
    if ! grep -Eq "^[0-9.]+[[:space:]]+${domain}([[:space:]]|$)" "$HOSTS_FILE"; then
        printf '127.0.0.1\t%s\n' "$domain" >>"$HOSTS_FILE"
        log "hosts: + $domain"
    fi
}

write_http_vhost() {
    local name="$1"
    local domain="${name}${DOMAIN_SUFFIX}"
    local root; root="$(docroot "$name")"
    local file="$VHOSTS_DIR/${domain}.conf"
    if is_next_static "$name"; then
        cat >"$file" <<EOF
# Nucleus auto-generated vhost for ${name} (Next static export)
<VirtualHost *:80>
    ServerName ${domain}
    ServerAlias www.${domain}
    Redirect permanent / https://${domain}/
</VirtualHost>
EOF
        log "vhost: + ${domain}.conf (static → https)"
        return
    fi
    cat >"$file" <<EOF
# Nucleus auto-generated vhost for ${name}
<VirtualHost *:80>
    ServerName ${domain}
    DocumentRoot "${root}"
    <Directory "${root}">
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/${name}-error.log
    CustomLog \${APACHE_LOG_DIR}/${name}-access.log combined
</VirtualHost>
EOF
    log "vhost: + ${domain}.conf"
}

write_ssl_vhost() {
    local name="$1"
    local domain="${name}${DOMAIN_SUFFIX}"
    local root; root="$(docroot "$name")"
    local file="$VHOSTS_DIR/${domain}_ssl.conf"
    if is_next_static "$name"; then
        cat >"$file" <<EOF
# Nucleus auto-generated HTTPS VirtualHost: ${domain} (Next static export)
<VirtualHost *:443>
    ServerName ${domain}
    ServerAlias www.${domain}
    DocumentRoot ${root}

    SSLEngine on
    SSLCertificateFile ${CERT}
    SSLCertificateKeyFile ${KEY}

    <Directory ${root}>
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
        DirectoryIndex index.html
    </Directory>

    ErrorDocument 404 /404.html

    <LocationMatch "^/_next/static/">
        Header set Cache-Control "public, max-age=31536000, immutable"
    </LocationMatch>
    <LocationMatch "^/data/">
        Header set Cache-Control "no-cache"
    </LocationMatch>

    ErrorLog \${APACHE_LOG_DIR}/${domain}_ssl_error.log
    CustomLog \${APACHE_LOG_DIR}/${domain}_ssl_access.log combined
</VirtualHost>
EOF
        log "vhost: + ${domain}_ssl.conf (static out/)"
        return
    fi
    cat >"$file" <<EOF
# 2TI Auto-Generated HTTPS VirtualHost: ${domain}
<VirtualHost *:443>
    ServerName ${domain}
    ServerAlias www.${domain}
    DocumentRoot ${root}

    SSLEngine on
    SSLCertificateFile ${CERT}
    SSLCertificateKeyFile ${KEY}

    <Directory ${root}>
        Options Indexes FollowSymLinks MultiViews
        AllowOverride All
        Require all granted
        DirectoryIndex index.php index.html
    </Directory>

    IncludeOptional /etc/apache2/conf-available/${domain}.vhost-extra.conf

    ErrorLog \${APACHE_LOG_DIR}/${domain}_ssl_error.log
    CustomLog \${APACHE_LOG_DIR}/${domain}_ssl_access.log combined
</VirtualHost>
EOF
    log "vhost: + ${domain}_ssl.conf"
}

# --- sub-domain vhosts (static app hosted from a project subdirectory) ------
write_extra_http_vhost() { # $1 = domain, $2 = docroot
    local domain="$1" root="$2"
    local file="$VHOSTS_DIR/${domain}.conf"
    cat >"$file" <<EOF
# Nucleus auto-generated vhost for ${domain} (sub-domain of a project)
<VirtualHost *:80>
    ServerName ${domain}
    Redirect permanent / https://${domain}/
</VirtualHost>
EOF
    log "vhost: + ${domain}.conf (sub-domain → https)"
}

write_extra_ssl_vhost() { # $1 = domain, $2 = docroot
    local domain="$1" root="$2"
    local file="$VHOSTS_DIR/${domain}_ssl.conf"
    cat >"$file" <<EOF
# 2TI Auto-Generated HTTPS VirtualHost: ${domain} (sub-domain of a project)
<VirtualHost *:443>
    ServerName ${domain}
    DocumentRoot ${root}

    SSLEngine on
    SSLCertificateFile ${CERT}
    SSLCertificateKeyFile ${KEY}

    <Directory ${root}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.html
    </Directory>

    ErrorDocument 404 /404.html

    <IfModule mod_headers.c>
        <LocationMatch "^/assets/">
            Header set Cache-Control "public, max-age=31536000, immutable"
        </LocationMatch>
    </IfModule>

    # Serve the shell for "/" directly: mod_dir would otherwise answer with a
    # cross-vhost 301 for directory requests on these names.
    RewriteEngine On
    RewriteRule ^/?$ /index.html [L]

    # Client-side routes served by the dashboard shell.
    RewriteRule ^(dashboard|stocks|story)(/.*)?$ /dashboard.html [L]

    IncludeOptional /etc/apache2/conf-available/${domain}.vhost-extra.conf

    ErrorLog \${APACHE_LOG_DIR}/${domain}_ssl_error.log
    CustomLog \${APACHE_LOG_DIR}/${domain}_ssl_access.log combined
</VirtualHost>
EOF
    log "vhost: + ${domain}_ssl.conf (sub-domain)"
}

# --- 1. ensure hosts entries + vhosts for current projects ------------------
for name in "${PROJECTS[@]}"; do
    ensure_host_entry "${name}${DOMAIN_SUFFIX}"
    if is_service "$name"; then
        continue
    fi
    write_http_vhost "$name"
    write_ssl_vhost "$name"
done

# --- 1b. ensure hosts entries + vhosts for project sub-domains --------------
for entry in "${PROJECT_SUBDOMAINS[@]}"; do
    IFS='|' read -r host project sub <<<"$entry"
    root="$WEBROOT/$project/$sub"
    [ -d "$root" ] || continue
    domain="${host}${DOMAIN_SUFFIX}"
    ensure_host_entry "$domain"
    write_extra_http_vhost "$domain" "$root"
    write_extra_ssl_vhost "$domain" "$root"
done

# --- 1c. engine vhosts (heal catalogue + services registry) -----------------
# Engine/proxy vhosts used to be enabled by the 3-minute heal job while this
# script pruned them, so the two fought over sites-enabled. This script is now
# the only writer: it publishes catalogue vhosts into sites-available and
# enables them, and the prune below removes them when the catalogue entry goes.
site_covers() { # $1 = domain -> 0 when sites-enabled already serves it
    [ -e "$VHOSTS_DIR/$1" ]
}

publish_engine_site() { # $1 = basename (name.local.conf / name.local_ssl.conf)
    local base="$1"
    if [ -f "$VHOST_CATALOG/$base" ]; then
        if ! cmp -s "$VHOST_CATALOG/$base" "/etc/apache2/sites-available/$base" 2>/dev/null; then
            cp "$VHOST_CATALOG/$base" "/etc/apache2/sites-available/$base"
            log "vhost: ~ sites-available/$base (catalogue)"
        fi
    fi
    [ -f "/etc/apache2/sites-available/$base" ] || return 0
    site_covers "$base" && return 0
    ln -sfn "../sites-available/$base" "$VHOSTS_DIR/$base"
    log "vhost: + $base (engine)"
}

for _base in "${CATALOGUE_FILES[@]:-}"; do
    [ -n "$_base" ] || continue
    _name="${_base%.conf}"; _name="${_name%_ssl}"; _name="${_name%.local}"
    ensure_host_entry "${_name}${DOMAIN_SUFFIX}"
    publish_engine_site "$_base"
done

for _name in "${REGISTRY_NAMES[@]:-}"; do
    [ -n "$_name" ] || continue
    ensure_host_entry "${_name}${DOMAIN_SUFFIX}"
    publish_engine_site "${_name}.local.conf"
    publish_engine_site "${_name}.local_ssl.conf"
done

# --- 2. prune stale vhosts --------------------------------------------------
changed=""
for file in "$VHOSTS_DIR"/*.conf; do
    [ -f "$file" ] || continue
    base="$(basename "$file" .conf)"
    # only auto-generated style names: <name>.local / <name>.local_ssl
    case "$base" in
        *_ssl) name="${base%_ssl}" ;;
        *)     name="$base" ;;
    esac
    case "$name" in *.local|*.test) ;; *) continue ;; esac
    name="${name%.local}"; name="${name%.test}"
    [ -z "$name" ] && continue
    if is_service "$name" || in_projects "$name" || is_extra_domain "$name"; then
        continue
    fi
    rm -f "$file"
    log "vhost: - $base.conf (project removed)"
    changed="yes"
done

# --- 3. prune stale hosts entries ------------------------------------------
tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT
: >"$tmp"
while IFS= read -r line; do
    case "$line" in
        \#*) printf '%s\n' "$line" >>"$tmp" ;;
        *)
            host="$(printf '%s\n' "$line" | awk '{print $2}')"
            case "$host" in
                *.local|*.test)
                    name="${host%.local}"; name="${name%.test}"
                    if is_service "$name" || in_projects "$name" || is_extra_domain "$name"; then
                        printf '%s\n' "$line" >>"$tmp"
                    else
                        log "hosts: - $host"
                        changed="yes"
                    fi
                    ;;
                *) printf '%s\n' "$line" >>"$tmp" ;;
            esac
            ;;
    esac
done <"$HOSTS_FILE"
if [ -n "$changed" ]; then
    cat "$tmp" >"$HOSTS_FILE"
fi

# --- 4. reload apache --------------------------------------------------------
if systemctl is-active --quiet apache2; then
    if apache2ctl configtest >/dev/null 2>&1; then
        systemctl reload apache2
        log "apache: reloaded"
    else
        log "apache: configtest FAILED — not reloading"
        apache2ctl configtest 2>&1 || true
        exit 1
    fi
fi
log "done"
