<?php

namespace App\Form\Admin;

use App\Entity\Entreprise;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class AdminUserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $textFieldAttr = [
            'class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary',
            'placeholder' => 'Facultatif',
        ];

        $builder->add('email', EmailType::class, [
            'label' => 'Email',
            'constraints' => [new NotBlank()],
            'attr' => ['class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary'],
        ]);

        $builder->add('firstName', TextType::class, [
            'label' => 'Prénom',
            'required' => false,
            'constraints' => [new Length(max: 100)],
            'attr' => array_merge($textFieldAttr, ['autocomplete' => 'given-name']),
        ]);

        $builder->add('lastName', TextType::class, [
            'label' => 'Nom',
            'required' => false,
            'constraints' => [new Length(max: 100)],
            'attr' => array_merge($textFieldAttr, ['autocomplete' => 'family-name']),
        ]);

        $builder->add('primaryRole', ChoiceType::class, [
            'mapped' => false,
            'label' => 'Rôle',
            'data' => $options['primary_role_data'],
            'choices' => [
                'Administrateur 17b' => 'ROLE_17B_ADMIN',
                'Utilisateur 17b (périmètre limité)' => 'ROLE_17B_USER',
                'Administrateur client' => 'ROLE_CUSTOMER_ADMIN',
                'Utilisateur client' => 'ROLE_CUSTOMER_USER',
            ],
            'placeholder' => false,
            'attr' => ['class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary'],
        ]);

        $builder->add('entreprise', EntityType::class, [
            'class' => Entreprise::class,
            'choices' => $options['entreprise_choices'],
            'label' => 'Entreprise de rattachement',
            'placeholder' => '— Choisir —',
            'constraints' => [new NotBlank(message: 'Choisis une entreprise.')],
            'attr' => [
                'class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary',
                'data-entreprise-searchable' => '1',
                'data-placeholder' => '— Choisir une entreprise —',
            ],
        ]);

        $builder->add('managedEntreprises', EntityType::class, [
            'mapped' => false,
            'class' => Entreprise::class,
            'choices' => $options['client_entreprise_choices'],
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'data' => $options['managed_entreprises_data'],
            'label' => 'Entreprises clientes rattachées',
            'help' => 'Utilisateur 17b : périmètre d’accès. Administrateur 17b : préférences « mes clients » (filtre rapide, accès total conservé).',
            'choice_label' => 'name',
        ]);

        $builder->add('accessibleEntreprises', EntityType::class, [
            'mapped' => false,
            'class' => Entreprise::class,
            'choices' => $options['client_entreprise_choices'],
            'multiple' => true,
            'expanded' => false,
            'required' => false,
            'data' => $options['accessible_entreprises_data'],
            'label' => 'Entreprises supplémentaires accessibles',
            'help' => 'Comptes clients uniquement : en plus de l’entreprise de rattachement. Le client pourra basculer entre ces entreprises.',
            'choice_label' => 'name',
            'attr' => [
                'class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary',
                'data-entreprise-searchable' => '1',
                'data-placeholder' => 'Rechercher et sélectionner des entreprises',
                'data-admin-user-form-target' => 'accessibleSelect',
            ],
        ]);

        $builder->add('seoAccess', CheckboxType::class, [
            'mapped' => false,
            'required' => false,
            'data' => $options['seo_access_data'],
            'label' => 'Accès au module Suivi SEO',
            'help' => 'Ajoute le droit ROLE_17B_SEO (cumulable avec le rôle 17b). Le module reste masqué en production.',
        ]);

        $pwdConstraintsFirst = $options['require_password']
            ? [new NotBlank(message: 'Mot de passe requis.'), new Length(min: 8, max: 4096)]
            : [new Length(max: 4096)];

        $firstPwdField = [
            'label' => 'Mot de passe',
            'attr' => ['class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary'],
            'constraints' => $pwdConstraintsFirst,
        ];
        if (!$options['require_password']) {
            $firstPwdField['help'] = 'Laisser vide pour conserver le mot de passe actuel.';
        }

        $pwdOpts = [
            'type' => PasswordType::class,
            'mapped' => false,
            'first_options' => $firstPwdField,
            'second_options' => [
                'label' => 'Confirmation',
                'attr' => ['class' => 'mt-2 block w-full rounded bg-slate-100 px-3 py-2 text-slate-900 outline-none ring-1 ring-slate-200 focus:ring-2 focus:ring-brand-primary'],
                'constraints' => $options['require_password'] ? [new NotBlank()] : [],
            ],
            'invalid_message' => 'Les mots de passe doivent correspondre.',
        ];
        if (!$options['require_password']) {
            $pwdOpts['required'] = false;
        }
        $builder->add('plainPassword', RepeatedType::class, $pwdOpts);

    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'require_password' => true,
            'entreprise_choices' => [],
            'client_entreprise_choices' => [],
            'primary_role_data' => 'ROLE_CUSTOMER_USER',
            'managed_entreprises_data' => [],
            'accessible_entreprises_data' => [],
            'seo_access_data' => false,
        ]);
        $resolver->setAllowedTypes('entreprise_choices', 'array');
        $resolver->setAllowedTypes('client_entreprise_choices', 'array');
        $resolver->setAllowedTypes('primary_role_data', 'string');
        $resolver->setAllowedTypes('managed_entreprises_data', 'array');
        $resolver->setAllowedTypes('accessible_entreprises_data', 'array');
        $resolver->setAllowedTypes('seo_access_data', 'bool');
    }
}
