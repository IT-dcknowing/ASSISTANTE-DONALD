<?php

namespace Modules\Courriels\Contracts;

use Modules\Courriels\Exceptions\MoteurInjoignable;
use Modules\Courriels\Support\DocumentJoint;

/**
 * Lit les courriels pour Donalde : classement, résumé, synthèse. Le contenu d'un
 * courriel est une donnée externe : ce lecteur n'a accès à aucun outil de
 * l'application et ne renvoie que des données, revérifiées avant tout usage.
 */
interface Resumeur
{
    public function estDisponible(): bool;

    /**
     * Analyse d'un message et de ses documents en un seul appel : résumé,
     * explication, classement, demande, échéance, signal, propositions. Null si
     * la réponse est inexploitable. Un document que le lecteur n'a pas pu
     * recevoir en ressort avec un « probleme ».
     *
     * @param  array{expediteur: string, adresse: string, repondre_a: ?string, destinataires: string, sujet: string, recu_le: string, corps: string, automatique: bool, pieces: list<string>}  $courriel
     * @param  list<string>  $reperes  ce que l'application sait de l'expéditeur
     * @param  list<DocumentJoint>  $documents
     * @return ?array<string, mixed>
     *
     * @throws MoteurInjoignable
     */
    public function analyser(array $courriel, array $reperes = [], array $documents = []): ?array;

    /**
     * Compte rendu détaillé d'un message, ou réponse à une question sur son
     * contenu et celui de ses documents ; null si indisponible.
     *
     * @param  list<DocumentJoint>  $documents
     */
    public function detailler(string $expediteur, string $sujet, string $corps, ?string $question = null, array $documents = []): ?string;

    /**
     * Synthèse des échanges avec un expéditeur, ou null si indisponible.
     *
     * @param  list<array{date: string, sujet: string, texte: string}>  $messages
     */
    public function synthetiser(string $expediteur, array $messages): ?string;

    /**
     * Lecture groupée d'anciens messages en un seul appel : de quoi les classer et
     * retrouver ce qui attend, sans les expliquer un par un. Null si la réponse est
     * inexploitable ; un message absent du résultat n'a pas été lu.
     *
     * @param  array<int, array{expediteur: string, adresse: string, repondre_a: ?string, destinataires: string, sujet: string, recu_le: string, corps: string, automatique: bool, pieces: list<string>, reperes: list<string>}>  $courriels  par numéro
     * @return ?array<int, array<string, mixed>> par numéro
     *
     * @throws MoteurInjoignable
     */
    public function lireEnsemble(array $courriels): ?array;

    /**
     * Un seul résumé pour tous les anciens messages : ce qui s'est passé et ce qui a été fait.
     *
     * @param  list<array{date: string, expediteur: string, sujet: string, resume: string, suivi: string}>  $messages
     * @return ?array{synthese: string, fait: list<string>} null si indisponible
     */
    public function resumerEnsemble(string $periode, array $messages): ?array;
}
