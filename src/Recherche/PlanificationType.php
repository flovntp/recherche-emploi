<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Reglages\Reglages;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Range;

/** Fréquence de la veille et zone par défaut des recherches (données : tableau). */
final class PlanificationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $frequences = [];
        foreach (Reglages::FREQUENCES as $n) {
            $frequences[1 === $n ? '1 fois par jour' : $n.' fois par jour'] = $n;
        }
        $builder
            ->add('executionsParJour', ChoiceType::class, ['label' => 'Fréquence de la veille', 'choices' => $frequences])
            ->add('villeParDefaut', TextType::class, ['label' => 'Ville par défaut', 'required' => false])
            ->add('rayonParDefautKm', IntegerType::class, [
                'label' => 'Rayon par défaut (km)',
                'required' => false,
                'constraints' => [new Range(min: 1, max: 500)],
            ]);
    }
}
