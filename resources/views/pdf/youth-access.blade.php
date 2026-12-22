<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Zugangsblatt – {{ $shortName }}</title>
    @include('pdf.access.styles')
</head>
<body>
@foreach($sheets as $sheet)
    <div class="sheet {{ $loop->last && ! $support ? 'last' : '' }}">
        @include('pdf.access.head')

        <h1>Zugang für {{ $sheet['child']->name }}</h1>
        <p>Wir organisieren unsere Dienste mit openwehr. Das läuft im Browser auf jedem Handy, kostet nichts und braucht kein Passwort: Zum Anmelden kommt ein Link per E-Mail, danach bleibt das Handy angemeldet.</p>

        <table class="steps">
            <tr>
                <td><b>1. Scannen</b><br>Den passenden QR-Code mit der Handy-Kamera scannen und den Link öffnen.</td>
                <td><b>2. Eintragen</b><br>Die eigene E-Mail-Adresse zweimal eintippen und „Link anfordern“ tippen.</td>
                <td><b>3. Bestätigen</b><br>Die E-Mail öffnen und auf „Bestätigen und anmelden“ tippen. Fertig!</td>
            </tr>
        </table>

        <table>
            <tr>
                <td class="box">
                    <h2>Für dich</h2>
                    <p class="for">Mit deiner eigenen E-Mail-Adresse und wenn deine Eltern einverstanden sind.</p>
                    <div class="qr"><img src="{{ $sheet['childQr'] }}" alt=""></div>
                    @if($sheet['childCan']->isNotEmpty())
                        <h3>Das kannst du damit:</h3>
                        <ul>@foreach($sheet['childCan'] as $text)<li>{{ $text }}</li>@endforeach</ul>
                    @endif
                </td>
                <td class="gap"></td>
                <td class="box">
                    <h2>Für Eltern</h2>
                    <p class="for">Für Mütter, Väter und andere Erziehungsberechtigte, jeder mit eigener Adresse.</p>
                    <div class="qr"><img src="{{ $sheet['parentQr'] }}" alt=""></div>
                    @if($sheet['parentCan']->isNotEmpty())
                        <h3>Das könnt ihr damit:</h3>
                        <ul>@foreach($sheet['parentCan'] as $text)<li>{{ $text }}</li>@endforeach</ul>
                    @endif
                </td>
            </tr>
        </table>

        <p class="which"><b>Welcher Code?</b> Hat das Kind keine E-Mail-Adresse oder soll es keinen eigenen Zugang bekommen, reicht der Code für Eltern. Sonst scannt jeder seinen Code. Eltern von Geschwistern scannen jedes Blatt und nehmen immer dieselbe Adresse.</p>
        <p><b>Keine E-Mail bekommen?</b> Im Spam-Ordner nachsehen. Adresse falsch? Einfach noch einmal scannen.@if($support) <b>Etwas klappt nicht?</b> Hilfe steht auf Seite 2.@endif</p>
        <div class="app">
            @include('pdf.access.guides')
            <p class="note"><b>Push gibt es im Zugang des Kindes.</b> Eltern legen openwehr genauso auf den Startbildschirm und bekommen Neues per E-Mail.</p>
        </div>

        <p class="foot">Die QR-Codes gehören nur zu {{ $sheet['child']->name }} und gelten bis {{ $sheet['until'] }}. Bitte nicht weitergeben und nicht fotografiert teilen. Ist das Blatt weg, sagt uns Bescheid, dann sperren wir es. Später anmelden: {{ $loginUrl }}</p>
    </div>
    @if($support)
        <div class="sheet back {{ $loop->last ? 'last' : '' }}">
            @include('pdf.access.head')

            <h1>Hilfe und Support für Eltern</h1>
            <p class="lead">{{ $support['note'] ?: \App\Support\SupportContact::DEFAULT_NOTE }}</p>

            @include('pdf.access.contact', ['heading' => 'So erreicht ihr uns'])

            <div class="tips">
                <h2>Das hilft uns, den Fehler schnell zu finden</h2>
                <ul>
                    <li>Was wolltet ihr tun und was ist stattdessen passiert?</li>
                    <li>Ein Screenshot der Seite oder der Fehlermeldung</li>
                    <li>iPhone oder Android, und ob ihr openwehr im Browser oder über das Symbol auf dem Startbildschirm geöffnet habt</li>
                    <li>Bitte schickt keine Gesundheitsangaben und keine Anmelde-Links oder Codes mit.</li>
                </ul>
            </div>

            <div class="tips">
                <h2>Das könnt ihr zuerst selbst probieren</h2>
                <ul>
                    <li><b>Keine E-Mail bekommen:</b> Im Spam-Ordner nachsehen. War die Adresse falsch, den QR-Code auf Seite 1 noch einmal scannen und neu eintragen.</li>
                    <li><b>Der Link gilt nicht mehr:</b> Jeder Link geht nur einmal und nur für kurze Zeit. Wart ihr schon einmal angemeldet, fordert auf {{ $loginUrl }} mit eurer E-Mail-Adresse einen neuen an. Sonst den QR-Code noch einmal scannen.</li>
                    <li><b>Das iPhone fragt nach dem Hinzufügen zum Home-Bildschirm wieder nach der Anmeldung:</b> Das ist normal. E-Mail-Adresse eingeben und den 6-stelligen Code aus der Mail eintippen.</li>
                    <li><b>Keine Push-Nachrichten:</b> Die gibt es nur im Zugang des Kindes. Eltern bekommen Neues per E-Mail.</li>
                </ul>
            </div>

            <p class="foot">Seite 2 zum Zugangsblatt von {{ $sheet['child']->name }}</p>
        </div>
    @endif
@endforeach
</body>
</html>
