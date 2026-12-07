<?php

namespace App\Twig;

use App\Entity\Oeuvre;
use App\Entity\Salle;
use App\Repository\OeuvreRepository;
use App\Repository\SalleRepository;
use Symfony\Component\Asset\Packages;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

class FcExtension
{
    private const ROMAINS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function __construct(
        private readonly OeuvreRepository $oeuvres,
        private readonly SalleRepository $salles,
        private readonly Packages $assets,
    ) {
    }

    /** 1850 → « 1 850 € » */
    #[AsTwigFilter('prix')]
    public function prix(?int $prix): string
    {
        return null === $prix ? '' : number_format($prix, 0, ',', "\u{202F}")."\u{00A0}€";
    }

    /** « 120 × 40 cm — épaisseur 2,5 cm » */
    #[AsTwigFilter('dims')]
    public function dims(Oeuvre $o, bool $epaisseur = true): string
    {
        $n = static fn (float $v) => str_replace('.', ',', (string) round($v, 1));
        $txt = \sprintf('%s × %s cm', $n($o->getLargeur()), $n($o->getHauteur()));
        if ($epaisseur && $o->getEpaisseur()) {
            $txt .= ' — épaisseur '.$n($o->getEpaisseur()).' cm';
        }

        return $txt;
    }

    #[AsTwigFilter('romain')]
    public function romain(int $i): string
    {
        return self::ROMAINS[$i] ?? (string) ($i + 1);
    }

    /** @return Salle[] les salles, pour le pied de page */
    #[AsTwigFunction('fc_salles')]
    public function salles(): array
    {
        return $this->salles->findBy([], ['position' => 'ASC']);
    }

    /**
     * Données minimales des œuvres pour le script des visuels (site.js) :
     * salle, graine, dimensions, forme et photos réelles.
     */
    #[AsTwigFunction('fc_oeuvres_json', isSafe: ['html'])]
    public function oeuvresJson(): string
    {
        $data = [];
        foreach ($this->oeuvres->findOrdonnees() as $o) {
            $data[$o->getSlug()] = [
                'id' => $o->getSlug(),
                'titre' => $o->getTitre(),
                'collection' => $o->getSalle()?->getSlug(),
                'seed' => $o->getSeed(),
                'forme' => $o->getForme(),
                'dimensions' => ['l' => $o->getLargeur(), 'h' => $o->getHauteur()],
                'photos' => array_map(fn (string $p) => $this->assets->getUrl($p), $o->getPhotos()),
            ];
        }

        return json_encode($data, \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_THROW_ON_ERROR);
    }
}
