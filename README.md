# ---

### 📢 Projekt-Update: Kontinuität & Neue Pflege / Project Update

**DE:** Das Open-Datenschutzcenter wird aktiv weitergeführt! Die Verantwortung für die Wartung und Weiterentwicklung des Projekts wurde offiziell übergeben. Um einen nahtlosen Übergang zu gewährleisten, wird die initiale Übergangsphase noch partnerschaftlich von den ursprünglichen Entwicklern begleitet. So bleibt das Projekt auch in Zukunft als Open-Source-Lösung für die Community, Vereine und Unternehmen zuverlässig einsatzbereit.

**EN:** The Open-Datenschutzcenter is actively being continued! Project maintenance and development have been officially handed over. To ensure a seamless transition, the original developers are providing support during the initial handover phase. The project remains securely available as an open-source solution for the community and Companies.

*   **Neuer Maintainer / New Maintainer:** [@janekberlin-create](https://github.com/janekberlin-create)
*   **Support / Bug Reports:** Bitte nutzt ab sofort die GitHub Issues in diesem Repository.
*   **Neue Adresse des Docker-Images / New Docker image address:** Ab Version 4.1.0 `ghcr.io/open-datenschutzcenter/application` statt `git.h2-invent.com/datenschutzcenter/application`.

---

# Open-Datenschutzcenter
__Open Source Datenschutzmanagement System__

[![Contributor Covenant](https://img.shields.io/badge/Contributor%20Covenant-v2.0%20adopted-ff69b4.svg)](code_of_conduct.md)
[![Create Release](https://github.com/H2-invent/open-datenschutzcenter/actions/workflows/pipeline-release.yml/badge.svg)](https://github.com/H2-invent/open-datenschutzcenter/actions/workflows/pipeline-release.yml)
[![Run Code Analysis on push](https://github.com/H2-invent/open-datenschutzcenter/actions/workflows/pipeline-test.yml/badge.svg)](https://github.com/H2-invent/open-datenschutzcenter/actions/workflows/pipeline-test.yml)

Der Open Datenschutzcenter (ODC) ist ein Open Source Datenschutzmanagement-System für Unternehmen und Datenschutzbeauftragte. Der ODC wird kontinuierlich mit einer aktiven Community von Unternehmen, Datenschutzbeauftragten und Informationssicherheitsbeauftragten weiterentwickelt. Open Source bedeutet, dass der Quellcode der Software öffentlich zugänglich zur Verfügung steht. Unternehmen können den ODC auf einem eigenen Server betrieben, eigene Funktionen entwickeln und die Funktionalität erweitern. Die H2 Invent GmbH ist das Unternehmen hinter dem Open Datenschutzcenter und verwaltet das Repository, das Wiki und die Releases. H2 Invent entwickelt für Unternehmen neue ODC Funktionen um diesen den Anforderungen des Unternehmens anzupassen.

### Übersetzungen [![Crowdin](https://badges.crowdin.net/open-datenschutz-center/localized.svg)](https://crowdin.com/project/open-datenschutz-center)
Helfen Sie mit den Open Datenschutz Center noch besser zu machen. Wir suchen jederzeit neue Übersetzungen in alle Sprachen.
Übersetzungen werden über Crowdin organisiert und können dort einfach und unkompliziert Übersetzt werden.
https://crowdin.com/project/open-datenschutz-center

# Neue Funktionen in Version 3.0

## Vererbung / Hierarchie

Der ODC ermöglicht nun die hierarchische Verwaltung von Dokumenten. Basierend auf den Bedürfnissen einer bundesweiten Organisation mit untergeordneten Landes- und Kreisverbänden können alle Dokumente besser und zentraler verwaltet werden. Bundesweit geltende Regelungen werden auf Bundesebene verwaltet und gelten dann auch auf allen darunter liegenden Ebenen. Die Landes- oder Kreisverbände haben lesenden Zugriff auf die Bundesdokumente und gleichzeitig die Möglichkeit, individuell geltende Regelungen auf ihrer Ebene zu dokumentieren.

## Anbindung der Hierarchie an Keycloak 

Die beschriebene Struktur aus Bundes-, Landes- und Kreisverbänden lässt sich auch direkt mit dem Keycloak verbinden, so dass die Berechtigungen direkt von dort übernommen werden.  

## Assistent 

Ein Assistent unterstützt bei der Anlage von VVT und führt die Nutzenden durch die Formulare.

## Neue Oberfläche 

ODC wurde auf Symphony 6 umgesetllt und hat eine modernere Oberfläche 

# Funktionen
Folgende Funktionen sind bereits im Open Datenschutzcenter integriert:
* Datenschutzakademie für interne Datenschutzschulungen zum Nachweis der kontinuierlichen Datenschutzweiterbildung der Beschäftigten.
* Internes Datenschutzaudit mit einem umfangreichen Fragenkatalog, Begründungen und Hinweisen für die Umsetzung
* Abteilung einer globalen TOM aus den Audits.
* Erstellen von Technische und organisatorische Maßnahmen für Verarbeitungen.
* Erfassung von Verarbeitungen und Erstellung eines Verarbeitungsverzeichnisses mit Revisionen.
* Sortieren der Verarbeitungen nach Abteilungen und Produkten.
* Erfassung von Kontakten zu Auftragnehmern und Auftraggebern.
* Erfassung von Datenweitergaben und Auftragsverarbeitungen.
* Verlinkung von Datenweitergaben, Auftragsverarbeitungen mit Verarbeitungen und technischen und organisatorischen Maßnahmen.
* Erfassung von Datenschutzvorfällen mit Dokumentation von Folgen, Maßnahmen und Auswirkungen.
* Erstellen von IT Richtlinien mit Verlinkung zu Verarbeitungen
* Hochladen von Formularen und Verlinkung zu Produkten und Abteilungen
* Erstellung eines Netzplanes zum Anzeigen von Abhängigkeiten zwischen Verarbeitungen, Datenweitergaben und Auftragsverarbeitungen
* Erstellung von Berichten als PDF und Excel.
* Stammdaten mit Abteilungen, Schutzzielen, Produkten und Nutzerverwaltung.
* Import von Auditfragen und Verarbeitungstätigkeiten als .odif Dateien.
* To Dos und Aufgaben festhalten und zuteilen.
* Dokumentieren von Software und Konfigurationen die den Datenschutz betreffen.

### Das Dashboard
Das Dashboard stellt alle wichtigen Zahlen zum Datenschutz im Unternehmen dar. Im Kopfbereich werden alle wichtigen Zahlen und Aufgaben dargestellt. Jede Schaltfläche führt den Nutzer intuitiv zum jeweiligen Bereich oder Dokument.
![Dashboard](docs/images/dashboard-heading.jpg)


### Der Datenflussplan
Alle Daten auf dem Open Datenschutzcenter werden dynamisch im zentralen Datenflussplan auf dem Dashboard dargestellt. Die Bereits erstellten Verknüpfungen der Dokumente werden im Datenflussplan dargestellt. Damit kann der Nutzer schnell kritische Verarbeitungen oder Datenweitergaben sehen und mögliche Verbesserungen starten.
![Dataflow](docs/images/interactiv-dataflow-chart.jpg)

### Formulare
Alle Dokumente können über Formulare erfasst werden. Die Datenwerden in einer strukturierten und später filterbaren Datenbank gespeichert.
![Forms](docs/images/creation.jpg)


### Navigation
Über die Navigation kann schnell auf jeden Bereich zugegriffen werden. Als Administrator des Mandanten stehen zusätzliche Funktionen zur Verfügung.
![Navigation](docs/images/navigation.jpg)



# Schnellstart
Um Ihnen den Einstieg zu erleichtern, stellen wir ein Docker-Image sowie eine Docker-Compose-Datei zur Verfügung. Mit diesen Werkzeugen können Sie die aktuelle stabile Version des ODC schnell installieren und testen.

Für detaillierte Anleitungen besuchen Sie bitte unser [Wiki](https://github.com/H2-invent/open-datenschutzcenter/wiki/Get-Started).

**Hinweis für neue Installationen:** Die Vorlage im Wiki stammt noch von H2 Invent und startet ein älteres Keycloak. Nutzen Sie sie bitte nur im internen Netz.

Das bereitgestellte Docker-Compose-File installiert das ODC im Produktionsmodus und über HTTP. Bitte beachten Sie: Es werden keine TLS-Zertifikate eingerichtet. Diese Installation sollte daher ausschließlich intern oder hinter einem Reverse Proxy mit TLS-Terminierung betrieben werden.

Zusätzlich zum ODC-Container werden ein Traefik Load Balancer, eine MySQL-Datenbank und ein Keycloak-Server eingerichtet. Alle Anwendungen können auch ohne das Docker Compose-File in Umgebungen wie Swarm oder Helm betrieben werden.

# Aktualisieren
Ein Befehl erledigt alles. Sie müssen keinen Ordner und keine Datei suchen:

```sh
docker run --rm --pull always -v /var/run/docker.sock:/var/run/docker.sock ghcr.io/open-datenschutzcenter/application:updater
```

**So geben Sie ihn ein:**
1. Öffnen Sie auf Ihrem Computer das Programm für Befehle. Windows: Startmenü öffnen, „PowerShell“ eintippen, Enter drücken. Mac: „Terminal“ öffnen.
2. Verbinden Sie sich mit dem Server: `ssh BENUTZER@ADRESSE` eingeben, zum Beispiel `ssh root@192.168.1.10`, und Enter drücken. Beim ersten Mal mit `yes` bestätigen. Beim Passwort erscheinen keine Zeichen, das ist normal. Viele Anbieter haben dafür auch eine Konsole im Browser.
3. Kopieren Sie den Befehl, fügen Sie ihn ein (meist mit der rechten Maustaste) und drücken Sie Enter. Warten Sie, bis `FERTIG` erscheint.
4. Steht dort „permission denied“, setzen Sie `sudo` und ein Leerzeichen vor den Befehl.

Betreut jemand anderes den Server, schicken Sie dieser Person einfach den Befehl.

**Das passiert dabei:**
1. Der Helfer findet Ihr Datenschutzcenter und prüft, ob das Update möglich ist. Passt etwas nicht, nennt er den Grund und ändert nichts.
2. Er sichert Datenbank, Dateien und Schlüssel im Ordner `odc-sicherungen` neben Ihrer `docker-compose.yml`. Die letzten drei Sicherungen bleiben dort.
3. Er trägt die neue Version in die `docker-compose.yml` ein, startet neu und prüft das Ergebnis.
4. Startet die neue Version nicht richtig, stellt er die bisherige samt Datenbank wieder her.

Das klappt auch mit älteren Versionen und mit der früheren Image-Adresse von H2 Invent. Keycloak und die Datenbank-Software bleiben, wie sie sind.

**Voraussetzungen:** Linux mit Docker Compose, eine Datenbank im selben Docker, das offizielle Image und mindestens 1,5 GB freier Speicher.

Der Helfer läuft danach als eigener Container weiter und hat Zugriff auf Docker. Er hat kein Netzwerk und ist von außen nicht erreichbar.

# Keycloak einrichten
## Konten verknüpfen
Wer zu einem Team eingeladen wurde, wird bei der ersten Anmeldung über die E-Mail-Adresse mit diesem Konto verknüpft. Dafür muss die Adresse in Keycloak bestätigt sein. Zeigt das ODC „Ihr Konto muss noch geprüft werden“, steht der Grund im Log des ODC.

**E-Mail-Adresse ohne Mailserver bestätigen:** Prüfen Sie zuerst, ob das Keycloak-Konto wirklich dieser Person gehört. Öffnen Sie dann in der Keycloak-Verwaltung Ihren Realm, „Users“ und die Person. Schalten Sie „Email verified“ ein und speichern Sie.

**Nach einem neu aufgesetzten Keycloak** sind die Konten noch mit dem alten verknüpft. Lösen Sie die Verknüpfung im Ordner des ODC, im Docker-Container unter `/var/www/html`:

```sh
php bin/console app:user:unlink person@example.org   # ein Konto
php bin/console app:user:unlink --all                # alle Konten
```

Teams und Rollen bleiben erhalten. Bei der nächsten Anmeldung mit bestätigter E-Mail-Adresse wird das Konto neu verknüpft.

## Keycloak und Datenbank: Was muss ich tun?
Fast nichts. Version 4.2.1 läuft mit Ihrem bisherigen Keycloak und Ihrer bisherigen MariaDB weiter. Geprüft ist das mit Keycloak 20.0, 22.0 und 26.8 sowie MariaDB 10.6 und 12.3. Für Version 4.3.0 ist geplant, dass ein Knopf im Programm auch diese beiden aktualisiert, wenn sie auf demselben Server nur für das Datenschutzcenter laufen.

**Bitte schalten Sie bis dahin „Passwort vergessen“ aus:**
1. Öffnen Sie die Keycloak-Verwaltung und wählen Sie links oben den Bereich (Realm) für das Datenschutzcenter.
2. Klicken Sie auf „Realm settings“ und dann auf „Login“.
3. Schalten Sie „Forgot password“ aus.

**Hat jemand sein Passwort vergessen?** Setzen Sie als Administrator ein neues:
1. Klicken Sie in der Keycloak-Verwaltung auf „Users“ und auf die Person.
2. Klicken Sie auf „Credentials“ und dann auf „Reset password“.
3. Geben Sie zweimal ein vorläufiges Passwort ein und lassen Sie „Temporary“ eingeschaltet. Bei der nächsten Anmeldung wählt die Person ein eigenes.

# Kooperation
In Kooperation mit der [Professur "Datenschutz und Compliance"](https://www.unibw.de/datcom) des Forschungsinstituts Cyber Defence (CODE) der [Universität der Bundeswehr München](https://www.unibw.de/home) wurden:
* das Open Datenschutzcenter im Rahmen der [Masterarbeit](docs/Masterarbeit_loeschkonzepte.pdf) von Herrn Juister um die Funktion zum Dokumentieren von Löschkonzepten ergänzt.
* das Open Datenschutzcenter im Rahmen der [Bachelorarbeit](docs/Bachelorarbeit%20DSFA%20ODC%20bereinigt.pdf) von Frau Wesenberg um die „Konzeption und Integration der Datenschutz-Folgenabschätzung in das Open Datenschutzcenter“ ergänzt

Durch die Mitarbeitenden von @verdigado wurde der VVT Assistent und die Vererbung implemntiert. 

# Dev Setup

1. Abhängigkeiten installieren mit `composer install` und `npm install`
1. Starte docker container für Datenbank und Keycloak `docker compose -f docker-compose.dev.yml up -d`
1. Mit Account `admin` und Passwort `admin` im Keycloak anmelden
1. Unter `http://localhost:8080/admin/master/console/#/opendatenschutzcenter/users/add-user` Nutzer für open-datenschutzcenter realm anlegen
1. Passwort für neuen Nutzer festlegen und die beiden opendatenschutzcenter client roles `uma_protection` und `odc-super-admin` zuweisen
1. Führe Migrationen der Datenbank aus `symfony console doctrine:migrations:migrate`
1. Starte den dev Server mit `symfony serve -d`

# Lizenz
Die aktuelle Version von Open Datenschutzcenter wird unter der AGPL-3.0 License bereitgestellt. Weitere Informationen finden Sie in der LICENSE Datei in diesem Repo.
Copyright (c) 2020 H2 invent
