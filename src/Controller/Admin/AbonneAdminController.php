<?php

namespace App\Controller\Admin;

use App\Entity\AbonneLettre;
use App\Repository\AbonneLettreRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AbonneAdminController extends AbstractController
{
    #[Route('/admin/abonnes', name: 'admin_abonnes')]
    public function liste(AbonneLettreRepository $repo): Response
    {
        return $this->render('admin/abonnes.html.twig', ['abonnes' => $repo->findBy([], ['inscritLe' => 'DESC'])]);
    }

    #[Route('/admin/abonnes/export.csv', name: 'admin_abonnes_csv')]
    public function exporter(AbonneLettreRepository $repo): Response
    {
        $lignes = ["adresse;inscrit le"];
        foreach ($repo->findBy([], ['inscritLe' => 'DESC']) as $a) {
            // une cellule commençant par = + - @ serait exécutée comme une formule par un tableur
            $lignes[] = preg_replace('/^(?=[=+\-@\t\r])/', "'", str_replace(';', ',', $a->getEmail())).';'.$a->getInscritLe()->format('d/m/Y');
        }

        return new Response("\xEF\xBB\xBF".implode("\r\n", $lignes)."\r\n", 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="abonnes-lettre.csv"',
        ]);
    }

    #[Route('/admin/abonnes/{id<\d+>}/supprimer', name: 'admin_abonne_delete', methods: ['POST'])]
    public function supprimer(Request $request, AbonneLettre $a, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('abonne'.$a->getId(), $request->request->getString('_token'))) {
            $em->remove($a);
            $em->flush();
            $this->addFlash('succes', 'Cette adresse a été retirée de la liste.');
        }

        return $this->redirectToRoute('admin_abonnes');
    }
}
