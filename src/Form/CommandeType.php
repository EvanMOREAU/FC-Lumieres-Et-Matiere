<?php

namespace App\Form;

use App\Entity\Salle;
use App\Repository\SalleRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class CommandeType extends AbstractType
{
    public function __construct(private readonly SalleRepository $salles)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $univers = [];
        foreach ($this->salles->findBy([], ['position' => 'ASC']) as $s) {
            /** @var Salle $s */
            $univers[$s->getNom()] = $s->getSlug();
        }
        $univers['Autre / je ne sais pas'] = 'autre';

        $builder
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
            ->add('piece', ChoiceType::class, [
                'label' => 'Pour quelle pièce ?',
                'required' => false,
                'placeholder' => 'Choisir…',
                'choices' => array_combine($p = ['Salon', 'Chambre', 'Entrée', 'Bureau, espace professionnel', 'Autre'], $p),
            ])
            ->add('dimensions', TextType::class, [
                'label' => 'Dimensions souhaitées',
                'required' => false,
                'attr' => ['placeholder' => 'ex. 120 × 60 cm, ou « à définir »'],
                'constraints' => [new Assert\Length(max: 120)],
            ])
            ->add('univers', ChoiceType::class, [
                'label' => 'Univers qui vous inspire',
                'required' => false,
                'placeholder' => 'Choisir…',
                'choices' => $univers,
            ])
            ->add('budget', ChoiceType::class, [
                'label' => 'Budget envisagé',
                'required' => false,
                'placeholder' => 'Je ne sais pas encore',
                'choices' => array_combine($b = ['Moins de 800 €', '800 à 1 500 €', '1 500 à 3 000 €', 'Plus de 3 000 €'], $b),
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Votre projet, vos couleurs, vos souvenirs',
                'row_attr' => ['class' => 'champ champ--large'],
                'constraints' => [new Assert\NotBlank(message: 'Décrivez votre projet en quelques mots.'), new Assert\Length(max: 5000)],
            ])
            ->add('inspiration', HiddenType::class, ['required' => false])
            ->add('site_web', TextType::class, HoneypotOptions::OPTIONS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['attr' => ['class' => 'formulaire']]);
    }
}
