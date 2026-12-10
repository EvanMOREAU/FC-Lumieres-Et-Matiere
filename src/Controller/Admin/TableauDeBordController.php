<?php

namespace App\Controller\Admin;

use App\Enum\StatutOeuvre;
use App\Repository\AbonneLettreRepository;
use App\Repository\ExpositionRepository;
use App\Repository\OeuvreRepository;
use App\Repository\SalleRepository;
use App\Service\ContenuManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TableauDeBordController extends AbstractController
{
    #[Route('/admin', name: 'admin')]
    public function index(OeuvreRepository $oeuvres, SalleRepository $salles, ExpositionRepository $expositions, AbonneLettreRepository $abonnes, ContenuManager $contenus): Response
    {
        $toutes = $oeuvres->findOrdonnees();
        $sansPhoto = array_values(array_filter($toutes, static fn ($o) => !$o->getPhoto('ensemble')));
        $sansHistoire = array_values(array_filter($toutes, static fn ($o) => '' === trim($o->getHistoire()) || str_contains($o->getHistoire(), '[')));

        $recentes = $toutes;
        usort($recentes, static fn ($a, $b) => $b->getId() <=> $a->getId());

        return $this->render('admin/tableau_de_bord.html.twig', [
            'nb_oeuvres' => \count($toutes),
            'nb_dispo' => $oeuvres->compterParStatut(StatutOeuvre::Disponible),
            'nb_categories' => \count($salles->findTous()),
            'nb_abonnes' => $abonnes->count([]),
            'nb_modifs' => $contenus->compter(),
            'prochains' => \array_slice($expositions->findAVenir(), 0, 3),
            'sans_photo' => $sansPhoto,
            'sans_histoire' => $sansHistoire,
            'recentes' => \array_slice($recentes, 0, 4),
        ]);
    }
}
