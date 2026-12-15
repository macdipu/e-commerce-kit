<?php

namespace App\Domain\Printing;

use Illuminate\Support\Facades\Storage;

/**
 * Printing choices from Settings → Printing, plus the shop details every
 * design prints (from Settings → Business). Nothing here is hard-coded per
 * shop: each owner sets their own designs, notes and footer.
 *
 * Keys: print.invoice_design, print.sticker_design, print.by_courier
 * (courier key => [invoice, sticker]), print.shipping_note, print.header_text,
 * print.sku_prefix.
 */
final class PrintSettings
{
    public static function invoiceDesign(?string $courier = null): string
    {
        return self::designFor('invoice', $courier);
    }

    public static function stickerDesign(?string $courier = null): string
    {
        return self::designFor('sticker', $courier);
    }

    /** The courier's own choice when set, else the shop default, else the built-in default. */
    public static function designFor(string $kind, ?string $courier = null): string
    {
        $byCourier = self::byCourier();
        if ($courier !== null && PrintDesigns::exists($byCourier[$courier][$kind] ?? null, $kind)) {
            return (string) $byCourier[$courier][$kind];
        }

        $default = (string) settings('print.'.$kind.'_design', '');
        if (PrintDesigns::exists($default, $kind)) {
            return $default;
        }

        return $kind === 'invoice' ? PrintDesigns::DEFAULT_INVOICE : PrintDesigns::DEFAULT_STICKER;
    }

    /** @return array<string, array{invoice?: string, sticker?: string}> */
    public static function byCourier(): array
    {
        $map = settings('print.by_courier', []);
        if (is_string($map)) {
            $map = json_decode($map, true);
        }

        return is_array($map) ? $map : [];
    }

    /**
     * Shop details for the printouts.
     *
     * @return array{name: string, shop: string, tagline: string, logo: string|null, address: string, phone: string, email: string, website: string, facebook: string, bin: string, header: string, footer: string, shippingNote: string, credit: string}
     */
    public static function shop(): array
    {
        $shop = (string) settings('business.name', config('app.name'));
        $logo = (string) settings('business.logo_path', '');
        $site = (string) (settings('site.url') ?: config('app.url'));

        return [
            'name' => (string) (settings('business.invoice_name') ?: $shop),
            'shop' => $shop,
            'tagline' => (string) settings('business.tagline', ''),
            'logo' => $logo !== '' ? Storage::disk('public')->url($logo) : null,
            'address' => (string) settings('business.address', ''),
            'phone' => (string) settings('business.phone', ''),
            'email' => (string) settings('business.email', ''),
            'website' => (string) preg_replace('#^https?://(www\.)?#', '', rtrim($site, '/')),
            'facebook' => (string) preg_replace('#^https?://(www\.)?#', '', rtrim((string) settings('business.facebook_url', ''), '/')),
            'bin' => (string) settings('business.bin', ''),
            'header' => (string) settings('print.header_text', ''),
            'footer' => (string) settings('business.invoice_footer', ''),
            'shippingNote' => (string) settings('print.shipping_note', ''),
            // NOTICE (AGPL-3.0 section 7(b)): keep this credit on invoices.
            'credit' => 'Powered by HelloSquare',
        ];
    }

    public static function skuPrefix(): string
    {
        return (string) settings('print.sku_prefix', '');
    }
}
