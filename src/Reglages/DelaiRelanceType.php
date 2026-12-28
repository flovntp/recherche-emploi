<?php

declare(strict_types=1);

namespace App\Reglages;

use App\Candidature\PlanRelance;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

/** Bloc « Relance des candidatures » des réglages. */
final class DelaiRelanceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('relanceJours', IntegerType::class, [
            'label' => 'Délai de relance (jours après l\'envoi)',
            'help' => 'Une candidature passée à « Envoyée » est à relancer après ce délai.',
            'constraints' => [new NotBlank(), new Range(min: 1, max: PlanRelance::DELAI_MAX_JOURS)],
        ]);
        $builder->add('rappelRelances', CheckboxType::class, [
            'label' => 'Me prévenir le matin des relances à faire',
            'help' => 'Une seule notification par jour, à partir de 9 h (heure de Paris).',
            'required' => false,
        ]);
    }
}
