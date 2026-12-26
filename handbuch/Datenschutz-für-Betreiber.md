# Datenschutz für Betreiber

Jede Wehr betreibt ihr openwehr selbst und ist damit für die Daten darin verantwortlich, bei einer Gemeindefeuerwehr in der Regel die **Gemeinde** als Träger. openwehr liefert die Werkzeuge, die Pflichten bleiben beim Betreiber. Diese Liste ist eine Hilfe und **keine Rechtsberatung**; stimmt sie mit der oder dem Datenschutzbeauftragten der Gemeinde ab, am besten vor dem Start.

## Vor dem Start

- [ ] **Verantwortlichen klären:** Gemeinde oder Verein? Die Gemeinde und ihre(n) Datenschutzbeauftragte(n) einbeziehen.
- [ ] **Datenschutzhinweise** (Art. 13 DSGVO) veröffentlichen, die auch diese App beschreiben, und zusammen mit dem **Impressum** unter Admin → Einstellungen verlinken. Vorlage siehe unten.
- [ ] **Vertrag zur Auftragsverarbeitung** (Art. 28 DSGVO) mit dem Server-Anbieter, dem Mail-Anbieter, dem Anbieter der Backups und, falls genutzt, mit Cloudflare.
- [ ] **Verzeichnis der Verarbeitungstätigkeiten** (Art. 30 DSGVO) um die App ergänzen.
- [ ] **Datenschutz-Folgenabschätzung** (Art. 35 DSGVO) prüfen, vor allem mit den Modulen Verbandbuch, Expositionen, Atemschutz und Anmeldungen, weil dort Gesundheitsdaten stehen.
- [ ] **Nur einschalten, was gebraucht wird:** Module, Rollen und freiwillige Felder (Geburtsdatum, Anschrift, Telefon) sparsam vergeben.
- [ ] **Barrierefreiheit:** Für Webseiten und Apps öffentlicher Stellen gelten Vorgaben des Bundeslands. Fragt die Gemeinde, ob eure Instanz darunter fällt.

## Kinder und Jugendliche

- Für die Mitgliederverwaltung ist meist die Mitgliedschaft oder das Feuerwehrgesetz des Landes die Grundlage, nicht eine Einwilligung. Alles Freiwillige, zum Beispiel ein eigener Zugang des Kindes oder Fotos, gehört in die Hand der Eltern.
- **Eigener Zugang:** Lasst euch das Einverständnis der Eltern geben, am einfachsten auf dem Aufnahmeantrag oder am Elternabend. Das Kind bestätigt es beim Einrichten nur selbst; die eingetragenen Eltern bekommen dann eine Mail.
- **Fotos:** Die Fotoerlaubnis in einer Anmeldung gilt nur für diese Veranstaltung. Sie muss freiwillig sein: Auch wer „Nein“ sagt, darf mitfahren.
- **Gesundheitsangaben** nur abfragen, wenn die Betreuer sie brauchen, und als „Gesundheit“ markieren. Dann werden sie verschlüsselt und nach der Fahrt gelöscht.
- **Volljährig oder ausgetreten:** Erziehungsberechtigte beim Kind entfernen, sobald sie nicht mehr gebraucht werden.

## Im Betrieb

- **Auskunft** (Art. 15 DSGVO): Admin → Kameraden → „Datenauskunft“.
- **Löschen** (Art. 17 DSGVO): „Löschen“ oder „Löschen mit Übertragung“. „Ausgetreten“ sperrt nur den Zugang, die Daten bleiben. Legt fest, wann Ausgetretene gelöscht werden, und geht die Liste einmal im Jahr durch; openwehr löscht sie nicht von selbst. Verbandbuch (10 Jahre) und Expositionen (40 Jahre) haben eigene Fristen.
- **Anmeldungen** mit Erklärungen und Unterschriften löschen, wenn sie als Nachweis nicht mehr nötig sind.
- **Datenpanne** (Art. 33 DSGVO): Verlust oder fremder Zugriff muss der Aufsichtsbehörde in der Regel binnen 72 Stunden gemeldet werden. Zuerst die Gemeinde informieren.

