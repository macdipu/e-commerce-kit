<?php

namespace App\Domain\Access;

/**
 * The single source of truth for every permission in HelloSquare.
 *
 * Adding a permission: add a case here, give it a label and group, then run
 * `php artisan hellosquare:sync-permissions` (also runs on deploy/seed). Add-ons bring their own
 * permissions (AddonPermission, registered with App\Addons\Hooks); Permissions::all() lists both.
 * Always check permissions (never role names) in code: `can(Permission::X->value)`.
 */
enum Permission: string
{
    case ViewDashboard = 'dashboard.view';
    case ViewReports = 'reports.view';
    case ViewProfit = 'profit.view';
    case ManageExpenses = 'expenses.manage';

    case ManageProducts = 'products.manage';
    case CreateProducts = 'products.create';
    case EditProducts = 'products.edit';
    case DeleteProducts = 'products.delete';
    case DesignProductPages = 'products.design-page';
    case ManageCategories = 'categories.manage';
    case ManageInventory = 'inventory.manage';
    case ManagePurchases = 'purchases.manage';

    case ManageOrders = 'orders.manage';
    case UpdateOrderStatus = 'orders.update-status';
    case CreateOrders = 'orders.create';
    case EditOrders = 'orders.edit';
    case GiveDiscounts = 'orders.discount';
    case ManageIncompleteCheckouts = 'checkouts.manage';
    case SellAtCounter = 'counter.sell';
    case UseKitchen = 'kitchen.use';
    case DeliverOrders = 'deliveries.own';
    case ManageRiders = 'riders.manage';

    case ManageCourierPayouts = 'courier-payouts.manage';

    case ManageCustomers = 'customers.manage';
    case ViewCustomerPhone = 'customers.view-phone';
    case CheckCourierRecords = 'customers.courier-check';
    case ManageWholesale = 'wholesale.manage';
    case ManageCredit = 'credit.manage';

    case ManageCoupons = 'coupons.manage';
    case ManageLandingPages = 'landing-pages.manage';
    case ManageReviews = 'reviews.manage';
    case ManageQuestions = 'questions.manage';
    case ManageContent = 'content.manage';

    case ManageEmployees = 'employees.manage';
    case ManagePermissions = 'permissions.manage';
    case ViewAuditLog = 'audit-log.view';

    case ManageSettings = 'settings.manage';
    case ManagePaymentGateways = 'payment-gateways.manage';
    case ManageCourierIntegrations = 'courier-integrations.manage';
    case ManageSms = 'sms.manage';
    case ManageTracking = 'tracking.manage';
    case ManageFraudRules = 'fraud-rules.manage';
    case ManageOrderSync = 'order-sync.manage';
    case ManageUpdates = 'system.updates';
    case ViewResources = 'system.resources';

    // Download lists as CSV (the Export column in Roles & permissions).
    case ExportOrders = 'orders.export';
    case ExportProducts = 'products.export';
    case ExportCustomers = 'customers.export';
    case ExportMarketing = 'marketing.export';
    case ExportAuditLog = 'audit-log.export';

