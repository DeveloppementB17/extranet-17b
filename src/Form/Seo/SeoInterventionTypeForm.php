<?php

namespace App\Form\Seo;

use App\Entity\SeoInterventionType;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

final class SeoInterventionTypeForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fieldClass = 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary';

        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'constraints' => [
                    new NotBlank(message: 'Le nom est requis.'),
                    new Length(max: 120),
                ],
                'attr' => ['class' => $fieldClass],
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Ordre d’affichage',
                'constraints' => [new PositiveOrZero()],
                'attr' => ['class' => $fieldClass],
            ])
            ->add('developerReferent', EntityType::class, [
                'class' => User::class,
                'choices' => $options['staff_choices'],
                'choice_label' => static fn (User $user): string => $user->getDisplayName(),
                'label' => 'Référent développeur (sujet)',
                'help' => 'Dev responsable de ce type d’opti (robots.txt, sitemap…).',
                'required' => false,
                'placeholder' => '— Non défini —',
                'attr' => ['class' => $fieldClass],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Guide détaillé',
                'help' => 'Explique quoi faire, quels outils utiliser et comment vérifier le résultat.',
                'required' => false,
                'attr' => [
                    'class' => $fieldClass,
                    'rows' => 16,
                    'data-controller' => 'wysiwyg',
                    'data-wysiwyg-mode-value' => 'full',
                    'data-wysiwyg-height-value' => '480',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SeoInterventionType::class,
            'staff_choices' => [],
        ]);
        $resolver->setAllowedTypes('staff_choices', 'array');
    }
}
