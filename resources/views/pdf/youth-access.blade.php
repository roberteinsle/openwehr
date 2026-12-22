<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Zugangsblatt – {{ $shortName }}</title>
    <style>
        @page { margin: 0.7cm 1.4cm 0.6cm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; line-height: 1.12; color: #1f2937; }
        .sheet { page-break-after: always; }
        .sheet.last { page-break-after: auto; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0; }
        .head td { vertical-align: middle; height: 1.5cm; }
        .logo { max-height: 1.5cm; max-width: 4.2cm; }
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
        .app .step td { padding: 1pt 0; vertical-align: middle; }
        .app .icon { width: 21pt; }
        .app .icon img { width: 15pt; height: 15pt; }
        .app .note { margin: 0; padding: 0 10pt 6pt; }
        .back { font-size: 9.5pt; line-height: 1.2; }
        .back h1 { font-size: 20pt; margin: 14pt 0 8pt; }
        .back h2 { font-size: 13pt; margin: 0 0 5pt; }
        .back .lead { font-size: 10.5pt; margin: 0 0 12pt; }
        .back .box { padding: 12pt 14pt; vertical-align: middle; }
        .back .contact { font-size: 11pt; line-height: 1.35; }
        .back .long { font-size: 8.5pt; }
        .back .wa { width: 4.4cm; padding-left: 0; text-align: center; border-left: 0; }
        .back .wa img { width: 3.8cm; height: 3.8cm; }
        .back .tips { margin: 13pt 0 0; background: #f3f4f6; padding: 10pt 14pt; }
        .back li { margin-bottom: 4pt; }
        .foot { margin: 5pt 0 0; font-size: 7pt; color: #4b5563; }
    </style>
</head>
<body>
@foreach($sheets as $sheet)
    <div class="sheet {{ $loop->last && ! $support ? 'last' : '' }}">
        <table class="head">
            <tr>
                <td style="width: 27%">@if($orgLogo)<img class="logo" src="{{ $orgLogo }}" alt="">@endif</td>
                <td class="org">{{ $org }}</td>
                <td style="width: 27%; text-align: right"><img style="height: 1.1cm" src="{{ $appLogo }}" alt=""><br><span class="brand">openwehr</span></td>
            </tr>
        </table>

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
    @if($support)
        <div class="sheet back {{ $loop->last ? 'last' : '' }}">
            <table class="head">
                <tr>
                    <td style="width: 27%">@if($orgLogo)<img class="logo" src="{{ $orgLogo }}" alt="">@endif</td>
                    <td class="org">{{ $org }}</td>
                    <td style="width: 27%; text-align: right"><img style="height: 1.1cm" src="{{ $appLogo }}" alt=""><br><span class="brand">openwehr</span></td>
                </tr>
            </table>

            <h1>Hilfe und Support für Eltern</h1>
            <p class="lead">{{ $support['note'] ?: \App\Support\SupportContact::DEFAULT_NOTE }}</p>

            <table>
                <tr>
                    <td class="box contact" @if($whatsappQr) style="border-right: 0" @endif>
                        <h2>So erreicht ihr uns</h2>
                        @if($support['name'])<b>{{ $support['name'] }}</b><br>@endif
                        @if($support['phone'])Telefon: {{ $support['phone'] }}<br>@endif
                        @if($support['whatsapp'])WhatsApp: {{ $support['whatsapp'] }}<br>@endif
                        @foreach(array_filter([$support['email'], $support['email_2']]) as $email)
                            <span class="{{ mb_strlen($email) > 36 ? 'long' : '' }}">E-Mail: {{ $email }}</span><br>
                        @endforeach
                    </td>
                    @if($whatsappQr)
                        <td class="box wa"><img src="{{ $whatsappQr }}" alt=""><br><b>WhatsApp</b><br>Scannen und schreiben</td>
                    @endif
                </tr>
            </table>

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
