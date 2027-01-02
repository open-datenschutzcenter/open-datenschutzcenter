#!/bin/sh
# Update helper of the Open Datenschutzcenter.
#
# The application never gets access to Docker. It only leaves a version number in its own container
# (var/update/request). This helper fetches it, checks it and does the work: backup, update, check, way back.
# The helper has no network and no open port. Everything that comes from the application is untrusted.
#
#   updater einrichten          sets up the helper and updates to its version (docker run ... , see README)
#   updater update 4.3.1        updates without the button (docker exec odc-updater-PROJEKT ...)
#   updater pruefen             tells whether an update can be done, changes nothing
#   updater bestandteile        updates only MariaDB and Keycloak, if they are old and belong to this installation
#   updater zurueck ORDNER      restores a backup: version, database and files
set -u

REPO=ghcr.io/open-datenschutzcenter/application
# Images that this helper may replace. Others are built by someone else and would lose their changes.
KNOWN="$REPO git.h2-invent.com/datenschutzcenter/application odc-sicherung"
WEB=/var/www/html
SOCK=/var/run/docker.sock
KEEP=3
PROJECT=${ODC_PROJECT:-}
SERVICE=${ODC_SERVICE:-}
DIR=${ODC_DIR:-}
FILES=${ODC_FILES:-}
ENVFILES=${ODC_ENVFILES:-}
BACKUPS=$DIR/odc-sicherungen
OPEN=$BACKUPS/.offen
JOB=/run/odc-auftrag
# Updates of the database and the login, if this version of the helper brings them along.
md_state() { echo unknown; }
kc_state() { echo unknown; }
for f in /usr/local/lib/odc/*.sh; do [ ! -f "$f" ] || . "$f"; done

say() { echo "$(date '+%d.%m.%Y %H:%M:%S') $*"; }

# Tests whether $1 is a plain release number such as 4.3.0.
is_version() { printf '%s' "$1" | grep -Eqx '[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}' && [ "$(printf '%s' "$1" | wc -l)" = 0 ]; }
newer() { [ "$1" != "$2" ] && [ "$(printf '%s\n%s\n' "$1" "$2" | sort -t. -k1,1n -k2,2n -k3,3n | tail -1)" = "$1" ]; }

# --- Access to the installation ---------------------------------------------------------------

app() { docker ps -aq --filter "label=com.docker.compose.project=$PROJECT" --filter "label=com.docker.compose.service=$SERVICE" --filter label=com.docker.compose.oneoff=False | head -1; }
app_exec() { docker exec "$(app)" "$@" 2>/dev/null; }
app_version() { app_exec sed -n 's/^laF_version=//p' $WEB/.env | head -1 | tr -cd '0-9a-zA-Z.-'; }
compose() {
    set -- -p "$PROJECT" --project-directory "$DIR" "$@"
    while IFS= read -r f; do [ -n "$f" ] && set -- -f "$f" "$@"; done <<X
$(echo "$FILES" | tr ',' '\n' | sed -n '1!G;h;$p')
X
    while IFS= read -r f; do [ -n "$f" ] && set -- --env-file "$f" "$@"; done <<X
$(echo "$ENVFILES" | tr ',' '\n' | sed -n '1!G;h;$p')
X
    docker compose "$@"
}

# The compose file that decides about the image. With several files the last one wins.
image_file() {
    echo "$FILES" | tr ',' '\n' | while IFS= read -r f; do
        [ "$(S=$SERVICE yq '.services[strenv(S)] | has("image")' "$f" 2>/dev/null)" = true ] && echo "$f"
    done | tail -1
}
# Replaces only the image on its line, everything else in the file stays as it was written.
set_image() {
    f=$(image_file)
    n=$(S=$SERVICE yq '.services[strenv(S)].image | line' "$f") old=$(S=$SERVICE yq -r '.services[strenv(S)].image' "$f")
    N=$n O=$old V=$1 awk 'NR == ENVIRON["N"] { i = index($0, ENVIRON["O"]); if (i) { $0 = substr($0, 1, i - 1) ENVIRON["V"] substr($0, i + length(ENVIRON["O"])); ok = 1 } } { print } END { exit !ok }' "$f" > /run/odc-compose \
        && cat /run/odc-compose > "$f"
}
add_volume() { f=$(image_file); S=$SERVICE V=$1 yq '.services[strenv(S)].volumes += [strenv(V)]' "$f" > /run/odc-compose && [ -s /run/odc-compose ] && cat /run/odc-compose > "$f"; }
# What Docker reads from the file, without the two entries that an update may change.
meaning() { compose config --format json 2>/dev/null | S=$SERVICE yq -p json -o json 'del(.services[strenv(S)].image) | del(.services[strenv(S)].volumes)'; }
# Writes the new compose file to /run/odc-neu.yml. It is tried out in a copy, the real one is not touched.
prepare_file() {
    f=$(image_file); before=$(meaning); ok=1; real=$FILES
    copy=$(dirname "$f")/.odc-pruefung.yml
    (umask 077; cat "$f" > "$copy") || return 1
    FILES=$(echo "$FILES" | tr ',' '\n' | F=$f C=$copy awk '{ print ($0 == ENVIRON["F"]) ? ENVIRON["C"] : $0 }' | paste -sd, -)
    set_image "$REPO:$TO" && for p in $MISSING; do add_volume "$DIR/${p##*:}:$WEB/${p%%:*}" || ok=; done || ok=
    [ -n "$before" ] && [ "$(meaning)" = "$before" ] && [ "$(compose config --format json | S=$SERVICE yq -p json -r '.services[strenv(S)].image')" = "$REPO:$TO" ] || ok=
    cat "$copy" > /run/odc-neu.yml
    rm -f "${copy:?}"; FILES=$real
    [ -n "$ok" ]
}
mounted() { docker inspect "$(app)" --format '{{range .Mounts}}{{.Destination}}{{"\n"}}{{end}}' | grep -qx "$1"; }

# Shows the state on the page of the application. Only fixed words, no messages from programs.
report() { # state step
    printf '{"state":"%s","step":"%s","from":"%s","to":"%s","time":%s,"backup":"%s","keycloak":"%s","mariadb":"%s"}\n' \
        "$1" "$2" "${FROM:-}" "${TO:-}" "$(date +%s)" "$(basename "${S_DIR:-}")" "${KC_RESULT:-}" "${MD_RESULT:-}" > /run/odc-status
    rm -f /run/odc-offen; send_report || touch /run/odc-offen
}
send_report() {
    [ -s /run/odc-status ] && docker exec -i "$(app)" sh -c "mkdir -p $WEB/var/update && cat > $WEB/var/update/status.tmp && mv $WEB/var/update/status.tmp $WEB/var/update/status.json" < /run/odc-status >/dev/null 2>&1
}

# --- Database ---------------------------------------------------------------------------------

# Reads the access data the way the application does and finds the container of the database.
find_db() {
    cat > /run/odc-db.php <<'P'
<?php
chdir('/var/www/html');
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
// Symfony needs a doubled percent sign there.
$u = parse_url(str_replace('%%', '%', $_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL'] ?? ''));
foreach (['host' => $u['host'] ?? '', 'name' => ltrim($u['path'] ?? '', '/'), 'user' => $u['user'] ?? '', 'pass' => $u['pass'] ?? ''] as $k => $v) {
    echo "odc-$k=", str_replace(["\r", "\n"], '', rawurldecode($v)), "\n";
}
P
    out=$(docker exec -i "$(app)" php < /run/odc-db.php 2>/dev/null)
    DB_HOST=$(echo "$out" | sed -n 's/^odc-host=//p'); DB_NAME=$(echo "$out" | sed -n 's/^odc-name=//p')
    DB_USER=$(echo "$out" | sed -n 's/^odc-user=//p'); DB_PASS=$(echo "$out" | sed -n 's/^odc-pass=//p')
    printf '%s' "$DB_NAME" | grep -Eqx '[A-Za-z0-9_][A-Za-z0-9_-]*' && [ -n "$DB_HOST" ] && [ -n "$DB_USER" ] || return 1
    DB=
    # The application can share the network of another container.
    mode=$(docker inspect "$(app)" --format '{{.HostConfig.NetworkMode}}')
    case "$mode" in container:*) mode=${mode#container:} ;; *) mode=$(app) ;; esac
    nets=$(docker inspect "$mode" --format '{{range $n, $x := .NetworkSettings.Networks}}{{$n}}{{"\n"}}{{end}}')
    for c in $(docker ps -q); do
        for n in $nets; do
            if docker inspect "$c" | N=$n yq -p json -o json -r '.[0] | [.NetworkSettings.Networks[strenv(N)] | select(. != null) | ((.Aliases // []) + (.DNSNames // []) + [.IPAddress])] | flatten | .[]' 2>/dev/null | grep -Fqx -- "$DB_HOST"; then DB=$(docker inspect "$c" --format '{{slice .Name 1}}'); fi
        done
    done
    [ -n "$DB" ] && echo 'select 1' | db_client >/dev/null 2>&1
}
db_client() { MYSQL_PWD=$DB_PASS docker exec -i -e MYSQL_PWD "$DB" sh -c 'c=$(command -v mariadb || command -v mysql) && exec "$c" --default-character-set=utf8mb4 -N -u"$1" "$2"' - "$DB_USER" "$DB_NAME"; }
db_dump() { MYSQL_PWD=$DB_PASS docker exec -e MYSQL_PWD "$DB" sh -c 'c=$(command -v mariadb-dump || command -v mysqldump) && exec "$c" --default-character-set=utf8mb4 --single-transaction --no-tablespaces --hex-blob -u"$1" "$2"' - "$DB_USER" "$DB_NAME"; }
db_counts() { echo 'select (select count(*) from `user`), (select count(*) from team), (select count(*) from vvt), (select count(*) from upload), (select count(*) from client_request)' | db_client 2>/dev/null | tr '\t' ' ' | tr -cd '0-9 '; }
# The way back must work even if the application does not start any more.
save_db() { printf '%s\n' "$DB" "$DB_NAME" "$DB_USER" "$DB_PASS" > "$S_DIR/zugang"; }
load_db() {
    DB=$(sed -n 1p "$S_DIR/zugang"); DB_NAME=$(sed -n 2p "$S_DIR/zugang"); DB_USER=$(sed -n 3p "$S_DIR/zugang"); DB_PASS=$(sed -n 4p "$S_DIR/zugang")
    i=0; until echo 'select 1' | db_client >/dev/null 2>&1; do i=$((i + 1)); [ $i -lt 30 ] || return 1; sleep 4; done
}

# Removes all tables first. Tables that only the new version has would break the next update.
db_restore() { # dump
    tail -n 3 "$1" | grep -q 'Dump completed' || return 1
    echo "select table_name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'" | db_client > /run/odc-tables || return 1
    { echo 'SET FOREIGN_KEY_CHECKS=0;'; sed 's/.*/DROP TABLE `&`;/' /run/odc-tables; } | db_client && db_client < "$1"
}

