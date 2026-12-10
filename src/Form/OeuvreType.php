<?php

namespace App\Form;

use App\Entity\Oeuvre;
use App\Entity\Salle;
use App\Enum\StatutOeuvre;
use App\Repository\SalleRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire (en assistant) d'une œuvre. */
class OeuvreType extends AbstractType
{
    /** Vues photographiques : clé => [libellé, aide] */
    public const PHOTOS = [
        'ensemble' => ["Photo principale", "L'œuvre entière, de face, bien cadrée."],
        'detail' => ['Détail de la matière', 'Un gros plan : reliefs, feuille d\'or, cristaux…'],
        'situation' => ['L\'œuvre dans un intérieur', 'Accrochée chez un collectionneur ou dans une pièce.'],
        'aube' => ["Photographiée à l'aube", 'Facultatif'],
        'midi' => ['Photographiée à midi', 'Facultatif'],
        'crepuscule' => ['Photographiée au crépuscule', 'Facultatif'],
    ];

    public function __construct(private readonly SalleRepository $salles)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, [
                'label' => "Comment s'appelle cette œuvre ?",
                'attr' => ['placeholder' => 'ex. Marée d\'or', 'maxlength' => 160],
                'constraints' => [new Assert\NotBlank(message: 'Donnez un titre à votre œuvre.')],
            ])
            ->add('salle', EntityType::class, [
                'class' => Salle::class,
                'choices' => $this->salles->findTous(),
                'choice_label' => static fn (Salle $s) => ($s->getParent() ? '— ' : '').$s->getNom(),
                'label' => 'Dans quelle catégorie la ranger ?',
                'placeholder' => 'Choisir une catégorie…',
                'required' => false,
            ])
            ->add('nouvelle_categorie', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Nom de la nouvelle catégorie',
                'attr' => ['placeholder' => 'ex. Peinture sur verre', 'maxlength' => 120],
            ])
            ->add('nouvelle_parent', EntityType::class, [
                'mapped' => false,
                'required' => false,
                'class' => Salle::class,
                'choices' => array_values(array_filter($this->salles->findTous(), static fn (Salle $s) => null === $s->getParent())),
                'choice_label' => 'nom',
                'label' => 'La ranger dans une catégorie principale ?',
                'placeholder' => "Non, c'est une catégorie principale",
                'help' => 'Choisissez-en une pour créer une sous-catégorie.',
            ])
            ->add('statut', EnumType::class, [
                'class' => StatutOeuvre::class,
                'expanded' => true,
                'label' => 'Où en est cette œuvre ?',
                'choice_label' => static fn (StatutOeuvre $s) => $s->label(),
            ])
            ->add('prix', IntegerType::class, [
                'label' => 'Prix (en euros)',
                'required' => false,
                'attr' => ['placeholder' => 'ex. 1850', 'min' => 0, 'inputmode' => 'numeric'],
                'help' => "Affiché sur la fiche de l'œuvre tant qu'elle est disponible.",
                'constraints' => [new Assert\PositiveOrZero(message: 'Indiquez un prix valide.')],
            ])
            ->add('annee', IntegerType::class, [
                'label' => 'Année de création',
                'required' => false,
                'attr' => ['placeholder' => (string) date('Y'), 'min' => 1990, 'max' => (int) date('Y') + 1],
            ])
            ->add('forme', ChoiceType::class, [
                'label' => 'Forme',
                'expanded' => true,
                'choices' => ['Rectangulaire ou carrée' => Oeuvre::FORME_RECT, 'Ronde' => Oeuvre::FORME_ROND],
            ])
            ->add('largeur', NumberType::class, [
                'label' => 'Largeur (cm)',
                'html5' => true,
                'attr' => ['step' => '0.5', 'min' => 1],
                'help' => 'Pour une œuvre ronde : le diamètre.',
                'constraints' => [new Assert\NotBlank(message: 'Indiquez la largeur.'), new Assert\Positive(message: 'Indiquez une largeur valide.')],
            ])
            ->add('hauteur', NumberType::class, [
                'label' => 'Hauteur (cm)',
                'html5' => true,
                'attr' => ['step' => '0.5', 'min' => 1],
                'constraints' => [new Assert\NotBlank(message: 'Indiquez la hauteur.'), new Assert\Positive(message: 'Indiquez une hauteur valide.')],
            ])
            ->add('epaisseur', NumberType::class, [
                'label' => 'Épaisseur (cm)',
                'required' => false,
                'html5' => true,
                'attr' => ['step' => '0.5', 'min' => 0],
            ])
            ->add('technique', TextType::class, [
                'label' => 'Technique et matières',
                'required' => false,
                'attr' => ['placeholder' => "ex. Résine époxy, pigments nacrés, sable, feuille d'or"],
            ])
            ->add('support', TextType::class, [
                'label' => 'Support',
                'required' => false,
                'attr' => ['placeholder' => 'ex. Panneau de bois, toile sur châssis'],
            ])
            ->add('histoire', TextareaType::class, [
                'label' => "L'histoire de l'œuvre",
                'required' => false,
                'attr' => ['rows' => 6, 'placeholder' => "Ce qui vous a inspirée, le moment, l'émotion…"],
                'help' => 'Quelques phrases suffisent : elles accompagnent l\'œuvre sur le site.',
            ])
            ->add('pensee', TextareaType::class, [
                'label' => 'Une pensée poétique',
                'required' => false,
                'attr' => ['rows' => 3, 'placeholder' => "La mer ne revient jamais au même endroit,\nmais elle laisse toujours un peu de lumière."],
                'help' => 'Facultatif. Chaque retour à la ligne est conservé.',
            ])
            ->add('phare', CheckboxType::class, ['label' => "En faire l'œuvre phare de la page d'accueil", 'required' => false, 'help' => 'La grande image du haut de page. Une seule œuvre à la fois : elle remplace la précédente.'])
            ->add('accueil', CheckboxType::class, ['label' => "La montrer dans « Œuvres choisies » sur l'accueil", 'required' => false])
            ->add('parcoursAnnee', IntegerType::class, ['label' => 'Année d\'acquisition', 'required' => false])
            ->add('parcoursLieu', TextType::class, ['label' => 'Où vit-elle aujourd\'hui ?', 'required' => false, 'attr' => ['placeholder' => 'ex. Bretagne']])
            ->add('parcoursMot', TextareaType::class, ['label' => 'Un mot du collectionneur', 'required' => false, 'attr' => ['rows' => 3], 'help' => 'Avec son accord.']);

        foreach (self::PHOTOS as $vue => [$libelle, $aide]) {
            $builder
                ->add('photo_'.$vue, FileType::class, [
                    'label' => $libelle,
                    'help' => $aide,
                    'mapped' => false,
                    'required' => false,
                    'attr' => ['accept' => 'image/jpeg,image/png,image/webp', 'data-photo' => $vue],
                    'constraints' => [new Assert\Image(
                        maxSize: '15M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Choisissez une image JPEG, PNG ou WebP.',
                        maxSizeMessage: 'Cette photo est trop lourde (15 Mo maximum).',
                    )],
                ])
                ->add('retirer_'.$vue, CheckboxType::class, ['label' => 'Retirer cette photo', 'mapped' => false, 'required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Oeuvre::class]);
    }
}
