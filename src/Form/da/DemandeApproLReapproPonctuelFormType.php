<?php

namespace App\Form\da;

use App\Entity\da\DemandeApproL;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DemandeApproLReapproPonctuelFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('qteDem', TextType::class,  [
                'label' => false,
                'required' => false,
                'error_bubbling' => true, // affiché par form_errors(form) en haut de page
                'constraints' => [
                    new NotBlank(['message' => 'Toutes les quantités demandées doivent être renseignées.']),
                    new GreaterThan(['value' => 0, 'message' => 'Les quantités demandées doivent être strictement supérieures à 0.']),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => DemandeApproL::class,
        ]);
    }
}
