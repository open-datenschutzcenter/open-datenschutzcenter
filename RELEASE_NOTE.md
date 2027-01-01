# Release 4.1.0

Sicherheitsupdate. Wir empfehlen allen Betreibern, es einzuspielen.

## Änderungen
* Symfony 6.4, Twig 3, dompdf 3 und weitere Pakete aktualisiert
* Eingegebene Texte werden vor der Anzeige und im PDF von aktiven und externen Inhalten bereinigt
* Keine festen Schlüssel mehr in der mitgelieferten `.env`
* Zugriffe werden durchgehend auf das eigene Team und die nötigen Rechte geprüft, auch im VVT-Assistenten, in der Akademie, in den Berichten und im Kundenportal
* Bilder zu Software-Konfigurationen werden nur noch als Bild ausgeliefert
* Namen und Betreff aus dem Kundenportal erscheinen in E-Mails immer als reiner Text

## Bug fixes
* Kundenportal: Bestätigungslink führt nicht mehr zu Fehler 500 (#321)
* Import-Seite, Tätigkeitsbericht und PDF einer einzelnen Kundenanfrage funktionieren wieder
* TOM-Bericht (PDF): Jede Maßnahme steht wieder unter ihrer eigenen Überschrift. Seit 2023 waren die meisten Texte verschoben und die Zugangskontrolle fehlte. Die gespeicherten Daten waren richtig, bitte prüfen Sie aber bereits weitergegebene Berichte (#315)

## Vor dem Update
Sichern Sie die Datenbank, den Ordner `data` und die Datei `secretStorage/.Halite.key`. Ohne diese Datei sind die verschlüsselten Daten nicht lesbar.

## Update Anleitung
* **Neue Adresse des Docker-Images:** `ghcr.io/open-datenschutzcenter/application`. Ersetzen Sie damit `git.h2-invent.com/datenschutzcenter/application`. Unter der alten Adresse erscheinen keine neuen Versionen mehr.
* Es gibt keine neuen Datenbank-Migrationen gegenüber 4.0.3.
* `APP_SECRET`: Setzen Sie einen eigenen, zufälligen Wert, falls Sie bisher keinen gesetzt haben.
* `CRON_TOKEN`: Nur nötig, wenn Sie den Cronjob über die Adresse `/cron/akademie_update` aufrufen. Ohne eigenen Wert ist diese Adresse jetzt gesperrt. Der Befehl `app:cron` funktioniert weiter.
* `AUDIT_TEMPLATE_TEAM`: Die Schaltfläche "Default Fragen Clonen" ist jetzt ausgeschaltet. Möchten Sie sie weiter nutzen, tragen Sie die ID des Teams ein, dessen Auditfragen als Vorlage dienen sollen (bisher immer Team 1). Alle Teams können diese Fragen dann lesen.
* `TRUSTED_PROXIES`: Voreingestellt sind jetzt private Netze statt aller Adressen. Hat Ihr Reverse Proxy eine öffentliche IP-Adresse, tragen Sie diese ein.
* In Texten eingebundene Bilder von fremden Servern werden nicht mehr angezeigt. Die gespeicherten Texte bleiben unverändert.
* Falls Sie Keycloak mit der früheren Realm-Vorlage aus diesem Repository eingerichtet haben: Erneuern Sie die Schlüssel des Realms und das Client-Secret, denn sie standen öffentlich in der Vorlage.