# --- Check before every update ----------------------------------------------------------------

# Keycloak itself has to answer, not only the redirect to it.
login_answers() {
    url=$(app_exec curl -s -m 20 -o /dev/null -w '%{redirect_url}' http://localhost:8080/login)
    case "$url" in http*://*/realms/*) ;; *) return 1 ;; esac
    realm=${url#*/realms/}
    [ "$(app_exec curl -sk -m 20 -o /dev/null -w '%{http_code}' "${url%%/realms/*}/realms/${realm%%/*}")" = 200 ]
}
# A missing key is only fine as long as nothing is encrypted. The application creates one when it needs it.
key_there() { app_exec test -s $WEB/secretStorage/.Halite.key || ! db_dump 2>/dev/null | grep -q '<ENC>'; }
# Free space for the new version and a backup, in the folder of the installation and where Docker keeps its data.
space_free() {
    data=$(app_exec du -sk $WEB/data | awk '{print $1}')
    base=$(echo 'select ceil(coalesce(sum(data_length + index_length), 0) / 1024) from information_schema.tables where table_schema = database()' | db_client 2>/dev/null)
    need=$((1500000 + ${data:-0} + 2 * ${base:-0}))
    for d in "$DIR" /; do [ "$(df -Pk "$d" | awk 'NR==2 {print $4}')" -gt "$need" ] || return 1; done
}
folder_writable() { t=$(mktemp "$DIR/.odc-XXXXXX") && rm "${t:?}"; }
# Sets REASON and, for files that are only in the container so far, MISSING.
setup_fits() {
    REASON=custom; image=$(docker inspect "$(app)" --format '{{.Config.Image}}'); known=
    for k in $KNOWN; do case "$image" in "$k"|"$k:"*|"$k@"*) known=1 ;; esac; done
    [ -n "$known" ] || { say "Das Image $image ist kein offizielles. Eigene Änderungen gingen verloren."; return 1; }
    REASON=compose
    [ -n "$(image_file)" ] || { say "In der Compose-Datei steht kein Image für $SERVICE."; return 1; }
    warn=$(compose config -q 2>&1) && [ -z "$(echo "$warn" | grep 'variable is not set')" ] || { say "Die Compose-Datei hat Fehler: $warn"; return 1; }
    # These differ between the server and this helper.
    for f in $(echo "$FILES" | tr ', ' '\n?'); do
        grep -Eq '\$\{?(HOME|PWD|USER|HOSTNAME)\b|[-:] *~/' $f && { say "In $f steht HOME, PWD, USER, HOSTNAME oder ~. Bitte durch den vollen Pfad ersetzen."; return 1; }
    done
    # Without a folder on the disk, files and key would be lost together with the old container.
    MISSING=
    for p in data:odc_data secretStorage:odc_secret; do
        mounted "$WEB/${p%%:*}" && continue
        [ ! -e "$DIR/${p##*:}" ] || { say "$DIR/${p##*:} gibt es schon, ist aber nicht eingebunden."; return 1; }
        MISSING="$MISSING $p"
    done
    prepare_file || { say "Die Compose-Datei lässt sich nicht sicher anpassen. Bitte das Image von Hand eintragen."; return 1; }
}

# Writes one line for every point: its name and "ok" or the reason. Nothing is changed here.
precheck() {
    : > /run/odc-pruefung
    point() { echo "$1 $2" >> /run/odc-pruefung; }
    healthy && point app ok || point app unhealthy
    login_answers && point login ok || point login login
    find_db && [ -n "$(db_counts)" ] && point database ok || point database database
    key_there && point key ok || point key key
    space_free && point space ok || point space space
    folder_writable && point backup ok || point backup folder
    setup_fits && point setup ok || point setup "$REASON"
    passed
}
passed() { [ "$(wc -l < /run/odc-pruefung)" = 7 ] && ! grep -qv ' ok$' /run/odc-pruefung; }
label() {
    case "$1" in
        app) echo "Das Datenschutzcenter läuft fehlerfrei" ;;
        login) echo "Die Anmeldung (Keycloak) antwortet" ;;
        database) echo "Die Datenbank ist erreichbar" ;;
        key) echo "Der Schlüssel für verschlüsselte Daten ist in Ordnung" ;;
        space) echo "Genug freier Speicherplatz" ;;
        backup) echo "Eine Sicherung lässt sich anlegen" ;;
        setup) echo "Der Aufbau auf dem Server passt" ;;
    esac
}
advice() {
    case "$1" in
        unhealthy) echo "Es antwortet nicht richtig. Starten Sie den Server neu und versuchen Sie es noch einmal. Hilft das nicht, schauen Sie in das Log des Datenschutzcenters." ;;
        login) echo "Sie antwortet nicht. Starten Sie den Server neu und prüfen Sie, ob Sie sich anmelden können." ;;
        database) echo "Sie muss als Docker-Container auf demselben Server laufen." ;;
        key) echo "Die Datei secretStorage/.Halite.key fehlt. Holen Sie sie aus einer Sicherung zurück." ;;
        space) echo "Machen Sie Platz frei, mindestens 1,5 GB plus die Größe Ihrer Daten." ;;
        folder) echo "In den Ordner $DIR lässt sich nichts schreiben." ;;
        custom) echo "Hier läuft eine selbst gebaute Version. Der Helfer würde eigene Änderungen entfernen." ;;
        compose) echo "Die Compose-Datei passt nicht, der Grund steht weiter oben." ;;
    esac
}
print_check() {
    echo; echo "Prüfung vor dem Update"
    while read -r name reason; do
        if [ "$reason" = ok ]; then echo "  [OK]    $(label "$name")"; else echo "  [FEHLT] $(label "$name"): $(advice "$reason")"; fi
    done < /run/odc-pruefung
    if passed; then echo "Alles klar, das Update kann gemacht werden."; else echo "Das Update geht noch nicht. Es wurde nichts geändert."; fi
    echo
}
# For the page of the application: only fixed words.
send_check() {
    awk -v t="$(date +%s)" 'BEGIN { printf "{\"time\":%s", t } { printf ",\"%s\":\"%s\"", $1, $2 } END { print "}" }' /run/odc-pruefung \
        | docker exec -i "$(app)" sh -c "mkdir -p $WEB/var/update && cat > $WEB/var/update/check.tmp && mv $WEB/var/update/check.tmp $WEB/var/update/check.json" >/dev/null 2>&1
}
has_page() { app_exec test -f $WEB/src/Controller/UpdateController.php; }
# The check reads the whole database. Without a page that shows it, that would be for nothing.
check_for_page() { has_page || return 0; TO=9999.0.0; precheck; send_check; }
must_pass() {
    precheck; print_check
    passed && return
    send_check
    fail "$(sed -n '/ ok$/!s/.* //p' /run/odc-pruefung | head -1)" "Die Prüfung vor dem Update ist nicht bestanden."
}

# --- Update -----------------------------------------------------------------------------------

healthy() { [ "$(app_exec curl -s -m 10 -o /dev/null -w '%{http_code}' http://localhost:8080/health/check)" = 200 ]; }
login_works() { case "$(app_exec curl -s -m 20 -o /dev/null -w '%{redirect_url}' http://localhost:8080/login)" in */realms/*) ;; *) return 1 ;; esac; }
# Nothing may be missing. More is fine, someone may already be working again.
complete() { echo "$(db_counts) $COUNTS" | awk '{ n = NF / 2; if (n < 5) exit 1; for (i = 1; i <= n; i++) if ($i < $(i + n)) exit 1 }'; }

# Waits until the application answers and compares it with the state before.
check_app() { # version
    # Large databases need time for their migrations. A container that keeps crashing needs no waiting.
    i=0
    while [ $i -lt 300 ]; do
        healthy && break
        # shellcheck disable=SC2046
        set -- "$1" $(docker inspect "$(app)" --format '{{.State.Status}} {{.RestartCount}}')
        if [ "${2:-}" = exited ] || [ "${3:-0}" -ge 5 ]; then i=300; break; fi
        i=$((i + 1)); sleep 2
    done
    [ $i -lt 300 ] || { say "Die Anwendung antwortet nicht."; return 1; }
    [ "$(app_version)" = "$1" ] || { say "Es läuft nicht die Version $1."; return 1; }
    app_exec php $WEB/bin/console doctrine:migrations:up-to-date --no-interaction >/dev/null || { say "Die Datenbank ist nicht vollständig umgestellt."; return 1; }
    [ "$LOGIN" = no ] || login_works || { say "Die Anmeldung leitet nicht mehr zu Keycloak weiter."; return 1; }
    app_exec sh -c "touch $WEB/data/.test $WEB/secretStorage/.test && rm $WEB/data/.test $WEB/secretStorage/.test" || { say "Die Ordner für Dateien und Schlüssel sind nicht beschreibbar."; return 1; }
    complete || { say "Es fehlen Einträge in der Datenbank."; return 1; }
}

fail() { # reason message
    say "ABGEBROCHEN: $2"; say "An der Installation wurde nichts geändert."
    report failed "$1"; rm -f "$OPEN"
    return 1
}

update() { # version
    TO=$1; FROM=$(app_version); S_DIR=; KC_RESULT=; MD_RESULT=
    is_version "$TO" || { TO=; fail invalid "Das ist keine gültige Versionsnummer."; return; }
    say "Update von $FROM auf $TO"
    report running prepare
    is_version "$FROM" || { fail invalid "Die laufende Version ist unbekannt."; return; }
    newer "$TO" "$FROM" || { fail not_newer "$TO ist nicht neuer als $FROM."; return; }
    LOGIN=yes
    must_pass || return

    report running download
    docker pull -q "$REPO:$TO" || { fail download "Das Image $REPO:$TO lässt sich nicht laden."; return; }

    # From here on the application is stopped, so that the backup contains every entry.
    say "Sicherung anlegen"
    report running backup
    S_DIR=$BACKUPS/$(date +%Y-%m-%d-%H%M%S)-$FROM
    uid=$(app_exec id -u):$(app_exec id -g)
    (umask 077; mkdir -p "$S_DIR" && echo "$S_DIR" > "$OPEN") || { fail backup "Der Sicherungsordner lässt sich nicht anlegen."; return; }
    docker tag "$(docker inspect "$(app)" --format '{{.Image}}')" "odc-sicherung:$(basename "$S_DIR")" && cp -p "$(image_file)" "$S_DIR/" \
        || { fail backup "Die Compose-Datei ist nicht gesichert."; return; }
    docker stop -t 30 "$(app)" >/dev/null
    COUNTS=$(db_counts)
    (umask 077
        printf 'FROM=%s\nTO=%s\nLOGIN=%s\nCOUNTS="%s"\n' "$FROM" "$TO" "$LOGIN" "$COUNTS" > "$S_DIR/angaben" && save_db \
            && db_dump > "$S_DIR/datenbank.sql" && tail -n 3 "$S_DIR/datenbank.sql" | grep -q 'Dump completed' \
            && docker cp "$(app):$WEB/data" - > "$S_DIR/data.tar" && docker cp "$(app):$WEB/secretStorage" - > "$S_DIR/secretStorage.tar" \
            && tar tf "$S_DIR/data.tar" >/dev/null && tar tf "$S_DIR/secretStorage.tar" >/dev/null) \
        || { docker start "$(app)" >/dev/null; fail backup "Die Sicherung ist unvollständig."; return; }

    say "Umstellen"
    touch "$S_DIR/umgestellt"
    if switch "$uid" && check_app "$TO"; then
        rm -f "$OPEN"
        update_parts
        report ok done
        say "FERTIG: Version $TO läuft. Sicherung: $S_DIR"
        clean_up
        renew_helper
        return 0
    fi
    docker logs --tail 20 "$(app)" 2>&1 | cut -c1-300
    roll_back
    return 1
}

switch() { # uid:gid
    for p in $MISSING; do
        new=$DIR/${p##*:}
        say "${p%%:*} lag nur im Container und kommt jetzt nach $new"
        mkdir "$new" && tar xf "$S_DIR/${p%%:*}.tar" -C "$new" --strip-components=1 && chown -R "$1" "$new" && chmod 700 "$new" || return 1
    done
    cat /run/odc-neu.yml > "$(image_file)" && compose up -d --no-deps "$SERVICE" || return 1
    say "Kontrollieren"
    report running check
}

# MariaDB and Keycloak, each with its own rehearsal, backup and way back (mariadb.sh and keycloak.sh).
# They come after the application has been checked. Whatever happens to them, the application stays as it is.
part() { # part function
    case "$1" in mariadb) "md_$2" ;; keycloak) "kc_$2" ;; esac
}
part_result() { case "$1" in mariadb) MD_RESULT=$2 ;; keycloak) KC_RESULT=$2 ;; esac; }
update_parts() {
    KC_RESULT=; MD_RESULT=
    for name in mariadb keycloak; do
        case "$(part $name state)" in "outdated "*) ;; *) continue ;; esac
        say "$name aktualisieren"
        (umask 077; mkdir -p "$S_DIR" && touch "$S_DIR/$name-offen" && echo "$S_DIR" > "$OPEN") || { part_result $name rolled_back; continue; }
        part $name migrate; r=$?
        end_part $name $r
        [ $r -lt 2 ] || break
    done
    show_parts
    case "$MD_RESULT$KC_RESULT" in *roll*) return 1 ;; esac
}
end_part() { # part, result of migrate
    rm -f "${OPEN:?}" "${S_DIR:?}/${1:?}-offen"
    case "$2" in
        0) part_result "$1" done; say "$1 ist aktualisiert." ;;
        1) part_result "$1" rolled_back; say "FEHLER: $1 ließ sich nicht aktualisieren. Es läuft weiter wie vorher." ;;
        *) part_result "$1" rollback_failed; say "FEHLER: $1 ließ sich nicht aktualisieren, und der Rückweg ist nicht vollständig gelungen. Die Sicherung liegt in $S_DIR/$1" ;;
    esac
}
only_parts() {
    # This version of the helper brings no updates for them, so there is nothing to check.
    set -- /usr/local/lib/odc/*.sh; [ -f "$1" ] || { echo "Alles aktuell, es gibt nichts zu tun."; return 0; }
    FROM=$(app_version); TO=9999.0.0; S_DIR=; KC_RESULT=; MD_RESULT=
    report running prepare
    must_pass || return
    TO=$FROM
    S_DIR=$BACKUPS/$(date +%Y-%m-%d-%H%M%S)-bestandteile
    if update_parts; then
        # Nothing was old: there is no result to show.
        [ -n "$MD_RESULT$KC_RESULT" ] || { rm -f /run/odc-status; app_exec rm -f $WEB/var/update/status.json; return 0; }
        report ok parts; clean_up
        say "FERTIG: Die Datenbank und die Anmeldung sind auf dem neuesten Stand."
    else
        report failed parts; return 1
    fi
}
# Tells the page which versions run. Only fixed words and a number.
show_parts() {
    for name in mariadb keycloak; do
        k=$(part $name state | head -1)
        printf '%s' "$k" | grep -Eqx '(current|outdated|shared|external|unsupported|unknown)( [0-9.]{1,20})?' || k=unknown
        echo "$name $k"
    done | docker exec -i "$(app)" sh -c "mkdir -p $WEB/var/update && cat > $WEB/var/update/parts" >/dev/null 2>&1
}

# Goes back to the backup in S_DIR: version and database. Files and key stay, an update does not change them.
roll_back() { # wanted, if someone asked for it
    say "Zurück auf $FROM"
    report running rollback
    docker stop -t 30 "$(app)" >/dev/null 2>&1
    if [ -e "$S_DIR/umgestellt" ]; then
        # The new folders stay in the compose file, they already hold the files and the key.
        old=$(S=$SERVICE yq -r '.services[strenv(S)].image' "$S_DIR/$(basename "$(image_file)")")
        keep=odc-sicherung:$(basename "$S_DIR")
        [ "$(docker image inspect "$old" --format '{{.Id}}' 2>/dev/null)" = "$(docker image inspect "$keep" --format '{{.Id}}')" ] || old=$keep
        set_image "$old" && db_restore "$S_DIR/datenbank.sql" && compose up -d --no-deps --pull never "$SERVICE"
    else
        docker start "$(app)" >/dev/null
    fi && check_app "$FROM" || {
        report failed rollback_failed; rm -f "$OPEN"
        say "FEHLER: Auch der Rückweg ist nicht vollständig gelungen. Die Sicherung liegt in $S_DIR"
        return 1
    }
    rm -f "$OPEN"
    [ "${1:-}" = wanted ] && { report ok restored; say "FERTIG: Es läuft wieder $FROM mit dem Stand der Sicherung."; return 0; }
    report failed rolled_back
    say "FEHLER: Das Update hat nicht geklappt. Es läuft wieder $FROM mit allen Daten von vorher."
}

# Backups contain personal data, so they are not kept forever.
clean_up() {
    for kind in '*.[0-9]*' bestandteile; do
        # shellcheck disable=SC2086
        ls -1d "$BACKUPS"/[0-9]*-$kind 2>/dev/null | sort -r | tail -n +$((KEEP + 1)) | while IFS= read -r d; do
            [ -f "$d/angaben" ] || [ "$kind" = bestandteile ] || continue
            say "Alte Sicherung löschen: $d"
            rm -r "$d"; docker rmi "odc-sicherung:$(basename "$d")" "odc-sicherung:$(basename "$d")-keycloak" "odc-sicherung:$(basename "$d")-mariadb" >/dev/null 2>&1
        done
    done
}

# The helper comes with every version, too. A second container replaces this one.
renew_helper() {
    [ "$TO" = "$ODC_UPDATER_VERSION" ] && return
    docker pull -q "$REPO:$TO-updater" >/dev/null 2>&1 || { say "Der Update-Helfer bleibt auf $ODC_UPDATER_VERSION."; return; }
    src=$(docker inspect "$(hostname)" --format '{{range .Mounts}}{{if eq .Destination "/var/run/docker.sock"}}{{.Source}}{{end}}{{end}}')
    docker run --rm -d --network none -v "$src:$SOCK" -e "ODC_CONTAINER=$(app)" "$REPO:$TO-updater" einrichten nur-helfer >/dev/null
}

restore() { # folder
    S_DIR=$BACKUPS/$(basename "$1")
    [ -f "$S_DIR/angaben" ] || { say "Diese Sicherung gibt es nicht: $S_DIR"; return 1; }
    . "$S_DIR/angaben"
    load_db || { say "Die Datenbank antwortet nicht."; return 1; }
    # What has been entered since then is not lost for good.
    now=$S_DIR/datenbank-vor-dem-zurueck-$(date +%Y-%m-%d-%H%M%S).sql
    (umask 077; db_dump > "$now") && tail -n 3 "$now" | grep -q 'Dump completed' || { say "Der jetzige Stand lässt sich nicht sichern. Es wurde nichts geändert."; return 1; }
    say "Der jetzige Stand der Datenbank liegt in $now"
    echo "$S_DIR" > "$OPEN"; touch "$S_DIR/umgestellt"
    for p in data secretStorage; do docker cp - "$(app):$WEB" < "$S_DIR/$p.tar" || { rm -f "$OPEN"; return 1; }; done
    roll_back wanted
}

# --- Setup and service ------------------------------------------------------------------------

set_up() {
    stop() { echo "ABGEBROCHEN: $1"; exit 1; }
    docker version >/dev/null 2>&1 || stop "Kein Zugriff auf Docker. Der Befehl braucht -v /var/run/docker.sock:/var/run/docker.sock"
    c=${ODC_CONTAINER:-}
    if [ -z "$c" ]; then
        for i in $(docker ps -q); do
            case "$(docker inspect "$i" --format '{{.Config.Image}}')" in *-updater|*:updater) continue ;; esac
            docker exec "$i" grep -q '^laF_version=' $WEB/.env 2>/dev/null && c="$c $i"
        done
        # shellcheck disable=SC2086
        set -- "${1:-}" $c
        [ $# -ge 2 ] || stop "Es läuft kein Datenschutzcenter in Docker."
        [ $# = 2 ] || stop "Es laufen mehrere. Bitte mit -e ODC_CONTAINER=NAME eines auswählen."
        c=$2
    fi
    label() { docker inspect "$c" --format "{{index .Config.Labels \"com.docker.compose.$1\"}}"; }
    PROJECT=$(label project); SERVICE=$(label service); DIR=$(label project.working_dir); FILES=$(label project.config_files); ENVFILES=$(label project.environment_file)
    [ -n "$PROJECT" ] && [ -n "$DIR" ] && [ -n "$FILES" ] || stop "Das Datenschutzcenter wurde nicht mit Docker Compose gestartet."
    # The old docker-compose (version 1) notes the files relative to the folder.
    case "$DIR$FILES" in *\\*) ;; *) FILES=$(echo "$FILES" | tr ',' '\n' | D=$DIR awk '/^\// { print; next } { print ENVIRON["D"] "/" $0 }' | paste -sd, -) ;; esac
    case "$DIR$FILES" in *\\*) stop "Docker unter Windows wird noch nicht unterstützt." ;; esac
    case "$(label version)" in 1.*) OLD_COMPOSE=1 ;; *) OLD_COMPOSE= ;; esac
    me=$(docker inspect "$(hostname)" --format '{{.Config.Image}}')
    sock=$(docker inspect "$(hostname)" --format '{{range .Mounts}}{{if eq .Destination "/var/run/docker.sock"}}{{.Source}}{{end}}{{end}}')
    name=odc-updater-$PROJECT
    nur=${1:-}
    set -- --mount "type=bind,source=$DIR,target=$DIR"
    OLDIFS=$IFS; IFS='
'
    for d in $(echo "$FILES,$ENVFILES" | tr ',' '\n' | while IFS= read -r f; do [ -n "$f" ] && dirname "$f"; done | sort -u); do
        case "$d/" in "$DIR"/*) ;; *) set -- "$@" --mount "type=bind,source=$d,target=$d" ;; esac
    done
    IFS=$OLDIFS
    docker rm -f "$name" >/dev/null 2>&1
    docker run -d --name "$name" --restart unless-stopped --network none --log-opt max-size=5m --log-opt max-file=2 \
        -v "$sock:$SOCK" "$@" -e "ODC_PROJECT=$PROJECT" -e "ODC_SERVICE=$SERVICE" -e "ODC_DIR=$DIR" -e "ODC_FILES=$FILES" -e "ODC_ENVFILES=$ENVFILES" \
        "$me" dienst >/dev/null || { docker rm -f "$name" >/dev/null 2>&1; stop "Der Update-Helfer startet nicht. Liegt der Ordner $DIR auf diesem Server?"; }
    sleep 2
    docker exec "$name" updater lesbar || { docker rm -f "$name" >/dev/null 2>&1; stop "Die Compose-Datei $FILES ist nicht lesbar."; }
    echo "Der Update-Helfer ist eingerichtet: $name"
    [ "$nur" = nur-helfer ] && exit 0
    FROM=$(app_version)
    if is_version "$FROM" && newer "$ODC_UPDATER_VERSION" "$FROM"; then
        echo "Es folgt das Update von $FROM auf $ODC_UPDATER_VERSION. Das dauert einige Minuten."
        docker exec "$name" updater update "$ODC_UPDATER_VERSION" || exit
        next_time
        exit 0
    fi
    docker exec "$name" updater bestandteile || exit
    echo "FERTIG: Version $FROM läuft, der Update-Helfer ist eingerichtet."
    next_time
}

# Versions before 4.3.0 have no button yet.
next_time() {
    if has_page; then echo "Künftige Updates: im Datenschutzcenter unter „Update“."; else echo "Künftige Updates: geben Sie denselben Befehl noch einmal ein."; fi
    # With a current Docker it fails at every change of an image and leaves the application stopped.
    [ -z "$OLD_COMPOSE" ] || echo "WICHTIG: Auf diesem Server ist noch das alte docker-compose im Einsatz. Starten Sie das Datenschutzcenter künftig mit „docker compose up -d“, also mit Leerzeichen statt Bindestrich."
}

service() {
    trap 'exit 0' TERM INT
    say "Update-Helfer $ODC_UPDATER_VERSION für $PROJECT/$SERVICE in $DIR"
    # A job from before a restart must not start again on its own.
    rm -f "$JOB"
    if [ -s "$OPEN" ]; then
        # The server was switched off in the middle of an update.
        S_DIR=$(cat "$OPEN")
        say "Ein Update wurde unterbrochen: $S_DIR"
        open=; for name in mariadb keycloak; do [ ! -e "$S_DIR/$name-offen" ] || open=$name; done
        if [ -n "$open" ]; then
            FROM=$(app_version) TO=$(app_version)
            if [ -f "$S_DIR/angaben" ]; then . "$S_DIR/angaben"; step=done state=ok; else step=parts state=failed; fi
            part $open roll_back; r=$?
            end_part $open $((r ? 2 : 1))
            report $state $step
        elif [ -f "$S_DIR/angaben" ]; then
            . "$S_DIR/angaben"
            load_db || say "Die Datenbank antwortet nicht."
            roll_back
        else
            docker start "$(app)" >/dev/null; rm -f "$OPEN"
        fi
    fi
    # Nothing is running now, whatever an interrupted job has left behind.
    app_exec sh -c "grep -q '\"running\"' $WEB/var/update/status.json && rm $WEB/var/update/status.json"
    round=0
    while :; do
        [ $((round % 12)) != 0 ] || show_parts
        [ $((round % 120)) != 0 ] || check_for_page
        round=$((round + 1))
        # The application was not running when the last result was there.
        [ ! -e /run/odc-offen ] || { send_report && rm -f /run/odc-offen; }
        # One call: show that the helper is there and fetch the request, if there is one.
        wish=$(app_exec sh -c "mkdir -p $WEB/var/update && touch $WEB/var/update/helper; cd $WEB/var/update || exit; if [ -f request ]; then cat request; rm -f request; elif [ ! -f check.json ]; then echo check; fi" | head -c 20)
        if [ -n "$wish" ]; then
            trap '' TERM INT
            case "$wish" in check) check_for_page ;; parts) only_parts ;; *) update "$wish" ;; esac
            [ "$wish" = check ] || round=0
            trap 'exit 0' TERM INT
        fi
        if [ -s $JOB ]; then
            trap '' TERM INT
            read -r what arg < $JOB
            case "$what" in zurueck) restore "$arg" ;; bestandteile) only_parts ;; pruefen) TO=9999.0.0; precheck; print_check; passed ;; *) update "$arg" ;; esac
            echo $? > /run/odc-ergebnis; rm -f $JOB
            trap 'exit 0' TERM INT
        fi
        sleep 5 & wait $!
    done
}

# The service does the work, so that it goes on when the terminal is closed. Here only its messages are shown.
order() { # what argument
    [ ! -e $JOB ] && [ -n "$2" ] || { echo "Es läuft schon ein Auftrag, oder die Angabe fehlt."; exit 1; }
    rm -f /run/odc-ergebnis
    docker logs -f --since "$(date +%s)" "$(hostname)" 2>&1 &
    echo "$1 $2" > $JOB
    while [ -e $JOB ]; do sleep 1; done
    sleep 1; kill $! 2>/dev/null
    exit "$(cat /run/odc-ergebnis)"
}

case "${1:-}" in
    einrichten) set_up "${2:-}" ;;
    dienst) service ;;
    lesbar) [ -n "$(image_file)" ] ;;
    pruefen) order pruefen - ;;
    bestandteile) order bestandteile - ;;
    update) order update "${2:-}" ;;
    zurueck) order zurueck "${2:-}" ;;
    *) sed -n '2,13s/^# \{0,1\}//p' "$0"; exit 1 ;;
esac
