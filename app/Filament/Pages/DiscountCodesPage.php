<?php

namespace App\Filament\Pages;

use App\Models\SubscriptionDiscountCode;
use App\Models\SubscriptionPlan;
use App\Models\SiteSetting;
use App\Services\Activation;
use App\Services\DiscountCodes;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** I codici sconto del mese, gli stessi che vedono i leader. Solo admin. */
class DiscountCodesPage extends Page
{
    protected static ?string $slug = 'codici-sconto';
    protected static ?string $navigationLabel = 'Codici sconto';
    protected static ?string $title = 'Codici sconto';
    protected static string|\UnitEnum|null $navigationGroup = 'Abbonamenti';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;
    protected string $view = 'filament.pages.discount-codes';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super-admin', 'admin-community']);
    }

    public function replaceCode(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $code = app(DiscountCodes::class)->replace(SubscriptionDiscountCode::query()->usable()->findOrFail($id), auth()->user());

        Notification::make()->title('Nuovo codice: ' . $code->code)->body('Quello di prima non funziona più.')->success()->send();
    }

    protected function getViewData(): array
    {
        return [
            'codes' => app(DiscountCodes::class)->current(auth()->user()),
            'message' => fn (SubscriptionDiscountCode $code) => app(DiscountCodes::class)->message($code, auth()->user()),
            'plansReady' => SubscriptionPlan::query()->where('is_active', true)->where('price_yearly', '>', 0)->exists(),
            'required' => filled(SiteSetting::get(Activation::SINCE)),
            'paymentInfo' => filled(SiteSetting::get(Activation::PAYMENT_INFO)),
            'yearlyPrice' => DiscountCodes::yearlyPrice(),
        ];
    }
}
