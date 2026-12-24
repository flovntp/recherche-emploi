<?php

declare(strict_types=1);

namespace App\Profil\Form;

use App\Profil\Normalisation;
use App\Profil\Profil;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Édition à la main du profil. Les listes se saisissent en zones de texte, une entrée par ligne. */
final class ProfilType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->ajouterIdentite($builder);
        $this->ajouterListes($builder);
        $builder->add('experiences', CollectionType::class, [
            'entry_type' => ExperienceType::class,
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'label' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Profil::class]);
    }

    private function ajouterIdentite(FormBuilderInterface $builder): void
    {
        $builder
            ->add('nomComplet', TextType::class, ['label' => 'Nom complet', 'required' => false])
            ->add('titre', TextType::class, ['label' => 'Titre professionnel', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'E-mail', 'required' => false])
            ->add('telephone', TextType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('ville', TextType::class, ['label' => 'Ville', 'required' => false])
            ->add('resume', TextareaType::class, ['label' => 'Résumé', 'required' => false, 'attr' => ['rows' => 5]]);
    }

    private function ajouterListes(FormBuilderInterface $builder): void
    {
        $zones = [
            'competences' => ['Compétences (séparées par des virgules)', new ListeTransformer(Normalisation::PAR_VIRGULE)],
            'formations' => ['Formations (une par ligne : Intitulé | Établissement | Année)', new EnregistrementsTransformer(['intitule', 'etablissement', 'annee'])],
            'langues' => ['Langues (une par ligne : Langue | Niveau)', new EnregistrementsTransformer(['langue', 'niveau'])],
            'liens' => ['Liens (un par ligne : Libellé | URL)', new EnregistrementsTransformer(['libelle', 'url'])],
        ];
        foreach ($zones as $nom => [$libelle, $transformer]) {
            $builder->add($nom, TextareaType::class, ['label' => $libelle, 'required' => false, 'attr' => ['rows' => 3]]);
            $builder->get($nom)->addModelTransformer($transformer);
        }
    }
}
