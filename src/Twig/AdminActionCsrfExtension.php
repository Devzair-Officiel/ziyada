<?php

declare(strict_types=1);

namespace App\Twig;

use App\Security\AdminActionCsrf;
use EasyCorp\Bundle\EasyAdminBundle\Dto\ActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Identifiant du jeton CSRF d'une action personnalisée de l'admin, pour csrf_token() dans le gabarit
 * admin/action/post_with_csrf.html.twig. Voir AdminActionCsrf.
 */
final class AdminActionCsrfExtension extends AbstractExtension
{
    /**
     * @return array<int, TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_action_csrf_id', [$this, 'tokenId']),
        ];
    }

    public function tokenId(ActionDto $action, EntityDto $entity): string
    {
        $crudAction = $action->getCrudActionName();
        $entityId = $entity->getPrimaryKeyValue();
        if (null === $crudAction || !\is_int($entityId) && !\is_string($entityId)) {
            throw new \LogicException(sprintf('L\'action « %s » doit viser une action CRUD et une entité enregistrée.', $action->getName()));
        }

        return AdminActionCsrf::tokenId($entity->getFqcn(), $crudAction, $entityId);
    }
}
