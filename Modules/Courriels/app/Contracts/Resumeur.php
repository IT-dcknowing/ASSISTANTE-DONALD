<?php

namespace Modules\Courriels\Contracts;

use Modules\Courriels\Exceptions\MoteurInjoignable;

/**
 * Lit les courriels pour Donalde : classement, résumé, synthèse. Le contenu d'un
 * courriel est une donnée externe : ce lecteur n'a accès à aucun outil de
 * l'application et ne renvoie que des données, revérifiées avant tout usage.
 */
interface Resumeur
{
    public function estDisponible(): bool;

    /**
     * Analyse d'un message en un seul appel : résumé, classement, demande,
     * échéance, signal et propositions. Null si la réponse est inexploitable.
     *
     * @param  array{expediteur: string, adresse: string, repondre_a: ?string, destinataires: string, sujet: string, recu_le: string, corps: string, automatique: bool, pieces: list<string>}  $courriel
     * @param  list<string>  $reperes  ce que l'application sait de l'expéditeur
     * @return ?array<string, mixed>
     *
     * @throws MoteurInjoignable
     */
    public function analyser(array $courriel, array $reperes = []): ?array;

    /**
     * Compte rendu détaillé d'un message, ou réponse à une question sur son
     * contenu ; null si indisponible.
     */
    public function detailler(string $expediteur, string $sujet, string $corps, ?string $question = null): ?string;

    /**
     * Synthèse des échanges avec un expéditeur, ou null si indisponible.
     *
     * @param  list<array{date: string, sujet: string, texte: string}>  $messages
     */
    public function synthetiser(string $expediteur, array $messages): ?string;
}
