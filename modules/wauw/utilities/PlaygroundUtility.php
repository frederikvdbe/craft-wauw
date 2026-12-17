<?php

namespace modules\wauw\utilities;

use Craft;
use craft\base\Utility;
use craft\commerce\elements\Order;
use craft\commerce\Plugin as CommercePlugin;

/**
 * Utilities -> Playground: pick a real order and preview any of its PDF documents
 * inline, instead of writing a throwaway console script every time (how Epic I1's
 * templates got debugged before this existed). The next thing to render here - an
 * email once Epic I10 builds one, or anything similar later - should extend this page
 * rather than get its own one-off debugging script.
 */
class PlaygroundUtility extends Utility {
    public static function displayName(): string {
        return 'Playground';
    }

    public static function id(): string {
        return 'playground';
    }

    public static function icon(): ?string {
        return 'flask';
    }

    public static function contentHtml(): string {
        $request = Craft::$app->getRequest();
        $orderId = self::firstParam($request->getQueryParam('orderId'));
        $pdfHandle = $request->getQueryParam('pdfHandle');

        $order = $orderId ? Order::find()->id($orderId)->status(null)->one() : null;
        $pdfs = CommercePlugin::getInstance()->getPdfs()->getAllPdfs()->all();
        $pdfHandles = array_map(fn($pdf) => $pdf->handle, $pdfs);

        $previewUrl = ($order && $pdfHandle && in_array($pdfHandle, $pdfHandles, true))
            ? $order->getPdfUrl('', $pdfHandle, true)
            : null;

        return Craft::$app->getView()->renderTemplate('wauw/_playground.twig', [
            'order' => $order,
            'pdfHandle' => $pdfHandle,
            'pdfOptions' => array_map(fn($pdf) => ['label' => $pdf->name, 'value' => $pdf->handle], $pdfs),
            'previewUrl' => $previewUrl,
        ]);
    }

    private static function firstParam(mixed $value): ?int {
        if (is_array($value)) {
            $value = reset($value);
        }

        return $value ? (int)$value : null;
    }
}
