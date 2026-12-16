<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\EntrepriseAlertConfig;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class TimeCreditUsageAlertConfigType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('enabled', CheckboxType::class, [
                'label' => 'Activer l’alerte crédit temps',
                'required' => false,
                'help' => 'Envoie un email et affiche un bandeau aux clients lorsque le seuil est atteint.',
            ])
            ->add('thresholdPercent', IntegerType::class, [
                'label' => 'Seuil d’utilisation (%)',
                'required' => true,
                'constraints' => [
                    new NotNull(message: 'Le seuil est requis.'),
                    new Range(min: 1, max: 100, notInRangeMessage: 'Le seuil doit être entre {{ min }} et {{ max }} %.'),
                ],
                'attr' => [
                    'min' => 1,
                    'max' => 100,
                    'class' => 'mt-2 block w-full max-w-[8rem] rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary',
                ],
                'help' => 'Par défaut 75 %. L’alerte se déclenche dès que le pourcentage de temps consommé atteint ce seuil.',
            ])
            ->add('recipientEmailsAsText', TextareaType::class, [
                'label' => 'Emails destinataires',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => "alerte@exemple.com\nautre@exemple.com",
                    'class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary',
                ],
                'help' => 'Un email par ligne (virgules acceptées). Obligatoire si l’alerte est activée.',
                'constraints' => [
                    new Callback($this->validateEmailsWhenEnabled(...)),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EntrepriseAlertConfig::class,
        ]);
    }

    public function validateEmailsWhenEnabled(mixed $value, ExecutionContextInterface $context): void
    {
        $form = $context->getRoot();
        $enabled = false;

        if ($form->has('timeCreditUsageAlert') && $form->get('timeCreditUsageAlert')->has('enabled')) {
            $enabled = (bool) $form->get('timeCreditUsageAlert')->get('enabled')->getData();
        } elseif ($form->has('enabled')) {
            $enabled = (bool) $form->get('enabled')->getData();
        }

        if (!$enabled) {
            return;
        }

        $text = trim((string) $value);
        if ($text === '') {
            $context->buildViolation('Indiquez au moins un email destinataire lorsque l’alerte est activée.')
                ->addViolation();

            return;
        }

        $lines = preg_split('/[\r\n,;]+/', $text) ?: [];
        $valid = 0;
        foreach ($lines as $line) {
            $email = strtolower(trim($line));
            if ($email === '') {
                continue;
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $context->buildViolation(sprintf('Adresse email invalide : %s', $email))
                    ->addViolation();

                continue;
            }
            ++$valid;
        }

        if ($valid === 0) {
            $context->buildViolation('Indiquez au moins un email destinataire valide.')
                ->addViolation();
        }
    }
}
