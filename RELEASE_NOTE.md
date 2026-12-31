# Release 4.2.0

Mehr Sicherheit und weniger Abstürze.

## Änderungen
* Kundenportal: Passwörter werden mit einem modernen Verfahren gespeichert. Bestehende Zugänge und Passwörter funktionieren weiter.
* Löschen, Deaktivieren und Ändern von Rechten geht nur noch über einen geschützten Knopf, nicht mehr über einen Link.
* Automatische Tests für Login, Rechte, Verschlüsselung, Berichte, Kundenportal und rund 100 Seiten

## Bug fixes
* Lange Listen: Klicks funktionieren auch ab Tabellenseite 2 (#316)
* Akademie-Bericht, offene Auditfragen, Tätigkeitsbericht, Zuweisen und Bearbeiten ohne passende Rechte führen nicht mehr zu Fehler 500
* Akademie: Kurse lassen sich wieder für mehrere Personen auf einmal buchen
* Adressen mit unbekannter Nummer und Konten ohne Team führen nicht mehr zu Fehler 500

## Vor dem Update
Sichern Sie die Datenbank, den Ordner `data` und die Datei `secretStorage/.Halite.key`. Ohne diese Datei sind die verschlüsselten Daten nicht lesbar.

## Update Anleitung
* Es gibt eine neue Datenbank-Migration für die Passwörter des Kundenportals. Sie lässt sich nicht rückgängig machen. Für eine Rückkehr zur alten Version brauchen Sie die Sicherung der Datenbank.
* Bei sehr vielen Kundenanfragen kann die Migration einige Minuten dauern.
* Überspringen Sie 4.1.0, beachten Sie bitte auch die [Hinweise zu 4.1.0](https://github.com/open-datenschutzcenter/open-datenschutzcenter/releases/tag/4.1.0).
