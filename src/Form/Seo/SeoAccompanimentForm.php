<?php

namespace App\Form\Seo;

use App\Entity\Entreprise;
use App\Entity\SeoAccompaniment;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Component\Validator\Constraints\Range;

final class SeoAccompanimentForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fieldClass = 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary';

        if ($options['with_entreprise']) {
            $builder->add('entreprise', EntityType::class, [
                'class' => Entreprise::class,
                'choices' => $options['entreprise_choices'],
                'choice_label' => 'name',
                'label' => 'Entreprise',
                'placeholder' => '— Choisir —',
                'constraints' => [new NotBlank(message: 'Choisis une entreprise.')],
                'attr' => [
                    'class' => $fieldClass,
                    'data-entreprise-searchable' => '1',
                ],
            ]);
        }

        $builder
            ->add('enabled', CheckboxType::class, [
                'label' => 'Suivi SEO actif',
                'required' => false,
            ])
            ->add('dossierNumber', TextType::class, [
                'label' => 'N° de dossier',
                'required' => false,
                'constraints' => [new Length(max: 120)],
                'attr' => ['class' => $fieldClass, 'placeholder' => 'ex. 23/0497'],
            ])
            ->add('renewalMonth', ChoiceType::class, [
                'label' => 'Mois de renouvellement',
                'required' => false,
                'placeholder' => '— Mois —',
                'choices' => [
                    'Janvier' => 1,
                    'Février' => 2,
                    'Mars' => 3,
                    'Avril' => 4,
                    'Mai' => 5,
                    'Juin' => 6,
                    'Juillet' => 7,
                    'Août' => 8,
                    'Septembre' => 9,
                    'Octobre' => 10,
                    'Novembre' => 11,
                    'Décembre' => 12,
                ],
                'constraints' => [new Range(min: 1, max: 12)],
                'attr' => ['class' => $fieldClass],
            ])
            ->add('renewalYear', IntegerType::class, [
                'label' => 'Année de renouvellement',
                'required' => false,
                'constraints' => [new Range(min: 2000, max: 2100)],
                'attr' => ['class' => $fieldClass, 'min' => 2000, 'max' => 2100, 'placeholder' => 'ex. 2026'],
            ])
            ->add('yearlyHours', IntegerType::class, [
                'label' => 'Enveloppe annuelle (heures)',
                'help' => 'Indicateur annuel : le dépassement reste possible.',
                'constraints' => [new PositiveOrZero()],
                'attr' => ['class' => $fieldClass, 'min' => 0],
            ])
            ->add('projectManager', EntityType::class, [
                'class' => User::class,
                'choices' => $options['staff_choices'],
                'choice_label' => static fn (User $user): string => $user->getDisplayName(),
                'label' => 'Chef de projet',
                'help' => 'À solliciter pour confirmer des infos ou prioriser le site.',
                'required' => false,
                'placeholder' => '— Non défini —',
                'attr' => ['class' => $fieldClass],
            ])
            ->add('developerReferent', EntityType::class, [
                'class' => User::class,
                'choices' => $options['staff_choices'],
                'choice_label' => static fn (User $user): string => $user->getDisplayName(),
                'label' => 'Référent développeur (site)',
                'help' => 'Dev responsable de ce client / site.',
                'required' => false,
                'placeholder' => '— Non défini —',
                'attr' => ['class' => $fieldClass],
            ])
            ->add('priority', CheckboxType::class, [
                'label' => 'Site prioritaire (signalé avec CDP)',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SeoAccompaniment::class,
            'with_entreprise' => true,
            'entreprise_choices' => [],
            'staff_choices' => [],
        ]);
        $resolver->setAllowedTypes('with_entreprise', 'bool');
        $resolver->setAllowedTypes('entreprise_choices', 'array');
        $resolver->setAllowedTypes('staff_choices', 'array');
    }
}
