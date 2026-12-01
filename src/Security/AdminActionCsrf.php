<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Identifiant du jeton CSRF d'une action personnalisée de l'admin : un jeton par action et par entité.
 *
 * Format admin_<entité>_<action>_<id> : <entité> est le nom court de la classe, <action> le nom de
 * l'action CRUD sans le nom de l'entité en suffixe, tous deux en snake_case.
 * Review, approveReview, 42 → admin_review_approve_42 ; Shipment, createLabel, 7 → admin_shipment_create_label_7.
 *
 * Partagé par le gabarit admin/action/post_with_csrf.html.twig (génération) et par
 * AdminActionCsrfTrait (vérification) : les deux reconstruisent l'identifiant à partir des mêmes données.
 * Jetons de session : ces identifiants ne figurent pas dans stateless_token_ids (config/packages/csrf.yaml).
 */
final class AdminActionCsrf
{
    /** Champ du formulaire POST qui porte le jeton, jamais l'URL. */
    public const FIELD = '_token';

    public static function tokenId(string $entityFqcn, string $crudAction, int|string $entityId): string
    {
        $separator = strrpos($entityFqcn, '\\');
        $entity = false === $separator ? $entityFqcn : substr($entityFqcn, $separator + 1);

        $action = $crudAction;
        if ($action !== $entity && str_ends_with($action, $entity)) {
            $action = substr($action, 0, -\strlen($entity));
        }

        return sprintf('admin_%s_%s_%s', self::snake($entity), self::snake($action), $entityId);
    }

    private static function snake(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }
}
