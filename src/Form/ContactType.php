<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ContactType extends AbstractType
{
    public const OBJETS = [
        'Une question' => 'question',
        'Acquérir une œuvre' => 'acquisition',
        'Une création sur commande' => 'commande',
        "Visiter l'atelier ou une exposition" => 'visite',
        'Presse, galerie, partenariat' => 'presse',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('objet', ChoiceType::class, ['label' => 'Objet', 'choices' => self::OBJETS])
            ->add('nom', TextType::class, [
                'label' => 'Votre nom',
                'attr' => ['autocomplete' => 'name'],
                'constraints' => [new Assert\NotBlank(message: 'Indiquez votre nom.'), new Assert\Length(max: 120)],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Votre e-mail',
                'attr' => ['autocomplete' => 'email'],
                'constraints' => [new Assert\NotBlank(message: 'Indiquez votre adresse e-mail.'), new Assert\Email(message: 'Cette adresse e-mail ne semble pas valide.')],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Votre message',
                'constraints' => [new Assert\NotBlank(message: 'Écrivez votre message.'), new Assert\Length(max: 5000)],
            ])
            ->add('oeuvre', HiddenType::class, ['required' => false])
            ->add('site_web', TextType::class, HoneypotOptions::OPTIONS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['attr' => ['class' => 'formulaire', 'style' => 'grid-template-columns:1fr']]);
    }
}
