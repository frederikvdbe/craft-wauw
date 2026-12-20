<?php

namespace modules\wauw\services;

use craft\commerce\elements\Product;
use craft\elements\Asset;
use craft\elements\Entry;
use DateTime;

class VipPreviews {
    /** @var array<int, ?DateTime>|null productId => release date (null = no date set yet) */
    private static ?array $upcomingReleases = null;
    private static Asset|false|null $defaultTeaserImage = false;

    /**
     * The teaser image to show instead of $product's real image, for as long as it is still
     * inside the private window of a VIP preview release (`releaseDateField` empty or in the future).
     * Falls back to `memberZone.defaultTeaserImageField` when the product has no teaser image of its own.
     */
    public static function teaserImage(Product $product): ?Asset {
        if (!array_key_exists($product->id, self::upcomingReleases())) {
            return null;
        }

        return $product->teaserImageField->one() ?? self::defaultTeaserImage();
    }

    /**
     * When $product's release date is still open, no countdown can be shown.
     */
    public static function releaseDate(Product $product): ?DateTime {
        return self::upcomingReleases()[$product->id] ?? null;
    }

    private static function defaultTeaserImage(): ?Asset {
        if (self::$defaultTeaserImage === false) {
            self::$defaultTeaserImage = Entry::find()->section('memberZone')->one()?->defaultTeaserImageField->one();
        }

        return self::$defaultTeaserImage;
    }

    /**
     * @return array<int, ?DateTime>
     */
    private static function upcomingReleases(): array {
        if (self::$upcomingReleases !== null) {
            return self::$upcomingReleases;
        }

        $now = new DateTime();
        $releases = [];

        foreach (Entry::find()->section('vipPreviews')->status(null)->all() as $release) {
            $releaseDate = $release->releaseDateField;
            // No release date yet (still being put together) counts as upcoming too.
            if ($releaseDate !== null && $releaseDate <= $now) {
                continue;
            }

            foreach ($release->vipPreviewProductsField->ids() as $id) {
                // Keep the soonest known date when a product is in more than one release.
                $known = $releases[$id] ?? null;
                if (!array_key_exists($id, $releases) || ($releaseDate !== null && ($known === null || $releaseDate < $known))) {
                    $releases[$id] = $releaseDate;
                }
            }
        }

        return self::$upcomingReleases = $releases;
    }
}
