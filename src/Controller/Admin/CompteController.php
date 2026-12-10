<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\AlerteSecurite;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

class CompteController extends AbstractController
{
    #[Route('/admin/compte', name: 'admin_compte')]
    public function compte(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em, FormFactoryInterface $formulaires, AlerteSecurite $alertes): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $profil = $formulaires->createNamedBuilder('profil', FormType::class, ['nom' => $user->getNom(), 'email' => $user->getEmail()], ['attr' => ['novalidate' => false]])
            ->add('nom', TextType::class, ['label' => 'Votre prénom', 'constraints' => [new Assert\NotBlank(message: 'Indiquez votre prénom.')]])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail de connexion', 'constraints' => [new Assert\NotBlank(), new Assert\Email()]])
            ->add('confirmation', PasswordType::class, ['label' => 'Mot de passe actuel', 'mapped' => false, 'help' => 'Demandé pour confirmer que c\'est bien vous.', 'attr' => ['autocomplete' => 'current-password']])
            ->getForm();
        $profil->handleRequest($request);
        if ($profil->isSubmitted() && $profil->isValid()) {
            $autre = $em->getRepository(User::class)->findOneBy(['email' => mb_strtolower($profil->get('email')->getData())]);
            if (!$hasher->isPasswordValid($user, (string) $profil->get('confirmation')->getData())) {
                $profil->get('confirmation')->addError(new FormError('Ce n\'est pas votre mot de passe actuel.'));
            } elseif ($autre && $autre !== $user) {
                $profil->get('email')->addError(new FormError('Cette adresse est déjà utilisée.'));
            } else {
                $ancienne = $user->getEmail();
                $user->setNom($profil->get('nom')->getData())->setEmail($profil->get('email')->getData());
                $em->flush();
                if ($ancienne !== $user->getEmail()) {
                    $alertes->prevenir($user, 'Adresse de connexion modifiée', 'Nouvelle adresse : '.$user->getEmail(), $ancienne);
                }
                $this->addFlash('succes', 'Votre profil est à jour.');

                return $this->redirectToRoute('admin_compte');
            }
        }

        $mdp = $formulaires->createNamedBuilder('mdp')
            ->add('actuel', PasswordType::class, ['label' => 'Mot de passe actuel', 'attr' => ['autocomplete' => 'current-password']])
            ->add('nouveau', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'Nouveau mot de passe', 'help' => '14 caractères minimum : une phrase simple fonctionne très bien.', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => ['label' => 'Répétez le nouveau mot de passe', 'attr' => ['autocomplete' => 'new-password']],
                'invalid_message' => 'Les deux mots de passe ne sont pas identiques.',
                'constraints' => [
                    new Assert\NotBlank(message: 'Choisissez un mot de passe.'),
                    new Assert\Length(min: 14, max: 4096, minMessage: 'Au moins {{ limit }} caractères.'),
                    new Assert\PasswordStrength(message: 'Ce mot de passe est trop facile à deviner : allongez-le avec plusieurs mots.'),
                    new Assert\NotCompromisedPassword(message: 'Ce mot de passe figure dans des fuites connues : choisissez-en un autre.', skipOnError: true),
                ],
            ])
            ->getForm();
        $mdp->handleRequest($request);
        if ($mdp->isSubmitted() && $mdp->isValid()) {
            if (!$hasher->isPasswordValid($user, $mdp->get('actuel')->getData())) {
                $mdp->get('actuel')->addError(new FormError('Ce n\'est pas votre mot de passe actuel.'));
            } else {
                $user->setPassword($hasher->hashPassword($user, $mdp->get('nouveau')->getData()));
                $em->flush();
                $alertes->prevenir($user, 'Mot de passe modifié');
                $this->addFlash('succes', 'Votre mot de passe est changé.');

                return $this->redirectToRoute('admin_compte');
            }
        }

        return $this->render('admin/compte.html.twig', ['profil' => $profil, 'mdp' => $mdp]);
    }
}
