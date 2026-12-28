<?php

declare(strict_types=1);

namespace App\Reglages;

use App\Ia\FournisseurIa;
use App\Ia\ParametresFournisseur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Range;

/** Bloc « IA utilisée » des réglages : l'IA choisie, puis (réglages avancés) le programme et le délai de chacune. */
final class ReglagesIaType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, FournisseurIa> $fournisseurs */
        $fournisseurs = $options['fournisseurs'];

        $builder->add('fournisseur', ChoiceType::class, [
            'label' => 'Votre IA',
            'required' => false,
            'placeholder' => 'Aucune',
            'choices' => array_keys($fournisseurs),
            'choice_label' => static fn (string $identifiant): string => self::libelle($fournisseurs[$identifiant]),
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

    private static function libelle(FournisseurIa $fournisseur): string
    {
        return $fournisseur->nom().($fournisseur->disponible() ? '' : ' (non installée)');
    }
}
