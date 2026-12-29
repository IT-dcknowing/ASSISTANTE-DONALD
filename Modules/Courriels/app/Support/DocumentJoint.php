<?php

namespace Modules\Courriels\Support;

/**
 * Document joint à un courriel, prêt à être lu par Claude, ou la raison pour
 * laquelle il ne peut pas l'être.
 */
class DocumentJoint
{
    /**
     * @param  ?string  $genre  pdf | image | texte ; null si le document n'est pas lisible
     * @param  string  $contenu  octets (pdf, image) ou texte extrait
     * @param  ?string  $probleme  raison de la non-lecture, à dire telle quelle au propriétaire
     */
    public function __construct(
        public readonly string $nom,
        public readonly ?string $genre = null,
        public readonly string $type = '',
        public readonly string $contenu = '',
        public ?string $probleme = null,
    ) {}

    public static function illisible(string $nom, string $probleme): self
    {
        return new self($nom, probleme: $probleme);
    }

    public function estLisible(): bool
    {
        return $this->probleme === null && $this->genre !== null;
    }

    public function estBinaire(): bool
    {
        return $this->genre === 'pdf' || $this->genre === 'image';
    }
}
