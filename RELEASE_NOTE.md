# Release 4.2.1

Sicherheitsupdate. Bitte spielen Sie es zeitnah ein, besonders wenn Ihr Datenschutzcenter aus dem Internet erreichbar ist.

## Änderungen
* Das Docker-Image hat eine neue technische Grundlage: PHP 8.4 und ein aktueller Webserver. Dafür gibt es wieder regelmäßig Sicherheitsupdates.
* Eingeladene Personen brauchen für ihre erste Anmeldung eine bestätigte E-Mail-Adresse in Keycloak. Wer sich schon einmal angemeldet hat, merkt davon nichts.
* Der Texteditor Trix ist auf dem neuesten Stand (2.1.21).
* Neu: Ein einziger Befehl sichert und aktualisiert das Datenschutzcenter.

## So aktualisieren Sie
Geben Sie auf Ihrem Server diesen Befehl ein und warten Sie, bis `FERTIG` erscheint:

```sh
docker run --rm --pull always -v /var/run/docker.sock:/var/run/docker.sock ghcr.io/open-datenschutzcenter/application:updater
```

Der Befehl findet Ihr Datenschutzcenter selbst, prüft die Voraussetzungen, sichert Datenbank, Dateien und Schlüssel und stellt auf 4.2.1 um. Klappt etwas nicht, läuft danach wieder Ihre bisherige Version. Wo Sie den Befehl eingeben, steht in der [README](https://github.com/open-datenschutzcenter/open-datenschutzcenter#aktualisieren).

Aktualisieren Sie lieber von Hand? Sichern Sie Datenbank, `data` und `secretStorage`, tragen Sie das Image `ghcr.io/open-datenschutzcenter/application:4.2.1` ein und starten Sie mit `docker compose up -d`.

## Keycloak und MariaDB
Hier müssen Sie nichts aktualisieren. 4.2.1 läuft mit Ihrem bisherigen Keycloak und Ihrer bisherigen MariaDB.

**Bitte schalten Sie in Keycloak „Passwort vergessen“ aus:** „Realm settings“ > „Login“ > „Forgot password“. Wie Sie als Administrator ein Passwort neu setzen, steht in der [README](https://github.com/open-datenschutzcenter/open-datenschutzcenter#keycloak-und-datenbank-was-muss-ich-tun).

**Geplant für 4.3.0:** Updates per Knopf im Programm. Laufen Keycloak und MariaDB auf demselben Server nur für das Datenschutzcenter, soll der Knopf auch diese beiden aktualisieren.

## Außerdem beachten
* Eine E-Mail-Adresse lässt sich auch ohne Mailserver bestätigen, siehe [Konten verknüpfen](https://github.com/open-datenschutzcenter/open-datenschutzcenter#konten-verknüpfen).
* Haben Sie eigene Dateien im Container unter `/etc/php83` eingebunden, gehören diese jetzt nach `/etc/php84`.
* Kommen Sie von einer älteren Version als 4.2.0, beachten Sie bitte auch die [Hinweise zu 4.2.0](https://github.com/open-datenschutzcenter/open-datenschutzcenter/releases/tag/4.2.0).
