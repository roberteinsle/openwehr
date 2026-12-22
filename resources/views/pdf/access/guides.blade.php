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
