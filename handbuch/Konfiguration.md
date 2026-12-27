# Konfiguration

Alle Einstellungen laufen über Umgebungsvariablen (in Coolify unter **Environment Variables**). Die wichtigsten:

| Variable                 | Beschreibung                                            |
|--------------------------|---------------------------------------------------------|
| `APP_URL`                | Öffentliche URL. Alle Links in Mails (Login, Einladung) werden daraus gebaut, nie aus dem Host der Anfrage. Mit `https://` sind die Session-Cookies automatisch `Secure`. |
| `APP_ALIAS_URLS`         | Weitere Adressen derselben Installation, kommagetrennt (z. B. `https://musterstadt.beispiel-hosting.de` neben der eigenen Domain der Wehr in `APP_URL`). Seitenaufrufe dort werden dauerhaft (301) auf denselben Pfad unter `APP_URL` umgeleitet, damit Anmeldung, Push und die App auf dem Startbildschirm an einer Adresse hängen; Webhooks und andere POST-Anfragen werden nicht umgeleitet. Jede Adresse muss in Coolify zusätzlich unter **Domains** stehen. |
| `TRUST_CLOUDFLARE`       | Nur mit einem **Cloudflare Tunnel** auf `true` (Standard `false`): openwehr übernimmt die Adresse des Besuchers dann auch, wenn der Reverse Proxy den Tunnel nur unter einer privaten Adresse sieht. Läuft Cloudflare als normaler Proxy vor dem Server, erkennt openwehr das selbst. Nur setzen, wenn der Server ausschließlich über den Tunnel erreichbar ist. |
| `DB_*`                   | Zugangsdaten für PostgreSQL                             |
| `MAIL_*`                 | SMTP-Server für alle Mails. Für Port 465 gilt `MAIL_SCHEME=smtps`. |
| `ADMIN_EMAILS`           | Kommagetrennte Adressen, die beim Container-Start als Admin angelegt bzw. aktiviert werden |
| `DISPLAY_TOKEN`          | Geheimer Schlüssel für den Wachen-Monitor (`/monitor/<Schlüssel>`), den Fahrzeug-Monitor (`/fahrzeugbuchung/monitor/<Schlüssel>`) und den Termin-Monitor (`/kalender/monitor/<Schlüssel>`) ohne Login. Leer bedeutet nur für Admins. |
| `GOOGLE_GEOCODING_PER_DAY`, `GOOGLE_AUTOCOMPLETE_PER_DAY`, `GOOGLE_DETAILS_PER_DAY` | Nur mit eigenem Google-Schlüssel: höchste Zahl der Anfragen pro Tag für Koordinaten (Standard 300), Adressvorschläge (300) und ausgewählte Vorschläge (100). Siehe [Karten einrichten](Karten-einrichten.md#tageslimit-in-openwehr). |
| `MAGIC_LINK_TTL_MINUTES` | Gültigkeit eines Login-Links in Minuten (Standard: 15)  |
| `PASSKEYS_USER_HANDLE_SECRET` | Optional. Grundlage der anonymen Kennung, die ein Passkey für den Kameraden speichert (Standard: `APP_KEY`). Nur setzen – auf den alten `APP_KEY` –, falls `APP_KEY` je geändert werden muss; sonst passen die Passkeys nicht mehr. |
| `SESSION_LIFETIME`       | Session-Dauer in Minuten (Standard: 90 Tage)            |
| `LOG_CHANNEL`            | Im Docker-Image `stderr`, damit Fehler in den Container-Logs erscheinen |

Alle Mails werden sofort verschickt, ein Queue-Worker ist nicht nötig. Der Laravel-Scheduler läuft im Docker-Image als eigener Dienst neben nginx und PHP-FPM mit, ein separater Container oder Cronjob ist nicht nötig. Er verschickt jede Minute fällige Erinnerungsmails und räumt täglich abgelaufene Login-Tokens auf.

## Begriffe (z. B. Österreich)

Unter Admin → Einstellungen → **Begriffe** legt die Wehr fest, wie die Module bei ihr heißen. Die Vorlage **Österreich** füllt die Felder mit den dort üblichen Namen:

| Standard | Österreich |
|---|---|
| Kleiderkammer | Bekleidung |
| Übungsdienstplaner | Übungsplaner |
| Fahrzeugverwaltung & Flotte | Fuhrpark |
| Abteilung / Abteilungen | Sachgebiet / Sachgebiete |

Danach lässt sich jeder Name einzeln ändern, z. B. „Expositionen (Gefahrstoffe)“ oder „Verbandbuch & Vorfälle“; erst **Speichern** übernimmt die Änderung. Ein leeres Feld bedeutet wieder den Standardnamen. Die Modulnamen gelten auf der Startseite, im 3×3-Menü, in der Modulleiste, in der Suche, in der Modulverwaltung und als Gruppe im Admin-Menü. Das Wort für „Abteilung“ gilt überall, wo Kameraden und Admins es sehen: im Admin-Bereich (Kameraden → Abteilungen, Kamerad bearbeiten, Ansprechpartner, Eltern, Wachen-Monitor, Einrichtung), im Profil, in den Filtern und Spalten der Module (z. B. Kalender-Dienstplan, Teilnehmerliste und CSV, Übungsdienstplaner mit „Planer & Abteilungen“, Schichtplan, Personalverwaltung mit Laufbahn und Änderungswünschen, Lehrgänge, Unterweisungen, Atemschutz, Führerscheine, Kleiderkammer, Fahrzeugbuchung) und in deren Meldungen. Erklärtexte sind so formuliert, dass sie mit beiden Wörtern stimmen. Unverändert bleiben Adressen (URLs), das Aktivitätsprotokoll und die Spaltenüberschriften der Import-/Export-Dateien für die Mitgliederstruktur, damit vorhandene Dateien weiter passen. Die Dienstgrade richten sich nach dem Bundesland unter Einstellungen.

**Reservisten (Österreich):** Wer in Niederösterreich mit 65 in den Reservestand wechselt, gehört bei openwehr einfach in eine eigene Abteilung (bzw. ein eigenes Sachgebiet) mit dem Namen „Reservisten“ – wie die Reserve- oder Ehrenabteilung in Deutschland. Die Namen der Abteilungen legt jede Wehr selbst an (Kameraden → Abteilungen), deshalb braucht es dafür keinen eigenen Begriff. Den Wechsel mit 65 trägt der Admin von Hand ein (Kamerad bearbeiten → Abteilungen); openwehr verschiebt niemanden automatisch.

**Dienstgrade (Österreich):** Sie hängen nicht an der Vorlage, sondern am Bundesland: Admin → Einstellungen → Bundesland und Dienstgrade → „Österreich: …“.

**Uniformen (Österreich):** Die drei Kategorien Ausgangsuniform, Dienstuniform und Einsatzuniform braucht es nicht als Begriff: Sie sind Einträge der gemeinsamen Liste **Kleidung**, die jede Wehr selbst pflegt (z. B. im Kalender unter Orte & Kleidung). Einmal angelegt, stehen sie bei jedem Termin und Übungsdienst zur Auswahl.

## E-Mail-Versand

openwehr hat keine Anmeldung mit Passwort. Wer sich anmeldet, bekommt einen Link und einen 6-stelligen Code per Mail; ohne Mailversand kommt also niemand hinein. Ein eigener Mailserver ist dafür **nicht** nötig: openwehr verschickt über SMTP, und dafür reicht ein ganz normales Postfach, mit dem man sich auch in Thunderbird oder Outlook anmelden würde – beim Webhoster oder Domain-Anbieter der Wehr, oder bei einem Mail-Anbieter wie GMX, web.de, Yahoo oder Gmail. Die Zugangsdaten (Server, Port, Benutzer, Passwort) nennt der Anbieter in seiner Hilfe unter „SMTP“ oder „Postausgangsserver“.

```env
MAIL_MAILER=smtp
MAIL_SCHEME=smtps            # Port 465; für Port 587 (STARTTLS): smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=465
MAIL_USERNAME=openwehr@example.com
MAIL_PASSWORD=<Passwort des Postfachs>
MAIL_FROM_ADDRESS="openwehr@example.com"
MAIL_FROM_NAME="FF Musterstadt"
```

- **Absender:** `MAIL_FROM_ADDRESS` muss in der Regel die Adresse des Postfachs selbst sein, sonst lehnt der Anbieter die Mail ab oder sie landet im Spam. Der Absendername ist der Kurzname der Wehr aus Admin → Einstellungen (ohne Kurznamen der volle Name); `MAIL_FROM_NAME` gilt nur, solange dort nichts eingetragen ist.
- **Aussehen:** Alle Mails haben die Farben der App (dunkelblauer Kopf, roter Knopf) und kommen ohne Bilder aus, weil viele Mailprogramme Bilder blockieren. Kopf und Fußzeile zeigen den Namen der Wehr aus den Einstellungen.
- **App-Passwort:** Gmail, Yahoo und andere Anbieter mit Zwei-Faktor-Anmeldung verlangen für SMTP ein eigenes App-Passwort statt des normalen Passworts; bei manchen muss der Zugriff per SMTP/IMAP erst in den Einstellungen eingeschaltet werden.
- **Versandlimits:** Kostenlose Postfächer begrenzen die Zahl der Mails pro Tag oder Stunde. Für eine Wehr reicht das meist; verschickt eine Mitteilung an alle Kameraden zu viele Mails auf einmal, ist ein Postfach der eigenen Domain beim Webhoster die bessere Wahl.
- **Prüfen:** Das Admin-Dashboard zeigt unter **Verbindungen**, ob sich openwehr am SMTP-Server anmelden kann; der Schritt „Mailversand“ der **Einrichtung** hakt sich ab, sobald die erste Mail wirklich verschickt wurde. Fehlgeschlagene Mails stehen unter Admin → Analyse.
- **Nur zum Ausprobieren:** Mit `MAIL_MAILER=log` wird nichts verschickt; jede Mail – auch der Login-Link mit Code – steht dann im Log der App (in Coolify unter **Logs** der App, bei einer lokalen Installation in `storage/logs/laravel.log`). So kann sich ein Admin für einen ersten Test anmelden. Für den Betrieb taugt das nicht: Kameraden bekommen weder Login-Links noch Benachrichtigungen per Mail.
