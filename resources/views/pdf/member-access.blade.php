<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Zugangsblatt – {{ $shortName }}</title>
    @include('pdf.access.styles')
    <style>
        .member { font-size: 9pt; line-height: 1.18; }
        .member h1 { font-size: 18pt; margin: 8pt 0 5pt; }
        .member h2 { font-size: 13pt; margin: 0 0 5pt; }
        .member h3 { font-size: 10pt; margin: 0 0 4pt; }
        .member .steps { margin: 8pt 0 10pt; }
        .member .steps td { padding: 6pt 10pt; }
        .member .box { padding: 9pt 12pt; vertical-align: middle; }
        .member .code { width: 5.6cm; border-right: 0; text-align: center; }
        .member .code img { width: 5cm; height: 5cm; }
        .member .can { border-left: 0; }
        .member .can li { margin-bottom: 2pt; }
        .member .which { margin: 9pt 0 4pt; }
        .member .app { margin: 9pt 0 0; }
        .member .app .step td { padding: 2pt 0; }
        .member .foot { margin: 8pt 0 0; font-size: 8pt; }
    </style>
</head>
<body>
@foreach($sheets as $sheet)
    <div class="sheet member {{ $loop->last && ! $support ? 'last' : '' }}">
        @include('pdf.access.head')

        <h1>Zugang für {{ $sheet['member']->name }}</h1>
        <p>Wir organisieren unsere Feuerwehr mit openwehr. Das läuft im Browser auf jedem Handy und Computer, kostet dich nichts und braucht kein Passwort: Zum Anmelden kommt ein Link per E-Mail, danach bleibt dein Handy angemeldet.</p>

        <table class="steps">
            <tr>
                <td><b>1. Scannen</b><br>Den QR-Code mit der Handy-Kamera scannen und den Link öffnen.</td>
                <td><b>2. Link anfordern</b><br>Deine E-Mail-Adresse eintippen. Kennen wir sie schon, reicht ein Tipp auf „Link schicken“.</td>
                <td><b>3. Bestätigen</b><br>Die E-Mail öffnen und auf „Bestätigen und anmelden“ tippen. Fertig!</td>
            </tr>
        </table>

        <table>
            <tr>
                <td class="box code"><img src="{{ $sheet['qr'] }}" alt=""></td>
                <td class="box can">
                    <h2>Dein persönlicher QR-Code</h2>
                    @if($sheet['can']->isNotEmpty())
                        <h3>Das kannst du mit openwehr:</h3>
                        <ul>@foreach($sheet['can'] as $text)<li>{{ $text }}</li>@endforeach</ul>
                    @endif
                </td>
            </tr>
        </table>

        <p class="which"><b>Keine E-Mail bekommen?</b> Im Spam-Ordner nachsehen. Adresse vertippt? Einfach noch einmal scannen.@if($support) <b>Etwas klappt nicht?</b> Hilfe steht auf Seite 2.@endif</p>
        <div class="app">
            @include('pdf.access.guides')
            <p class="note"><b>Push lohnt sich:</b> Neue Termine und Mitteilungen kommen dann direkt aufs Handy.</p>
        </div>

        <p class="foot">Der QR-Code gehört nur zu {{ $sheet['member']->name }} und gilt bis {{ $sheet['until'] }}. Bitte nicht weitergeben und nicht fotografiert teilen. Ist das Blatt weg, sag uns Bescheid, dann sperren wir es. Später anmelden: {{ $loginUrl }}</p>
    </div>
    @if($support)
        <div class="sheet back {{ $loop->last ? 'last' : '' }}">
            @include('pdf.access.head')

            <h1>Hilfe und Support</h1>
            <p class="lead">{{ $support['note'] ?: \App\Support\SupportContact::DEFAULT_NOTE }}</p>

            @include('pdf.access.contact', ['heading' => 'So erreichst du uns'])

            <div class="tips">
                <h2>Das hilft uns, den Fehler schnell zu finden</h2>
                <ul>
                    <li>Was wolltest du tun und was ist stattdessen passiert?</li>
                    <li>Ein Screenshot der Seite oder der Fehlermeldung</li>
                    <li>iPhone oder Android, und ob du openwehr im Browser oder über das Symbol auf dem Startbildschirm geöffnet hast</li>
                    <li>Bitte schick keine Gesundheitsangaben und keine Anmelde-Links oder Codes mit.</li>
                </ul>
            </div>

            <div class="tips">
                <h2>Das kannst du zuerst selbst probieren</h2>
                <ul>
                    <li><b>Keine E-Mail bekommen:</b> Im Spam-Ordner nachsehen. War die Adresse falsch, den QR-Code auf Seite 1 noch einmal scannen und neu eintragen.</li>
                    <li><b>Der Link gilt nicht mehr:</b> Jeder Link geht nur einmal und nur für kurze Zeit. Warst du schon einmal angemeldet, fordere auf {{ $loginUrl }} mit deiner E-Mail-Adresse einen neuen an. Sonst den QR-Code noch einmal scannen.</li>
                    <li><b>Das iPhone fragt nach dem Hinzufügen zum Home-Bildschirm wieder nach der Anmeldung:</b> Das ist normal. E-Mail-Adresse eingeben und den 6-stelligen Code aus der Mail eintippen.</li>
                    <li><b>Keine Push-Nachrichten:</b> Auf dem iPhone geht das nur über das Symbol auf dem Home-Bildschirm. Einschalten kannst du sie auch später im Profil.</li>
                </ul>
            </div>

            <p class="foot">Seite 2 zum Zugangsblatt von {{ $sheet['member']->name }}</p>
        </div>
    @endif
@endforeach
</body>
</html>
