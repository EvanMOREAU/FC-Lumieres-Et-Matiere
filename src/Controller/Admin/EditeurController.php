<?php

namespace App\Controller\Admin;

use App\Entity\Exposition;
use App\Entity\Oeuvre;
use App\Entity\Salle;
use App\Repository\OeuvreRepository;
use App\Service\ContenuManager;
use App\Service\Televersement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * L'éditeur visuel : le site s'ouvre dans un cadre, on clique sur un texte ou une photo, on modifie, on enregistre.
 * Le script du cadre est assets/js/edition.js ; ici, la page qui l'entoure et les points d'enregistrement.
 */
#[Route('/admin/editeur')]
class EditeurController extends AbstractController
{
    /** Champs modifiables en ligne, par type d'élément (tous en texte simple). */
    private const CHAMPS = [
        'oeuvre' => ['titre' => true, 'histoire' => false, 'pensee' => false, 'technique' => false, 'support' => false],
        'salle' => ['nom' => true, 'accroche' => false, 'intro' => false],
        'exposition' => ['titre' => true, 'lieu' => false, 'note' => false],
    ];
    private const CLASSES = ['oeuvre' => Oeuvre::class, 'salle' => Salle::class, 'exposition' => Exposition::class];

    public function __construct(
        private readonly ContenuManager $contenus,
        private readonly Televersement $televersement,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'admin_editeur')]
    public function index(Request $request, OeuvreRepository $oeuvres): Response
    {
        $pages = [
            'Pages du site' => [
                '/' => 'Accueil',
                '/galeries' => 'Les galeries',
                '/galerie' => 'Toutes les œuvres',
                '/collections-privees' => 'Collections privées',
                '/artiste' => "L'artiste",
                '/atelier' => "L'atelier",
                '/expositions' => 'Expositions',
                '/commandes' => 'Créations sur commande',
                '/contact' => 'Contact',
                '/conditions-de-vente' => 'Conditions de vente',
                '/mentions-legales' => 'Mentions légales',
            ],
            'Fiches d\'œuvres' => [],
        ];
        foreach ($oeuvres->findOrdonnees() as $o) {
            $pages["Fiches d'œuvres"]['/oeuvre/'.$o->getSlug()] = $o->getTitre();
        }

        $page = $request->query->getString('page', '/');
        if (!str_starts_with($page, '/') || str_starts_with($page, '//') || str_starts_with($page, '/admin') || str_contains($page, '\\')) {
            $page = '/';
        }

        return $this->render('admin/editeur.html.twig', ['pages' => $pages, 'page' => $page]);
    }

    #[Route('/sauver', name: 'admin_editeur_sauver', methods: ['POST'])]
    public function sauver(Request $request): JsonResponse
    {
        if (!$this->csrf($request)) {
            return $this->erreur('Votre session a expiré : rechargez la page.', 419);
        }
        $d = json_decode($request->getContent(), true) ?: [];
        $valeur = (string) ($d['valeur'] ?? '');

        if (isset($d['cle'])) {
            $cle = (string) $d['cle'];
            if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,118}$/', $cle) || str_starts_with($cle, 'reglage.')) {
                return $this->erreur('Élément inconnu.');
            }
            $propre = ContenuManager::nettoyerHtml($valeur);
            if ('' === $propre) {
                return $this->erreur("Le texte ne peut pas être vide. Pour retrouver le texte d'origine, utilisez « Texte d'origine ».");
            }
            $this->contenus->set($cle, $propre);

            return new JsonResponse(['ok' => true, 'valeur' => $propre]);
        }

        // champ d'une œuvre, d'une catégorie ou d'un événement
        [$type, $id, $champ] = array_pad(explode(':', (string) ($d['ent'] ?? ''), 3), 3, '');
        $requis = self::CHAMPS[$type][$champ] ?? null;
        $classe = self::CLASSES[$type] ?? null;
        if (null === $requis || !$classe || !($entite = $this->em->find($classe, (int) $id))) {
            return $this->erreur('Élément inconnu.');
        }
        $propre = ContenuManager::nettoyerTexte($valeur);
        if ($requis && '' === $propre) {
            return $this->erreur('Ce texte ne peut pas être vide.');
        }
        $entite->{'set'.ucfirst($champ)}($propre);
        $this->em->flush();

        return new JsonResponse(['ok' => true, 'valeur' => nl2br(htmlspecialchars($propre, \ENT_QUOTES, 'UTF-8'), false)]);
    }

    #[Route('/image', name: 'admin_editeur_image', methods: ['POST'])]
    public function image(Request $request): JsonResponse
    {
        if (!$this->csrf($request)) {
            return $this->erreur('Votre session a expiré : rechargez la page.', 419);
        }
        $cle = $request->request->getString('cle');
        $fichier = $request->files->get('fichier');
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,118}$/', $cle) || !$fichier) {
            return $this->erreur("Aucune photo n'a été reçue.");
        }
        try {
            $url = $this->televersement->enregistrer($fichier, 'site');
        } catch (\RuntimeException $e) {
            return $this->erreur($e->getMessage());
        }
        $this->televersement->supprimer($this->contenus->get($cle));
        $this->contenus->set($cle, $url);

        return new JsonResponse(['ok' => true, 'url' => $url]);
    }

    #[Route('/reinitialiser', name: 'admin_editeur_reinit', methods: ['POST'])]
    public function reinitialiser(Request $request): JsonResponse
    {
        if (!$this->csrf($request)) {
            return $this->erreur('Votre session a expiré : rechargez la page.', 419);
        }
        $cle = (string) ((json_decode($request->getContent(), true) ?: [])['cle'] ?? '');
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,118}$/', $cle) && !str_starts_with($cle, 'reglage.')) {
            $this->televersement->supprimer($this->contenus->get($cle));
            $this->contenus->reset($cle);
        }

        return new JsonResponse(['ok' => true]);
    }

    private function csrf(Request $request): bool
    {
        return $this->isCsrfTokenValid('editeur', (string) $request->headers->get('X-CSRF-Token'));
    }

    private function erreur(string $message, int $code = 400): JsonResponse
    {
        return new JsonResponse(['ok' => false, 'message' => $message], $code);
    }
}
