<?php

namespace App\Form;

/** Champ piège anti-spam : invisible pour les visiteurs, rempli par les robots. */
final class HoneypotOptions
{
    public const OPTIONS = [
        'label' => 'Ne pas remplir ce champ',
        'mapped' => false,
        'required' => false,
        'row_attr' => ['class' => 'champ-piege', 'aria-hidden' => 'true'],
        'attr' => ['tabindex' => '-1', 'autocomplete' => 'off'],
    ];
}