    public function label(): string
    {
        return match ($this) {
            self::ViewDashboard => 'View dashboard',
            self::ViewReports => 'View reports',
            self::ViewProfit => 'See what the shop earns (profit)',
            self::ManageExpenses => 'Record expenses',
            self::ManageProducts => 'Manage products (list & view)',
            self::CreateProducts => 'Create products',
            self::EditProducts => 'Edit products',
            self::DeleteProducts => 'Delete / archive products',
            self::DesignProductPages => 'Design product pages (pictures, HTML & CSS)',
            self::ManageCategories => 'Manage categories, tags & specifications',
            self::ManageInventory => 'Adjust stock',
            self::ManagePurchases => 'Buy stock from suppliers, and record what is paid to them',
            self::ManageOrders => 'Manage orders',
            self::UpdateOrderStatus => 'Update order status',
            self::CreateOrders => 'Create orders (phone orders)',
            self::EditOrders => 'Edit orders (products, customer details, charges)',
            self::GiveDiscounts => 'Give a staff discount or change product prices when creating or editing an order',
            self::ManageIncompleteCheckouts => 'View incomplete checkouts',
            self::SellAtCounter => 'Sell at the counter (when counter sales is on)',
            self::UseKitchen => 'Use the kitchen screen',
            self::DeliverOrders => 'Deliver orders (sees only the orders given to them, with the phone number)',
            self::ManageRiders => 'Give orders to delivery staff and take in their cash',
            self::ManageCourierPayouts => 'Match the cash couriers pay out (courier cash)',
            self::ManageCustomers => 'Manage customers',
            self::ViewCustomerPhone => 'View full customer phone numbers',
            self::CheckCourierRecords => 'Check the courier delivery record of a phone number',
            self::ManageWholesale => 'Set wholesale prices and who gets them',
            self::ManageCredit => 'Let customers buy on account, and record what they pay',
            self::ManageCoupons => 'Manage coupons & offers',
            self::ManageLandingPages => 'Manage landing pages',
            self::ManageReviews => 'Manage reviews',
            self::ManageQuestions => 'Answer product questions',
            self::ManageContent => 'Manage pages, banners & menus',
            self::ManageEmployees => 'Manage employees',
            self::ManagePermissions => 'Manage roles & permissions',
            self::ViewAuditLog => 'View audit log',
            self::ManageSettings => 'Manage business settings',
            self::ManagePaymentGateways => 'Manage payment gateways',
            self::ManageCourierIntegrations => 'Manage courier integrations',
            self::ManageSms => 'Manage SMS settings & templates',
            self::ManageTracking => 'Manage tracking & pixels',
            self::ManageFraudRules => 'Manage fraud rules',
            self::ManageOrderSync => 'Manage the order management connection (EcomDrive)',
            self::ManageUpdates => 'Install updates & see system status',
            self::ViewResources => 'See how much of the hosting the shop uses',
            self::ExportOrders => 'Export orders (CSV)',
            self::ExportProducts => 'Export products & categories (CSV)',
            self::ExportCustomers => 'Export customers & incomplete checkouts (CSV)',
            self::ExportMarketing => 'Export coupons & landing page results (CSV)',
            self::ExportAuditLog => 'Export the audit log (CSV)',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::ViewDashboard, self::ViewReports, self::ViewProfit, self::ManageExpenses => 'General',
            self::ManageProducts, self::CreateProducts, self::EditProducts,
            self::DeleteProducts, self::DesignProductPages, self::ManageCategories, self::ManageInventory, self::ManagePurchases, self::ExportProducts => 'Catalog',
            self::ManageOrders, self::UpdateOrderStatus, self::CreateOrders, self::EditOrders, self::GiveDiscounts,
            self::ManageIncompleteCheckouts, self::SellAtCounter, self::UseKitchen, self::DeliverOrders, self::ManageRiders, self::ManageCourierPayouts, self::ExportOrders => 'Orders',
            self::ManageCustomers, self::ViewCustomerPhone, self::CheckCourierRecords, self::ManageWholesale, self::ManageCredit, self::ExportCustomers => 'Customers',
            self::ManageCoupons, self::ManageLandingPages, self::ExportMarketing => 'Marketing',
            self::ManageReviews, self::ManageQuestions, self::ManageContent => 'Content',
            self::ManageEmployees, self::ManagePermissions, self::ViewAuditLog, self::ExportAuditLog => 'Team & security',
            self::ManageSettings, self::ManagePaymentGateways, self::ManageCourierIntegrations,
            self::ManageSms, self::ManageTracking, self::ManageFraudRules, self::ManageOrderSync,
            self::ManageUpdates, self::ViewResources => 'Settings & integrations',
        };
    }

    /** The part of the shop (Modules) this permission belongs to: hidden on Roles & permissions while it is off. */
    public function module(): ?string
    {
        return match ($this) {
            self::SellAtCounter => 'counter',
            self::UseKitchen => 'restaurant',
            self::DeliverOrders, self::ManageRiders => 'riders',
            self::ManageWholesale => 'wholesale',
            self::ManageCredit => 'due',
            default => null,
        };
    }

    /** @return array<string, list<self>> permissions grouped for the UI */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::cases() as $case) {
            $groups[$case->group()][] = $case;
        }

        return $groups;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
