<?php

/*
| Fabrique ce qui se remet à la personne pour installer l'accès dans TaskFlow :
| php Modules/Integrations/taskflow/outils/fabriquer.php DOSSIER_DE_SORTIE
|
| - installer-donalde.php : tout en un script ;
| - code-taskflow/ : les mêmes fichiers, à leur place, pour une pose à la main ;
| - CODE-TASKFLOW.md : leur contenu et l'endroit exact où les mettre.
*/

$racine = dirname(__DIR__);
$sortie = rtrim($argv[1] ?? exit("Indiquez le dossier de sortie.\n"), '/');
$fichiers = ['app/Http/Middleware/AccesDonalde.php', 'app/Http/Controllers/Api/DonaldeController.php', 'routes/donalde.php'];

$bloc = '';
foreach ($fichiers as $f) {
    $bloc .= "    '{$f}' => <<<'FICHIER_DONALDE'\n".rtrim(file_get_contents("{$racine}/{$f}"))."\n\nFICHIER_DONALDE,\n";
}
@mkdir($sortie, 0755, true);
$modele = explode('// {{FICHIERS}}', file_get_contents(__DIR__.'/modele-installer.php'));
if (count($modele) !== 2) {
    exit("Emplacement des fichiers introuvable dans modele-installer.php\n");
}
file_put_contents("{$sortie}/installer-donalde.php", rtrim($modele[0], ' ').$bloc.ltrim($modele[1], "\n"));

$contenus = '';
foreach ([...$fichiers, 'config/donalde.php'] as $n => $f) {
    @mkdir(dirname("{$sortie}/code-taskflow/{$f}"), 0755, true);
    copy("{$racine}/{$f}", "{$sortie}/code-taskflow/{$f}");
    $contenus .= '### Fichier '.($n + 1)." : `{$f}`\n\n```php\n".rtrim(file_get_contents("{$racine}/{$f}"))."\n```\n\n";
}
file_put_contents("{$sortie}/CODE-TASKFLOW.md", str_replace('{{FICHIERS}}', rtrim($contenus), file_get_contents(__DIR__.'/modele-code.md')));
