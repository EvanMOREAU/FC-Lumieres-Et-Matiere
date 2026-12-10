<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class ConnexionController extends AbstractController
{
    #[Route('/connexion', name: 'connexion')]
    public function connexion(AuthenticationUtils $auth): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('admin');
        }

        return $this->render('admin/connexion.html.twig', [
            'dernier_email' => $auth->getLastUsername(),
            'erreur' => $auth->getLastAuthenticationError(),
        ]);
    }

    #[Route('/deconnexion', name: 'deconnexion')]
    public function deconnexion(): never
    {
        throw new \LogicException('Intercepté par le pare-feu.');
    }
}
