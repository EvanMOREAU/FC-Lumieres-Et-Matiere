<?php

namespace App\Controller;

use App\Entity\Oeuvre;
use App\Enum\StatutOeuvre;
use App\Repository\OeuvreRepository;
use App\Repository\SalleRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class GalerieController extends AbstractController
{
    /** Page d'entrée : les six salles et deux autres portes (disponibles, collections privées). */
    #[Route('/galeries', name: 'galeries')]
    public function galeries(SalleRepository $salles, OeuvreRepository $oeuvres): Response
    {
        $prives = $oeuvres->findParStatut(StatutOeuvre::Vendue);

        return $this->render('galerie/galeries.html.twig', [
            'salles' => $salles->findOrdonnees(),
            'porteDispo' => $oeuvres->findPhare(),
            'portePrive' => $prives[\count($prives) > 3 ? 3 : 0] ?? null,
            'nbDispo' => $oeuvres->compterParStatut(StatutOeuvre::Disponible),
            'nbPrives' => $oeuvres->compterParStatut(StatutOeuvre::Disponible, inverse: true),
        ]);
    }

    /** Le mur : toutes les œuvres, filtrables par salle et par disponibilité (?salle=ocean&regard=disponible). */
    #[Route('/galerie', name: 'galerie')]
    public function galerie(
        SalleRepository $salles,
        OeuvreRepository $oeuvres,
        #[MapQueryParameter] ?string $salle = null,
        #[MapQueryParameter] ?string $regard = null,
    ): Response {
        if ('vendue' === $regard) {
            return $this->redirectToRoute('prive', status: Response::HTTP_MOVED_PERMANENTLY);
        }

        $toutes = $salles->findOrdonnees();
        $courante = null;
        foreach ($toutes as $s) {
            if ($s->getSlug() === $salle) {
                $courante = $s;
            }
        }
        $dispo = 'disponible' === $regard;

        $mur = $oeuvres->findPourGalerie();
        $visibles = array_filter($mur, static fn (Oeuvre $o) => (null === $courante || $o->getSalle() === $courante) && (!$dispo || $o->estDisponible()));

        return $this->render('galerie/galerie.html.twig', [
            'salles' => $toutes,
            'salle' => $courante,
            'dispo' => $dispo,
            'oeuvres' => $mur,
            'visibles' => array_map(static fn (Oeuvre $o) => $o->getSlug(), $visibles),
        ]);
    }

    #[Route('/oeuvre/{slug}', name: 'oeuvre')]
    public function oeuvre(#[MapEntity(mapping: ['slug' => 'slug'])] Oeuvre $oeuvre, OeuvreRepository $oeuvres): Response
    {
        [$precedente, $suivante] = $oeuvres->findPrecedenteEtSuivante($oeuvre);

        return $this->render('galerie/oeuvre.html.twig', [
            'o' => $oeuvre,
            'voisines' => $oeuvres->findVoisines($oeuvre),
            'precedente' => $precedente,
            'suivante' => $suivante,
        ]);
    }

    #[Route('/collections-privees', name: 'prive')]
    public function prive(OeuvreRepository $oeuvres): Response
    {
        return $this->render('galerie/prive.html.twig', ['oeuvres' => $oeuvres->findParcours()]);
    }
}
