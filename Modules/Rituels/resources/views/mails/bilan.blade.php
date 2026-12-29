<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $bilan->titre() }}</title></head>
<body style="margin:0;background:#FEF9E7;font-family:'Plus Jakarta Sans',Helvetica,Arial,sans-serif;color:#000">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border:1px solid #E0E0E0;border-radius:20px;overflow:hidden">
    <tr><td style="background:#FFD700;border-bottom:4px solid #000;padding:22px 24px">
        <span style="display:block;font-size:11px;letter-spacing:.14em;text-transform:uppercase;font-weight:700">DC-KNOWING</span>
        <span style="display:block;font-size:24px;font-weight:800;margin-top:6px">{{ $bilan->titre() }}</span>
    </td></tr>
    <tr><td style="padding:24px">
        <p style="font-size:15px;line-height:1.6;margin:0 0 14px">{{ \Modules\Rituels\Services\BilanDuMois::phrase($c) }}</p>
        @if($c['synthese'])<p style="font-size:15px;line-height:1.6;margin:0 0 14px;white-space:pre-line">{{ $c['synthese'] }}</p>@endif
        @if(($retards = array_filter($c['taches_ouvertes'], fn ($t) => $t['retard'])) !== [])
            <h2 style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;margin:20px 0 8px">Tâches en retard</h2>
            <ul style="margin:0;padding-left:18px;font-size:14px;line-height:1.7">
                @foreach(array_slice($retards, 0, 5) as $t)<li>{{ $t['titre'] }}, prévue le {{ \Illuminate\Support\Carbon::parse($t['le'])->translatedFormat('j F') }}</li>@endforeach
            </ul>
        @endif
        @if($c['non_traites'] !== [])
            <h2 style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;margin:20px 0 8px">Mails à traiter en premier</h2>
            <ul style="margin:0;padding-left:18px;font-size:14px;line-height:1.7">
                @foreach(array_slice($c['non_traites'], 0, 5) as $m)<li><b>{{ $m['expediteur'] }}</b> : {{ $m['action'] ?: $m['sujet'] }}@if($m['echeance']), échéance le {{ \Illuminate\Support\Carbon::parse($m['echeance'])->translatedFormat('j F') }}@endif</li>@endforeach
            </ul>
        @endif
        <p style="font-size:14px;margin:18px 0 0;color:#525252">Le détail et le planning proposé sont dans le PDF joint.</p>
        <p style="margin:22px 0 0"><a href="{{ route('bilans.index', ['mois' => $bilan->mois]) }}" style="display:inline-block;background:#000;color:#FFD700;font-weight:700;text-decoration:none;padding:12px 22px;border-radius:12px">Ouvrir le bilan</a></p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
