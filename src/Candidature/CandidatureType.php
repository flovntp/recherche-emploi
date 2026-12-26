<?php

declare(strict_types=1);

namespace App\Candidature;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Formulaire d'une candidature : entreprise, intitulé et statut d'abord, le reste est facultatif. */
final class CandidatureType extends AbstractType
{
    private const DATE = ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('entreprise', TextType::class, ['label' => 'Entreprise *'])
            ->add('intitule', TextType::class, ['label' => 'Intitulé *'])
            ->add('statut', EnumType::class, ['label' => 'Statut', 'class' => StatutCandidature::class, 'choice_label' => static fn (StatutCandidature $s): string => $s->value])
            ->add('lien', UrlType::class, ['label' => 'Lien de l\'annonce', 'required' => false, 'default_protocol' => null])
            ->add('source', TextType::class, ['label' => 'Source', 'required' => false])
            ->add('dateEnvoi', DateType::class, self::DATE + ['label' => 'Date d\'envoi'])
            ->add('relancePrevue', DateType::class, self::DATE + ['label' => 'Relance prévue', 'help' => 'Vide : calculée à l\'envoi (délai réglable dans Réglages).'])
            ->add('dateEntretien', DateTimeType::class, self::DATE + ['label' => 'Date d\'entretien'])
            ->add('contact', TextType::class, ['label' => 'Contact', 'required' => false])
            ->add('localisation', TextType::class, ['label' => 'Localisation / télétravail', 'required' => false])
            ->add('remunerationMensuelle', IntegerType::class, ['label' => 'Rémunération brute mensuelle (€)', 'required' => false])
            ->add('cvFichier', TextType::class, ['label' => 'Version du CV (nom du fichier)', 'required' => false])
            ->add('notes', TextareaType::class, ['label' => 'Notes', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('data_class', DonneesCandidature::class);
    }
}
