<?php

namespace App\Services;

/** Registration aur doctor dashboard dono ke liye ek hi availability check. */
class AvailabilityValidator
{
    /** @return array<string, string[]> */
    public static function errors(mixed $slots): array
    {
        if (! is_array($slots)) {
            return [];
        }

        $errors = [];
        $byDay = [];
        foreach ($slots as $index => $slot) {
            if (! is_array($slot) || ! isset($slot['day_of_week'], $slot['start_time'], $slot['end_time'])) {
                continue;
            }
            if (! is_string($slot['start_time']) || ! is_string($slot['end_time'])) {
                continue;
            }
            if ($slot['end_time'] <= $slot['start_time']) {
                $errors["availability.{$index}.end_time"][] = 'End time must be after start time.';
                continue;
            }
            $byDay[(int) $slot['day_of_week']][] = [$slot['start_time'], $slot['end_time'], $index];
        }

        foreach ($byDay as $daySlots) {
            usort($daySlots, fn ($a, $b) => $a[0] <=> $b[0]);
            for ($i = 1; $i < count($daySlots); $i++) {
                if ($daySlots[$i][0] < $daySlots[$i - 1][1]) {
                    $errors["availability.{$daySlots[$i][2]}.start_time"][] =
                        'Availability slots on the same day must not overlap.';
                }
            }
        }

        return $errors;
    }
}
