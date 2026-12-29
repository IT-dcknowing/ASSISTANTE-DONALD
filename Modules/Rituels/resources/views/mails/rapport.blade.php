<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $rapport->titre }}</title></head>
<body style="margin:0;background:#FEF9E7;font-family:'Plus Jakarta Sans',Helvetica,Arial,sans-serif;color:#000">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border:1px solid #E0E0E0;border-radius:20px;overflow:hidden">
    <tr><td style="background:#000;padding:20px 24px">
        <span style="font-family:Georgia,serif;font-style:italic;font-size:28px;color:#FFD700">Donalde</span>
        <span style="display:block;font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:#fff;font-weight:700">Assistante générale · DC-KNOWING</span>
    </td></tr>
    <tr><td style="padding:24px">
        <h1 style="font-size:22px;margin:0 0 8px">{{ $rapport->titre }}</h1>
        @if($rapport->introduction)<p style="font-size:15px;line-height:1.6;margin:0 0 20px;color:#262626">{{ $rapport->introduction }}</p>@endif
        @foreach($rapport->rubriques as $rubrique)
            <h2 style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;margin:20px 0 8px;color:{{ $rubrique['alerte'] ? '#DC2626' : '#000' }}">{{ $rubrique['titre'] }}</h2>
            <ul style="margin:0;padding-left:18px;font-size:14px;line-height:1.7">
                @foreach($rubrique['lignes'] as $ligne)<li>{{ $ligne }}</li>@endforeach
            </ul>
        @endforeach
        <p style="margin:28px 0 0"><a href="{{ $rapport->conversation_id ? route('assistant.index', ['conversation' => $rapport->conversation_id]) : route('rituels.show', $rapport) }}" style="display:inline-block;background:#FFD700;color:#000;font-weight:700;text-decoration:none;padding:12px 22px;border-radius:12px">Ouvrir Donalde</a></p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
