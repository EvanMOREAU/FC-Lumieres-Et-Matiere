<?php

namespace App\Form;

use App\Entity\Oeuvre;
use App\Entity\Salle;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire (en assistant) d'une catégorie ou sous-catégorie. */
class SalleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Salle $salle */
        $salle = $builder->getData();

        $builder
            ->add('parent', EntityType::class, [
                'class' => Salle::class,
                'query_builder' => static fn ($r) => $r->createQueryBuilder('s')->where('s.parent IS NULL')->andWhere('s.id != :moi')->setParameter('moi', $salle->getId() ?? 0)->orderBy('s.position', 'ASC'),
                'choice_label' => 'nom',
                'placeholder' => 'Aucune : c\'est une catégorie principale',
                'required' => false,
                'label' => 'Catégorie principale',
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'attr' => ['placeholder' => 'ex. Océan', 'maxlength' => 120],
                'constraints' => [new Assert\NotBlank(message: 'Donnez un nom à cette catégorie.')],
            ])
            ->add('accroche', TextType::class, [
                'label' => 'Une phrase pour la présenter',
                'required' => false,
                'attr' => ['placeholder' => 'ex. Entre écume et profondeur', 'maxlength' => 255],
                'help' => 'Elle apparaît sous le nom, sur la page des galeries.',
            ])
            ->add('intro', TextareaType::class, [
                'label' => 'Présentation de la catégorie',
                'required' => false,
                'attr' => ['rows' => 5, 'placeholder' => "L'intention de cette collection, en quelques lignes…"],
                'help' => 'Affichée en haut de la galerie, avant les œuvres.',
            ]);

        if ($salle->getId()) {
            $choix = [];
            foreach ($salle->getOeuvres() as $o) {
                /** @var Oeuvre $o */
                $choix[$o->getTitre()] = $o->getSlug();
            }
            $builder->add('couverture', ChoiceType::class, [
                'label' => 'Œuvre mise en avant',
                'required' => false,
                'placeholder' => 'Automatique (la première œuvre)',
                'choices' => $choix,
                'help' => "L'œuvre qui représente cette catégorie.",
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Salle::class]);
    }
}