## Wohin Daten gehen

| Dienst | Wann | Was |
|---|---|---|
| Server, Backup und Mail | immer | alle Daten bzw. der Inhalt der Mails |
| Push-Dienste (Apple, Google, Mozilla, Microsoft) | wenn ein Kamerad Push einschaltet | verschlüsselte Nachricht und Geräteadresse |
| OpenStreetMap | beim Öffnen einer Karte | IP-Adresse des Geräts und Kartenausschnitt |
| OpenStreetMap (Nominatim) oder Google | Adresssuche, Alarm ohne Koordinaten | die gesuchte Adresse, vom Server aus |
| DIVERA 24/7 | nur mit Webhook | openwehr empfängt Alarme, sendet nichts |

Cookies setzt openwehr nur für Sitzung und Anmeldung. Ein Cookie-Banner ist dafür nicht nötig, Statistik- oder Werbedienste gibt es nicht.

## Vorlage für die Datenschutzhinweise

Zum Kopieren auf die Webseite der Wehr oder Gemeinde. Die Angaben in eckigen Klammern ersetzen, nicht genutzte Teile streichen und prüfen lassen.

> **Datenschutzhinweise für die App der [FF Musterstadt]**
>
> **Verantwortlich:** [Gemeinde Musterstadt, Anschrift, E-Mail]. Datenschutzbeauftragte(r): [Name oder Stelle, Kontakt].
>
> **Wozu:** Wir organisieren mit der App openwehr den Dienst der Feuerwehr: Mitglieder, Termine, Ausbildung, Fahrzeuge, Ausrüstung und [weitere genutzte Module].
>
> **Welche Daten:** Name, E-Mail-Adresse, Abteilung, Funktionen, Dienstgrad, Rückmeldungen zu Terminen, Lehrgänge, ausgegebene Ausrüstung und [weitere]. Bei Kindern und Jugendlichen zusätzlich Name und Kontaktdaten der Erziehungsberechtigten. Gesundheitsdaten nur, wo sie nötig sind: [Atemschutz-Tauglichkeit, Verbandbuch, Angaben zu Fahrten].
>
> **Rechtsgrundlage:** [Art. 6 Abs. 1 lit. c und e DSGVO mit dem Feuerwehrgesetz des Landes; im Verein Art. 6 Abs. 1 lit. b DSGVO]. Freiwillige Angaben, Fotos und der eigene Zugang von Kindern: Einwilligung (Art. 6 Abs. 1 lit. a DSGVO), jederzeit widerrufbar. Gesundheitsdaten: [Art. 9 Abs. 2 DSGVO mit der passenden Vorschrift].
>
> **Wer sie sieht:** Mitglieder nur, was sie für den Dienst brauchen; Führungskräfte und Betreuer die Daten ihres Bereichs. Technische Dienstleister in unserem Auftrag: [Server, Mail, Backup]. Beim Öffnen einer Karte erhält OpenStreetMap die IP-Adresse des Geräts. Wer Push-Nachrichten einschaltet, erhält sie über den Dienst des Browser- oder Handyherstellers.
>
> **Wie lange:** für die Dauer der Mitgliedschaft und danach [Frist], soweit keine gesetzliche Aufbewahrung gilt. Gesundheitsangaben zu Fahrten werden [14] Tage nach dem Ende gelöscht.
>
> **Cookies:** nur die technisch nötigen für die Anmeldung.
>
> **Deine Rechte:** Auskunft, Berichtigung, Löschung, Einschränkung, Widerspruch, Datenübertragbarkeit und Widerruf einer Einwilligung; bei Kindern üben die Erziehungsberechtigten sie aus. Schreib an [E-Mail]. Beschweren kannst du dich bei [Datenschutz-Aufsichtsbehörde des Landes].
