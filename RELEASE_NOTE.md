# Release 4.2.0

Mehr Sicherheit und weniger Abstürze.

## Änderungen
* Kundenportal: Passwörter werden mit einem modernen Verfahren gespeichert. Bestehende Zugänge und Passwörter funktionieren weiter.
* Löschen, Deaktivieren und Ändern von Rechten geht nur noch über einen geschützten Knopf, nicht mehr über einen Link.
* Weitere automatische Tests: Login, Verschlüsselung, Kundenportal, Akademie und rund 100 Seiten

* Kundenportal: Wer eine Anfrage stellt, bekommt den Zugang nur noch per E-Mail und bestätigt die Adresse dort mit einem Knopf. Zu viele Versuche in kurzer Zeit werden gebremst. Hinweise wie „Login war nicht erfolgreich“ sind jetzt auch sichtbar.
* Verarbeitungen geben nur noch Team-Admins frei, wie alle anderen Inhalte.
* Datenkategorien, die für alle Teams gelten, ändern nur noch Super-Admins.
* Teams aus Keycloak-Gruppen oder der Gruppen-API: Verlässt jemand die Gruppe, endet beim nächsten Login auch die Rolle als Team-Admin.
* Weitere Prüfungen von Eingaben und aktualisierte Pakete

## Bug fixes
* Das Fenster zum Löschen eines leeren Teams öffnet sich wieder
* Lange Listen: Klicks funktionieren auch ab Tabellenseite 2 (#316)
* Akademie-Bericht, offene Auditfragen, Tätigkeitsbericht, Zuweisen und Bearbeiten ohne passende Rechte führen nicht mehr zu Fehler 500
* Akademie: Kurse lassen sich wieder für mehrere Personen auf einmal buchen
* Akademie: Ein bestandener Kurs gilt als abgeschlossen. Erinnerungen hören auf, die Wiederholung wird geplant, und das Zertifikat zeigt den Tag des Abschlusses.
* Akademie: Ein Fragebogen ohne Fragen führt nicht mehr zu Fehler 500, sondern zu einem Hinweis.
* Adressen mit unbekannter Nummer und Konten ohne Team führen nicht mehr zu Fehler 500

## Vor dem Update
Sichern Sie die Datenbank, den Ordner `data` und die Datei `secretStorage/.Halite.key`. Ohne diese Datei sind die verschlüsselten Daten nicht lesbar.

## Update Anleitung
* Nutzen Sie die Zuordnung von Teams über Keycloak-Gruppen? Dann prüfen Sie vor dem Update, ob alle Team-Admins auch in der Gruppe ihres Teams sind. Wer fehlt, verliert beim nächsten Login den Zugang zu diesem Team. Super-Admins sind davon ausgenommen.
* Fehlt jemandem nach einer neuen Kundenanfrage die E-Mail, funktioniert der Zugang nicht. Prüfen Sie deshalb nach dem Update, ob der E-Mail-Versand klappt.
* Es gibt zwei neue Datenbank-Migrationen: für die Passwörter des Kundenportals und für bereits bestandene Kurse der Akademie. Sie lassen sich nicht rückgängig machen. Für eine Rückkehr zur alten Version brauchen Sie die Sicherung der Datenbank.
* Bereits bestandene Kurse werden abgeschlossen. Als Datum gilt der Tag, an dem der Kurs zuerst geöffnet wurde, denn der Tag des Bestehens wurde bisher nicht gespeichert. Ist eine Wiederholung schon fällig, bekommt die Person dazu eine E-Mail.
* Bei sehr vielen Kundenanfragen kann die Migration einige Minuten dauern.
* Überspringen Sie 4.1.0, beachten Sie bitte auch die [Hinweise zu 4.1.0](https://github.com/open-datenschutzcenter/open-datenschutzcenter/releases/tag/4.1.0).
