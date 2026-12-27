# Karten einrichten

Kurz gesagt: **Für die Karten musst du nichts einrichten.** Sie kommen von OpenStreetMap, sind kostenlos und brauchen keinen Schlüssel. Du schaltest nur die Module ein, die eine Karte nutzen, und trägst eure Daten ein. Ein Google-Schlüssel ist freiwillig; er ergänzt die Suche nach Adressen.

| Was | ohne Google-Schlüssel | mit Google-Schlüssel |
|-----|-----------------------|----------------------|
| Karten anzeigen | ja | ja, dieselben Karten |
| Punkt setzen durch Tippen auf die Karte | ja | ja |
| Navigation zu einer Adresse öffnen | ja | ja |
| Einsatzort eines DIVERA-Alarms auf dem Wachen-Monitor finden | ja, über OpenStreetMap | ja, über Google |
| Adressvorschläge beim Tippen im Einsatzbericht | nein | ja |
| Punkt aus einer eingetippten Adresse (Einsatzbericht, Objektpläne) | nein, Punkt von Hand setzen | ja |

## Schritt 1: Bundesland einstellen

Wähle unter Admin → **Einstellungen** euer **Bundesland** und speichere. Danach sucht openwehr Adressen in Deutschland oder, bei einem österreichischen Bundesland, in Österreich. Ohne Auswahl gilt Schleswig-Holstein, also Deutschland.

## Schritt 2: Module mit Karte einschalten

Unter Admin → **Module** einschalten, was ihr braucht, und den Zugang vergeben:

- **Wasserkarte & Hydranten:** Hydranten und andere Löschwasserquellen. Rolle zum Pflegen: Hydrantenwart.
- **Objektpläne & Brandschutzunterlagen:** Objekte mit Feuerwehrplänen, Einsatz- und Alarmplänen. Rolle zum Pflegen: Planverwalter.
- **Einsatzbericht:** Einsatzstelle auf der Karte, mit den nächsten Wasserquellen und passenden Objekten.

