<?php

namespace App\Support;

use App\Models\User;

final class MerchantControlCenter
{
    public const PERMISSIONS = ['settings.manage', 'payments.settings', 'permissions.manage', 'deploy.manage', 'imports.manage'];

    public static function groups(User $user): array
    {
        $groups = [
            'appearance' => ['title' => 'Store appearance & content', 'items' => [
                ['id'=>'branding', 'title'=>'Brand & Identity', 'permission'=>'settings.manage', 'route'=>'admin.settings.branding', 'pattern'=>'admin.settings.branding', 'icon'=>'mdi-palette-outline'],
                ['id'=>'content', 'title'=>'Store content', 'permission'=>'settings.manage', 'route'=>'admin.settings.content', 'pattern'=>'admin.settings.content*', 'icon'=>'mdi-file-document-edit-outline'],
            ]],
            'commerce' => ['title' => 'Commerce setup', 'items' => [
                ['id'=>'payments', 'title'=>'Payment methods', 'permission'=>'payments.settings', 'route'=>'admin.settings.payments', 'pattern'=>'admin.settings.payments*', 'icon'=>'mdi-credit-card-settings-outline'],
                ['id'=>'shipping', 'title'=>'Shipping setup', 'permission'=>'settings.manage', 'route'=>'admin.settings.shipping.methods', 'pattern'=>'admin.settings.shipping.*', 'icon'=>'mdi-truck-cargo-container'],
            ]],
            'channels' => ['title' => 'Communication channels', 'items' => [
                ['id'=>'whatsapp', 'title'=>'WhatsApp Channel', 'permission'=>'settings.manage', 'route'=>'admin.settings.whatsapp', 'pattern'=>'admin.settings.whatsapp*', 'icon'=>'mdi-whatsapp'],
                ['id'=>'notifications', 'title'=>'Notification Center', 'permission'=>'settings.manage', 'route'=>'admin.settings.notifications', 'pattern'=>'admin.settings.notifications*', 'icon'=>'mdi-bell-cog-outline'],
            ]],
            'governance' => ['title' => 'Access & operator tools', 'items' => [
                ['id'=>'permissions', 'title'=>'Roles & Permissions', 'permission'=>'permissions.manage', 'route'=>'admin.permissions.index', 'pattern'=>'admin.permissions.*', 'icon'=>'mdi-shield-account-outline'],
                ['id'=>'imports', 'title'=>'Data Imports', 'permission'=>'imports.manage', 'route'=>'admin.imports.index', 'pattern'=>'admin.imports.*', 'icon'=>'mdi-database-import-outline'],
                ['id'=>'deploy', 'title'=>'Deploy Center', 'permission'=>'deploy.manage', 'route'=>'admin.settings.deploy-center', 'pattern'=>'admin.settings.deploy-center*', 'icon'=>'mdi-rocket-launch-outline'],
            ]],
        ];
        foreach ($groups as &$group) {
            $group['items'] = array_values(array_filter($group['items'], fn (array $item) => $user->hasPermission($item['permission'])));
        }
        unset($group);

        return array_filter($groups, fn (array $group) => $group['items'] !== []);
    }

    public static function isWorkspaceRoute(): bool
    {
        return request()->routeIs('admin.settings.control', 'admin.settings.branding', 'admin.settings.content*', 'admin.settings.shipping.*', 'admin.settings.payments*', 'admin.settings.whatsapp*', 'admin.settings.notifications*', 'admin.settings.deploy-center*', 'admin.permissions.*', 'admin.imports.*');
    }
}
