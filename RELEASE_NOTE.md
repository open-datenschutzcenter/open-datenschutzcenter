# Release 4.2.1

Sicherheitsupdate. Bitte spielen Sie es zeitnah ein, besonders wenn Ihr Datenschutzcenter aus dem Internet erreichbar ist.

## Änderungen
* Das Docker-Image hat eine neue technische Grundlage: PHP 8.4 und ein aktueller Webserver. Dafür gibt es wieder regelmäßig Sicherheitsupdates.
* Eingeladene Personen brauchen für ihre erste Anmeldung eine bestätigte E-Mail-Adresse in Keycloak. Wer sich schon einmal angemeldet hat, merkt davon nichts.
* Der Texteditor Trix ist auf dem neuesten Stand (2.1.21).

## So aktualisieren Sie
1. Sichern Sie die Datenbank, den Ordner `data` und die Datei `secretStorage/.Halite.key`. Ohne diese Datei sind die verschlüsselten Daten nicht lesbar.
2. Tragen Sie in der Datei `docker-compose.yml` diese Image-Adresse ein: `ghcr.io/open-datenschutzcenter/application:4.2.1`
3. Geben Sie im selben Ordner `docker compose up -d` ein. Nach etwa einer Minute können Sie sich wieder anmelden.

Klappt etwas nicht und Sie kommen von 4.2.0, tragen Sie wieder `4.2.0` ein und wiederholen Schritt 3. Die Datenbank ändert sich dabei nicht.

## Keycloak und MariaDB
Hier müssen Sie nichts aktualisieren. 4.2.1 läuft mit Ihrem bisherigen Keycloak und Ihrer bisherigen MariaDB.

**Bitte schalten Sie in Keycloak „Passwort vergessen“ aus:** „Realm settings“ > „Login“ > „Forgot password“. Wie Sie als Administrator ein Passwort neu setzen, steht in der [README](https://github.com/open-datenschutzcenter/open-datenschutzcenter#keycloak-und-datenbank-was-muss-ich-tun).

**Geplant für 4.3.0:** Ein Knopf im Programm aktualisiert das Datenschutzcenter. Laufen Keycloak und MariaDB auf demselben Server nur für das Datenschutzcenter, soll er auch diese beiden aktualisieren. Dafür ist einmalig eine Einrichtung mit einem einzigen Befehl zum Kopieren nötig.

## Außerdem beachten
* Eine E-Mail-Adresse lässt sich auch ohne Mailserver bestätigen, siehe [Konten verknüpfen](https://github.com/open-datenschutzcenter/open-datenschutzcenter#konten-verknüpfen).
* Haben Sie eigene Dateien im Container unter `/etc/php83` eingebunden, gehören diese jetzt nach `/etc/php84`.
* Kommen Sie von einer älteren Version als 4.2.0, beachten Sie bitte auch die [Hinweise zu 4.2.0](https://github.com/open-datenschutzcenter/open-datenschutzcenter/releases/tag/4.2.0).
