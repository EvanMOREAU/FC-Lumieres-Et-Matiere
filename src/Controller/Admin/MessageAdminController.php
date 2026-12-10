<?php

namespace App\Controller\Admin;

use App\Entity\Message;
use App\Repository\MessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** « Lettres de l'atelier » : les messages envoyés depuis le site. */
#[Route('/admin/lettres')]
class MessageAdminController extends AbstractController
{
    #[Route('', name: 'admin_messages')]
    public function liste(Request $request, MessageRepository $repo): Response
    {
        $filtre = $request->query->getString('statut');
        $filtre = isset(Message::STATUTS[$filtre]) ? $filtre : null;

        return $this->render('admin/messages/liste.html.twig', [
            'messages' => $repo->findRecents($filtre),
            'filtre' => $filtre,
            'statuts' => Message::STATUTS,
        ]);
    }

    #[Route('/{id<\d+>}/statut', name: 'admin_message_statut', methods: ['POST'])]
    public function statut(Request $request, Message $m, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('message'.$m->getId(), $request->request->getString('_token'))) {
            $m->setStatut($request->request->getString('statut'));
            $em->flush();
            $this->addFlash('succes', \sprintf('La lettre de %s est marquée « %s ».', $m->getNom(), $m->getStatutLibelle()));
        }

        return $this->redirectToRoute('admin_messages');
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_message_delete', methods: ['POST'])]
    public function supprimer(Request $request, Message $m, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('message'.$m->getId(), $request->request->getString('_token'))) {
            $em->remove($m);
            $em->flush();
            $this->addFlash('succes', 'La lettre a été supprimée.');
        }

        return $this->redirectToRoute('admin_messages');
    }
}
