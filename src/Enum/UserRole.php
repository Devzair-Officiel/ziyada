<?php

namespace App\Enum;

/**
 * Enumération des rôles utilisateur de la boutique (client, opérateur, administrateur, super administrateur) avec leur hiérarchie.
 */
enum UserRole: string
{
    case User       = 'ROLE_USER';
    case Operator   = 'ROLE_OPERATOR';
    case Admin      = 'ROLE_ADMIN';
    case SuperAdmin = 'ROLE_SUPER_ADMIN';

    public function label(): string
    {
        return match($this) {
            self::User       => 'Utilisateur (client)',
            self::Operator   => 'Opérateur',
            self::Admin      => 'Administrateur',
            self::SuperAdmin => 'Super administrateur',
        };
    }

    /** Retourne les rôles effectifs incluant la hiérarchie */
    public function impliedRoles(): array
    {
        return match($this) {
            self::User       => ['ROLE_USER'],
            self::Operator   => ['ROLE_OPERATOR', 'ROLE_USER'],
            self::Admin      => ['ROLE_ADMIN', 'ROLE_USER'],
            self::SuperAdmin => ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_USER'],
        };
    }
}
