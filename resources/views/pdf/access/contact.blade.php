<table>
    <tr>
        <td class="box contact" @if($whatsappQr) style="border-right: 0" @endif>
            <h2>{{ $heading }}</h2>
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
