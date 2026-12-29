{{-- Aperçu d'un document (ApercuDocument) : page isolée, sans programme ni ressource extérieure. $corps est déjà échappé. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $nom }}</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#ECECEC;color:#1A1A1A;font:15px/1.55 Calibri,Carlito,"Segoe UI",system-ui,sans-serif;overflow-wrap:anywhere}
.note{margin:0;padding:9px 16px;background:#FEF9E7;border-bottom:1px solid #EAD98F;font-size:13px;color:#5C4300}
main.feuille{max-width:820px;margin:16px auto;padding:clamp(20px,7vw,72px);background:#FFF;box-shadow:0 1px 6px rgba(0,0,0,.15)}
main.texte{background:#FFF;min-height:100vh;padding:16px}
main.classeur{background:#FFF;min-height:100vh}
main.diapositives{max-width:900px;margin:0 auto;padding:16px;display:grid;gap:16px}
.diapositive{background:#FFF;padding:28px 32px;box-shadow:0 1px 6px rgba(0,0,0,.15);min-height:220px}
.diapositive small{color:#6B6B6B}
.diapo{position:relative;container-type:inline-size;overflow:hidden;background:#FFF;box-shadow:0 1px 6px rgba(0,0,0,.2);line-height:1.2}
.diapo .f{position:absolute;display:flex;flex-direction:column;overflow-wrap:break-word}.diapo .f>*{flex:none}
.diapo p{margin:0;white-space:pre-wrap}.diapo img{position:absolute;max-width:none}.diapo .cadre{position:absolute;overflow:hidden}
.diapo table{width:100%;height:100%;table-layout:fixed}.diapo td{overflow:hidden}.diapo .manque{position:absolute;display:grid;place-items:center;text-align:center;color:#6B6B6B;background:rgba(0,0,0,.05);font-size:1.6cqw}
h1,h2,h3,h4{line-height:1.25;margin:1.1em 0 .4em}h1{font-size:1.75em}h2{font-size:1.35em}h3{font-size:1.15em}h4{font-size:1em}
main>:first-child,.diapositive h2{margin-top:0}
p{margin:0 0 .6em}p.saut{height:.6em;margin:0}.item{position:relative;margin-bottom:.25em}.puce{display:inline-block;min-width:18px;margin-left:-18px;padding-right:6px}
img{max-width:100%;height:auto;vertical-align:middle}a{color:#1F5FBF}
.page{display:block;border-top:1px dashed #C9C9C9;margin:24px 0}.absente,.vide{display:inline-block;padding:8px 12px;color:#6B6B6B;font-size:13px;background:#F5F5F5}
pre{margin:0;white-space:pre-wrap;font:13px/1.55 ui-monospace,Consolas,monospace}
.defile{overflow-x:auto;margin:0 0 1em}
table{border-collapse:collapse}td{border:1px solid #CFCFCF;padding:5px 9px;vertical-align:top}td p:last-child{margin:0}
main.feuille table{width:100%}
nav{position:sticky;top:0;z-index:3;display:flex;gap:6px;overflow-x:auto;padding:8px 12px;background:#F5F5F5;border-bottom:1px solid #DDD}
nav a{flex:none;padding:5px 12px;border-radius:8px;background:#FFF;border:1px solid #DDD;color:#1A1A1A;text-decoration:none;font-size:13px;font-weight:600}
.classeur section{scroll-margin-top:48px}.classeur h2{font-size:15px;margin:14px 12px 8px}
.grille{font-size:13px;line-height:1.35}.grille th{background:#F2F2F2;border:1px solid #D9D9D9;color:#6B6B6B;font-weight:500;font-size:11.5px;padding:3px 7px;text-align:center;white-space:nowrap}
.grille tbody th{position:sticky;left:0}.grille td{max-width:420px;padding:4px 8px;white-space:pre-line;border-color:#E3E3E3}.grille .n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}.grille .entete td{font-weight:700;background:#FAF8F1}
</style>
</head>
<body>
@if($note)<p class="note">{{ $note }}</p>@endif
<main class="{{ $classe }}">{!! $corps !!}</main>
</body>
</html>
