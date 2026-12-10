<?php

namespace App\Twig;

use App\Entity\Exposition;
use App\Entity\Oeuvre;
use App\Entity\Salle;
use App\Service\ContenuManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\Markup;
use Twig\TwigFunction;

/**
 * Textes et images modifiables depuis l'éditeur visuel.
 * En mode édition (administratrice connectée, ?fc_edit=1), chaque contenu est balisé pour pouvoir être cliqué.
 */
class ContenuExtension extends AbstractExtension implements GlobalsInterface
{
    private const MARQUE = [
        'nom' => 'FC Lumière & Matière',
        'accroche' => 'Art fluide contemporain',
        'artiste' => "[Prénom Nom de l'artiste]",
        'email' => "[adresse e-mail de l'atelier]",
        'atelier' => 'Pirou – Normandie, France',
        'instagram' => '#',
        'facebook' => '#',
        'pinterest' => '#',
    ];

    public function __construct(
        private readonly ContenuManager $contenus,
        private readonly RequestStack $requests,
        private readonly Security $security,
    ) {
    }

    /** Valeurs par défaut des réglages (voir aussi la page « Réglages » de l'administration). */
    public static function reglagesParDefaut(): array
    {
        return self::MARQUE;
    }

    public function getGlobals(): array
    {
        $m = [];
        foreach (self::MARQUE as $k => $defaut) {
            $v = $this->contenus->get('reglage.'.$k);
            $m[$k] = null !== $v && '' !== $v ? $v : $defaut;
        }
        $m['signature'] = $m['nom'];
        $m['reseaux'] = ['instagram' => $m['instagram'], 'facebook' => $m['facebook'], 'pinterest' => $m['pinterest']];

        return [
            'marque' => $m,
            // Bandeau « ébauche » : actif tant que la propriétaire ne l'a pas désactivé dans les réglages
            'ebauche' => '0' !== ($this->contenus->get('reglage.ebauche') ?? '1'),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('fc_edition', $this->edition(...)),
            new TwigFunction('fc', $this->texte(...), ['is_safe' => ['html']]),
            new TwigFunction('fc_champ', $this->champ(...), ['is_safe' => ['html']]),
            new TwigFunction('fc_image', fn (string $cle) => $this->contenus->get($cle) ?: null),
            new TwigFunction('fc_img_attr', $this->imgAttr(...), ['is_safe' => ['html']]),
        ];
    }

    public function edition(): bool
    {
        $r = $this->requests->getMainRequest();

        return null !== $r && $r->query->has('fc_edit') && $this->security->isGranted('ROLE_ADMIN');
    }

    /** Texte modifiable : la valeur enregistrée, sinon le texte d'origine du gabarit. */
    public function texte(string $cle, string $defaut): Markup
    {
        $v = $this->contenus->get($cle);
        $html = null !== $v ? $v : $defaut;
        if ($this->edition()) {
            $html = \sprintf('<span class="fc-e" data-fc-key="%s" data-fc-mode="html" data-fc-perso="%d">%s</span>', htmlspecialchars($cle), null !== $v ? 1 : 0, $html);
        }

        return new Markup($html, 'UTF-8');
    }

    /** Champ d'une œuvre, d'une catégorie ou d'un événement, modifiable en texte simple. */
    public function champ(Oeuvre|Salle|Exposition $entite, string $champ): Markup
    {
        $valeur = (string) PropertyAccess::createPropertyAccessor()->getValue($entite, $champ);
        $html = nl2br(htmlspecialchars($valeur, \ENT_QUOTES, 'UTF-8'), false);
        if ($this->edition()) {
            $type = match (true) { $entite instanceof Oeuvre => 'oeuvre', $entite instanceof Salle => 'salle', default => 'exposition' };
            $html = \sprintf('<span class="fc-e" data-fc-ent="%s:%d:%s" data-fc-mode="plain">%s</span>', $type, $entite->getId(), $champ, $html);
        }

        return new Markup($html, 'UTF-8');
    }

    /** Attribut à poser sur le conteneur d'une image modifiable (uniquement en mode édition). */
    public function imgAttr(string $cle): Markup
    {
        return new Markup($this->edition() ? \sprintf(' data-fc-img="%s"', htmlspecialchars($cle)) : '', 'UTF-8');
    }
}
