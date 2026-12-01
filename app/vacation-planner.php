<?php
$plan = $data['vacation_plans'][$financeScope] ?? ['trips' => [], 'extra' => $budgetAmounts['vacations'] ?? 0];
$tripRows = $error !== '' ? ($_POST['vacation_trips'] ?? []) : $plan['trips'];
$tripRows = is_array($tripRows) ? array_values(array_filter($tripRows, 'is_array')) : [];
$extra = $error !== '' ? ($_POST['vacation_extra'] ?? '') : $plan['extra'];
$escapeTrip = static fn($value): string => htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES, 'UTF-8');
$renderTrip = static function ($key, array $trip) use ($escapeTrip): void {
?>
<fieldset class="vacation-card" data-vacation>
    <legend>Vacation</legend>
    <div class="summary-grid">
        <label class="visible-label">Trip name <input type="text" name="vacation_trips[<?= $key ?>][name]" value="<?= $escapeTrip($trip['name'] ?? '') ?>" maxlength="120" required placeholder="Summer at the beach"></label>
        <?php foreach (['days' => 'Days', 'nights' => 'Hotel nights', 'hotel' => 'Hotel ($ / night)', 'food' => 'Food ($ / day, whole trip party)', 'travel' => 'Travel ($ total)', 'tickets' => 'Tickets ($ total)', 'other' => 'Activities & other ($ total)'] as $field => $label): ?>
        <label class="visible-label"><?= $label ?><input type="number" name="vacation_trips[<?= $key ?>][<?= $field ?>]" data-trip-field="<?= $field ?>" min="<?= $field === 'days' ? 1 : 0 ?>" max="<?= in_array($field, ['days', 'nights'], true) ? 366 : '99999999.99' ?>" step="<?= in_array($field, ['days', 'nights'], true) ? 1 : '0.01' ?>" value="<?= $escapeTrip($trip[$field] ?? ($field === 'days' ? 1 : 0)) ?>" required></label>
        <?php endforeach; ?>
    </div>
    <p>Estimated trip cost: <strong data-trip-total></strong></p>
    <button type="button" class="secondary-button" data-remove-trip>Remove vacation</button>
</fieldset>
<?php }; ?>
<section class="vacation-planner" aria-labelledby="vacation-title">
    <h4 id="vacation-title">Your vacations</h4>
    <p>Additional vacation budget plus your custom trip costs make up the vacation slice in this parent bucket&apos;s pie chart. Each trip includes hotel nights &times; nightly rate + days &times; daily food + travel + tickets + other costs.</p>
    <label class="visible-label">Additional vacation budget ($ / year)
        <input id="vacation-extra" name="vacation_extra" type="number" min="0" max="99999999.99" step="0.01" value="<?= $escapeTrip($extra) ?>">
    </label>
    <p>Includes your existing allocation until you move it into trips. Reduce this amount as you break that budget into vacations.</p>
    <div id="vacation-list">
        <?php foreach ($tripRows as $key => $trip) { $renderTrip($key, $trip); } ?>
    </div>
    <p id="vacation-empty" <?= $tripRows !== [] ? 'hidden' : '' ?>>Where would you like to go this year? Add your first vacation.</p>
    <button type="button" class="secondary-button" id="add-vacation">Add vacation</button>
    <p id="vacation-summary" aria-live="polite"></p>
    <template id="vacation-template"><?php $renderTrip('__KEY__', []); ?></template>
    <input type="hidden" name="vacations_complete" value="1">
</section>