Die Alarmkarte auf dem Wachen-Monitor gehört zum Kern und wird mit dem [DIVERA-Webhook](Admin-Bereich.md#divera-webhook) eingerichtet. Den Schalter „Adresse ohne Koordinaten über OpenStreetMap suchen“ lässt du dort an.

## Schritt 3: Hydranten auf die Karte bringen

1. **Wasserkarte** öffnen und mit **+** so weit hineinzoomen, bis euer Ort zu sehen ist. Der Ausschnitt darf höchstens etwa 30 × 20 km groß sein.
2. **„Aus OpenStreetMap übernehmen“** antippen, die Vorschau ansehen und übernehmen.
3. Fehlt etwas, hilft die Liste des Wasserversorgers als CSV (**Prüfungen & Import**), oder du legst eine Quelle mit **„Neue Wasserquelle“** an. Am einfachsten geht das direkt am Hydranten mit **„Mein Standort (GPS) übernehmen“**.
4. Status und Leistung vor Ort prüfen: Die Daten aus OpenStreetMap können fehlen oder veraltet sein.

Alle Einzelheiten stehen unter [Wasserkarte & Hydranten](Wasserkarte-und-Hydranten.md).

## Schritt 4: Objekte und Alarmpläne hinterlegen

1. **Objektpläne** öffnen, **„Neues Objekt“** wählen und Name, Objekttyp und Adresse eintragen.
2. Den **Punkt** auf der Karte antippen oder ziehen. Mit Google-Schlüssel setzt ihn auch der Knopf **„Position aus Adresse“**.
3. Den **Umkreis** festlegen (Standard 150 m). Liegt eine Einsatzstelle darin, schlägt openwehr das Objekt vor.
4. Nach dem Speichern den Plan als **PDF oder Bild** hochladen, zum Beispiel als „Einsatz- / Alarmplan“.

Einsatzbereiche oder andere Flächen lassen sich auf der Karte nicht einzeichnen. Dafür könnt ihr einen fertigen Plan als PDF oder Bild hinterlegen. Alle Einzelheiten stehen unter [Objektpläne & Brandschutzunterlagen](Objektpläne-und-Brandschutzunterlagen.md).

## Schritt 5: Ausprobieren

- **Wachen-Monitor:** Unter Admin → **DIVERA-Webhook** einen **Test-Alarm** mit einer Adresse aus eurem Ort senden. Der Monitor zeigt die Karte mit rotem Punkt.
- **Einsatzbericht:** Einen Bericht als Entwurf anlegen und den Punkt auf die Karte setzen. Darunter erscheinen Wasserquellen im Umkreis von 1,5 km. Den Entwurf danach wieder löschen.

## Freiwillig: Google-Schlüssel für die Adresssuche

Das lohnt sich nur, wenn ihr Adressvorschläge im Einsatzbericht haben möchtet. Vorher solltest du zwei Dinge wissen:

- **Kosten:** Google verlangt ein Konto mit hinterlegter Zahlungsart. Im Monat sind 10.000 Umwandlungen von Adressen in Koordinaten frei. Für ausgewählte Adressvorschläge ist die freie Menge kleiner, rechne vorsichtig mit 1.000 im Monat. Darüber hinaus kostet jede Anfrage Geld. Es gilt immer die [Preisliste von Google](https://developers.google.com/maps/billing-and-pricing/pricing) (hier Stand Dezember 2026).
- **Nutzungsbedingungen:** Für Kunden im Europäischen Wirtschaftsraum schreibt Google vor, dass Koordinaten höchstens 30 Tage gespeichert werden und Adressen von Google nicht zusammen mit einer Karte erscheinen. openwehr speichert die Koordinaten dauerhaft am Einsatz oder Objekt und zeigt sie mit der Adresse auf der Karte. Prüft deshalb die [Bedingungen](https://cloud.google.com/terms/maps-platform/eea/maps-service-terms), bevor ihr einen Schlüssel einsetzt. Ohne Schlüssel betrifft euch das nicht.

So richtest du den Schlüssel ein (die Bezeichnungen bei Google können sich ändern):

1. In der [Google Cloud Console](https://console.cloud.google.com/) anmelden, ein **Projekt** anlegen und ein **Rechnungskonto** damit verknüpfen.
2. In der Bibliothek der APIs zwei Dienste aktivieren: **Geocoding API** und **Places API (New)**. Die ältere „Places API“ ohne „(New)“ reicht nicht.
3. Unter **Google Maps Platform → Schlüssel und Anmeldedaten** einen **API-Schlüssel** erstellen.
4. Den Schlüssel **einschränken:** bei den APIs nur die beiden Dienste auswählen und als Anwendungseinschränkung **IP-Adressen** mit der öffentlichen Adresse eures Servers eintragen (IPv4 und, falls vorhanden, IPv6). Nicht „Websites“ wählen: Die Anfragen kommen vom Server, nicht aus dem Browser.
5. Auf der Seite **Kontingente** die Limits beider Dienste niedrig setzen, wo möglich pro Tag, zum Beispiel 300 Anfragen am Tag für die Geocoding API. Ein **Budget** mit Benachrichtigung ist zusätzlich sinnvoll, stoppt die Anfragen aber nicht.
6. In openwehr unter Admin → Einstellungen → **Dienste** den Schlüssel einfügen, **„Dienste speichern“** und dann **„Google Maps testen“** antippen. Der Test prüft nur die Geocoding API.
7. Die Vorschläge prüfst du im Einsatzbericht: Im Adressfeld mindestens drei Zeichen eintippen, dann erscheinen Adressen mit dem Hinweis „Vorschläge von Google“.

Der Schlüssel wird verschlüsselt gespeichert und nie an den Browser geschickt. Zum Abschalten gibt es an derselben Stelle **„Gespeicherten Schlüssel entfernen“**.

### Tageslimit in openwehr

Damit keine unerwarteten Kosten entstehen, begrenzt openwehr die Anfragen an Google selbst. Pro Tag sind es höchstens:

| Anfrage | Limit pro Tag |
|---|---|
| Adresse in Koordinaten umwandeln | 300 |
| Adressvorschläge beim Tippen | 300 |
| Ausgewählter Vorschlag | 100 |

- Ein einzelner Kamerad kann höchstens die **Hälfte** davon verbrauchen. Alarme zählen nur für die ganze Wehr.
- Ist das Limit erreicht, geht alles ohne Google weiter: Die Adresse tippt ihr selbst ein und setzt den Punkt auf der Karte. Alarme sucht openwehr über OpenStreetMap, wenn das eingeschaltet ist.
- Ist das Limit der ganzen Wehr erreicht, steht das unter Admin → **Analyse** bei den Fehlern, und die Admins bekommen eine Mitteilung. Um Mitternacht beginnt die Zählung neu.
- Der Knopf „Google Maps testen“ zählt nicht mit.

Andere Werte setzt der Betreiber mit den Umgebungsvariablen unter [Konfiguration](Konfiguration.md). Der Wert 0 schaltet die jeweilige Anfrage ab. Die Kontingente bei Google (Schritt 5) bleiben als zweite Sicherung sinnvoll, weil nur sie auch bei einem gestohlenen Schlüssel greifen.

## Wenn etwas nicht klappt

- **Die Karte bleibt grau:** Das Gerät erreicht `tile.openstreetmap.org` nicht. Oft blockiert ein Werbeblocker oder die Firewall im Gerätehaus die Adresse.
- **Der Alarm erscheint ohne Karte:** Die Adresse wurde nicht gefunden. Prüfe Schreibweise und Ort, das Bundesland (Schritt 1) und den Schalter für die Suche über OpenStreetMap.
- **„Google lehnt den Schlüssel ab“:** Meist fehlt die Geocoding API, das Rechnungskonto oder die richtige IP-Adresse in der Einschränkung. Die Meldung von Google steht dahinter.
- **Der Test klappt, aber es kommen keine Vorschläge:** Die Places API (New) ist nicht aktiviert oder beim Schlüssel nicht ausgewählt. Die genaue Meldung steht unter Admin → Analyse bei den Fehlern.

## Datenschutz

Die Kartenbilder lädt der Browser direkt bei OpenStreetMap; dabei wird die IP-Adresse des Geräts übertragen. Bei der Adresssuche schickt der Server die Adresse an OpenStreetMap (Alarm ohne Koordinaten) oder, mit Schlüssel, an Google. Nehmt das in eure Datenschutzhinweise auf.
