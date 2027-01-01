# Release 4.2.1

Sicherheitsupdate. Bitte spielen Sie es zeitnah ein, besonders wenn das Datenschutzcenter aus dem Internet erreichbar ist.

## Änderungen
* Docker-Image: neue, aktuell gepflegte Basis mit PHP 8.4 und aktuellem Webserver
* Anmeldung: Ein vorhandenes Konto wird bei der ersten Anmeldung nur noch verknüpft, wenn die E-Mail-Adresse in Keycloak bestätigt ist.
* Texteditor Trix 2.1.21

## Vor dem Update
Sichern Sie die Datenbank, den Ordner `data` und die Datei `secretStorage/.Halite.key`. Ohne diese Datei sind die verschlüsselten Daten nicht lesbar.

## Update Anleitung
* Es gibt keine neue Datenbank-Migration. Kommen Sie von 4.2.0, können Sie ohne Sicherung der Datenbank zu 4.2.0 zurück.
* Bereits verknüpfte Konten melden sich an wie bisher. Eingeladene Personen brauchen für die erste Anmeldung eine bestätigte E-Mail-Adresse in Keycloak. Das geht auch ohne Mailserver, siehe [README](https://github.com/open-datenschutzcenter/open-datenschutzcenter#konten-verknüpfen). Dort steht auch, wie Sie Konten nach einem neuen Keycloak neu verknüpfen.
* Eigene Dateien, die Sie im Container unter `/etc/php83` eingebunden haben, gehören jetzt nach `/etc/php84`.
* Kommen Sie von einer älteren Version, beachten Sie bitte auch die [Hinweise zu 4.2.0](https://github.com/open-datenschutzcenter/open-datenschutzcenter/releases/tag/4.2.0).
