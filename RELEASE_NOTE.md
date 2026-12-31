# Release 4.1.0

Sicherheitsupdate. Wir empfehlen allen Betreibern, es einzuspielen.

## Änderungen
* Symfony 6.4, Twig 3, dompdf 3 und weitere Pakete aktualisiert
* Eingegebene Texte werden vor der Anzeige und im PDF von aktiven und externen Inhalten bereinigt
* Keine festen Schlüssel mehr in der mitgelieferten `.env`

## Bug fixes
* Kundenportal: Bestätigungslink führt nicht mehr zu Fehler 500 (#321)
* Import-Seite, Tätigkeitsbericht und PDF einer einzelnen Kundenanfrage funktionieren wieder

## Vor dem Update
Sichern Sie die Datenbank, den Ordner `data` und die Datei `secretStorage/.Halite.key`. Ohne diese Datei sind die verschlüsselten Daten nicht lesbar.

## Update Anleitung
* **Neue Adresse für das Docker-Image:** Ab dieser Version erscheint es unter `ghcr.io/open-datenschutzcenter/open-datenschutzcenter`. Ersetzen Sie in Ihrer Docker-Compose-Datei die bisherige Adresse `git.h2-invent.com/datenschutzcenter/application`. Dort erscheinen keine neuen Versionen mehr.
* Es gibt keine neuen Datenbank-Migrationen gegenüber 4.0.3.
* `APP_SECRET`: Setzen Sie einen eigenen, zufälligen Wert, falls Sie bisher keinen gesetzt haben.
* `CRON_TOKEN`: Nur nötig, wenn Sie den Cronjob über die Adresse `/cron/akademie_update` aufrufen. Ohne eigenen Wert ist diese Adresse jetzt gesperrt. Der Befehl `app:cron` funktioniert weiter.
* `TRUSTED_PROXIES`: Voreingestellt sind jetzt private Netze statt aller Adressen. Hat Ihr Reverse Proxy eine öffentliche IP-Adresse, tragen Sie diese ein.
* In Texten eingebundene Bilder von fremden Servern werden nicht mehr angezeigt. Die gespeicherten Texte bleiben unverändert.
* Falls Sie Keycloak mit der früheren Realm-Vorlage aus diesem Repository eingerichtet haben: Erneuern Sie die Schlüssel des Realms und das Client-Secret, denn sie standen öffentlich in der Vorlage.
