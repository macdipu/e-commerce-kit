<?php

namespace App\Domain\Access;

use App\Domain\Access\Permission as P;

/**
 * Default roles and their default permissions. These are only starting
 * points: a Super Admin can change any role's permissions in the admin panel,
 * and sync never removes permissions an admin has granted.
 */
enum Role: string
{
    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Manager = 'manager';
    case Sales = 'sales';
    case Support = 'support';
    case Moderator = 'moderator';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::Manager => 'Manager',
            self::Sales => 'Sales Team',
            self::Support => 'Customer Support',
            self::Moderator => 'Moderator',
        };
    }

    /** One-line summary shown on Roles & permissions until the owner writes their own. */
    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Full access to everything.',
            self::Admin => 'Runs the shop day to day. Cannot change roles or install updates.',
            self::Manager => 'Products, orders, customers and marketing. No settings.',
            self::Sales => 'Takes and handles orders and customers.',
            self::Support => 'Answers customers and updates order status.',
            self::Moderator => 'Reviews, questions and shop pages.',
        };
    }

    /** @return list<P> */
    public function defaultPermissions(): array
    {
        return match ($this) {
            // Super Admin passes every check through Gate::before; the
            // explicit list keeps the role meaningful in the database.
            self::SuperAdmin => P::cases(),
            self::Admin => array_values(array_filter(
                P::cases(),
                fn (P $p) => ! in_array($p, [P::ManagePermissions, P::ManageUpdates, P::DeliverOrders], true),
            )),
            self::Manager => [
                P::ViewDashboard, P::ViewReports,
                P::ManageProducts, P::CreateProducts, P::EditProducts, P::DesignProductPages, P::ManageCategories, P::ManageInventory, P::ManagePurchases,
                P::ManageOrders, P::UpdateOrderStatus, P::CreateOrders, P::EditOrders, P::GiveDiscounts, P::ManageIncompleteCheckouts, P::SellAtCounter, P::UseKitchen, P::ManageRiders,
                P::ManageCustomers, P::ViewCustomerPhone, P::CheckCourierRecords,
                P::ManageCoupons, P::ManageLandingPages, P::ManageReviews, P::ManageQuestions, P::ManageContent,
                P::ExportOrders, P::ExportProducts, P::ExportCustomers, P::ExportMarketing,
            ],
            self::Sales => [
                P::ViewDashboard, P::ManageOrders, P::UpdateOrderStatus, P::CreateOrders, P::EditOrders, P::GiveDiscounts,
                P::ManageIncompleteCheckouts, P::SellAtCounter, P::UseKitchen, P::ManageCustomers, P::ViewCustomerPhone, P::CheckCourierRecords,
            ],
            self::Support => [
                P::ViewDashboard, P::ManageOrders, P::UpdateOrderStatus,
                P::ManageCustomers, P::ViewCustomerPhone, P::CheckCourierRecords, P::ManageQuestions,
            ],
            self::Moderator => [
                P::ViewDashboard, P::ManageReviews, P::ManageQuestions, P::ManageContent,
            ],
        };
    }
}
