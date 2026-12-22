<?php

namespace App\Controller\Admin;

use App\Entity\Exposition;
use App\Form\ExpositionType;
use App\Repository\ExpositionRepository;
use App\Service\Televersement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/evenements')]
class EvenementAdminController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly ExpositionRepository $repo)
    {
    }

    #[Route('', name: 'admin_evenements')]
    public function liste(): Response
    {
        return $this->render('admin/evenements/liste.html.twig', [
            'a_venir' => $this->repo->findAVenir(),
            'passes' => $this->repo->findPassees(),
        ]);
    }

    #[Route('/nouveau', name: 'admin_evenement_new')]
    public function nouveau(Request $request): Response
    {
        return $this->traiter($request, new Exposition('', new \DateTimeImmutable('today')), true);
    }

    #[Route('/{id<\d+>}/modifier', name: 'admin_evenement_edit')]
    public function modifier(Request $request, Exposition $e): Response
    {
        return $this->traiter($request, $e, false);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_evenement_delete', methods: ['POST'])]
    public function supprimer(Request $request, Exposition $e, Televersement $televersement): Response
    {
        if ($this->isCsrfTokenValid('evenement'.$e->getId(), $request->request->getString('_token'))) {
            $titre = $e->getTitre();
            $chemins = $e->getPhotos()->map(static fn ($p) => $p->getChemin())->toArray();
            $this->em->remove($e);
            $this->em->flush();
            array_map($televersement->supprimer(...), $chemins);
            $this->addFlash('succes', "« $titre » a été supprimé.");
        }

        return $this->redirectToRoute('admin_evenements');
    }

    private function traiter(Request $request, Exposition $e, bool $nouveau): Response
    {
        $form = $this->createForm(ExpositionType::class, $e);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($e->getFin() < $e->getDebut()) {
                $e->setFin($e->getDebut());
            }
            if ($nouveau) {
                $this->em->persist($e);
            }
            $this->em->flush();
            $this->addFlash('succes', $nouveau ? "« {$e->getTitre()} » est ajouté à l'agenda." : 'Les modifications sont enregistrées.');

            return $this->redirectToRoute('admin_evenements');
        }

        return $this->render('admin/evenements/formulaire.html.twig', ['form' => $form, 'e' => $e, 'nouveau' => $nouveau]);
    }
}
