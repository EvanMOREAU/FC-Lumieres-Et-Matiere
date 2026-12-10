<?php

namespace App\Form;

use App\Entity\Exposition;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire (en assistant) d'un événement : exposition, salon, portes ouvertes, rendez-vous. */
class ExpositionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', ChoiceType::class, [
                'label' => "De quel type d'événement s'agit-il ?",
                'expanded' => true,
                'choices' => array_flip(Exposition::TYPES),
            ])
            ->add('titre', TextType::class, [
                'label' => 'Titre',
                'attr' => ['placeholder' => 'ex. Exposition personnelle', 'maxlength' => 160],
                'constraints' => [new Assert\NotBlank(message: 'Donnez un titre à cet événement.')],
            ])
            ->add('debut', DateType::class, [
                'label' => 'Premier jour',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\NotNull(message: 'Indiquez la date.')],
            ])
            ->add('fin', DateType::class, [
                'label' => 'Dernier jour',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'Laissez vide si ça ne dure qu\'une journée.',
            ])
            ->add('lieu', TextType::class, [
                'label' => 'Où ?',
                'required' => false,
                'attr' => ['placeholder' => 'ex. Galerie du Port — Granville'],
            ])
            ->add('note', TextareaType::class, [
                'label' => 'Informations pratiques',
                'required' => false,
                'attr' => ['rows' => 4, 'placeholder' => 'Horaires, vernissage, numéro de stand, inscription…'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Exposition::class, 'empty_data' => fn () => new Exposition('', new \DateTimeImmutable('today'))]);
    }
}
