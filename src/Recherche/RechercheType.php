<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Profil\Form\ListeTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Formulaire d'une recherche : intitulés (un par ligne), mode full remote ou ville + rayon, active. */
final class RechercheType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add($builder->create('intitules', TextareaType::class, [
                'label' => 'Intitulés de poste',
                'help' => 'Un intitulé par ligne.',
                'attr' => ['rows' => 4],
                'invalid_message' => 'Indiquez au moins un intitulé de poste.',
            ])->addModelTransformer(new ListeTransformer()))
            ->add('remote', ChoiceType::class, [
                'label' => 'Où chercher',
                'expanded' => true,
                'choices' => ['Full remote' => true, 'Ville + rayon' => false],
            ])
            ->add('ville', TextType::class, [
                'label' => 'Ville',
                'required' => false,
                'help' => 'Vide : la ville par défaut (Planification) s\'applique.',
            ])
            ->add('rayonKm', IntegerType::class, [
                'label' => 'Rayon (km)',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 500, 'step' => 5],
            ])
            ->add('active', CheckboxType::class, ['label' => 'Recherche active', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('data_class', Recherche::class);
    }
}
