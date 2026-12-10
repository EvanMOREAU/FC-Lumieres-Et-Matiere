<?php

namespace App\Service;

use App\Entity\Contenu;
use App\Repository\ContenuRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Lit et enregistre les contenus modifiables (textes et images) du site. */
class ContenuManager
{
    /** @var array<string, string>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly ContenuRepository $repo,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @return array<string, string> */
    private function tout(): array
    {
        if (null === $this->cache) {
            $this->cache = [];
            try {
                foreach ($this->repo->findAll() as $c) {
                    $this->cache[$c->getCle()] = $c->getValeur();
                }
            } catch (\Throwable) {
                // base pas encore migrée : on affiche les textes d'origine
            }
        }

        return $this->cache;
    }

    public function get(string $cle): ?string
    {
        return $this->tout()[$cle] ?? null;
    }

    public function set(string $cle, string $valeur): void
    {
        $c = $this->repo->find($cle);
        if ($c) {
            $c->setValeur($valeur);
        } else {
            $this->em->persist($c = new Contenu($cle, $valeur));
        }
        $this->em->flush();
        $this->cache = null;
    }

    /** Revient au texte ou à l'image d'origine. */
    public function reset(string $cle): void
    {
        if ($c = $this->repo->find($cle)) {
            $this->em->remove($c);
            $this->em->flush();
            $this->cache = null;
        }
    }

    /** Nombre de contenus personnalisés. */
    public function compter(): int
    {
        return \count($this->tout());
    }

    /** Ne garde que le gras, l'italique et les retours à la ligne. */
    public static function nettoyerHtml(string $html): string
    {
        $html = preg_replace(['#<(/?)b(\s[^>]*)?>#i', '#<(/?)i(\s[^>]*)?>#i'], ['<$1strong>', '<$1em>'], $html) ?? '';
        $html = strip_tags($html, '<strong><em><br>');
        $html = preg_replace('#<(strong|em)\s[^>]*>#i', '<$1>', $html) ?? '';
        $html = preg_replace('#<br\s*/?>#i', '<br>', $html) ?? '';
        $html = str_replace("\u{00A0}", ' ', $html);
        $html = preg_replace('#(<br>\s*)+$#', '', $html) ?? '';
        $html = preg_replace('#<(strong|em)>\s*</\1>#', '', $html) ?? '';

        return trim($html);
    }

    /** Texte brut (sans HTML), pour les champs de base de données. */
    public static function nettoyerTexte(string $texte): string
    {
        $texte = preg_replace('#<br\s*/?>#i', "\n", $texte) ?? '';

        return trim(html_entity_decode(strip_tags($texte), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }
}
