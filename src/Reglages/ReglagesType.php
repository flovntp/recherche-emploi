<?php

declare(strict_types=1);

namespace App\Reglages;

use App\Candidature\PlanRelance;
use App\Ia\FournisseurIa;
use App\Ia\ParametresFournisseur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

/** Formulaire des réglages : fournisseur d'IA actif, puis chemin du programme et délai de chaque fournisseur. */
final class ReglagesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, FournisseurIa> $fournisseurs */
        $fournisseurs = $options['fournisseurs'];

        $builder->add('fournisseur', ChoiceType::class, [
            'label' => 'Fournisseur d\'IA actif',
            'required' => false,
            'placeholder' => 'Aucun',
            'choices' => array_flip(array_map(static fn (FournisseurIa $f): string => $f->nom(), $fournisseurs)),
        ]);
        $builder->add('relanceJours', IntegerType::class, [
            'label' => 'Délai de relance (jours après l\'envoi)',
            'help' => 'Une candidature passée à « Envoyée » est à relancer après ce délai.',
            'constraints' => [new NotBlank(), new Range(min: 1, max: PlanRelance::DELAI_MAX_JOURS)],
        ]);
        $parametres = $builder->create('parametres', FormType::class, ['label' => false]);
        foreach ($fournisseurs as $identifiant => $fournisseur) {
            $parametres->add($identifiant, FormType::class, ['label' => $fournisseur->nom()])
                ->get($identifiant)
                ->add('binaire', TextType::class, ['label' => 'Chemin du programme (vide : valeur par défaut)', 'required' => false])
                ->add('delai', IntegerType::class, [
                    'label' => 'Délai maximal (secondes)',
                    'required' => false,
                    'constraints' => [new Range(min: ParametresFournisseur::DELAI_MIN, max: ParametresFournisseur::DELAI_MAX)],
                ]);
        }
        $builder->add($parametres);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('fournisseurs');
        $resolver->setAllowedTypes('fournisseurs', 'array');
    }
}
