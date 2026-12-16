<?php

namespace App\Form\Admin;

use App\Entity\Entreprise;
use App\Entity\EntrepriseAlertConfig;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class AdminEntrepriseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'Nom',
            'constraints' => [
                new NotBlank(message: 'Le nom est requis.'),
                new Length(max: 180),
            ],
            'attr' => ['class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary'],
        ]);

        /** @var Entreprise|null $entreprise */
        $entreprise = $options['data'] ?? null;
        if ($entreprise instanceof Entreprise && $entreprise->getId() !== null) {
            $builder->add('legacy', CheckboxType::class, [
                'label' => 'Ancienne donnée (masquée par défaut)',
                'required' => false,
                'help' => 'Décochez pour promouvoir ce client dans les listes opérationnelles.',
            ]);
        }

        if ($options['with_alerts'] && $options['time_credit_usage_alert'] instanceof EntrepriseAlertConfig) {
            $builder->add('timeCreditUsageAlert', TimeCreditUsageAlertConfigType::class, [
                'mapped' => false,
                'label' => false,
                'data' => $options['time_credit_usage_alert'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Entreprise::class,
            'with_alerts' => false,
            'time_credit_usage_alert' => null,
        ]);

        $resolver->setAllowedTypes('with_alerts', 'bool');
        $resolver->setAllowedTypes('time_credit_usage_alert', ['null', EntrepriseAlertConfig::class]);
    }
}
