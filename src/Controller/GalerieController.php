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
    /** Les salles, puis deux autres portes : les œuvres disponibles et les collections privées. */
    #[Route('/galeries', name: 'galeries')]
    public function galeries(SalleRepository $salles, OeuvreRepository $oeuvres): Response
    {
        $dispo = $oeuvres->findParStatut(StatutOeuvre::Disponible);
        $prives = $oeuvres->findParStatut(StatutOeuvre::Vendue, StatutOeuvre::Commande);

        return $this->render('galerie/galeries.html.twig', [
            'salles' => $salles->findOrdonnees(),
            'dispo' => $dispo,
            'prives' => $prives,
            'porteDispo' => $dispo[0] ?? null,
            'portePrive' => $prives[0] ?? null,
        ]);
    }

    /**
     * Une seule galerie, deux réglages mémorisés dans l'URL :
     * la salle (?salle=ocean) et le regard (?regard=disponible).
     */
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

        $toutes = $salles->findTous();
        $courante = null;
        foreach ($toutes as $s) {
            if ($s->getSlug() === $salle) {
                $courante = $s;
            }
        }

        return $this->render('galerie/galerie.html.twig', [
            'salles' => array_values(array_filter($toutes, static fn ($s) => null === $s->getParent())),
            'toutes' => $toutes,
            'salle' => $courante,
            'dispo' => 'disponible' === $regard,
            'oeuvres' => $oeuvres->findPourGalerie(),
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
