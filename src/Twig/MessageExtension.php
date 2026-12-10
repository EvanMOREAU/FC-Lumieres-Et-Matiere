<?php

namespace App\Twig;

use App\Repository\MessageRepository;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Nombre de lettres non lues, affiché dans le menu de l'administration. */
class MessageExtension extends AbstractExtension
{
    public function __construct(private readonly MessageRepository $messages)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('fc_nouvelles_lettres', $this->messages->compterNouveaux(...))];
    }
}
