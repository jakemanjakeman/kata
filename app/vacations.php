<?php
declare(strict_types=1);

function vacationPlanTotal(array $trip): float
{
    return round($trip['nights'] * $trip['hotel'] + $trip['days'] * $trip['food'] + $trip['travel'] + ($trip['tickets'] ?? 0) + $trip['other'], 2);
}

function parseVacationPlan(array $post): array
{
    if (($post['vacations_complete'] ?? '') !== '1' || !is_array($post['vacation_trips'] ?? [])) {
        throw new InvalidArgumentException('The vacation form was incomplete. Reload and try again.');
    }
    $money = static function ($value): float {
        if (!is_string($value) || ($value !== '' && !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value))) {
            throw new InvalidArgumentException('Enter vacation costs from 0 to 99,999,999.99 with up to two decimal places.');
        }
        return $value === '' ? 0.0 : (float)$value;
    };
    $trips = [];
    if (count($post['vacation_trips'] ?? []) > 30) {
        throw new InvalidArgumentException('You can plan up to 30 vacations.');
    }
    foreach ($post['vacation_trips'] ?? [] as $trip) {
        if (!is_array($trip) || !is_string($trip['name'] ?? null) || trim($trip['name']) === '' || strlen($trip['name']) > 120) {
            throw new InvalidArgumentException('Give each vacation a name of up to 120 characters.');
        }
        $clean = ['name' => trim($trip['name'])];
        foreach (['days', 'nights'] as $field) {
            $value = $trip[$field] ?? '';
            if (!is_string($value) || !ctype_digit($value) || (int)$value > 366 || (int)$value < ($field === 'days' ? 1 : 0)) {
                throw new InvalidArgumentException('Enter 1–366 days and 0–366 nights for each vacation.');
            }
            $clean[$field] = (int)$value;
        }
        foreach (['hotel', 'food', 'travel', 'tickets', 'other'] as $field) { $clean[$field] = $money($trip[$field] ?? ''); }
        $trips[] = $clean;
    }
    $extra = $money($post['vacation_extra'] ?? '');
    $total = round($extra + array_sum(array_map('vacationPlanTotal', $trips)), 2);
    if ($total > 99999999999.99) { throw new InvalidArgumentException('The vacation total exceeds the category limit.'); }
    return ['trips' => $trips, 'extra' => $extra, 'total' => $total];
}
