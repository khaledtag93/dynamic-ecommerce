<?php

namespace App\Support;

use App\Models\User;

final class MerchantWorkspace
{
    // This registry describes existing entry points, not an authorization or entitlement engine.
    public static function tasks(User $user): array
    {
        $items = [
            ['id'=>'orders','title'=>'Orders','permission'=>'orders.view','route'=>'admin.orders.index','icon'=>'mdi-cart-outline'],
            ['id'=>'pos','title'=>'Point of Sale','permission'=>'pos.manage','route'=>'admin.pos.index','icon'=>'mdi-cash-register'],
            ['id'=>'shifts','title'=>'Cash Shift Review','permission'=>'pos.shifts.review','route'=>'admin.pos.shifts.index','icon'=>'mdi-cash-sync'],
            ['id'=>'catalog','title'=>'Products','permission'=>'catalog.manage','route'=>'admin.products.index','icon'=>'mdi-package-variant-closed'],
            ['id'=>'inventory','title'=>'Inventory','permission'=>'inventory.manage','route'=>'admin.inventory.index','icon'=>'mdi-warehouse'],
            ['id'=>'customers','title'=>'Customers','permission'=>'customers.manage','route'=>'admin.customers.index','icon'=>'mdi-account-group-outline'],
            ['id'=>'delivery','title'=>'Deliveries','permission'=>'delivery.view','route'=>'admin.deliveries.index','icon'=>'mdi-truck-fast-outline'],
            ['id'=>'payments','title'=>'Payments','permission'=>'payments.view','route'=>'admin.payments.index','icon'=>'mdi-credit-card-outline'],
            ['id'=>'support','title'=>'Customer Support','permission'=>'support.view','route'=>'admin.support.index','icon'=>'mdi-headset'],
            ['id'=>'growth','title'=>'Growth Engine','permission'=>'growth.view','route'=>'admin.growth.index','icon'=>'mdi-chart-line'],
            ['id'=>'team','title'=>'Employees','permission'=>'workforce.view','route'=>'admin.workforce.employees.index','icon'=>'mdi-account-group-outline'],
            ['id'=>'clock','title'=>'My time clock','permission'=>'workforce.clock','route'=>'admin.workforce.time-clock','icon'=>'mdi-clock-check-outline'],
            ['id'=>'payslips','title'=>'My payslips','permission'=>'workforce.payroll.self','route'=>'admin.workforce.payroll.my-payslips','icon'=>'mdi-receipt-text-outline'],
            ['id'=>'inbox','title'=>'Admin Inbox','permission'=>'notifications.view','route'=>'admin.notifications.index','icon'=>'mdi-bell-outline'],
        ];
        return array_values(array_filter($items, fn (array $item) => $user->hasPermission($item['permission'])));
    }

    public static function entries(User $user): array
    {
        $items = self::tasks($user);
        if (MerchantControlCenter::groups($user) !== []) {
            $items[] = ['id'=>'configuration','title'=>'Merchant Control Center','route'=>'admin.settings.control','icon'=>'mdi-cog-outline'];
        }
        return $items;
    }
}