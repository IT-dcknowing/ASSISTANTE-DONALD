<?php

namespace Modules\Documents\Support;

use Illuminate\Support\Str;

final class Texte
{
    /**
     * Minuscules sans accent, mots séparés par une espace : « Décl. L2ISA_nov.pdf » donne « decl l2isa nov pdf ».
     */
    public static function simplifier(?string $texte): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii(mb_scrub((string) $texte)))));
    }
}
