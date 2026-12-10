<?php

namespace App\Controller\Admin;

use App\Service\ContenuManager;
use App\Twig\ContenuExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

class ReglagesController extends AbstractController
{
    #[Route('/admin/reglages', name: 'admin_reglages')]
    public function reglages(Request $request, ContenuManager $contenus): Response
    {
        $defauts = ContenuExtension::reglagesParDefaut();
        $donnees = [];
        foreach ($defauts as $k => $defaut) {
            $v = $contenus->get('reglage.'.$k);
            $donnees[$k] = null !== $v && '' !== $v ? $v : $defaut;
        }
        $donnees['ebauche'] = '0' !== ($contenus->get('reglage.ebauche') ?? '1');

        $texte = static fn (string $label, string $aide = '', array $extra = []) => ['label' => $label, 'help' => $aide, 'required' => false] + $extra;
        $form = $this->createFormBuilder($donnees)
            ->add('nom', TextType::class, $texte("Nom du site", "Affiché en haut de chaque page et dans l'onglet du navigateur."))
            ->add('accroche', TextType::class, $texte('Sous-titre', 'ex. Art fluide contemporain'))
            ->add('artiste', TextType::class, $texte("Nom de l'artiste"))
            ->add('email', EmailType::class, $texte('Adresse e-mail affichée sur le site', "Pour que vos visiteurs puissent vous écrire.", ['constraints' => [new Assert\Email(message: 'Cette adresse e-mail ne semble pas valide.')]]))
            ->add('atelier', TextType::class, $texte("Lieu de l'atelier", 'ex. Pirou – Normandie, France'))
            ->add('instagram', TextType::class, $texte('Lien Instagram', 'Collez l\'adresse complète de votre page.'))
            ->add('facebook', TextType::class, $texte('Lien Facebook'))
            ->add('pinterest', TextType::class, $texte('Lien Pinterest'))
            ->add('ebauche', CheckboxType::class, ['label' => 'Afficher le bandeau « ébauche » en haut du site', 'required' => false, 'help' => 'À décocher le jour de la mise en ligne.'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($form->getData() as $k => $v) {
                $contenus->set('reglage.'.$k, 'ebauche' === $k ? ($v ? '1' : '0') : trim((string) $v));
            }
            $this->addFlash('succes', 'Les réglages sont enregistrés.');

            return $this->redirectToRoute('admin_reglages');
        }

        return $this->render('admin/reglages.html.twig', ['form' => $form]);
    }
}
