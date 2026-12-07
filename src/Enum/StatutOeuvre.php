<?php

namespace App\Enum;

enum StatutOeuvre: string
{
    case Disponible = 'disponible';
    case Vendue = 'vendue';
    case Commande = 'commande';

    /** Libellé complet, affiché dans le cartel. */
    public function label(): string
    {
        return match ($this) {
            self::Disponible => 'Disponible',
            self::Vendue => 'En collection privée',
            self::Commande => 'Réalisée sur commande',
        };
    }

    /** Libellé court, affiché sur les vignettes. */
    public function court(): string
    {
        return match ($this) {
            self::Disponible => 'Disponible',
            self::Vendue => 'Collection privée',
            self::Commande => 'Sur commande',
        };
    }

    /** Ordre d'accrochage dans la galerie : disponibles d'abord. */
    public function ordre(): int
    {
        return match ($this) {
            self::Disponible => 0,
            self::Commande => 1,
            self::Vendue => 2,
        };
    }
}
