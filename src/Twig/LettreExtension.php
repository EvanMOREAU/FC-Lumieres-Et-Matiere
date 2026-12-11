<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Met en forme le texte d'une lettre pour l'e-mail : une ligne vide sépare deux paragraphes,
 * « ## Titre » fait un intertitre, **gras** met en valeur, et les adresses web deviennent des liens.
 * Tout le texte est d'abord échappé : rien de ce qui est saisi ne peut injecter du HTML.
 */
class LettreExtension extends AbstractExtension
{
    private const PARAGRAPHE = 'margin:0 0 18px;font-family:Georgia,\'Times New Roman\',serif;font-size:17px;line-height:1.7;color:#2c4650;';
    private const INTERTITRE = 'margin:30px 0 12px;font-family:Georgia,\'Times New Roman\',serif;font-size:22px;line-height:1.3;font-weight:normal;color:#14405c;';

    public function getFilters(): array
    {
        return [new TwigFilter('lettre_html', $this->mettreEnForme(...), ['is_safe' => ['html']])];
    }

    public function mettreEnForme(string $texte): string
    {
        $texte = trim(str_replace(["\r\n", "\r"], "\n", $texte));
        if ('' === $texte) {
            return '';
        }
        $html = '';
        foreach (preg_split('/\n{2,}/', $texte) ?: [] as $bloc) {
            $bloc = trim($bloc);
            if (str_starts_with($bloc, '## ')) {
                $html .= '<h2 style="'.self::INTERTITRE.'">'.$this->enLigne(substr($bloc, 3)).'</h2>';
            } else {
                $html .= '<p style="'.self::PARAGRAPHE.'">'.nl2br($this->enLigne($bloc), false).'</p>';
            }
        }

        return $html;
    }

    private function enLigne(string $t): string
    {
        $t = htmlspecialchars($t, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $t = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $t) ?? $t;

        return preg_replace_callback(
            '~https?://(?:(?!&quot;|&#039;|&lt;|&gt;)\S)+~',
            static function (array $m): string {
                // la ponctuation qui termine la phrase n'appartient pas au lien
                $url = rtrim($m[0], '.,;:!?)');
                $reste = substr($m[0], \strlen($url));

                return '<a href="'.$url.'" style="color:#14405c;text-decoration:underline">'.$url.'</a>'.$reste;
            },
            $t,
        ) ?? $t;
    }
}
