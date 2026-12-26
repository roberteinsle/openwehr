# openwehr – Handbuch

**openwehr** ist eine Web-App für Freiwillige Feuerwehren: ein gemeinsamer Kern (Anmeldung, Kameraden, Startseite, Benachrichtigungen, Admin-Bereich) und Module, die jede Wehr einzeln einschaltet. Die Bedienung ist für das Handy gemacht, die Anmeldung läuft ohne Passwort über einen Link per E-Mail. Oberfläche und E-Mails sind deutsch.

**Demo:** Unter [demo.openwehr.de](https://demo.openwehr.de) lässt sich openwehr ohne Installation und ohne E-Mail-Adresse ausprobieren. Auf der Anmeldeseite wählt man eine Rolle (Wehrführung mit Admin-Bereich, Kamerad, Gerätewart, Jugendwartin, Elternteil) und sieht die erfundene FF Musterstadt mit allen Modulen. Mails und Push gehen dort nicht raus, und jede Nacht wird alles auf die Beispieldaten zurückgesetzt. Was Besucher eintragen, sehen alle anderen Besucher bis dahin, deshalb bitte keine echten Daten eingeben. Wie man eine eigene Demo aufsetzt, steht unter [Demo-Instanz](Installation.md#11-demo-instanz-optional).

Dieses Handbuch beschreibt, was openwehr kann und wie es eingerichtet wird – für Wehrführung, Admins, Rollenträger und Mitglieder. Es liegt im Repository im Ordner `handbuch/`; das [Wiki](https://github.com/roberteinsle/openwehr/wiki) wird daraus erzeugt. Einen kurzen Überblick gibt die [README](../README.md).

**Fragen, Ideen und Austausch:** im [Forum auf openwehr.de](https://www.openwehr.de/forum) – Antworten helfen auch anderen Wehren. Bestätigte Fehler bitte als [Issue](https://github.com/roberteinsle/openwehr/issues/new/choose).

## Einstieg
- [Installation](Installation.md) – Server, Coolify, Datenbank, erste Schritte, Updates und Sicherungen
- [Konfiguration](Konfiguration.md) – Umgebungsvariablen
- [Karten einrichten](Karten-einrichten.md) – Hydranten, Objekte und Alarmkarte ohne Schlüssel, Google freiwillig
- [Erste Schritte auf dem Handy](Erste-Schritte-auf-dem-Handy.md) – für Kameraden: App aufs Handy, anmelden, Passkey, Push
- [Startseite und Navigation](Startseite-und-Navigation.md) – Startseite, Suche, Glocke, Modulleiste, Personalakte
- [Anmeldung und Profil](Anmeldung-und-Profil.md) – Login ohne Passwort, Profil, Feedback
- [Bestand](Bestand.md) – alles, was die Wehr besitzt, an einer Stelle suchen
- [Admin-Bereich](Admin-Bereich.md) – Kameraden, Abteilungen, Funktionen, Module, Wachen-Monitor, E-Mail-Texte, Logs
- [Datenschutz für Betreiber](Datenschutz-für-Betreiber.md) – Pflichten der Wehr, Kinder und Jugendliche, Vorlage für die Datenschutzhinweise
- [Sicherheit](Sicherheit.md) – Updates, Prüfungen, Lücken melden

## Module im Überblick
| Modul | Wofür | Rollen im Modul |
|---|---|---|
| [Fahrzeugbuchung](Fahrzeugbuchung.md) | Fahrzeuge (z. B. MTW, Anhänger) im gemeinsamen Kalender reservieren; bei Überschneidungen entscheidet ein Entscheider; Fahrzeug-Monitor | Entscheider |
| [Kleiderkammer](Kleiderkammer.md) | Lager mit Zugang (PSA einzeln mit Code, Massenartikel als Anzahl), Ausgabe und Rücknahme der Bekleidung, Größen, QR-Etiketten, Inventar mit Netto-/Bruttopreisen als PDF und Excel | Kleiderwart |
| [Mängelmanagement](Mängelmanagement.md) | Mängel per QR-Code melden, bearbeiten und bis zur Erledigung verfolgen | Verantwortlicher |
| [Schichtplan](Schichtplan.md) | Arbeitsdienste, Feste und Stände: Schichten gerecht verteilen oder Mitglieder selbst eintragen lassen (mit Genehmigung, Zielgruppe und Erinnerung) | Schichtplaner |
| [Mitteilungen](Mitteilungen.md) | Nachrichten der Wehrführung an Abteilungen oder Funktionen, mit Anhängen und Lesebestätigung, wichtige ganz oben auf der Startseite | Redakteur |
| [Lehrgänge & Qualifikationen](Lehrgänge-und-Qualifikationen.md) | Interesse an Lehrgängen des Kreises melden (fox112), Anmeldung über die Ausbildungsleitung, Lehrgangsplan, absolvierte Lehrgänge mit Nachtragen, Personalakte | Ausbildungsleiter, Wehrführung |
| [Übungsdienstplaner](Übungsdienstplaner.md) | Wer welchen Übungsdienst mit welchem Thema übernimmt – für Vorstand und die Planer der Abteilungen (z. B. Jugendfeuerwehr), mit Tausch unter den Verantwortlichen und Fahrzeugbuchung; jeder Dienst steht ohne Thema mit Ort, Kleidung und Zielgruppe im Kalender der Kameraden | Übungsdienstplaner |
| [Einsatzbericht](Einsatzbericht.md) | Einsätze digital erfassen und freigeben, Besatzung und Stärke, DIVERA-24/7-Anbindung, Lagemeldungen, Jahresstatistik, Jahresbericht | Einsatzleiter, Wehrführung |
| [Kalender & Termine](Kalender-und-Termine.md) | Übungen, Dienste und Veranstaltungen mit Zielgruppe, Ort mit Navigation, Kleidung und Rückmeldung, Terminabfragen, Abo für den eigenen Kalender | Terminverwalter |
| [Ausrüstungsverwaltung](Ausrüstungsverwaltung.md) | Geräte, Prüffristen, Ausleihe, Rückrufe und Beladeplan; Geräteinfo per QR-Code auch ohne Login (zuschaltbar) | Gerätewart |
| [Budget & Finanzen](Budget-und-Finanzen.md) | Ausgaben mit Beleg und Genehmigung, Buchungen und Export; Budgets je Kostenstelle und Jahresabschluss abschaltbar | Kassenwart, Wehrführung |
| [Verbandbuch & Vorfälle](Verbandbuch-und-Vorfälle.md) | Verletzungen, Unfälle und Vorfälle nach DGUV 204-021 dokumentieren, mit Unterschrift auf dem Bildschirm, verschlüsselt und mit Löschfrist | Sicherheitsbeauftragter, Wehrführung |
| [Expositionen (Gefahrstoffe)](Expositionen.md) | Gefahrstoff-Expositionen nach Einsatz und Übung erfassen, für die Besatzung aus dem Einsatzbericht, verschlüsselt, 40 Jahre aufbewahrt, Meldeliste für die DGUV-ZED | Expositionsbeauftragter |
| [Gefahrstoffe](Gefahrstoffe.md) | Warntafel lesen: Gefahrnummern des ADR mit Bedeutung, Gefahrenmatrix (AAAA-C-EEEE) zum Antippen, GAMS; auch ohne Netz, im Einsatzbericht bei Gefahrstoff-Einsätzen | – |
| [Führerscheine](Führerscheine.md) | Führerscheinkontrolle per Foto, Klassen und Feuerwehr-Fahrberechtigung mit Fristen, wer welches Fahrzeug fahren darf | Führerscheinprüfer |
| [Unterweisungen](Unterweisungen.md) | Unterweisungen und Einweisungen mit Fristen, Unterschrift auf dem Tablet, Nachweis, Qualifikations-Kürzel | Unterweisungsbeauftragter |
| [Wartungsmanagement](Wartungsmanagement.md) | Prüf- und Wartungsverwaltung für die Geräte der Ausrüstungsverwaltung: Vorlagen mit Intervall und Checkliste, fällige Wartungen, unterschriebene Prüfprotokolle als PDF, Fachfirmen, Prüfer-IDs, Zeit und Kosten | Gerätewart, Prüfer |
| [Atemschutzüberwachung](Atemschutzüberwachung.md) | Trupps im Einsatz mit Uhr, Drücken, Rückzugsdruck und Warnungen (FwDV 7), Registrierung per RFID, G26.3, Unterweisung und Belastungsübung der Geräteträger, Protokoll als PDF und im Einsatzbericht | Atemschutzwart, Überwacher |
| [Fahrzeugverwaltung & Flotte](Fahrzeugverwaltung-und-Flotte.md) | Fahrzeugprofile mit Stammdaten und Ausstattung, Status und Verfügbarkeit, Werkstattzeiten (sperren die Fahrzeugbuchung), Fristen wie HU/SP/UVV mit Dokumentation, Einsätze und Buchungen je Fahrzeug | Fahrzeugwart |
| [Fahrtenbuch](Fahrtenbuch.md) | Fahrten mit Start/Ziel, Kilometerstand und Zweck am Handy, automatisch mit Buchung und Einsatz verknüpft, Tanken und Verbrauch, Auswertung und Export für Steuer und Versicherung | Fahrtenbuchwart |
| [Wasserkarte & Hydranten](Wasserkarte-und-Hydranten.md) | Alle Löschwasserquellen auf der Karte mit Status und Leistung, Mängel melden, Prüffristen, CSV-Import; im Einsatz die nächsten Quellen zur Einsatzstelle | Hydrantenwart |
| [Objektpläne & Brandschutzunterlagen](Objektpläne-und-Brandschutzunterlagen.md) | Feuerwehrpläne, Objektpläne und Brandschutzunterlagen je Objekt mit Versionen; bei Alarm die Pläne der Einsatzstelle per GPS, offline verfügbar | Planverwalter |
| [Personalverwaltung](Personalverwaltung.md) | Eigener Bereich für Personalverwalter (kein Admin nötig): Anschrift, Geburtsdatum, Mobilnummer zuschaltbar mit Selbstpflege, Diensthistorie, die sich selbst schreibt, mit Ereignissen und Nachweisen, anrechenbare Dienstzeit, Ehrungen nach Dienstjahren, Dienstausweis (auch digital), Änderungswünsche der Kameraden, Dienstbeteiligung; Zugriff je Abteilung | Personalverwalter |
| [Schlüsselverwaltung](Schlüsselverwaltung.md) | Schlüssel, Transponder und Karten mit dem, was sie schließen (Ort, Fahrzeug, Objekt), Ausgabe mit unterschriebener Schlüsselquittung, Rückgabefristen, Verlust, QR-Etikett | Schlüsselwart |
| [Anmeldungen & Einverständnisse](Anmeldungen-und-Einverständnisse.md) | Anmeldungen für Fahrten, Zeltlager und Veranstaltungen mit eigenen Feldern (Allergien, Schwimmer, Notfallnummer, Fotoerlaubnis …) und Einverständniserklärung, Unterschrift am Bildschirm – bei Kindern durch die Eltern im Eltern-Bereich –, Betreuer mit eigener Namensliste, Teilnehmerliste zum Drucken und als PDF per Mail, Infomappe und weitere Dateien; Gesundheitsangaben verschlüsselt und nach der Veranstaltung gelöscht | Organisator |
| [Aufgaben](Aufgaben.md) | Aufgaben mit Zuständigen und Fälligkeitsdatum verteilen, optional zu einer Veranstaltung (Termin oder Anmeldung), mit Glocke, Push und Mail, Erinnerung vor und nach der Frist und „Erledigt“ je Person mit Notiz – Mail an Ersteller und Vorstand bzw. Jugendwart; „Meine Aufgaben“ auf der Startseite | Aufgabenverteiler |
| [Warnungen](Warnungen.md) | Amtliche Warnungen für euer Gebiet: NINA (MoWaS, KATWARN, Polizei, Hochwasser …) für den Landkreis, Unwetter vom DWD ab Stufe 3 und der Messwert einer Radioaktivitäts-Messstelle über eurer Schwelle – als Kachel unter den Mitteilungen, Feld für den Wachen-Monitor, Glocke und Push für alle (abschaltbar), Mail ab Stufe 4 | – |

Jedes Modul ist nach der Installation **ausgeschaltet**. Ein Admin schaltet es unter Admin → Module ein (einzeln oder mit einer **Vorlage nach Wehrgröße**) und gibt es einzelnen Kameraden oder allen frei; die Rollen vergibt er dort ebenfalls. Admins dürfen in jedem Modul alles. Die Details stehen auf der Seite des Moduls, die Einrichtung unter [Installation](Installation.md).

## Weitere Infos

- [Über openwehr](Über-openwehr.md) – Technik, Lizenz, Ideen

[Releases](https://github.com/roberteinsle/openwehr/releases) · [www.openwehr.de](https://www.openwehr.de)
