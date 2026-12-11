<?php

namespace App\Controller\Admin;

use App\Entity\AbonneLettre;
use App\Entity\Campagne;
use App\Entity\User;
use App\Service\Lettre;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écrire et envoyer la lettre d'information. */
#[Route('/admin/nouvelles')]
class CampagneAdminController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'admin_campagnes')]
    public function liste(): Response
    {
        return $this->render('admin/campagnes/liste.html.twig', [
            'campagnes' => $this->em->getRepository(Campagne::class)->findBy([], ['id' => 'DESC']),
            'inscrits' => $this->inscrits(),
        ]);
    }

    #[Route('/nouvelle', name: 'admin_campagne_new')]
    #[Route('/{id<\d+>}', name: 'admin_campagne_edit')]
    public function ecrire(Request $request, ?int $id = null): Response
    {
        $c = null === $id ? new Campagne() : $this->trouver($id);
        $form = $this->createFormBuilder($c, ['data_class' => Campagne::class])
            ->add('sujet', TextType::class, ['label' => 'Objet', 'empty_data' => ''])
            ->add('texte', TextareaType::class, ['label' => 'Votre lettre', 'empty_data' => '', 'attr' => ['rows' => 14]])
            ->getForm();
        if (Campagne::BROUILLON === $c->getStatut()) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $this->em->persist($c);
                $this->em->flush();
                $this->addFlash('succes', 'Brouillon enregistré.');

                return $this->redirectToRoute('admin_campagne_edit', ['id' => $c->getId()]);
            }
        }

        return $this->render('admin/campagnes/formulaire.html.twig', ['form' => $form, 'c' => $c, 'inscrits' => $this->inscrits()]);
    }

    /** Aperçu en direct : le rendu exact de l'e-mail pour le texte en cours de saisie (rien n'est enregistré ni envoyé). */
    #[Route('/apercu', name: 'admin_campagne_apercu', methods: ['POST'])]
    public function apercu(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('apercu_lettre', $request->request->getString('_token'))) {
            return new Response('Page expirée : rechargez-la.', 403);
        }
        $c = (new Campagne())
            ->setSujet(mb_substr($request->request->getString('sujet'), 0, 150) ?: 'Objet de votre lettre')
            ->setTexte(mb_substr($request->request->getString('texte'), 0, 20000) ?: 'Votre texte apparaîtra ici, tel que le recevront les inscrits.');

        return $this->render('emails/lettre.html.twig', ['c' => $c, 'desinscription' => null]);
    }

    #[Route('/{id<\d+>}/{action<essai|envoyer|supprimer>}', name: 'admin_campagne_action', methods: ['POST'])]
    public function action(Request $request, int $id, string $action, Lettre $lettre, LoggerInterface $logger): Response
    {
        $c = $this->trouver($id);
        $retour = $this->redirectToRoute('admin_campagne_edit', ['id' => $id]);
        if (!$this->isCsrfTokenValid('campagne'.$id, $request->request->getString('_token'))) {
            return $retour;
        }

        if ('essai' === $action) {
            /** @var User $user */
            $user = $this->getUser();
            try {
                $lettre->envoyer($c, $user->getEmail());
                $this->addFlash('succes', 'Essai envoyé à '.$user->getEmail().'.');
            } catch (\Throwable $e) {
                $logger->error('Essai non envoyé : '.$e->getMessage());
                $this->addFlash('erreur', "L'e-mail n'a pas pu partir : la messagerie du site n'est pas configurée correctement.");
            }

            return $retour;
        }

        if ('supprimer' === $action && Campagne::EN_COURS !== $c->getStatut()) {
            $this->em->remove($c);
            $this->addFlash('succes', 'La lettre a été supprimée.');
        } elseif ('envoyer' === $action && Campagne::BROUILLON === $c->getStatut() && $this->inscrits() > 0) {
            $c->lancer();
            $this->addFlash('succes', 'La lettre part dans les prochaines minutes.');
        }
        $this->em->flush();

        return $this->redirectToRoute('admin_campagnes');
    }

    private function trouver(int $id): Campagne
    {
        return $this->em->find(Campagne::class, $id) ?? throw $this->createNotFoundException();
    }

    private function inscrits(): int
    {
        return $this->em->getRepository(AbonneLettre::class)->count(['confirme' => true]);
    }
}
