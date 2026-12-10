<?php

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

class CompteController extends AbstractController
{
    #[Route('/admin/compte', name: 'admin_compte')]
    public function compte(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $profil = $this->createFormBuilder(['nom' => $user->getNom(), 'email' => $user->getEmail()], ['attr' => ['novalidate' => false]])
            ->add('nom', TextType::class, ['label' => 'Votre prénom', 'constraints' => [new Assert\NotBlank(message: 'Indiquez votre prénom.')]])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail de connexion', 'constraints' => [new Assert\NotBlank(), new Assert\Email()]])
            ->getForm();
        $profil->handleRequest($request);
        if ($profil->isSubmitted() && $profil->isValid()) {
            $autre = $em->getRepository(User::class)->findOneBy(['email' => mb_strtolower($profil->get('email')->getData())]);
            if ($autre && $autre !== $user) {
                $profil->get('email')->addError(new FormError('Cette adresse est déjà utilisée.'));
            } else {
                $user->setNom($profil->get('nom')->getData())->setEmail($profil->get('email')->getData());
                $em->flush();
                $this->addFlash('succes', 'Votre profil est à jour.');

                return $this->redirectToRoute('admin_compte');
            }
        }

        $mdp = $this->createFormBuilder()
            ->add('actuel', PasswordType::class, ['label' => 'Mot de passe actuel', 'attr' => ['autocomplete' => 'current-password']])
            ->add('nouveau', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'Nouveau mot de passe', 'help' => '12 caractères minimum : une phrase simple fonctionne très bien.', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => ['label' => 'Répétez le nouveau mot de passe', 'attr' => ['autocomplete' => 'new-password']],
                'invalid_message' => 'Les deux mots de passe ne sont pas identiques.',
                'constraints' => [new Assert\NotBlank(message: 'Choisissez un mot de passe.'), new Assert\Length(min: 12, minMessage: 'Au moins {{ limit }} caractères.')],
            ])
            ->getForm();
        $mdp->handleRequest($request);
        if ($mdp->isSubmitted() && $mdp->isValid()) {
            if (!$hasher->isPasswordValid($user, $mdp->get('actuel')->getData())) {
                $mdp->get('actuel')->addError(new FormError('Ce n\'est pas votre mot de passe actuel.'));
            } else {
                $user->setPassword($hasher->hashPassword($user, $mdp->get('nouveau')->getData()));
                $em->flush();
                $this->addFlash('succes', 'Votre mot de passe est changé.');

                return $this->redirectToRoute('admin_compte');
            }
        }

        return $this->render('admin/compte.html.twig', ['profil' => $profil, 'mdp' => $mdp]);
    }
}
