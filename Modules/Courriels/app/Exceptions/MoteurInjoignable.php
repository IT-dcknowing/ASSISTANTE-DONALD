<?php

namespace Modules\Courriels\Exceptions;

use RuntimeException;

/**
 * Le moteur Claude ne répond pas (réseau, crédit, saturation) : le courriel
 * n'est pas en cause et sera repris au prochain passage.
 */
class MoteurInjoignable extends RuntimeException {}
