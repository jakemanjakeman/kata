<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/vacations.php';
require_once __DIR__ . '/../app/finance-scope.php';
function checkVacation(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$post = ['vacations_complete' => '1', 'vacation_extra' => '200', 'vacation_trips' => [
    ['name' => 'Beach', 'days' => '5', 'nights' => '4', 'hotel' => '150.25', 'food' => '60', 'travel' => '400', 'tickets' => '125.50', 'other' => '100'],
    ['name' => 'Day trip', 'days' => '1', 'nights' => '0', 'hotel' => '0', 'food' => '25', 'travel' => '10', 'other' => '0'],
]];
$plan = parseVacationPlan($post);
checkVacation($plan['total'] === 1761.5, 'Trip costs including tickets plus extra must roll up exactly once.');
checkVacation($plan['trips'][1]['tickets'] === 0.0, 'Existing trips without tickets must default to zero.');
checkVacation(parseVacationPlan(['vacations_complete' => '1', 'vacation_extra' => '200'])['total'] === 200.0, 'Removing all trips retains only extra budget.');
foreach (['name' => '', 'days' => '0', 'nights' => '-1', 'hotel' => '1.001', 'food' => [], 'travel' => '1e5'] as $field => $value) {
    $invalid = $post;
    $invalid['vacation_trips'][0][$field] = $value;
    try { parseVacationPlan($invalid); throw new RuntimeException('Accepted invalid ' . $field); }
    catch (InvalidArgumentException $expected) {}
}
try { parseVacationPlan(['vacation_extra' => '0']); throw new RuntimeException('Accepted truncated form'); }
catch (InvalidArgumentException $expected) {}
$full = ['accounts' => [], 'bills' => [], 'incomes' => [], 'entries' => [], 'vacation_plans' => ['business' => ['extra' => 50]]];
$visible = $full;
$visible['vacation_plans']['personal'] = $plan;
$merged = mergeFinanceScope($full, $visible, 'personal');
checkVacation($merged['vacation_plans']['personal'] === $plan && $merged['vacation_plans']['business']['extra'] === 50, 'Save must retain both scopes.');
ob_start();
$vacationFixture = $full;
$vacationPost = $post;
require __DIR__ . '/finance-scope.php';
$storageFile = tempnam(sys_get_temp_dir(), 'kata-vacation-');
try {
    file_put_contents($storageFile, json_encode($vacationFixture));
    [$error, $saved] = runScopePost('personal', $vacationPost + ['action' => 'save_budget', 'budget_amounts' => ['vacations' => '999']]);
    checkVacation($error === '', 'Vacation budget must save.');
    checkVacation((float)$saved['budgets']['personal']['vacations'] === 1761.5, 'Server must recompute category total including tickets.');
    checkVacation((float)$saved['vacation_plans']['personal']['trips'][0]['tickets'] === 125.5, 'Tickets must survive reload.');
    checkVacation($saved['vacation_plans']['personal']['trips'][0]['name'] === 'Beach', 'Trips must survive reload.');
    checkVacation($saved['vacation_plans']['business']['extra'] === 50, 'Other scope must survive save.');
    $data = $saved;
    $data['incomes'] = [];
    $data['budgets']['personal']['vacations'] = 999;
    $financeScope = 'personal';
    $error = '';
    $_GET = [];
    ob_start(); require __DIR__ . '/../app/budget.php'; $budgetHtml = ob_get_clean();
    checkVacation(strpos($budgetHtml, 'id="budget-vacations" name="budget_amounts[vacations]" type="hidden" value="1761.5"') !== false, 'Budget chart source is derived from trips plus extra even when the stored category total is stale.');
    checkVacation(strpos($budgetHtml, '<label for="budget-vacations">') === false && strpos($budgetHtml, 'Additional vacation budget ($ / year)') !== false && strpos($budgetHtml, 'value="Beach"') !== false, 'Vacation editing uses only additional budget and custom trips, with no duplicate category amount field.');
    checkVacation(isset(budgetCategoryOptions(budgetConfiguration($data, 'personal'))['vacations']), 'Vacation category remains available for audit tagging.');
    [$error, $saved] = runScopePost('personal', ['action' => 'save_budget', 'vacation_extra' => '200', 'vacations_complete' => '1']);
    checkVacation($error === '' && $saved['vacation_plans']['personal']['trips'] === [] && (float)$saved['budgets']['personal']['vacations'] === 200.0, 'Removing all trips must persist and update the category.');
} finally { unlink($storageFile); ob_end_clean(); }
echo "Vacation tests passed.\n";
