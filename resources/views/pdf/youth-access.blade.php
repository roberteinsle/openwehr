<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Zugangsblatt – {{ $shortName }}</title>
    <style>
        @page { margin: 0.8cm 1.4cm 0.7cm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; line-height: 1.12; color: #1f2937; }
        .sheet { page-break-after: always; }
        .sheet.last { page-break-after: auto; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0; }
        .head td { vertical-align: middle; height: 1.8cm; }
        .logo { max-height: 1.8cm; max-width: 4.2cm; }
        .org { text-align: center; font-size: 12pt; font-weight: bold; color: #1b2645; }
        .brand { font-size: 9pt; font-weight: bold; color: #1b2645; }
        h1 { font-size: 16pt; line-height: 1.1; margin: 4pt 0 3pt; color: #1b2645; }
        p { margin: 0 0 4pt; }
        .steps { margin: 5pt 0 7pt; background: #f3f4f6; }
        .steps td { width: 33.3%; padding: 5pt 8pt; }
        .steps b { color: #c1121f; }
        .box { border: 1.2pt solid #1b2645; padding: 6pt 10pt; }
        .gap { width: 0.5cm; }
        h2 { font-size: 12pt; margin: 0 0 1pt; color: #1b2645; }
        .for { color: #4b5563; margin: 0 0 7pt; height: 21pt; }
        .qr { text-align: center; margin: 0 0 5pt; }
        .qr img { width: 4.2cm; height: 4.2cm; }
        h3 { font-size: 9pt; margin: 0 0 2pt; }
        ul { margin: 0; padding-left: 12pt; }
        li { margin-bottom: 1pt; }
        .which { margin: 6pt 0 0; }
        .app { margin: 6pt 0 0; background: #f3f4f6; }
        .app .pad { padding: 6pt 10pt; width: 50%; }
        .app h2 { padding: 6pt 10pt 0; }
        .app .step td { padding: 2pt 0; vertical-align: middle; }
        .app .icon { width: 21pt; }
        .app .icon img { width: 15pt; height: 15pt; }
        .app .note { margin: 0; padding: 0 10pt 6pt; }
        .foot { margin: 5pt 0 0; font-size: 7pt; color: #4b5563; }
    </style>
</head>
<body>
@foreach($sheets as $sheet)
    <div class="sheet {{ $loop->last ? 'last' : '' }}">
        <table class="head">
            <tr>
                <td style="width: 27%">@if($orgLogo)<img class="logo" src="{{ $orgLogo }}" alt="">@endif</td>
                <td class="org">{{ $org }}</td>
                <td style="width: 27%; text-align: right"><img style="height: 1.35cm" src="{{ $appLogo }}" alt=""><br><span class="brand">openwehr</span></td>
            </tr>
        </table>

        <h1>Zugang für {{ $sheet['child']->name }}</h1>
        <p>Wir organisieren unsere Dienste mit openwehr. Das läuft im Browser auf jedem Handy, kostet nichts und braucht kein Passwort: Zum Anmelden kommt ein Link per E-Mail, danach bleibt das Handy angemeldet. Auf diesem Blatt sind zwei QR-Codes, einer für dich und einer für deine Eltern.</p>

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

        <p class="which"><b>Welcher Code?</b> Hat das Kind keine E-Mail-Adresse oder soll es keinen eigenen Zugang bekommen, reicht der Code für Eltern. Möchten beide einen Zugang, scannt jeder seinen Code. Bei Geschwistern scannen Eltern das Blatt jedes Kindes und nehmen immer dieselbe Adresse.</p>
        <p><b>Keine E-Mail bekommen?</b> Im Spam-Ordner nachsehen. War die Adresse falsch, einfach noch einmal scannen und neu eintragen.</p>
        <div class="app">
            <h2>Als App aufs Handy, mit Push-Nachrichten</h2>
            <table>
                <tr>
                    @foreach($guides as $title => $steps)
                        <td class="pad">
                            <h3>{{ $title }}</h3>
                            <table class="step">
                                @foreach($steps as [$icon, $text])
                                    <tr><td class="icon"><img src="{{ $icon }}" alt=""></td><td>{{ $loop->iteration }}. {{ $text }}</td></tr>
                                @endforeach
                            </table>
                        </td>
                    @endforeach
                </tr>
            </table>
            <p class="note"><b>Push gibt es im Zugang des Kindes.</b> Eltern legen openwehr genauso auf den Startbildschirm und bekommen Neues per E-Mail.</p>
        </div>

        <p class="foot">Die QR-Codes gehören nur zu {{ $sheet['child']->name }} und gelten bis {{ $sheet['until'] }}. Bitte nicht weitergeben und nicht fotografiert teilen. Ist das Blatt weg, sagt uns Bescheid, dann sperren wir es. Später anmelden: {{ $loginUrl }}</p>
    </div>
@endforeach
</body>
</html>
