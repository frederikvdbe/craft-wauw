<?php

namespace modules\wauw\helpers;

use craft\commerce\elements\Product;
use craft\commerce\enums\LineItemType;
use craft\commerce\models\LineItem;

/**
 * Epic F2 + F6 ("the products column"): resolves which product a line item belongs to,
 * from the line item's own frozen snapshot rather than the live `purchasableId` - the
 * snapshot's `primaryOwnerId`/`ownerId` is what the order actually captured at checkout
 * time, so this keeps working identically whether the product/variant still exists or
 * not (a currently-live order's snapshot trivially agrees with the live owner id
 * anyway). A custom line item (no purchasable at all) has no product to resolve.
 *
 * `status(null)` + `site('*')` bypass visibility filtering entirely - a disabled or
 * cross-site product should still resolve for display here, this is purely "does an
 * element for this id exist at all."
 */
class LineItemProducts {
    public static function resolve(LineItem $lineItem): ?Product {
        if ($lineItem->type === LineItemType::Custom) {
            return null;
        }

        $snapshot = $lineItem->getSnapshot();
        $ownerId = $snapshot['primaryOwnerId'] ?? $snapshot['ownerId'] ?? null;

        if (!$ownerId) {
            return null;
        }

        return Product::find()->id($ownerId)->site('*')->status(null)->one();
    }
}
