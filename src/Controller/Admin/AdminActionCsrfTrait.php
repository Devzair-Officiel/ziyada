<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Security\AdminActionCsrf;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;

/**
 * Actions personnalisées de l'admin en POST, protégées par un jeton CSRF propre à l'action et à l'entité.
 *
 * Côté configuration : postWithCsrf() rend l'action par le gabarit admin/action/post_with_csrf.html.twig
 * (formulaire POST avec le jeton dans un champ caché), sur la liste (actions en ligne) et sur la fiche.
 * Côté action : la route n'accepte que POST (#[AdminRoute(options: ['methods' => ['POST']])]) et
 * denyUnlessValidActionToken() est appelé avant toute écriture.
 *
 * Ordre des contrôles : rôle (#[IsGranted] ou access_control), entité (404 d'EasyAdmin, avant
 * l'appel de l'action), jeton (403), puis l'action.
 */
trait AdminActionCsrfTrait
{
    private const POST_WITH_CSRF_TEMPLATE = 'admin/action/post_with_csrf.html.twig';

    /**
     * renderAsForm() en plus du gabarit : si les actions passent un jour en menu déroulant (qui ignore
     * le gabarit), le bouton reste un formulaire POST, refusé faute de jeton, et jamais un lien GET.
     */
    private static function postWithCsrf(Action $action): Action
    {
        return $action->renderAsForm()->setTemplatePath(self::POST_WITH_CSRF_TEMPLATE);
    }

    /**
     * 403 sans écriture ni redirection si le jeton du corps de la requête n'est pas celui de cette
     * action et de cette entité. Un jeton absent, vide ou non textuel (_token[]=…) est refusé avant
     * isCsrfTokenValid().
     */
    private function denyUnlessValidActionToken(AdminContext $context): void
    {
        $token = $context->getRequest()->request->all()[AdminActionCsrf::FIELD] ?? null;
        $crudAction = $context->getCrud()?->getCurrentAction();
        $entity = $context->getEntity();
        $entityId = $entity->getPrimaryKeyValue();

        if (
            !\is_string($token) || '' === $token
            || null === $crudAction
            || !\is_int($entityId) && !\is_string($entityId)
            || !$this->isCsrfTokenValid(AdminActionCsrf::tokenId($entity->getFqcn(), $crudAction, $entityId), $token)
        ) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
