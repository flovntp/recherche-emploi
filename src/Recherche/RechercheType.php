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
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Formulaire d'une recherche (R52) : titre, intitulés (séparés par une ligne, une virgule ou « ou »), mode full remote
 * ou ville + rayon, filtres (salaire, seuil de concordance), notifications, active.
 */
final class RechercheType extends AbstractType
{
    public const AIDE_INTITULES = 'Un par ligne, ou séparés par une virgule ou par « ou ». Ils forment une seule recherche : une offre qui correspond à l\'un d\'eux est retenue. Pour le télétravail, ajoutez aussi l\'intitulé en anglais : beaucoup d\'offres à distance sont publiées ainsi.';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, [
                'label' => 'Titre de la recherche',
                'empty_data' => '',
                'constraints' => [new NotBlank(message: 'Donnez un titre à la recherche.')],
                'attr' => ['maxlength' => 200, 'autocomplete' => 'off'],
            ])
            ->add($builder->create('intitules', TextareaType::class, [
                'label' => 'Intitulés de poste',
                'help' => self::AIDE_INTITULES,
                'attr' => ['rows' => 4],
                'invalid_message' => 'Indiquez au moins un intitulé de poste.',
            ])->addModelTransformer(new ListeTransformer()));
        $this->ajouterLieu($builder);
        $this->ajouterFiltres($builder);
        $builder
            ->add('notifier', CheckboxType::class, ['label' => 'Me prévenir des nouvelles offres', 'required' => false])
            ->add('active', CheckboxType::class, ['label' => 'Recherche active', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('data_class', Recherche::class);
    }

    private function ajouterLieu(FormBuilderInterface $builder): void
    {
        $builder
            ->add('remote', ChoiceType::class, [
                'label' => 'Où chercher',
                'expanded' => true,
                'choices' => ['Full remote' => true, 'Ville + rayon' => false],
            ])
            ->add('ville', TextType::class, [
                'label' => 'Ville',
                'required' => false,
                'help' => 'Vide : la ville choisie dans Événements s\'applique, s\'il y en a une.',
            ])
            ->add('rayonKm', IntegerType::class, [
                'label' => 'Rayon (km)',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 500, 'step' => 5],
            ]);
    }

    private function ajouterFiltres(FormBuilderInterface $builder): void
    {
        $salaire = ['required' => false, 'attr' => ['min' => 0, 'step' => 1000, 'inputmode' => 'numeric']];
        $builder
            ->add('salaireMin', IntegerType::class, $salaire + ['label' => 'Salaire minimum (€ par an)'])
            ->add('salaireMax', IntegerType::class, $salaire + ['label' => 'Salaire maximum (€ par an)'])
            ->add('inclureSansSalaire', CheckboxType::class, ['label' => 'Inclure les offres sans salaire indiqué', 'required' => false])
            ->add('seuilConcordance', IntegerType::class, [
                'label' => 'Seuil de concordance avec votre profil',
                'required' => false,
                'attr' => ['min' => 0, 'max' => 100, 'step' => 5],
            ])
            ->add('masquerSousSeuil', CheckboxType::class, ['label' => 'Masquer les offres sous ce seuil', 'required' => false]);
    }
}
