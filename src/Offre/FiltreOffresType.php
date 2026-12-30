<?php

declare(strict_types=1);

namespace App\Offre;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Filtres de la liste des offres : formulaire GET sans jeton CSRF (adresse partageable et rechargeable). */
final class FiltreOffresType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('texte', SearchType::class, ['label' => 'Recherche', 'required' => false, 'attr' => ['placeholder' => 'Intitulé, entreprise…']])
            ->add('source', ChoiceType::class, ['label' => 'Source', 'required' => false, 'placeholder' => 'Toutes', 'choices' => array_flip($options['sources'])])
            ->add('contrat', ChoiceType::class, ['label' => 'Contrat', 'required' => false, 'placeholder' => 'Tous', 'choices' => array_combine($options['contrats'], $options['contrats'])])
            ->add('lieu', ChoiceType::class, [
                'label' => 'Lieu',
                'required' => false,
                'placeholder' => 'Partout',
                'choices' => ['Full remote' => FiltreOffres::LIEU_REMOTE, 'Ma zone' => FiltreOffres::LIEU_ZONE],
            ])
            ->add('nouvellesSeulement', CheckboxType::class, ['label' => 'Nouvelles seulement', 'required' => false])
            ->add('masquerExpirees', CheckboxType::class, ['label' => 'Masquer les expirées', 'required' => false])
            ->add('ecartees', CheckboxType::class, ['label' => 'Voir les offres écartées', 'required' => false])
            ->add('tri', EnumType::class, [
                'class' => TriOffres::class,
                'choice_label' => static fn (TriOffres $tri): string => $tri->libelle(),
                'label' => 'Trier par',
                'required' => true,
                'placeholder' => false,
                'empty_data' => TriOffres::Ajout->value, // ancienne adresse, sans le champ « tri »
            ]);
        if ($options['avec_seuil']) {
            $builder->add('masquerSousSeuil', CheckboxType::class, ['label' => 'Masquer les offres sous ce seuil', 'required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => FiltreOffres::class, 'method' => 'GET', 'csrf_protection' => false, 'allow_extra_fields' => true, 'avec_seuil' => false]); // « recherche » (lien des notifications) n'est pas un champ
        $resolver->setRequired(['sources', 'contrats']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
