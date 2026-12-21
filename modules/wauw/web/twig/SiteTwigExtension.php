<?php

namespace modules\wauw\web\twig;

use Craft;
use craft\commerce\elements\Order;
use craft\commerce\elements\Product;
use craft\commerce\Plugin as CommercePlugin;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\helpers\UrlHelper;
use DateTime;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

use modules\wauw\helpers\SepaQrCode;
use modules\wauw\services\ShippingPreview;
use modules\wauw\services\SpecSheetGenerator;
use modules\wauw\services\ViewingAvailability;
use modules\wauw\services\VipPreviews;
use verbb\formie\elements\Form;

class SiteTwigExtension extends AbstractExtension {
    public function getFunctions() {
        return [
            new TwigFunction('getTransformsMap', [$this, 'getTransformsMap']),
            new TwigFunction('isActive', [$this, 'isActive']),
            new TwigFunction('specSheetUrl', [$this, 'specSheetUrl']),
            new TwigFunction('shippingCostOptions', [$this, 'shippingCostOptions']),
            new TwigFunction('cartShippingOptions', [$this, 'cartShippingOptions']),
            new TwigFunction('currentCurrency', [$this, 'currentCurrency']),
            new TwigFunction('vipPreviewTeaserImage', [$this, 'vipPreviewTeaserImage']),
            new TwigFunction('vipPreviewReleaseDate', [$this, 'vipPreviewReleaseDate']),
            new TwigFunction('sepaQrCode', [$this, 'sepaQrCode']),
            new TwigFunction('populateBookAViewingSlots', [$this, 'populateBookAViewingSlots']),
        ];
    }

    public function getFilters(): array {
        return [
            new TwigFilter('inches', fn(?float $cm): ?float => $cm === null ? null : round($cm / 2.54, 1)),
            new TwigFilter('pounds', fn(?float $kg): ?float => $kg === null ? null : round($kg * 2.20462, 1)),
        ];
    }

    /**
     * @param Product $product
     * @return string|null
     */
    public function specSheetUrl(Product $product): ?string {
        if (!SpecSheetGenerator::assetFor($product)) {
            return null;
        }

        return UrlHelper::siteUrl("products/$product->slug/product-sheet", siteId: $product->siteId);
    }

    /**
     * @param array $widths
     * @param array $formats
     * @return array{format: mixed, width: mixed[]}
     */

    public function getTransformsMap(array $widths, array $formats = ['avif', 'webp']): array {
        $transforms = [];

        foreach ($formats as $format) {
            foreach ($widths as $width) {
                $transforms[] = ['width' => $width, 'format' => $format];
            }
        }
        
        return $transforms;
    }

    /**
     * Shipping method prices for the given destination, previewed for $product's
     * default variant alone (see ShippingPreview) -- independent of the visitor's cart.
     */
    public function shippingCostOptions(Product $product, ?string $country, ?string $postalCode): array {
        return ShippingPreview::optionsForProduct($product->getDefaultVariant(), $country, $postalCode, $this->currentCurrency());
    }

    /**
     * Shipping method options for $cart, previewed for the given destination
     * (see ShippingPreview) -- used to refresh the checkout radio group on address changes.
     */
    public function cartShippingOptions(Order $cart, ?string $country, ?string $postalCode): array {
        return ShippingPreview::optionsFor($cart, $country, $postalCode, $this->currentCurrency());
    }

    /**
     * Epic E2: the currency the visitor has selected (see _components/localization.twig),
     * read from their own cart's `paymentCurrency` -- the same native Commerce property
     * checkout/payment already use, so browsing and paying always agree. Falls back to
     * the store's primary currency (EUR) for a visitor who never touched the selector,
     * same default Commerce's own `Order::getPaymentCurrency()` already applies.
     */
    public function currentCurrency(): string {
        return CommercePlugin::getInstance()->getCarts()->getCart()->paymentCurrency;
    }

    /**
     * The teaser image to show for $product in the product grid instead of its real image
     * (see VipPreviews), while it is still inside a VIP preview release's private window.
     */
    public function vipPreviewTeaserImage(Product $product): ?Asset {
        return VipPreviews::teaserImage($product);
    }

    /**
     * $product's VIP preview release date, for the countdown next to its teaser image.
     * Null when the release has no date yet (still being put together).
     */
    public function vipPreviewReleaseDate(Product $product): ?DateTime {
        return VipPreviews::releaseDate($product);
    }

    /**
     * The reserved order's SEPA payment QR code, inline SVG markup ready to print
     * straight into the page - null when `businessInfo` doesn't have enough bank
     * details yet to build one (see SepaQrCode).
     */
    public function sepaQrCode(Order $order, ?Entry $businessInfo): ?string {
        return SepaQrCode::svgFor($order, $businessInfo);
    }

    /**
     * Fills in the "Book a viewing" form's `slot` dropdown options (see ViewingAvailability) --
     * call with `{% do %}` on the form right before `craft.formie.renderForm()`.
     */
    public function populateBookAViewingSlots(Form $form): void {
        ViewingAvailability::populateSlotField($form);
    }

    /**
     * @param string $url
     * @return string|null
     */
    public function isActive(string $url): mixed {
        $requestUrl = Craft::$app->request->absoluteUrl;
        $requestUrlSegments = Craft::$app->request->segments;
        $urlSegments = explode("/", ltrim(parse_url($url, PHP_URL_PATH), "/"));

        if ($requestUrl === $url) return "active";

        if (\count($urlSegments) < \count($requestUrlSegments) && 
            \array_slice($requestUrlSegments, 0, \count($urlSegments)) === $urlSegments) {
            return "active";
        }
        
        return null;
    }
}
