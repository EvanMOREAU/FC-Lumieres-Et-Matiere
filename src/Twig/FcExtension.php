<?php

namespace App\Twig;

use App\Entity\Exposition;
use App\Entity\Oeuvre;
use App\Entity\Salle;
use App\Repository\OeuvreRepository;
use App\Repository\SalleRepository;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

class FcExtension
{
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    private const ROMAINS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];

    public function __construct(private readonly SalleRepository $salles, private readonly OeuvreRepository $oeuvres)
    {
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
        $txt = \sprintf('%s × %s cm', $this->nombre($o->getLargeur()), $this->nombre($o->getHauteur()));
        if ($epaisseur && $o->getEpaisseur()) {
            $txt .= ' — épaisseur '.$this->nombre($o->getEpaisseur()).' cm';
        }

        return $txt;
    }

    #[AsTwigFilter('nombre')]
    public function nombre(float $v): string
    {
        return str_replace('.', ',', (string) round($v, 1));
    }

    /** 0 → « I » */
    #[AsTwigFilter('romain')]
    public function romain(int $i): string
    {
        return self::ROMAINS[$i] ?? (string) ($i + 1);
    }

    /** « janvier 2027 » */
    #[AsTwigFilter('mois_annee')]
    public function moisAnnee(\DateTimeInterface $d): string
    {
        return self::MOIS[(int) $d->format('n') - 1].' '.$d->format('Y');
    }

    /** « 23 janvier 2027 », ou « Du 12 au 14 mars 2027 » / « Du 23 janvier au 8 février 2027 » */
    #[AsTwigFilter('periode')]
    public function periode(Exposition $e): string
    {
        $complet = static fn (\DateTimeInterface $d) => $d->format('j').' '.self::MOIS[(int) $d->format('n') - 1].' '.$d->format('Y');
        if ($e->surUnJour()) {
            return $complet($e->getDebut());
        }
        $debut = $e->getDebut()->format('j').($e->memeMois() ? '' : ' '.self::MOIS[(int) $e->getDebut()->format('n') - 1]);

        return \sprintf('Du %s au %s', $debut, $complet($e->getFin()));
    }

    /** @return Salle[] les salles, pour le pied de page */
    #[AsTwigFunction('fc_salles')]
    public function salles(): array
    {
        return $this->salles->findOrdonnees();
    }

    /** L'œuvre qui sert de couverture à une salle (à défaut, sa première œuvre). */
    #[AsTwigFunction('fc_couverture')]
    public function couverture(Salle $salle): ?Oeuvre
    {
        if ($salle->getCouverture() && ($o = $this->oeuvres->findOneBy(['slug' => $salle->getCouverture()]))) {
            return $o;
        }
        if ($o = $salle->getOeuvres()->first()) {
            return $o;
        }
        foreach ($salle->getEnfants() as $enfant) {
            if ($o = $enfant->getOeuvres()->first()) {
                return $o;
            }
        }

        return null;
    }
}
