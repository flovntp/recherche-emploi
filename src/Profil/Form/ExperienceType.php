<?php

declare(strict_types=1);

namespace App\Profil\Form;

use App\Profil\Experience;
use App\Profil\Normalisation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ExperienceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('poste', TextType::class, ['label' => 'Poste', 'required' => false])
            ->add('entreprise', TextType::class, ['label' => 'Entreprise', 'required' => false])
            ->add('debut', TextType::class, ['label' => 'Début (AAAA-MM)', 'required' => false])
            ->add('fin', TextType::class, ['label' => 'Fin (vide si en cours)', 'required' => false])
            ->add('perimetre', TextareaType::class, ['label' => 'Périmètre (équipe, budget, responsabilités)', 'required' => false, 'attr' => ['rows' => 3]])
            ->add('resultats', TextareaType::class, ['label' => 'Résultats (un par ligne, chiffrés si possible)', 'required' => false, 'attr' => ['rows' => 4]])
            ->add('technologies', TextareaType::class, ['label' => 'Technologies (séparées par des virgules)', 'required' => false, 'attr' => ['rows' => 2]]);

        $builder->get('resultats')->addModelTransformer(new ListeTransformer());
        $builder->get('technologies')->addModelTransformer(new ListeTransformer(Normalisation::PAR_VIRGULE));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Experience::class]);
    }
}
