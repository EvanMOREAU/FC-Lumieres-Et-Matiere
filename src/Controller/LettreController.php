<?php

namespace App\Controller;

use App\Entity\AbonneLettre;
use App\Service\Lettre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Liens personnels reçus par e-mail. La signature remplace le jeton de formulaire. */
class LettreController extends AbstractController
{
    public function __construct(private readonly Lettre $lettre, private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/lettre/confirmer/{id<\d+>}/{signature}', name: 'lettre_confirmer', methods: ['GET', 'POST'])]
    public function confirmer(Request $request, int $id, string $signature): Response
    {
        $a = $this->verifier($id, $signature, 'confirmer');
        // un clic est demandé : les antivirus qui ouvrent les liens ne confirment pas à votre place
        if ($request->isMethod('POST')) {
            $a->confirmer();
            $this->em->flush();
        }

        return $this->render('echange/lettre.html.twig', ['action' => 'confirmer', 'fait' => $request->isMethod('POST')]);
    }

    #[Route('/lettre/desinscription/{id<\d+>}/{signature}', name: 'lettre_desinscrire', methods: ['GET', 'POST'])]
    public function desinscrire(Request $request, int $id, string $signature): Response
    {
        $a = $this->verifier($id, $signature, 'quitter');
        if ($request->isMethod('POST')) {
            $this->em->remove($a);
            $this->em->flush();
        }

        return $this->render('echange/lettre.html.twig', ['action' => 'quitter', 'fait' => $request->isMethod('POST')]);
    }

    private function verifier(int $id, string $signature, string $usage): AbonneLettre
    {
        $a = $this->em->find(AbonneLettre::class, $id);
        if (!$a || !hash_equals($this->lettre->signature($a, $usage), $signature)) {
            throw $this->createNotFoundException("Ce lien n'est plus valable.");
        }

        return $a;
    }
}
