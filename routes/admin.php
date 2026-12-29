<?php

/*
|--------------------------------------------------------------------------
| Admin panel routes
|--------------------------------------------------------------------------
| Prefixed with ADMIN_PATH, named "admin.*", and protected by auth +
| staff.active (bootstrap/app.php). Every route ALSO needs a permission
| check: route middleware here, and again inside Livewire actions.
*/

use App\Domain\Access\Permission as P;
use App\Domain\Reports\Attention;
use App\Http\Controllers\Admin\AttentionController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\LandingPreviewController;
use App\Http\Controllers\Admin\LandingVideoController;
use App\Http\Controllers\Admin\OrderSearchController;
use App\Http\Controllers\Admin\SocialConnectController;
use App\Livewire\Admin;
use Illuminate\Support\Facades\Route;

// Top bar bell: read state. Each item's own permission is checked in AttentionController
// (Attention::definitions), so a person can only mark or open what they may see.
Route::middleware('throttle:60,1')->controller(AttentionController::class)->group(function () {
    $keys = implode('|', array_keys(Attention::definitions()));
    Route::post('/attention/read', 'readAll')->name('attention.read-all');
    Route::post('/attention/{key}/read', 'read')->where('key', $keys)->name('attention.read');
    Route::post('/attention/{key}/open', 'open')->where('key', $keys)->name('attention.open');
});

Route::livewire('/', Admin\Dashboard::class)
    ->middleware('can:'.P::ViewDashboard->value)
    ->name('dashboard');

// Catalog
Route::livewire('/products', Admin\Products\Index::class)
    ->middleware('can:'.P::ManageProducts->value)
    ->name('products.index');
Route::livewire('/products/create', Admin\Products\Form::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::CreateProducts->value])
    ->name('products.create');
Route::livewire('/products/{product}/edit', Admin\Products\Form::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::EditProducts->value])
    ->name('products.edit');
Route::livewire('/products/{product}/page', Admin\Products\PageDesign::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::DesignProductPages->value])
    ->name('products.page');
Route::livewire('/categories', Admin\Categories\Index::class)
    ->middleware('can:'.P::ManageCategories->value)
    ->name('categories.index');
Route::livewire('/brands', Admin\Catalog\Brands::class)
    ->middleware('can:'.P::ManageProducts->value)
    ->name('brands.index');
Route::livewire('/inventory', Admin\Inventory\Index::class)
    ->middleware('can:'.P::ManageInventory->value)
    ->name('inventory.index');

// Media library
Route::livewire('/media', Admin\Media\Index::class)
    ->middleware('can:'.P::ManageMedia->value)
    ->name('media.index');
Route::post('/media/videos', [LandingVideoController::class, 'store'])
    ->middleware(['can:'.P::ManageMedia->value, 'throttle:240,1'])
    ->name('media.video');

// Profit & expenses
Route::livewire('/reports/profit', Admin\Reports\Profit::class)
    ->middleware('can:'.P::ViewProfit->value)
    ->name('reports.profit');
Route::livewire('/reports', Admin\Reports\Index::class)
    ->middleware('can:'.P::ViewReports->value)
    ->name('reports.index');
Route::livewire('/expenses', Admin\Reports\Expenses::class)
    ->middleware('can:'.P::ManageExpenses->value)
    ->name('expenses.index');
// Accounts (Phase B5): cash accounts, due ledger, journal, cash-flow report
Route::livewire('/accounts/cash', Admin\Reports\CashAccounts::class)
    ->middleware('can:'.P::ManageExpenses->value)
    ->name('accounts.cash');
Route::livewire('/accounts/due', Admin\Reports\DueLedger::class)
    ->middleware('can:'.P::ManageExpenses->value)
    ->name('accounts.due');
Route::livewire('/accounts/journal', Admin\Reports\Journal::class)
    ->middleware('can:'.P::ManageExpenses->value)
    ->name('accounts.journal');
Route::livewire('/reports/cash-flow', Admin\Reports\CashFlow::class)
    ->middleware('can:'.P::ViewProfit->value)
    ->name('reports.cash-flow');
// Purchasing: suppliers + purchase orders (stock comes in through these).
Route::livewire('/suppliers', Admin\Purchasing\Suppliers::class)
    ->middleware('can:'.P::ManageInventory->value)
    ->name('suppliers.index');
Route::livewire('/purchase-orders', Admin\Purchasing\Purchases::class)
    ->middleware('can:'.P::ManageInventory->value)
    ->name('purchases.index');

