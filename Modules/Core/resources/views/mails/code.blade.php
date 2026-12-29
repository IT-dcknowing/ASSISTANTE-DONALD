<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 1.6; color: #111;">
    <p>{{ $essai ? 'Voici le code d’essai demandé dans Donalde :' : 'Voici votre code pour entrer dans Donalde :' }}</p>
    <p style="font-size: 30px; font-weight: bold; letter-spacing: 6px; background: #FFD700; display: inline-block; padding: 10px 18px; border-radius: 10px;">{{ $code }}</p>
    <p>Il sert une seule fois, pendant {{ $minutes }} minutes. Ne le donnez à personne.</p>
    <p>{{ $essai ? 'Si vous n’avez rien demandé, ignorez ce message.' : 'Si ce n’est pas vous, quelqu’un connaît votre mot de passe : changez-le dans Donalde, page Sécurité.' }}</p>
</body>
</html>
