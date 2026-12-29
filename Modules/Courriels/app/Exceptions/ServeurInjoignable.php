<?php

namespace Modules\Courriels\Exceptions;

use RuntimeException;

/**
 * Aucune conversation possible avec le serveur de messagerie : mauvais nom,
 * port fermé ou certificat qui ne correspond pas. Rien ne dit que le mot de
 * passe est faux : il n'a pas été envoyé.
 */
class ServeurInjoignable extends RuntimeException {}
