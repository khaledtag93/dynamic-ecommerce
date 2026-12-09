<?php

namespace App\Support;

use App\Models\User;

final class StaffLanding
{
    /** Existing read-only entry routes, never grant access or create a POS cart. */
    public static function routeFor(User $user): string
    {
        foreach ([
            'dashboard.view' => 'admin.dashboard',
            'settings.manage' => 'admin.settings.control',
            'payments.settings' => 'admin.settings.control',
            'catalog.manage' => 'admin.categories.index',
            'orders.view' => 'admin.orders.index',
            'delivery.view' => 'admin.deliveries.index',
            'inventory.manage' => 'admin.purchases.index',
            'purchasing.settlements.manage' => 'admin.purchases.index',
            'customers.manage' => 'admin.customers.index',
            'support.view' => 'admin.support.index',
            'payments.view' => 'admin.payments.index',
            'workforce.view' => 'admin.workforce.employees.index',
            'growth.view' => 'admin.growth.index',
            'reviews.manage' => 'admin.reviews.index',
            'imports.manage' => 'admin.imports.index',
            'notifications.view' => 'admin.notifications.index',
        ] as $permission => $route) {
            if ($user->hasPermission($permission)) {
                return $route;
            }
        }

        // No known safe landing: preserve access checks rather than force a 403.
        return 'frontend.home';
    }
}
