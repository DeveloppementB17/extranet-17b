<?php

namespace App\Form\Seo;

use App\Entity\Entreprise;
use App\Entity\SeoIntervention;
use App\Entity\SeoInterventionType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

final class SeoInterventionForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fieldClass = 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary';

        $builder
            ->add('entreprise', EntityType::class, [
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
            ])
            ->add('type', EntityType::class, [
                'class' => SeoInterventionType::class,
                'choices' => $options['type_choices'],
                'choice_label' => 'name',
                'label' => 'Type',
                'placeholder' => '— Choisir —',
                'constraints' => [new NotBlank(message: 'Choisis un type.')],
                'attr' => [
                    'class' => $fieldClass,
                    'data-select-searchable' => '1',
                    'data-placeholder' => 'Rechercher un type…',
                ],
            ])
            ->add('status', ChoiceType::class, [
                'label' => 'Statut',
                'choices' => [
                    'Planifiée' => SeoIntervention::STATUS_PLANNED,
                    'Réalisée' => SeoIntervention::STATUS_DONE,
                ],
                'attr' => ['class' => $fieldClass],
            ])
            ->add('title', TextType::class, [
                'label' => 'Titre',
                'required' => false,
                'attr' => ['class' => $fieldClass, 'placeholder' => 'Facultatif'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => array_filter([
                    'class' => $fieldClass,
                    'rows' => $options['modal'] ? 5 : 8,
                    'data-controller' => $options['modal'] ? null : 'wysiwyg',
                    'data-wysiwyg-height-value' => $options['modal'] ? null : '280',
                ], static fn ($value) => $value !== null),
            ])
            ->add('durationValue', NumberType::class, [
                'label' => 'Durée',
                'mapped' => false,
                'required' => false,
                'scale' => 2,
                'constraints' => [new PositiveOrZero()],
                'attr' => [
                    'class' => $fieldClass,
                    'min' => 0,
                    'step' => 1,
                    'placeholder' => 'Facultatif',
                    'data-duration-unit-target' => 'value',
                    'data-action' => 'input->duration-unit#sync change->duration-unit#sync',
                ],
            ])
            ->add('durationUnit', HiddenType::class, [
                'mapped' => false,
                'data' => 'minutes',
                'attr' => ['data-duration-unit-target' => 'unit'],
            ])
            ->add('durationMinutes', HiddenType::class, [
                'required' => false,
                'attr' => ['data-duration-unit-target' => 'minutes'],
            ])
            ->add('plannedAt', DateType::class, [
                'label' => 'Date planifiée',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => $fieldClass],
            ])
            ->add('doneAt', DateType::class, [
                'label' => 'Date de réalisation',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => $fieldClass],
            ]);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (!\is_array($data)) {
                return;
            }

            $rawValue = $data['durationValue'] ?? null;
            if (\is_string($rawValue)) {
                $rawValue = str_replace([',', ' '], ['.', ''], trim($rawValue));
            }

            if ($rawValue === null || $rawValue === '') {
                $data['durationMinutes'] = null;
                $event->setData($data);

                return;
            }

            $value = is_numeric($rawValue) ? (float) $rawValue : 0.0;
            $unit = (string) ($data['durationUnit'] ?? 'minutes');
            $minutes = $unit === 'hours'
                ? (int) round($value * 60)
                : (int) round($value);

            $data['durationMinutes'] = max(0, $minutes);
            $event->setData($data);
        });

        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event): void {
            $intervention = $event->getData();
            if (!$intervention instanceof SeoIntervention) {
                return;
            }

            $form = $event->getForm();
            $minutes = $intervention->getDurationMinutes();
            if ($minutes === null) {
                $form->get('durationValue')->setData(null);
                $form->get('durationUnit')->setData('minutes');

                return;
            }

            if ($minutes >= 60 && $minutes % 60 === 0) {
                $form->get('durationValue')->setData($minutes / 60);
                $form->get('durationUnit')->setData('hours');
            } else {
                $form->get('durationValue')->setData((float) $minutes);
                $form->get('durationUnit')->setData('minutes');
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SeoIntervention::class,
            'entreprise_choices' => [],
            'type_choices' => [],
            'modal' => false,
        ]);
        $resolver->setAllowedTypes('entreprise_choices', 'array');
        $resolver->setAllowedTypes('type_choices', 'array');
        $resolver->setAllowedTypes('modal', 'bool');
    }
}