// Orders & customers
Route::livewire('/orders', Admin\Orders\Index::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('orders.index');
Route::livewire('/orders/create', Admin\Orders\Create::class)
    ->middleware('can:'.P::CreateOrders->value)
    ->name('orders.create');
Route::get('/orders/search', OrderSearchController::class)
    ->middleware(['can:'.P::ManageOrders->value, 'throttle:120,1'])
    ->name('orders.search');
Route::get('/orders/invoices', InvoiceController::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('orders.invoices');
Route::post('/orders/printed', [InvoiceController::class, 'printed'])
    ->middleware(['can:'.P::ManageOrders->value, 'throttle:60,1'])
    ->name('orders.printed');
Route::get('/print/preview', [InvoiceController::class, 'preview'])
    ->middleware('throttle:300,1')
    ->name('print.preview');
Route::livewire('/settings/printing', Admin\Settings\Printing::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.printing');
Route::livewire('/orders/{order}/edit', Admin\Orders\Edit::class)
    ->middleware('can:'.P::EditOrders->value)
    ->name('orders.edit');
Route::livewire('/orders/{order}', Admin\Orders\Show::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('orders.show');
// POS: fast counter sales. Same permission as creating an order by hand.
Route::livewire('/pos', Admin\Pos\Terminal::class)
    ->middleware('can:'.P::CreateOrders->value)
    ->name('pos');
Route::livewire('/customers', Admin\Customers\Index::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('customers.index');
Route::livewire('/customers/courier-check', Admin\Customers\CourierCheck::class)
    ->middleware('can:'.P::CheckCourierRecords->value)
    ->name('customers.check');
Route::livewire('/customers/carts-wishlists', Admin\Customers\CartsWishlists::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('customers.carts');
Route::livewire('/customers/{customer}', Admin\Customers\Show::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('customers.show');
// Customer groups (Phase B1)
Route::livewire('/customers/groups', Admin\Customers\Groups::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('customers.groups');
// Incomplete checkouts live on the orders page now (Incomplete tab); old links and bookmarks land there.
Route::get('/incomplete-checkouts', fn () => redirect()->route('admin.orders.index', ['status' => 'incomplete']))->name('checkouts.index');
Route::livewire('/settings/delivery', Admin\Settings\Delivery::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.delivery');

// Marketing
Route::livewire('/landing-pages', Admin\Landing\Index::class)
    ->middleware('can:'.P::ManageLandingPages->value)
    ->name('landing.index');
Route::livewire('/landing-pages/{landingPage:id}/edit', Admin\Landing\Edit::class)
    ->middleware('can:'.P::ManageLandingPages->value)
    ->name('landing.edit');
Route::middleware('can:'.P::ManageLandingPages->value)->group(function () {
    // The builder's live preview (unsaved edits of the person editing) and template previews.
    Route::get('/landing-pages/{landingPage:id}/live-preview', [LandingPreviewController::class, 'draft'])->name('landing.live-preview');
    Route::get('/landing-pages/templates/{template}/preview', [LandingPreviewController::class, 'template'])
        ->where('template', '[a-z_]+')->name('landing.template-preview');
    // Video upload in small pieces (see LandingVideoController).
    Route::post('/landing-pages/videos', [LandingVideoController::class, 'store'])
        ->middleware('throttle:240,1')->name('landing.video');
});
Route::livewire('/coupons', Admin\Marketing\Coupons::class)
    ->middleware('can:'.P::ManageCoupons->value)
    ->name('coupons.index');
// Promo SMS campaigns (Phase B1, feature 30)
Route::livewire('/marketing/sms-campaigns', Admin\Marketing\SmsCampaigns::class)
    ->middleware('can:'.P::ManageSms->value)
    ->name('marketing.sms-campaigns');
Route::livewire('/offers', Admin\Marketing\Offers::class)
    ->middleware('can:'.P::ManageCoupons->value)
    ->name('offers.index');
Route::livewire('/flash-sales', Admin\Marketing\FlashSales::class)
    ->middleware('can:'.P::ManageCoupons->value)
    ->name('flash-sales.index');

Route::livewire('/settings/couriers', Admin\Settings\Couriers::class)
    ->middleware('can:'.P::ManageCourierIntegrations->value)
    ->name('settings.couriers');
Route::livewire('/settings/payments', Admin\Settings\Payments::class)
    ->middleware('can:'.P::ManagePaymentGateways->value)
    ->name('settings.payments');
Route::livewire('/settings/customer-sign-in', Admin\Settings\CustomerSignIn::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.sign-in');
Route::livewire('/settings/telegram', Admin\Settings\Telegram::class)
    ->middleware('can:'.P::ManageSms->value)
    ->name('settings.telegram');
Route::livewire('/settings/order-management', Admin\Settings\OrderManagement::class)
    ->middleware('can:'.P::ManageOrderSync->value)
    ->name('settings.order-management');
Route::livewire('/settings/sms', Admin\Settings\Sms::class)
    ->middleware('can:'.P::ManageSms->value)
    ->name('settings.sms');
Route::livewire('/settings/courier-records', Admin\Settings\CourierRecords::class)
    ->middleware('can:'.P::ManageFraudRules->value)
    ->name('settings.courier-records');
Route::livewire('/settings/fraud', Admin\Settings\Fraud::class)
    ->middleware('can:'.P::ManageFraudRules->value)
    ->name('settings.fraud');
Route::livewire('/content/pages', Admin\Content\Pages::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.pages');
Route::livewire('/content/pages/new', Admin\Content\PageEdit::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.pages.create');
Route::livewire('/content/pages/{page:id}/edit', Admin\Content\PageEdit::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.pages.edit');
Route::livewire('/content/banners', Admin\Content\Banners::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.banners');
Route::livewire('/questions', Admin\Questions\Index::class)
    ->middleware('can:'.P::ManageQuestions->value)
    ->name('questions.index');
Route::livewire('/chatbot-conversations', Admin\Chatbot\Conversations::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('chatbot.conversations');
Route::livewire('/chatbot-knowledge', Admin\Chatbot\Knowledge::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('chatbot.knowledge');

Route::livewire('/reviews', Admin\Reviews\Index::class)
    ->middleware('can:'.P::ManageReviews->value)
    ->name('reviews.index');
Route::livewire('/settings/storefront', Admin\Settings\Storefront::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('settings.storefront');
Route::livewire('/settings/ai', Admin\Settings\Ai::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.ai');
Route::livewire('/settings/widgets', Admin\Settings\Widgets::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.widgets');
Route::livewire('/settings/social', Admin\Settings\Social::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.social');

// Facebook Login OAuth for the Social media page (easy connect — no token typing).
Route::get('/social/facebook/connect', [SocialConnectController::class, 'redirect'])
    ->middleware('can:'.P::ManageSettings->value)
    ->name('social.facebook.redirect');
Route::get('/social/facebook/callback', [SocialConnectController::class, 'callback'])
    ->middleware('can:'.P::ManageSettings->value)
    ->name('social.facebook.callback');
Route::get('/social/facebook/pages', [SocialConnectController::class, 'pages'])
    ->middleware('can:'.P::ManageSettings->value)
    ->name('social.facebook.pages');
Route::post('/social/facebook/pages', [SocialConnectController::class, 'choosePage'])
    ->middleware('can:'.P::ManageSettings->value)
    ->name('social.facebook.choose');
Route::livewire('/settings/tracking', Admin\Settings\TrackingSettings::class)
    ->middleware('can:'.P::ManageTracking->value)
    ->name('settings.tracking');

Route::livewire('/profile', Admin\Profile::class)->name('profile');

Route::livewire('/employees', Admin\Employees\Index::class)
    ->middleware('can:'.P::ManageEmployees->value)
    ->name('employees.index');
Route::livewire('/employees/create', Admin\Employees\Form::class)
    ->middleware('can:'.P::ManageEmployees->value)
    ->name('employees.create');
Route::livewire('/employees/{user}/edit', Admin\Employees\Form::class)
    ->middleware('can:'.P::ManageEmployees->value)
    ->name('employees.edit');

Route::livewire('/roles', Admin\Roles\Index::class)
    ->middleware('can:'.P::ManagePermissions->value)
    ->name('roles.index');
Route::livewire('/roles/{role}', Admin\Roles\Edit::class)
    ->middleware('can:'.P::ManagePermissions->value)
    ->name('roles.edit');

Route::livewire('/updates', Admin\System\Updates::class)
    ->middleware('can:'.P::ManageUpdates->value)
    ->name('updates');
Route::livewire('/settings/website', Admin\Settings\Website::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.website');
Route::livewire('/settings/email', Admin\Settings\Email::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.email');
Route::livewire('/settings/business', Admin\Settings\Business::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.business');

Route::livewire('/audit-log', Admin\AuditLogs\Index::class)
    ->middleware('can:'.P::ViewAuditLog->value)
    ->name('audit-log');
