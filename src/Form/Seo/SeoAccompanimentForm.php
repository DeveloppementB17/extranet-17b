<?php

namespace App\Form\Seo;

use App\Entity\Entreprise;
use App\Entity\SeoAccompaniment;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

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
            ->add('yearlyMinutes', IntegerType::class, [
                'label' => 'Enveloppe annuelle (minutes)',
                'constraints' => [new PositiveOrZero()],
                'attr' => ['class' => $fieldClass, 'min' => 0],
            ])
            ->add('monthlyMinutes', IntegerType::class, [
                'label' => 'Enveloppe mensuelle (minutes)',
                'constraints' => [new PositiveOrZero()],
                'attr' => ['class' => $fieldClass, 'min' => 0],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SeoAccompaniment::class,
            'with_entreprise' => true,
            'entreprise_choices' => [],
        ]);
        $resolver->setAllowedTypes('with_entreprise', 'bool');
        $resolver->setAllowedTypes('entreprise_choices', 'array');
    }
}
