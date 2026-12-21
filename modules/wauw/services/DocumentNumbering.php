<?php

namespace modules\wauw\services;

use craft\helpers\Sequence;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Epic I2: a separate auto-incrementing number series per official document type
 * (invoice, credit note, pro forma), year-embedded and reset to 00001 each year -
 * independent from both Craft Commerce's own order reference (`WAUW-{year}-{seq}`,
 * set in Store Settings) and Yuki's existing manual invoice numbering, which this
 * never touches. Built on Craft's own `Sequence` helper, the same mutex-locked,
 * DB-backed mechanism the order reference's `seq()` call already uses, so numbers
 * are never duplicated or reused even under concurrent requests.
 *
 * The "INV"/"CN"/"PF" prefixes below are a placeholder - the client's own preferred
 * numbering format got lost in the source document's paste (see the gaps section at
 * the top of client-feedback-roadmap.md) and still needs confirming. Changing the
 * prefix later does not affect the underlying sequence or any number already issued.
 *
 * Wired up by Epic I3 ({@see \modules\wauw\services\Invoicing}): `issueProforma()` calls
 * `next('proformaInvoice', ...)` on `Order::EVENT_AFTER_COMPLETE_ORDER`, `issueInvoice()`
 * calls `next('invoice', ...)` on `Order::EVENT_AFTER_ORDER_PAID` - the same hook Epic G
 * already automates the logistics status on. Epic I4 will call it for credit notes.
 */
class DocumentNumbering {
    private const array PREFIXES = [
        'invoice' => 'INV',
        'creditNote' => 'CN',
        'proformaInvoice' => 'PF',
    ];

    /**
     * Issues the next number for the given document type and year, formatted as
     * `{prefix}-{year}-{00001}`. This consumes a number every time it's called -
     * `Sequence::next()` has no peek-only mode - so only call this once a document
     * is actually being issued, never speculatively (e.g. for a preview).
     *
     * @throws InvalidArgumentException if `$documentType` isn't one of `self::PREFIXES`.
     */
    public static function next(string $documentType, DateTimeInterface $date): string {
        if (!isset(self::PREFIXES[$documentType])) {
            throw new InvalidArgumentException("Unknown document type \"$documentType\".");
        }

        $year = $date->format('Y');
        $number = Sequence::next("wauw-$documentType-$year", 5);

        return self::PREFIXES[$documentType] . "-$year-$number";
    }
}
