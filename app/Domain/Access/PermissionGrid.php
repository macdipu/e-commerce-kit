<?php

namespace App\Domain\Access;

use App\Addons\Hooks;
use App\Domain\Access\Permission as P;
use App\Domain\ShopTypes\Modules;

/**
 * How the Roles & permissions screen lays out the granular permissions: rows are
 * areas of the admin, columns are View / Create / Edit / Delete / Export. This is
 * presentation only. Every cell is exactly one existing Permission case, and the
 * permissions that fit no column are listed under "Other". Nothing here grants
 * anything: saving still goes through AccessManager::syncRolePermissions().
 */
final class PermissionGrid
{
    public const COLUMNS = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete', 'export' => 'Export'];

    /**
     * Sections of rows: section => [row label => [column => Permission]].
     *
     * @return array<string, array<string, array<string, P>>>
     */
    public static function sections(): array
    {
        return [
            'Sales' => [
                'Dashboard' => ['view' => P::ViewDashboard],
                'Reports' => ['view' => P::ViewReports],
                'Profit' => ['view' => P::ViewProfit],
                'Expenses' => ['edit' => P::ManageExpenses],
                'Orders' => ['view' => P::ManageOrders, 'create' => P::CreateOrders, 'edit' => P::EditOrders, 'export' => P::ExportOrders],
                'Staff discounts & order prices' => ['edit' => P::GiveDiscounts],
                'Incomplete checkouts' => ['view' => P::ManageIncompleteCheckouts],
                ...(Modules::on('counter') ? ['Counter sales' => ['create' => P::SellAtCounter]] : []),
                ...(Modules::on('restaurant') ? ['Kitchen screen' => ['edit' => P::UseKitchen]] : []),
                ...(Modules::on('riders') ? ['Own deliveries' => ['edit' => P::DeliverOrders], 'Delivery staff & their cash' => ['edit' => P::ManageRiders]] : []),
            ],
            'Catalog' => [
                'Products' => ['view' => P::ManageProducts, 'create' => P::CreateProducts, 'edit' => P::EditProducts, 'delete' => P::DeleteProducts, 'export' => P::ExportProducts],
                'Product page design' => ['edit' => P::DesignProductPages],
                'Categories & tags' => ['edit' => P::ManageCategories],
                'Stock' => ['edit' => P::ManageInventory],
                'Suppliers & purchases' => ['edit' => P::ManagePurchases],
            ],
            'Customers' => [
                'Customers' => ['view' => P::ManageCustomers, 'export' => P::ExportCustomers],
                ...(Modules::on('wholesale') ? ['Wholesale prices' => ['edit' => P::ManageWholesale]] : []),
                ...(Modules::on('due') ? ['Buying on account' => ['edit' => P::ManageCredit]] : []),
                'Reviews' => ['edit' => P::ManageReviews],
                'Product questions' => ['edit' => P::ManageQuestions],
            ],
            'Marketing & content' => [
                'Coupons & offers' => ['edit' => P::ManageCoupons, 'export' => P::ExportMarketing],
                'Landing pages' => ['edit' => P::ManageLandingPages],
                'Pages, banners & menus' => ['edit' => P::ManageContent],
            ],
            'Team' => [
                'Employees' => ['edit' => P::ManageEmployees],
                'Roles & permissions' => ['edit' => P::ManagePermissions],
                'Audit log' => ['view' => P::ViewAuditLog, 'export' => P::ExportAuditLog],
            ],
            'Settings' => [
                'Business & website' => ['edit' => P::ManageSettings],
                'Payments' => ['edit' => P::ManagePaymentGateways],
                'Couriers' => ['edit' => P::ManageCourierIntegrations],
                'SMS & Telegram' => ['edit' => P::ManageSms],
                'Tracking & pixels' => ['edit' => P::ManageTracking],
                'Fraud rules & courier records' => ['edit' => P::ManageFraudRules],
                'Order management (EcomDrive)' => ['edit' => P::ManageOrderSync],
                'Updates & system' => ['edit' => P::ManageUpdates],
                'Resource usage' => ['view' => P::ViewResources],
            ],
        ];
    }

    /**
     * Permissions that are not a plain View/Create/Edit/Delete/Export of an area, then those of add-ons.
     *
     * @return list<P|AddonPermission>
     */
    public static function other(): array
    {
        $inGrid = [];
        foreach (self::sections() as $rows) {
            foreach ($rows as $cells) {
                foreach ($cells as $permission) {
                    $inGrid[] = $permission;
                }
            }
        }

        return [
            ...array_values(array_filter(P::cases(), fn (P $p) => ! in_array($p, $inGrid, true) && $p->module() === null)),
            ...array_values(app(Hooks::class)->permissions()),
        ];
    }
}
