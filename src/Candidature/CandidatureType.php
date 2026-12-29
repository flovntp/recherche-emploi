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
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire d'une candidature : entreprise, intitulé et statut d'abord, le reste est facultatif. Avec une offre liée
 * (offre_liee), ce qui vient de l'annonce n'est pas saisissable : envoyés de force, ces champs sont ignorés.
 */
final class CandidatureType extends AbstractType
{
    private const DATE = ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['offre_liee']) {
            $builder
                ->add('entreprise', TextType::class, ['label' => 'Entreprise *'])
                ->add('intitule', TextType::class, ['label' => 'Intitulé *'])
                ->add('lien', UrlType::class, ['label' => 'Lien de l\'annonce', 'required' => false, 'default_protocol' => null])
                ->add('source', TextType::class, ['label' => 'Source', 'required' => false])
                ->add('localisation', TextType::class, ['label' => 'Localisation / télétravail', 'required' => false]);
        }
        $builder
            ->add('statut', EnumType::class, ['label' => 'Statut', 'class' => StatutCandidature::class, 'choice_label' => static fn (StatutCandidature $s): string => $s->value])
            ->add('dateEnvoi', DateType::class, self::DATE + ['label' => 'Date d\'envoi'])
            ->add('relancePrevue', DateType::class, self::DATE + ['label' => 'Relance prévue', 'help' => 'Vide : calculée à l\'envoi (délai réglable dans Réglages).'])
            ->add('dateEntretien', DateTimeType::class, self::DATE + ['label' => 'Date d\'entretien'])
            ->add('contact', TextType::class, ['label' => 'Contact', 'required' => false])
            ->add('remunerationMensuelle', IntegerType::class, ['label' => 'Rémunération brute mensuelle (€)', 'required' => false])
            ->add('cvFichier', TextType::class, ['label' => 'Version du CV (nom du fichier)', 'required' => false])
            ->add('notes', TextareaType::class, ['label' => 'Notes', 'required' => false]);
        if ($options['avec_annonce']) {
            $builder->add('annonce', TextareaType::class, [
                'label' => 'Texte de l\'annonce',
                'required' => false,
                'help' => 'Collez toute l\'annonce : elle sert au CV adapté et à la lettre.',
                'attr' => ['rows' => 8, 'maxlength' => DonneesCandidature::ANNONCE_MAX],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DonneesCandidature::class,
            'offre_liee' => false,
            'avec_annonce' => false,
            'allow_extra_fields' => static fn (Options $o): bool => $o['offre_liee'],
            // Une valeur verrouillée déjà invalide en base n'empêche pas d'enregistrer le reste.
            'validation_groups' => static fn (Options $o): ?array => $o['offre_liee'] ? [DonneesCandidature::GROUPE_OFFRE_LIEE] : null,
        ]);
        $resolver->setAllowedTypes('offre_liee', 'bool');
        $resolver->setAllowedTypes('avec_annonce', 'bool');
    }
}
