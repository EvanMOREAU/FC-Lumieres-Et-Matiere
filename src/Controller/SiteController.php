<?php

namespace App\Controller;

use App\Repository\ExpositionRepository;
use App\Repository\OeuvreRepository;
use App\Repository\SalleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SiteController extends AbstractController
{
    #[Route('/', name: 'accueil')]
    public function accueil(SalleRepository $salles, OeuvreRepository $oeuvres, ExpositionRepository $expositions): Response
    {
        return $this->render('site/accueil.html.twig', [
            'phare' => $oeuvres->findOneBy(['phare' => true]) ?? $oeuvres->findOneBy([], ['position' => 'ASC']),
            'salles' => $salles->findOrdonnees(),
            'choisies' => $oeuvres->findBy(['accueil' => true], ['position' => 'ASC'], 4) ?: array_slice($oeuvres->findParStatut(\App\Enum\StatutOeuvre::Disponible), 0, 4),
            'prochaine' => $expositions->findProchaine(),
        ]);
    }

    #[Route('/artiste', name: 'artiste')]
    public function artiste(): Response
    {
        return $this->render('site/artiste.html.twig');
    }

    #[Route('/atelier', name: 'atelier')]
    public function atelier(): Response
    {
        return $this->render('site/atelier.html.twig');
    }

    #[Route('/mentions-legales', name: 'mentions_legales')]
    public function mentionsLegales(): Response
    {
        return $this->render('site/mentions_legales.html.twig');
    }

    #[Route('/conditions-de-vente', name: 'conditions_vente')]
    public function conditionsVente(): Response
    {
        return $this->render('site/conditions_vente.html.twig');
    }
}
