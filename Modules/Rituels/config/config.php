<?php

return [
    'name' => 'Rituels',

    /*
    | Canaux d'envoi des rituels. « database » alimente la cloche de l'application,
    | d'où ils partent sur le téléphone (Core, service Alertes). « mail » les envoie
    | en plus par courriel.
    | « whatsapp » envoie au propriétaire depuis le numéro API de Donalde (module
    | Integrations) : texte libre dans les 24 h suivant son dernier message, sinon
    | modèle approuvé par Meta (WHATSAPP_TEMPLATE_RITUEL).
    */
    'canaux' => array_filter(explode(',', (string) env('DONALDE_CANAUX_RITUELS', 'database'))),
];
