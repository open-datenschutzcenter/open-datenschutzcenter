# Neue Version gefahrlos ausprobieren

Diese Testumgebung läuft komplett auf deinem eigenen Rechner. Sie hat eine eigene Datenbank und einen eigenen Login und berührt keine andere Installation. Echte Daten gehören hier nicht hinein.

## Vorbereitung (einmalig)

1. [Docker Desktop](https://www.docker.com/products/docker-desktop/) installieren und starten.
2. Den Code herunterladen: im Pull Request oben auf den Namen des Branches klicken, dann **Code** > **Download ZIP**, und die Datei entpacken.

## Starten

1. Ein Terminal (Windows: PowerShell) in dem entpackten Ordner öffnen. In diesem Ordner liegt die Datei `docker-compose.test.yml`.
2. Diesen Befehl ausführen. Der erste Start lädt viel herunter und dauert einige Minuten:

   ```
   docker compose -f docker-compose.test.yml up --build
   ```

3. Warten, bis `Bereit: http://localhost:8001` erscheint.
4. Im Browser auf demselben Rechner <http://localhost:8001> öffnen und anmelden: Benutzer `chef@test.local`, Passwort `test`.

Die Ports 8001 und 8081 müssen frei sein.

## Was du anklicken solltest

- [ ] Anmelden und Dashboard ansehen
- [ ] Eine Verarbeitung (VVT) anlegen, speichern, wieder öffnen und ändern
- [ ] Eine TOM und eine Auditfrage anlegen
- [ ] Unter „Berichte“ ein PDF erzeugen und öffnen
- [ ] Ohne Anmeldung (privates Fenster) <http://localhost:8001/client/musterverein> öffnen und eine Anfrage stellen
- [ ] Abmelden

E-Mails werden in der Testumgebung nicht verschickt.

## Beenden

Im Terminal `Strg+C` drücken. Danach alles samt Testdaten löschen:

```
docker compose -f docker-compose.test.yml down -v
```
