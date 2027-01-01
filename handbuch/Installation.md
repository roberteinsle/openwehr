# Installation

Diese Anleitung bringt openwehr auf einen eigenen Server: eine virtuelle Maschine bei **Hetzner**, darauf **Coolify** als Verwaltungsoberfläche, darin eine **PostgreSQL-Datenbank** und die App mit eigener Domain und HTTPS. Programmieren muss dafür niemand; gebraucht werden ein Hetzner-Konto, eine Domain (bzw. Zugriff auf die DNS-Einträge der Wehr-Domain), ein Postfach zum Versenden der Mails und etwa eine Stunde Zeit.

Die Beispiele verwenden die Wehr „FF Musterstadt“ mit der Domain `ff-musterstadt.de`. Die App soll unter `openwehr.ff-musterstadt.de` laufen, Coolify unter `coolify.ff-musterstadt.de`.

## 1. Hetzner-Konto anlegen

Hetzner ist ein deutscher Anbieter mit eigenen Rechenzentren in Nürnberg und Falkenstein; abgerechnet wird stundengenau bis zu einem festen Monatspreis. openwehr läuft genauso bei jedem anderen Anbieter, der einen Server mit Ubuntu vermietet; die Anleitung nimmt Hetzner als Beispiel.

Konto auf [hetzner.com/de/cloud](https://www.hetzner.com/de/cloud/) anlegen und die Zahlungsdaten hinterlegen. Danach in der **Hetzner Console** (`console.hetzner.com`) ein Projekt anlegen, z. B. `openwehr`, und darin unter **Security → SSH Keys** deinen öffentlichen SSH-Schlüssel eintragen. Wer noch keinen hat, erzeugt ihn auf dem eigenen Rechner mit `ssh-keygen -t ed25519` und kopiert den Inhalt von `~/.ssh/id_ed25519.pub`.

## 2. Server anlegen

In der Hetzner Console im Projekt **Servers → Add server**:

| Einstellung | Wert |
|---|---|
| Standort (*Location*) | **Nürnberg** oder **Falkenstein** – die Daten bleiben in Deutschland |
| Servertyp (*Type*) | mindestens **2 CPU-Kerne und 4 GB RAM**. Das reicht für Coolify, die Datenbank und openwehr; gebaut wird auf dem Server nichts, das fertige Image kommt von GitHub. Bei Hetzner z. B. **CPX22**, siehe unten. Server mit **ARM-Prozessor** (z. B. Hetzner CAX) gehen auch: Die Release-Images nach V.0.9.16.1 gibt es für x86 (amd64) und ARM64. |
| Speicher | am besten 50 GB oder mehr, beim CPX22 sind es 80 GB (Belege und Fotos liegen in der Datenbank) |
| Betriebssystem (*Image*) | **Ubuntu 24.04** |
| Netzwerk (*Networking*) | öffentliche IPv4- und IPv6-Adresse |
| Anmeldung (*SSH key*) | den SSH-Schlüssel aus Schritt 1 auswählen; später lässt er sich über die Console nicht mehr hinzufügen |
| Backups | einschalten: tägliche Sicherung des ganzen Servers, die letzten sieben bleiben erhalten |
| Name | z. B. `openwehr` |

**Welcher Servertyp?** (Stand Januar 2027, Preise netto je Monat mit IPv4-Adresse; maßgeblich ist die Anzeige bei Hetzner)

- **CPX22** (2 Kerne, 4 GB RAM, 80 GB Speicher): 19,99 €.
- **CX23** oder **CAX11** (ARM), je 2 Kerne, 4 GB RAM, 40 GB Speicher: 5,99 € und 6,49 €. Sie reichen für den Anfang, sind aber oft ausverkauft. Bei 40 GB den freien Speicherplatz im Blick behalten; später lässt sich auf einen größeren Typ wechseln (*Rescale*).

Die Backups des Servers kosten 20 % des Serverpreises zusätzlich.

Nach ein bis zwei Minuten läuft der Server. Seine **öffentliche IPv4- und IPv6-Adresse** steht in der Serverübersicht.

**Firewall:** Im Projekt unter **Firewalls** eine Firewall anlegen und dem Server zuweisen (geht auch schon beim Anlegen des Servers): nur eingehende Verbindungen auf den Ports **22** (SSH), **80** (HTTP) und **443** (HTTPS) erlauben, alles andere bleibt gesperrt. Die Oberfläche von Coolify (Port 8000) bleibt damit von außen zu; für die Ersteinrichtung reicht ein SSH-Tunnel (Schritt 4).

## 3. Domains auf den Server zeigen lassen

Beim Anbieter der Domain (oder bei dem, der die Domain der Wehr verwaltet) zwei Einträge anlegen:

| Name | Typ | Ziel |
|---|---|---|
| `openwehr.ff-musterstadt.de` | A (und AAAA) | IPv4 (und IPv6) des Servers |
| `coolify.ff-musterstadt.de` | A (und AAAA) | IPv4 (und IPv6) des Servers |

Alternativ ein Platzhalter-Eintrag `*.ff-musterstadt.de`, dann sind alle Unterdomains sofort erreichbar. Bis die Einträge überall bekannt sind, kann es einige Minuten dauern; prüfen lässt sich das mit `ping openwehr.ff-musterstadt.de`.

**Zweite Adresse und Cloudflare (optional).** Soll openwehr zusätzlich unter einer weiteren Adresse erreichbar sein (z. B. einer gemeinsamen Domain mehrerer Wehren), beide Adressen in Coolify unter **Domains** eintragen, die eigene Domain der Wehr als `APP_URL` und die weitere als `APP_ALIAS_URLS` (siehe [Konfiguration](Konfiguration.md)). Läuft der Server hinter **Cloudflare** und lässt die Firewall Port 80/443 nur noch für Cloudflare zu, ist eine Domain, die nicht im eigenen Cloudflare-Konto liegt, direkt nicht mehr erreichbar. Dann hilft **Cloudflare for SaaS** (SSL/TLS → Custom Hostnames, im Free-Plan 100 Domains inklusive): im eigenen Cloudflare-Konto einen Eintrag `fallback` (A/AAAA auf den Server, Proxy an) als **Fallback Origin** und einen Eintrag `kunden` (CNAME auf `fallback`, Proxy an) anlegen, die Domain der Wehr als **Custom Hostname** hinzufügen und bei der Wehr `openwehr.ff-musterstadt.de` als **CNAME** auf `kunden.<eigene Domain>` eintragen (statt des A-Eintrags). Cloudflare bestätigt die Domain und stellt das Zertifikat aus, sobald der CNAME ankommt; das kann je nach Gültigkeit des alten Eintrags bis zu einem Tag dauern. SSL-Modus in Cloudflare: „Full“. Wer openwehr unter der bisherigen Adresse auf den Startbildschirm gelegt hat, landet nach dem Wechsel einmal kurz auf „Keine Verbindung“ oder einer leeren Seite: die App räumt dabei ihren alten Speicher für diese Adresse auf. Beim nächsten Öffnen geht es weiter zur neuen Adresse; danach die App am besten einmal neu unter der neuen Adresse auf den Startbildschirm legen. **Passkeys** hängen an `APP_URL`: Bleibt die eigene Domain `APP_URL` und kommt nur eine weitere Adresse hinzu, funktionieren sie weiter; wird eine neue Adresse zur `APP_URL`, richten alle ihren Passkey einmal neu ein (siehe [Anmeldung](Anmeldung-und-Profil.md)).

**Adresse des Besuchers hinter Cloudflare.** openwehr begrenzt zum Beispiel Login-Links je IP-Adresse. Kommt eine Anfrage von einem Cloudflare-Server, zählt die Adresse des Besuchers, die Cloudflare mitschickt (`CF-Connecting-IP`), sonst die Adresse, von der die Anfrage beim Server ankam. Eine gefälschte Kopfzeile wirkt also nicht, auch nicht auf Servern ohne Cloudflare. Einzustellen ist nichts, außer bei einem **Cloudflare Tunnel**: dort `TRUST_CLOUDFLARE=true` setzen (siehe [Konfiguration](Konfiguration.md)). So lässt es sich prüfen: am Handy über das Mobilfunknetz (WLAN aus) einen Login-Link anfordern und statt des Codes aus der Mail einen falschen eingeben. Unter **Admin → Analyse → Sicherheit** steht der Versuch dann bei „Letzte fehlgeschlagene oder gesperrte Anmeldungen“ mit der öffentlichen Adresse des Handys (dieselbe, die eine Seite wie „Wie ist meine IP“ zeigt).

**Admin-Bereich zusätzlich schützen (empfohlen).** Läuft openwehr hinter Cloudflare, kann der Admin-Bereich zusätzlich hinter **Cloudflare Zero Trust (Access)** liegen: eine Access-Anwendung (Self-hosted) nur für den Pfad `/admin` der eigenen Domain, mit einer Policy für alle, die den Admin-Bereich brauchen (Admins und Modulverantwortliche wie Kleiderwart oder Gerätewart). openwehr prüft Anmeldung und Rechte trotzdem selbst vollständig; Access ist eine zusätzliche Schicht. Damit sie sich nicht über die Server-IP umgehen lässt, nimmt der Server Web-Verkehr nur über Cloudflare an (Firewall nur für Cloudflare-IPs oder Cloudflare Tunnel). Die Kameraden-Seiten, Webhooks (`/webhooks/…`) und Monitore bleiben außerhalb von Access.

## 4. Coolify installieren

Coolify ist eine freie Oberfläche, mit der sich Apps und Datenbanken per Klick betreiben lassen; sie kümmert sich auch um die HTTPS-Zertifikate (Let's Encrypt).

```bash
ssh root@<IP-des-Servers>
curl -fsSL https://cdn.coollabs.io/coolify/install.sh | sudo bash
```

Die Installation dauert einige Minuten. Danach auf dem eigenen Rechner einen SSH-Tunnel öffnen:

```bash
ssh -L 8000:localhost:8000 root@<IP-des-Servers>
```

und im Browser `http://localhost:8000` aufrufen. **Sofort** das Admin-Konto anlegen – bis dahin könnte das jeder mit Zugang zum Server. Danach in Coolify:

- **Settings → General → Instance's Domain:** `https://coolify.ff-musterstadt.de` eintragen und speichern. Ab dann ist Coolify ohne Tunnel über diese Adresse erreichbar, mit HTTPS.
- **Profil → Two-factor authentication** einschalten.
- **Settings → Notifications:** E-Mail einrichten, damit Coolify bei fehlgeschlagenen Deployments oder Backups Bescheid gibt.

## 5. Datenbank anlegen

**Projects → + Add** → Name z. B. `FF Musterstadt`. Im Projekt **+ New → Database → PostgreSQL**:

- **Image:** `postgres:18-alpine`
- Datenbankname und Benutzer z. B. `openwehr`, das **Passwort von Coolify erzeugen lassen**
- **Keinen öffentlichen Port** freigeben – die App erreicht die Datenbank intern
- **Start** klicken

Unter der Datenbank steht die **interne Verbindung** (Postgres URL, *internal*). Daraus werden für die App gebraucht: der **Hostname** (eine lange Zeichenkette), Benutzer und Passwort. Die Erweiterung `btree_gist`, die openwehr braucht, legt die App beim ersten Start selbst an.

**Backups der Datenbank** (dringend empfohlen): Bei der Datenbank → **Backups** einen täglichen Zeitplan anlegen, z. B. `0 3 * * *`. Sicherer als auf dem Server selbst liegen die Sicherungen in einem S3-Speicher, z. B. **Hetzner Object Storage** (6,49 € netto im Monat, Stand Januar 2027): in der Hetzner Console unter **Object Storage** einen Bucket anlegen, unter **Security → S3 Credentials** die Zugangsdaten erzeugen (der Secret Key wird nur einmal angezeigt) und beides in Coolify unter **Settings → S3 Storages** eintragen (Endpoint je nach Standort des Buckets, z. B. `https://nbg1.your-objectstorage.com` mit Region `nbg1`, dazu Bucket, Access Key und Secret Key; mit **Validate** prüfen) und beim Backup als Ziel wählen. Aufbewahrung z. B. 30 Tage.

## 6. openwehr anlegen

Im selben Projekt **+ New → Docker Image**:

| Feld | Wert |
|---|---|
| Image | `ghcr.io/roberteinsle/openwehr` |
| Tag | eine feste Version aus den [Releases](https://github.com/roberteinsle/openwehr/releases), z. B. `v0.8.1`. (`latest` ist immer der neueste Stand von `main` und eher für Test-Instanzen gedacht.) |
| Ports Exposes | `8080` |
| Domains | `https://openwehr.ff-musterstadt.de` (mehrere Adressen mit Komma trennen) |
| Health Check | Pfad `/up`, Port `8080` |

**Noch nicht deployen** – erst die Umgebungsvariablen eintragen (**Environment Variables**, am bequemsten über **Developer view**):

```env
APP_NAME="FF Musterstadt"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...
APP_URL=https://openwehr.ff-musterstadt.de
APP_TIMEZONE=Europe/Berlin
APP_LOCALE=de
APP_FALLBACK_LOCALE=de

DB_CONNECTION=pgsql
DB_HOST=<interner Hostname aus Schritt 5>
DB_PORT=5432
DB_DATABASE=openwehr
DB_USERNAME=openwehr
DB_PASSWORD=<Passwort aus Schritt 5>

SESSION_DRIVER=database
SESSION_LIFETIME=129600
CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.example.com
MAIL_PORT=465
MAIL_USERNAME=openwehr@ff-musterstadt.de
MAIL_PASSWORD=<Passwort des Postfachs>
MAIL_FROM_ADDRESS="openwehr@ff-musterstadt.de"
MAIL_FROM_NAME="FF Musterstadt"

ADMIN_EMAILS=wehrfuehrer@ff-musterstadt.de
DISPLAY_TOKEN=<zufälliger Schlüssel>
MAGIC_LINK_TTL_MINUTES=15
```

- **`APP_KEY`** verschlüsselt Sitzungen und gespeicherte Schlüssel. Einmal erzeugen und **nie wieder ändern**: `echo "base64:$(openssl rand -base64 32)"`
- **`DISPLAY_TOKEN`** ist der Schlüssel für den Wachen-Monitor, den Fahrzeug-Monitor und den Termin-Monitor ohne Login: `openssl rand -hex 24`. Leer lassen, wenn kein Monitor gebraucht wird.
- **E-Mail:** Ohne funktionierenden Mailversand kann sich niemand anmelden – die Login-Links kommen per Mail. Am einfachsten ist ein eigenes Postfach der Wehr beim Domain-Anbieter. Für Port 587 gilt `MAIL_SCHEME=smtp`, für Port 465 `smtps`. Zum Ausprobieren ohne Versand: `MAIL_MAILER=log` (die Mails stehen dann im Log der App). Ein eigener Mailserver ist nicht nötig, ein normales Postfach reicht – Details unter [E-Mail-Versand](Konfiguration.md#e-mail-versand).
- **`ADMIN_EMAILS`:** eine oder mehrere Adressen (mit Komma getrennt), die bei jedem Start als aktive Admins angelegt werden.

**ARM-Server und Bauen aus dem Git-Repository.** Das Image gibt es für x86 (amd64) und ARM64 (z. B. Hetzner CAX, Raspberry Pi) ab den Releases nach V.0.9.16.1; Docker und Coolify holen automatisch die passende Variante. Bis V.0.9.16.1 gibt es nur amd64, auf einem ARM-Server startet das Image dann nicht („exec format error“ bzw. „no matching manifest“). Wer stattdessen aus dem Repository baut (**+ New → Public Repository**, `https://github.com/roberteinsle/openwehr`): **Build Pack `Dockerfile`** wählen (nicht Nixpacks), Base Directory `/`, sonst dieselben Werte wie oben – **Ports Exposes `8080`**, Domains ohne Port (`https://openwehr.ff-musterstadt.de`, Coolify leitet auf 8080 weiter), Health Check Pfad `/up`, Port `8080` – und dieselben Umgebungsvariablen. Der Scheduler läuft im selben Container mit, ein eigener Container für Scheduler oder Queue ist nicht nötig. Gebaut wird dann auf dem Server (Composer, npm, PHP-Erweiterungen): das dauert auf kleinen Servern gut zehn Minuten oder länger und braucht kurzzeitig viel Arbeitsspeicher. Branch `main` ist der neueste Entwicklungsstand; für den Betrieb besser das fertige Image mit fester Version nehmen, sobald es für die eigene Architektur verfügbar ist.

Jetzt **Deploy** klicken. Coolify lädt das Image, die App legt beim ersten Start alle Tabellen an und holt das HTTPS-Zertifikat. Wenn der Status auf *Running (healthy)* steht, ist openwehr unter `https://openwehr.ff-musterstadt.de` erreichbar.

## 7. Erste Schritte in openwehr

1. `https://openwehr.ff-musterstadt.de/anmelden` öffnen, die Adresse aus `ADMIN_EMAILS` eingeben und den Link aus der Mail öffnen.
2. Oben rechts **Admin** → **Einstellungen**: Name und Kurzname der Wehr, Mail-Signatur und **Logo** hochladen.
3. **Kameraden** anlegen (oder per Import), dazu **Abteilungen** und **Funktionen**. Wer die Funktion „Vorstand“ (oder eine Unterfunktion davon) hat, gehört zum Vorstand.
4. **Module:** die gewünschten Module einschalten und über „x Kameraden“ freigeben oder „Neue Kameraden automatisch freischalten“ aktivieren. Rollen (z. B. Entscheider, Kassenwart) dort vergeben.
5. **Impressum und Datenschutz** unter Admin → Einstellungen verlinken, siehe [Datenschutz für Betreiber](Datenschutz-für-Betreiber.md).
6. Im **Admin-Dashboard** unter „Verbindungen“ prüfen, ob der Mailversand funktioniert.
7. Den Kameraden die Adresse schicken. Sie melden sich selbst mit ihrer E-Mail-Adresse an.

Die Liste **Einrichtung** oben im Admin-Dashboard zeigt, welche dieser Schritte noch fehlen, und hakt sie selbst ab.

## 8. Updates einspielen

Neue Versionen erscheinen unter [Releases](https://github.com/roberteinsle/openwehr/releases). Die Schritte gelten für Coolify; ohne Coolify siehe [Betrieb ohne Coolify](Installation.md#12-betrieb-ohne-coolify-docker-synology).

1. In Coolify bei der Datenbank **Backups → Backup Now** – vor jedem Update.
2. Bei der App den **Tag** auf die neue Version setzen (z. B. `v0.8.2`), **Save**, dann **Redeploy**.
3. Datenbank-Änderungen laufen beim Start automatisch. Die Version steht im Admin-Bereich oben klein hinter dem Titel.

Versionen überspringen ist in Ordnung: Vor jeder neuen Version prüft die CI automatisch das Update von der letzten Version sowie von V.0.9.6.5 und V.0.9.0 mit Beispieldaten (Datenbank-Änderungen, Startseite, Admin-Bereich, alle Module). Wer noch eine ältere Version betreibt, aktualisiert am besten zuerst auf V.0.9.0 und von dort auf die neueste.

**Wie oft?** Mindestens **monatlich**, und sofort, wenn ein Release als **Sicherheitsupdate** gekennzeichnet ist. Wer „Watch → Custom → Releases“ beim Repository einschaltet, bekommt jede neue Version per Mail.

**Datenbank auf deutscher Zeit (alle Versionen bis V.0.9.20):** openwehr speichert Zeiten in UTC. Lief der PostgreSQL-Server mit einer anderen Zeitzone (z. B. ein Datenbank-Container mit `TZ=Europe/Berlin`), wurden bis V.0.9.20 viele Zeiten eine Stunde zu früh gespeichert, im Sommer zwei: Buchungen und Termine rutschten nach vorn, und die tägliche Prüfung meldete, der Scheduler stehe seit einer Stunde. Ob das zutrifft, zeigt dieser Befehl; bei `UTC` (Standard, auch in Coolify) ist nichts zu tun:

```bash
docker exec <Datenbank-Container> psql -U openwehr -d openwehr -c 'SHOW timezone;'
```

Ab V.0.9.21 legt openwehr die Zeitzone der Verbindung selbst fest, und neue Einträge stimmen. **Schon gespeicherte Zeiten ändert das Update nicht.** Kommende Buchungen und Termine deshalb nach dem Update durchsehen und berichtigen.

Zurück auf die vorige Version geht genauso über den alten Tag. Die Datenbank wird dabei nicht zurückgedreht; macht ein Update Probleme, das Backup aus Schritt 1 einspielen – wie das geht, steht unter [Aus dem Backup wiederherstellen](Installation.md#10-aus-dem-backup-wiederherstellen).

## 9. Sicherungen im Blick behalten

| Was | Wo | Wie oft |
|---|---|---|
| Datenbank | Coolify → S3-Speicher | täglich |
| ganzer Server | Hetzner *Backups* | täglich |
| Coolify-Einstellungen | Coolify → **Settings → Backup** → S3-Speicher | täglich |

Damit openwehr das Alter des letzten Backups kennt (Admin → **Analyse** → Backups), lässt man den Backup-Job nach jedem Lauf die dort angezeigte **Webhook-Adresse** aufrufen (`curl -fsS -X POST <Adresse>`, bei Fehler mit `?status=failed`) – oder bestätigt die Prüfung dort von Hand mit „Heute geprüft“. Ist das letzte über den Webhook gemeldete Backup älter als 26 Stunden oder fehlgeschlagen, bekommen die Admins morgens eine Mail. Nach „Heute geprüft“ erinnert openwehr erst nach 7 Tagen wieder, dann täglich, bis jemand neu bestätigt. In der Kachel **Backups** lässt sich das auf 30 Tage stellen oder ganz abschalten; Fehler und Ausfälle, die der Webhook bemerkt, kommen trotzdem per Mail. Der Webhook ist sicherer, weil ein ausgefallenes Backup schon am nächsten Morgen auffällt.

Einmal im Quartal ausprobieren, ob sich ein Datenbank-Backup wirklich einspielen lässt – am besten in eine zweite, leere Instanz (Checkliste unter [Aus dem Backup wiederherstellen](Installation.md#10-aus-dem-backup-wiederherstellen)).

## 10. Aus dem Backup wiederherstellen

Alles, was openwehr speichert – auch Anhänge, Fotos, Belege und Profilbilder –, liegt in der Datenbank. Ein Datenbank-Backup reicht daher, um openwehr vollständig wiederherzustellen. Dazu gehört nur noch der **`APP_KEY`** aus den Umgebungsvariablen: Ohne denselben Schlüssel lassen sich verschlüsselte Daten (z. B. Verbandbuch, hinterlegte Zugangsdaten und Schlüssel) nicht mehr lesen. Den `APP_KEY` deshalb zusätzlich an einem sicheren Ort außerhalb des Servers aufbewahren, z. B. im Passwort-Manager der Wehr.

**Wichtig vorab:** Beim Einspielen wird die Datenbank vollständig durch den Stand des Backups ersetzt. Alles, was seit dem Backup eingetragen wurde, ist danach weg. Die Kameraden darüber informieren, damit sie Buchungen oder Rückmeldungen der letzten Stunden noch einmal eintragen.

**Wann welcher Weg?**

| Lage | Vorgehen |
|---|---|
| Ein Update macht Probleme | Schritte unten **mit** Zurücksetzen des Tags (Rollback) |
| Daten versehentlich gelöscht oder kaputt | Schritte unten, Tag bleibt wie er ist |
| Server oder Coolify startet nicht mehr | in der Hetzner Console beim Server → **Backups** die letzte Sicherung des ganzen Servers wiederherstellen (sie überschreibt den jetzigen Stand); danach prüfen, ob die App läuft, und notfalls die Datenbank wie unten einspielen |
| Server gelöscht | Hetzner löscht die Backups eines Servers mit ihm zusammen. Dann Server, Coolify und openwehr neu einrichten (Schritte 2 bis 6, mit dem alten `APP_KEY`) und die Datenbank aus dem S3-Speicher wie unten einspielen |

**Schritt für Schritt** (Beispiel: Datenbank und Benutzer heißen `openwehr` wie in Schritt 5):

1. **App anhalten:** In Coolify bei der App **Stop** klicken. So schreibt während der Wiederherstellung niemand etwas, und keine Datenbank-Änderungen laufen dazwischen.
2. **Backup-Datei holen:** In Coolify bei der Datenbank → **Backups** stehen alle Sicherungen mit Datum; die gewünschte herunterladen (liegen die Sicherungen im S3-Speicher, dort herunterladen). Bei einem Problem nach einem Update ist das die Sicherung von **vor** dem Update (Schritt 8, Punkt 1). Coolify sichert im Custom-Format von PostgreSQL, die Datei endet meist auf `.dmp`; eine Datei auf `.gz` vorher mit `gunzip` entpacken.
3. **Datei auf den Server kopieren** (auf dem eigenen Rechner):
   ```bash
   scp openwehr-backup.dmp root@<IP-des-Servers>:/root/
   ```
4. **Datenbank-Container finden** (per SSH auf dem Server). Sein Name ist der interne Hostname aus Schritt 5:
   ```bash
   docker ps --format '{{.Names}}  {{.Image}}' | grep postgres
   ```
5. **Datenbank leeren und neu anlegen.** Das ist nötig, damit keine Tabellen einer neueren Version übrig bleiben:
   ```bash
   docker exec -i <Container> psql -U openwehr -d postgres -c 'DROP DATABASE openwehr WITH (FORCE);' -c 'CREATE DATABASE openwehr OWNER openwehr;'
   ```
6. **Backup einspielen:**
   ```bash
   docker cp /root/openwehr-backup.dmp <Container>:/tmp/openwehr-backup.dmp
   docker exec -i <Container> pg_restore -U openwehr -d openwehr --no-owner --exit-on-error /tmp/openwehr-backup.dmp
   docker exec -i <Container> rm /tmp/openwehr-backup.dmp
   ```
   Ohne Ausgabe ist alles gut. Bei einer Fehlermeldung nicht weitermachen, sondern die Meldung notieren und Hilfe holen (z. B. ein [Issue](https://github.com/roberteinsle/openwehr/issues) ohne persönliche Daten). Eine `.sql`-Datei spielt man stattdessen mit `docker exec -i <Container> psql -U openwehr -d openwehr < openwehr-backup.sql` ein.
7. **Nur bei einem Rollback:** bei der App den **Tag** auf die Version setzen, die vor dem Update lief (z. B. `v0.8.1`), und **Save**. Das Backup passt nur zu dieser Version – die neuere Version würde die Datenbank beim Start sofort wieder umbauen.
8. **App starten:** **Deploy** (bzw. **Redeploy**) klicken und warten, bis der Status *Running (healthy)* zeigt.
9. **Prüfen:** anmelden, im Admin-Bereich die Version oben hinter dem Titel ansehen und stichprobenartig die zuletzt eingetragenen Daten (z. B. die letzten Buchungen) kontrollieren.

Neuere Coolify-Versionen bieten bei der Datenbank auch einen Bereich zum Hochladen und Einspielen eines Backups. Der Weg über die Konsole oben funktioniert unabhängig von der Coolify-Version und räumt die Datenbank vorher vollständig leer.

**Quartalsprobe in einer zweiten Instanz.** Einmal im Quartal ein Backup in eine zweite, leere Instanz einspielen – nur so weiß man, dass es im Ernstfall klappt. Die Probe-Instanz enthält echte Daten der Kameraden: Sie bekommt keine Mails nach draußen und wird danach wieder gelöscht.

1. In Coolify im selben Projekt eine zweite **PostgreSQL**-Datenbank anlegen (wie Schritt 5, ohne Backup-Zeitplan).
2. Das letzte nächtliche Backup wie oben (Punkte 2 bis 6) in **diese** Datenbank einspielen – Container-Name genau prüfen, damit nicht die echte Datenbank geleert wird.
3. Damit die Probe keine Push-Nachrichten auf die Handys der Kameraden schickt, die gespeicherten Geräte entfernen:
   ```bash
   docker exec -i <Probe-Container> psql -U openwehr -d openwehr -c 'DELETE FROM push_subscriptions;'
   ```
4. Eine zweite App anlegen (wie Schritt 6) mit **demselben Tag** wie die echte App, einer eigenen Adresse (z. B. `https://openwehr-probe.ff-musterstadt.de`), `DB_HOST` der Probe-Datenbank, **demselben `APP_KEY`**, `MAIL_MAILER=log` und leerem `DISPLAY_TOKEN`. Dann **Deploy**.
5. Prüfen und abhaken:
   - [ ] **Anmeldung:** Login mit der eigenen Adresse; der Link steht wegen `MAIL_MAILER=log` in den **Logs** der Probe-App in Coolify.
   - [ ] **Version:** Im Admin-Bereich steht dieselbe Version wie in der echten Instanz.
   - [ ] **Daten vollständig:** Anzahl der Kameraden stimmt; die letzten Buchungen, Termine oder Einsatzberichte vom Vortag sind da.
   - [ ] **Anhänge:** ein Anhang (z. B. an einer Mitteilung oder ein Fahrzeug-Dokument) und ein Profilbild lassen sich öffnen.
   - [ ] **Verschlüsselte Daten:** Ist unter Admin → Einstellungen → Dienste ein Schlüssel hinterlegt, klappt „Google Maps testen“ bzw. „OpenRouter testen“; wer das Verbandbuch nutzt, öffnet einen Eintrag. Unter Admin → Analyse steht kein neuer Fehler `DecryptException`. Klappt das nicht, stimmt der `APP_KEY` nicht.
6. **Aufräumen:** Probe-App und Probe-Datenbank in Coolify löschen (bei der Ressource → **Delete**, Volumes mit löschen), die Backup-Datei auf dem eigenen Rechner und unter `/root/` auf dem Server ebenfalls. Datum der Probe notieren.

## 11. Demo-Instanz (optional)

Die öffentliche Demo des Projekts läuft unter [demo.openwehr.de](https://demo.openwehr.de). Eine Demo-Instanz zeigt openwehr Interessierten, ohne dass sie etwas installieren oder eine E-Mail-Adresse angeben müssen. Sie ist eine **zweite, eigene App mit eigener, leerer Datenbank** – niemals die Instanz einer echten Wehr.

**Was `DEMO_MODE=true` macht:**

- **Beispieldaten:** Beim ersten Start füllt die App die leere Datenbank mit der erfundenen **FF Musterstadt** (Kameraden wie Hanna Hydrant und Bernd Blaulicht, Einsatzabteilung, Jugendfeuerwehr mit Eltern, Ehrenabteilung, Funktionen, vier Fahrzeuge, Termine und Übungsdienste ab heute, Buchungen, Mitteilungen, Mängel, Einsatzberichte, Atemschutz-Geräteträger mit zwei beendeten Überwachungen (ein Einsatz, eine Übung; eine laufende würde den ganzen Tag weiterzählen), Lehrgänge, Kleiderkammer, Geräte, Wasserkarte, Schlüssel, Finanzen, Fahrtenbuch). Alle Module sind eingeschaltet.
- **Anmeldung per Knopf:** Statt des Mail-Formulars zeigt `/anmelden` fünf Demo-Konten: Wehrführung (Admin), Kamerad, Gerätewart, Jugendwartin und Elternteil. Ein Klick meldet an.
- **Nichts geht nach draußen:** Mails landen nur im Speicher (der Mailer ist fest `array`, auch wenn `MAIL_MAILER` etwas anderes sagt), Web-Push wird nicht verschickt, und jede ausgehende Verbindung (Google Maps, OpenRouter, Nominatim, Kalender-Abos, fox112-Import, DIVERA-Geocoding) bekommt sofort eine Fehlermeldung, ohne den Server zu verlassen.
- **Kleine Uploads:** Dateien bis `DEMO_UPLOAD_KB` (Standard 1024 KB), damit die Demo kein Ablageplatz wird.
- **Hinweis auf jeder Seite:** Ein gelber Balken sagt, dass es eine Demo mit erfundenen Daten ist, die jede Nacht zurückgesetzt wird.
- **Nächtliches Zurücksetzen:** Um `DEMO_RESET_AT` (Standard `03:30`, deutsche Zeit) leert `php artisan demo:reset` die Datenbank und legt die Beispieldaten neu an. Alle Besucher werden dabei abgemeldet. Der Befehl verweigert die Arbeit ohne `DEMO_MODE` und bei jeder Datenbank, die nicht vom Demo-Seeder gefüllt wurde – eine echte Wehr, die `DEMO_MODE` versehentlich einschaltet, behält ihre Daten.

**Einrichten in Coolify** (wie Schritt 5 und 6, nur mit diesen Unterschieden):

1. Eine **neue PostgreSQL-Datenbank** nur für die Demo anlegen (ohne Backup-Zeitplan, die Daten sind ja erfunden).
2. Eine **zweite App** aus demselben Image anlegen, mit **festem Tag** einer Version (nicht `latest`) und eigener Adresse, z. B. `https://demo.ff-musterstadt.de`.
3. Umgebungsvariablen wie in Schritt 6, aber mit `DB_HOST` der Demo-Datenbank, einem **eigenen `APP_KEY`**, leerem `ADMIN_EMAILS`, leerem `DISPLAY_TOKEN` und:
   ```env
   DEMO_MODE=true
   DEMO_RESET_AT=03:30
   MAIL_MAILER=array
   DEMO_LEGAL_URL=https://www.ff-musterstadt.de/impressum
   ```
   `DEMO_LEGAL_URL` verlinkt im Demo-Hinweis Impressum und Datenschutz des Betreibers – bei einer öffentlich erreichbaren Demo in Deutschland Pflicht.
4. **Deploy.** Beim ersten Start legt die App die Tabellen an und füllt sie (`demo:reset --if-empty`). Danach `/anmelden` öffnen und ein Demo-Konto wählen.
5. Sofort neu aufsetzen (z. B. nach Unfug von Besuchern): in Coolify bei der App → **Terminal** `php artisan demo:reset`.
6. **Updates:** bei einer neuen Version den **Tag** der Demo-App auf das neue Release setzen (z. B. `v0.9.11`), **Save**, **Redeploy**. Ein Backup ist nicht nötig. Damit neue Beispieldaten sofort erscheinen und nicht erst in der Nacht, danach `php artisan demo:reset` im Terminal ausführen.

Cloudflare Access gehört hier **nicht** davor – die Demo soll ja jeder ansehen können. Suchmaschinen sperrt openwehr wie immer aus (`noindex`). Alles, was Besucher eintragen, ist für alle anderen Besucher bis zum nächsten Zurücksetzen sichtbar.

Auf dem eigenen Rechner gibt es dieselben Beispieldaten mit `php artisan migrate:fresh` und `php artisan db:seed --class="Database\Seeders\Demo\DemoSeeder"`; mit `DEMO_MODE=true` in der `.env` dazu die Anmeldung per Knopf.

## 12. Betrieb ohne Coolify (Docker, Synology)

openwehr läuft auch ohne Coolify, zum Beispiel mit Docker auf einem eigenen Server oder im Container Manager einer Synology. Es braucht dieselben zwei Container: eine PostgreSQL-Datenbank (Schritt 5) und die App (Schritt 6) mit denselben Umgebungsvariablen. HTTPS übernimmt dann ein eigener Reverse Proxy, der auf Port `8080` der App weiterleitet. Um Sicherungen und Updates kümmert man sich selbst.

Die Beispiele gehen von diesen Namen aus, bitte durch die eigenen ersetzen (`docker ps` zeigt sie an):

| Was | Beispiel |
|---|---|
| Datenbank-Container | `openwehr-db` |
| App-Container | `openwehr-app` |
| Datenbank und Benutzer | `openwehr` |
| Ordner für Sicherungen | `/volume1/backup/openwehr` |

Die Befehle brauchen Administrator-Rechte (`root` oder `sudo`). Auf der Synology geht das per SSH oder über den Aufgabenplaner. Die Datenbank-Befehle sind mit PostgreSQL 18 in Docker geprüft, auf einer Synology selbst noch nicht.

**Datenbank täglich sichern**

1. Dieses Skript auf dem Server speichern, z. B. als `/volume1/backup/openwehr-backup.sh`, und die vier Werte oben anpassen:
   ```bash
   #!/bin/sh
   set -eu
   PATH="$PATH:/usr/local/bin"

   CONTAINER=openwehr-db
   DATENBANK=openwehr
   BENUTZER=openwehr
   ZIEL=/volume1/backup/openwehr

   umask 077
   mkdir -p "$ZIEL"
   DATEI="$ZIEL/openwehr-$(date +%Y-%m-%d-%H%M).dmp"

   # Erst unter anderem Namen schreiben: Eine .dmp-Datei ist immer eine vollständige Sicherung
   docker exec "$CONTAINER" pg_dump -U "$BENUTZER" -d "$DATENBANK" -Fc > "$DATEI.unfertig"
   mv "$DATEI.unfertig" "$DATEI"

   # Sicherungen löschen, die älter als 30 Tage sind
   find "$ZIEL" -name 'openwehr-*.dmp' -mtime +30 -delete
   echo "Gesichert: $DATEI"
   ```
2. Das Skript einmal von Hand starten: `sh /volume1/backup/openwehr-backup.sh`. Am Ende muss „Gesichert: …“ stehen.
3. Prüfen, ob sich die Datei lesen lässt. Der Befehl zeigt eine lange Liste von Tabellen:
   ```bash
   docker exec -i openwehr-db pg_restore --list < /volume1/backup/openwehr/<Datei>.dmp
   ```
4. Den täglichen Lauf einrichten. **Synology:** Systemsteuerung → Aufgabenplaner → geplante Aufgabe mit benutzerdefiniertem Skript, Benutzer `root`, täglich nachts, als Befehl `sh /volume1/backup/openwehr-backup.sh`. **Anderer Server:** mit `crontab -e` als `root` die Zeile `0 3 * * * sh /pfad/zum/openwehr-backup.sh` eintragen.

Die Sicherungen enthalten alle Daten der Wehr. Der Ordner darf deshalb nicht für alle freigegeben sein. Mindestens eine Kopie gehört auf ein anderes Gerät, denn eine Sicherung nur auf demselben Server hilft nicht, wenn er ausfällt. Der **`APP_KEY`** steckt nicht in der Sicherung und wird getrennt aufbewahrt. Damit openwehr bei ausbleibenden Sicherungen warnt, kann das Skript am Ende die Webhook-Adresse aus [Schritt 9](Installation.md#9-sicherungen-im-blick-behalten) aufrufen.

**Update einspielen**

1. Das Sicherungsskript von Hand starten und auf „Gesichert: …“ warten.
2. Nur den App-Container mit der neuen Version neu anlegen. Der Datenbank-Container und sein Datenordner bleiben, wie sie sind.
   - **Mit einer Compose-Datei** (auf der Synology ein „Projekt“): beim App-Dienst den Tag ändern, z. B. `image: ghcr.io/roberteinsle/openwehr:v0.9.20`, und im Ordner der Datei ausführen (`app` ist der Name des App-Dienstes in der Datei):
     ```bash
     docker compose pull app
     docker compose up -d app
     ```
   - **Ohne Compose-Datei:** zuerst alle Umgebungsvariablen, Ports, Volumes und das Netzwerk des App-Containers notieren, vor allem den `APP_KEY`. Dann den alten Container anhalten und umbenennen, damit er als Rückweg bleibt:
     ```bash
     docker stop openwehr-app
     docker rename openwehr-app openwehr-app-alt
     ```
     Danach aus dem Image mit dem neuen Tag einen Container `openwehr-app` mit denselben Einstellungen anlegen und starten. Läuft alles, den alten mit `docker rm openwehr-app-alt` löschen. Beide dürfen nie gleichzeitig laufen.
3. Datenbank-Änderungen laufen beim Start automatisch. `docker logs openwehr-app` zeigt, ob dabei ein Fehler auftrat.
4. Anmelden und im Admin-Bereich die Version oben hinter dem Titel ansehen.

Welche Versionen man überspringen darf und wie oft ein Update nötig ist, steht in [Schritt 8](Installation.md#8-updates-einspielen). Bei der Datenbank nie einfach die Hauptversion im Image ändern (z. B. von `postgres:17` auf `postgres:18`): Die neue Version startet mit den alten Dateien nicht.

**Wiederherstellen**

Es gilt [Schritt 10](Installation.md#10-aus-dem-backup-wiederherstellen) mit diesen Unterschieden:

- App anhalten mit `docker stop openwehr-app` statt über Coolify.
- Die Sicherung liegt schon auf dem Server, das Herunterladen und Kopieren (Punkte 2 und 3) entfällt. In Punkt 6 steht dann ihr Pfad statt `/root/openwehr-backup.dmp`.
- Bei einem Rollback den App-Container wieder mit der alten Version anlegen, sonst genügt `docker start openwehr-app`.
