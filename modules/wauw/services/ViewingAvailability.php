<?php

namespace modules\wauw\services;

use Craft;
use craft\elements\Entry;
use DateInterval;
use DateTime;
use verbb\formie\elements\Form;

class ViewingAvailability {
    private const SLOT_HOURS = 2;
    private const DAYS_AHEAD = 14;

    /**
     * Populates the "Book a viewing" form's `slot` dropdown (`optionsMode: template`, so Formie
     * itself never fills `options`) with this request's computed slots. Must run before
     * `craft.formie.renderForm()`. Goes through Formie's runtime field-settings API rather than
     * writing `$field->options` directly -- validated against the field's own rules, and tracked
     * on the form's instance config so the submission snapshot captures what was actually offered
     * (see https://github.com/verbb/formie/issues/415, which raised exactly this gap).
     */
    public static function populateSlotField(Form $form, string $fieldHandle = 'slot'): void {
        $form->setFieldSettings($fieldHandle, ['options' => self::slotOptions()]);
    }

    /**
     * Formie option rows (incl. `optgroup` rows, one per bookable day) -- built from the weekly
     * schedule in the `bookAViewing` single's `availabilityField`. Exceptions to the weekly
     * schedule aren't handled yet; a closed day (blank start/end) yields no slots and is left
     * out entirely.
     */
    private static function slotOptions(): array {
        $schedule = self::weeklySchedule();

        if (!$schedule) {
            return [];
        }

        $formatter = Craft::$app->getFormatter();
        $now = new DateTime();
        $options = [];

        for ($offset = 0; $offset < self::DAYS_AHEAD; $offset++) {
            $date = (new DateTime())->modify("+{$offset} days")->setTime(0, 0);
            $row = $schedule[(int)$date->format('N') - 1] ?? null;

            if (!$row || !$row['start'] || !$row['end']) {
                continue;
            }

            $daySlots = self::slotsForDay($date, $row['start'], $row['end'], $now);

            if (!$daySlots) {
                continue;
            }

            $options[] = ['optgroup' => $formatter->asDate($date, 'EEEE d MMMM')];

            foreach ($daySlots as $slot) {
                $options[] = [
                    'label' => "{$formatter->asTime($slot['start'], 'HH:mm')} - {$formatter->asTime($slot['end'], 'HH:mm')}",
                    'value' => $slot['start']->format(DateTime::ATOM),
                ];
            }
        }

        return $options;
    }

    /**
     * `availabilityField` rows, Monday first (matches the field's static row order) -- matched
     * by position rather than the row's `day` label, which is free text and shouldn't be relied on.
     */
    private static function weeklySchedule(): array {
        return Entry::find()->section('bookAViewing')->one()?->availabilityField ?? [];
    }

    /**
     * @return array<array{start: DateTime, end: DateTime}> Future slots only, oldest first.
     */
    private static function slotsForDay(DateTime $date, DateTime $start, DateTime $end, DateTime $now): array {
        $slotStart = (clone $date)->setTime((int)$start->format('H'), (int)$start->format('i'));
        $dayEnd = (clone $date)->setTime((int)$end->format('H'), (int)$end->format('i'));
        $interval = new DateInterval('PT' . self::SLOT_HOURS . 'H');
        $slots = [];

        while (($slotEnd = (clone $slotStart)->add($interval)) <= $dayEnd) {
            if ($slotStart > $now) {
                $slots[] = ['start' => clone $slotStart, 'end' => $slotEnd];
            }

            $slotStart = $slotEnd;
        }

        return $slots;
    }
}
