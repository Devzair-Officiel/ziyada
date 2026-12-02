<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * Suppression d'un compte depuis l'admin : réservée au super administrateur, jamais sur un compte
 * super administrateur (qui ne se gère que par la commande app:create-user) ni sur son propre
 * compte.
 *
 * EasyAdmin pose cette question avec le compte visé, aussi bien pour afficher le bouton
 * « Supprimer » d'une ligne que pour exécuter la suppression (refus : 403).
 */
final class UserAccountVoter extends Voter
{
    public const DELETE = 'USER_DELETE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::DELETE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $currentUser = $token->getUser();
        if (!$subject instanceof User || !$currentUser instanceof User) {
            return false;
        }

        if (!$this->accessDecisionManager->decide($token, ['ROLE_SUPER_ADMIN'])) {
            return false;
        }

        return !\in_array('ROLE_SUPER_ADMIN', $subject->getRoles(), true)
            && $subject->getId() !== $currentUser->getId();
    }
}
