<?php
declare(strict_types=1);
require __DIR__ . '/../app/expenses-audit.php';
function auditCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function auditReject(callable $call): void {
    try { $call(); } catch (RuntimeException $e) { return; }
    throw new RuntimeException('Expected rejection');
}
$path = sys_get_temp_dir() . '/kata-audit-' . bin2hex(random_bytes(6)) . '.json';
$accounts = [['id' => 'bank', 'name' => 'Bank']];
$categories = ['uncategorized' => 'Uncategorized'];
$row = ['name' => 'Lunch', 'type' => 'expense', 'amount' => '10.10', 'account_id' => 'bank', 'category' => 'uncategorized'];
try {
    $averageFixture = ['personal' => [
        '2026-01' => ['items' => [['type'=>'expense','category'=>'rent','amount_cents'=>100001], ['type'=>'expense','category'=>'food','amount_cents'=>30000], ['type'=>'income','category'=>'food','amount_cents'=>900000]]],
        '2026-02' => ['items' => [['type'=>'expense','category'=>'rent','amount_cents'=>100000]]],
        '2026-03' => ['items' => []],
        '2025-12' => ['items' => [['type'=>'expense','category'=>'travel','amount_cents'=>999999]]],
    ], 'business' => ['2026-01' => ['items' => [['type'=>'expense','category'=>'travel','amount_cents'=>999999]]]]];
    $averages = expensesAuditCategoryAverages($averageFixture, 'personal', 2026);
    auditCheck($averages['months'] === 2 && count($averages['categories']) === 2, 'Averages exclude missing/empty months, other years and scopes');
    auditCheck($averages['categories'][0]['category'] === 'rent' && $averages['categories'][0]['average_cents'] === 100001, 'Most costly category is first, rounded to cents');
    auditCheck($averages['categories'][1]['average_cents'] === 15000, 'Income excluded; category absence counts as zero');
    $averageFixture['personal']['2026-04'] = ['items'=>[['type'=>'income','category'=>'food','amount_cents'=>100000]]];
    $withIncomeMonth = expensesAuditCategoryAverages($averageFixture, 'personal', 2026);
    auditCheck($withIncomeMonth['months'] === 3 && count($withIncomeMonth['categories']) === 1, 'Income-only audited months count in the denominator; exactly $100 averages are excluded');
    auditCheck(expensesAuditCategoryAverages([], 'personal', 2026) === ['months'=>0,'categories'=>[]], 'Empty averages avoid division by zero');
    $manyCategories = [];
    for ($i = 1; $i <= 7; $i++) { $manyCategories[] = ['type'=>'expense','category'=>'category'.$i,'amount_cents'=>10000 + $i]; }
    $manyCategories[] = ['type'=>'expense','category'=>'below','amount_cents'=>9999];
    $manyCategories[] = ['type'=>'expense','category'=>'exactly','amount_cents'=>10000];
    $top = expensesAuditCategoryAverages(['personal'=>['2026-01'=>['items'=>$manyCategories]]], 'personal', 2026);
    auditCheck(count($top['categories']) === 7 && $top['categories'][0]['category'] === 'category7' && $top['categories'][6]['category'] === 'category1', 'Every category above $100 is shown, highest first, without a five-card limit');
    auditCheck(auditMonthValid('2026-02') && !auditMonthValid('2026-13') && !auditMonthValid('26-02'), 'Month validation');
    $items = validateAuditItems([$row, array_merge($row, ['type' => 'income', 'amount' => '100.30'])], $accounts, $categories);
    $yearFixture = ['personal' => [
        '2026-01' => ['items' => $items],
        '2026-02' => ['items' => [$items[0]]],
        '2026-03' => ['items' => []],
        '2025-12' => ['items' => [$items[1]]],
    ], 'business' => ['2026-01' => ['items' => [$items[1]]]]];
    auditCheck(expensesAuditYearTotals($yearFixture, 'personal', 2026) === ['income'=>10030,'expense'=>2020,'net'=>8010,'months'=>2], 'Year surplus sums monthly splits in exact cents and excludes other years/scopes and empty months');
    auditCheck(expensesAuditYearTotals($yearFixture, 'business', 2026)['net'] === 10030, 'Income-only audits included');
    $monthly = expensesAuditMonthlyTotals($yearFixture, 'personal', 2026);
    auditCheck(count($monthly) === 12 && $monthly[0]['month'] === '2026-01' && $monthly[11]['month'] === '2026-12', 'Chart includes January through December in order');
    auditCheck($monthly[0]['income'] === 10030 && $monthly[0]['expense'] === 1010 && $monthly[1]['income'] === 0 && $monthly[1]['has_items'], 'Monthly chart totals match saved reports, including zero income');
    auditCheck(!$monthly[2]['has_items'] && !$monthly[11]['has_items'], 'Empty and missing months are chart gaps');
    auditCheck(array_sum(array_column($monthly, 'income')) - array_sum(array_column($monthly, 'expense')) === 8010, 'Chart agrees with yearly net');
    auditCheck(expensesAuditYearTotals([], 'personal', 2026) === ['income'=>0,'expense'=>0,'net'=>0,'months'=>0], 'Empty year totals are zero');
    auditCheck(expensesAuditYearTotals(['personal'=>['2026-02'=>['items'=>[$items[0]]]]], 'personal', 2026)['net'] === -1010, 'Expense-only year is a deficit');
    $report = expensesAuditReport($items);
    $dated = validateAuditItems([array_merge($row, ['date' => '2026-09-30'])], $accounts, $categories, [], '2026-09');
    auditCheck($dated[0]['date'] === '2026-09-30', 'Item date is retained');
    auditCheck($items[0]['date'] === '', 'Legacy undated items stay undated');
    foreach (['2026-09-31', '2026-10-01', '2026-9-01', 'not-a-date'] as $badDate) {
        auditReject(function () use ($row, $badDate, $accounts, $categories) { validateAuditItems([array_merge($row, ['date' => $badDate])], $accounts, $categories, [], '2026-09'); });
    }
    auditCheck($report['net'] === 9020 && $report['accounts']['bank']['expense'] === 1010, 'Exact cents and breakdown');
    foreach ([['amount' => '-1'], ['amount' => '1.001'], ['amount' => 'NaN'], ['account_id' => 'business'], ['category' => 'invalid'], ['type' => 'other'], ['name' => '']] as $bad) {
        auditReject(function () use ($row, $bad, $accounts, $categories) { validateAuditItems([array_merge($row, $bad)], $accounts, $categories); });
    }
    $items[0]['date'] = $dated[0]['date'];
    saveExpensesAudit($path, 'personal', '2026-09', $items, '');
    $old = loadExpensesAudits($path)['personal']['2026-09'];
    $bulkPath = $path . '.bulk';
    try {
        $fixture = ['personal'=>['2026-09'=>$old, '2025-01'=>$old], 'business'=>['2026-09'=>$old]];
        file_put_contents($bulkPath, json_encode($fixture));
        $selection = [['month'=>'2026-09','index'=>0,'revision'=>$old['revision']], ['month'=>'2025-01','index'=>1,'revision'=>$old['revision']]];
        $config = ['categories'=>[['id'=>'food','name'=>'Food']]];
        foreach ([[], [['month'=>'2026-09','index'=>99,'revision'=>$old['revision']]], [$selection[0], array_merge($selection[1], ['revision'=>'stale'])]] as $invalid) {
            auditReject(function () use ($bulkPath, $invalid, $config) { saveExpensesAuditCategories($bulkPath, 'personal', $invalid, 'food', $config); });
            auditCheck(loadExpensesAudits($bulkPath) === $fixture, 'Rejected bulk updates leave every month unchanged');
        }
        auditReject(function () use ($bulkPath, $selection, $config) { saveExpensesAuditCategories($bulkPath, 'personal', $selection, 'missing', $config); });
        saveExpensesAuditCategories($bulkPath, 'personal', $selection, 'food', $config);
        $bulk = loadExpensesAudits($bulkPath);
        auditCheck($bulk['personal']['2026-09']['items'][0] === array_merge($old['items'][0], ['category'=>'food']) && $bulk['personal']['2025-01']['items'][1] === array_merge($old['items'][1], ['category'=>'food']), 'Bulk changes selected categories across months and years, preserving all other fields');
        auditCheck($bulk['personal']['2026-09']['items'][1] === $old['items'][1] && $bulk['personal']['2025-01']['items'][0] === $old['items'][0] && $bulk['business'] === $fixture['business'], 'Unchecked items and other scopes stay unchanged');
        auditCheck($bulk['personal']['2026-09']['revision'] !== $old['revision'] && $bulk['personal']['2025-01']['revision'] !== $old['revision'], 'Every changed month gets a fresh revision');
    } finally {
        if (is_file($bulkPath)) { unlink($bulkPath); }
        if (is_file($bulkPath . '.lock')) { unlink($bulkPath . '.lock'); }
    }
    $searchFixture = ['personal'=>['2026-09'=>$old, '2025-01'=>$old], 'business'=>['2026-09'=>$old]];
    $matches = searchExpensesAudits($searchFixture, 'personal', '  LUNCH ');
    auditCheck(count($matches) === 4 && $matches[0]['month'] === '2026-09' && $matches[2]['month'] === '2025-01', 'Search is case-insensitive, spans years, and isolates scope');
    auditCheck(searchExpensesAudits($searchFixture, 'personal', '') === [] && searchExpensesAudits($searchFixture, 'personal', 'missing') === [], 'Empty and unmatched searches return no results');
    $categoryFixture = $searchFixture;
    $categoryFixture['personal']['2025-01']['items'][0]['category'] = 'retired_food';
    auditCheck(count(searchExpensesAudits($categoryFixture, 'personal', '', 'uncategorized')) === 3, 'Category-only filtering spans years and isolates scope');
    $categoryMatches = searchExpensesAudits($categoryFixture, 'personal', ' lunch ', 'retired_food');
    auditCheck(count($categoryMatches) === 1 && $categoryMatches[0]['month'] === '2025-01' && $categoryMatches[0]['index'] === 0, 'Keyword and category combine and preserve item identity for bulk edits');
    auditCheck(searchExpensesAudits($categoryFixture, 'personal', 'missing', 'retired_food') === [] && searchExpensesAudits($categoryFixture, 'personal', '', 'unknown') === [], 'Unmatched keyword or category returns no results');
    $searchConfig = ['categories'=>[['id'=>'uncategorized','name'=>'Uncategorized']]];
    saveExpensesAuditItem($path, 'personal', '2026-09', 0, array_merge($row, ['name'=>'Updated lunch','amount'=>'15.25','date'=>'2026-09-30']), $accounts, $searchConfig, $old['revision']);
    $edited = loadExpensesAudits($path)['personal']['2026-09'];
    auditCheck($edited['items'][0]['name'] === 'Updated lunch' && $edited['items'][0]['amount_cents'] === 1525 && $edited['items'][1] === $old['items'][1], 'Single-item save preserves neighboring items');
    auditReject(function () use ($path, $row, $accounts, $searchConfig, $old) { saveExpensesAuditItem($path, 'personal', '2026-09', 0, $row, $accounts, $searchConfig, $old['revision']); });
    auditReject(function () use ($path, $row, $accounts, $searchConfig, $edited) { saveExpensesAuditItem($path, 'personal', '2026-09', 99, $row, $accounts, $searchConfig, $edited['revision']); });
    auditReject(function () use ($path, $row, $accounts, $searchConfig, $edited) { saveExpensesAuditItem($path, 'personal', '2026-09', 0, array_merge($row, ['date'=>'2026-10-01']), $accounts, $searchConfig, $edited['revision']); });
    auditCheck(loadExpensesAudits($path)['personal']['2026-09'] === $edited, 'Rejected edits cannot change stored audits');
    saveExpensesAudit($path, 'personal', '2026-09', $old['items'], $edited['revision']);
    $old = loadExpensesAudits($path)['personal']['2026-09'];
    auditCheck($old['items'][0]['date'] === '2026-09-30', 'Dates survive persistence');
    saveExpensesAudit($path, 'business', '2026-09', [], '');
    saveExpensesAudit($path, 'personal', '2026-10', [], '');
    auditReject(function () use ($path, $items) { saveExpensesAudit($path, 'personal', '2026-09', $items, ''); });
    saveExpensesAudit($path, 'personal', '2026-09', [$items[0]], $old['revision']);
    $all = loadExpensesAudits($path);
    auditCheck(count($all['personal']['2026-09']['items']) === 1 && isset($all['business']['2026-09'], $all['personal']['2026-10']), 'Edits preserve other scopes and months');
    auditCheck(validateAuditItems([$row], [], $categories, $items)[0]['account_name'] === 'Bank', 'Historical accounts remain editable');
    // Render the real view with fixture data, never loading personal finance data.
    require __DIR__ . '/../app/finance-scope.php';
    function budgetConfiguration(array $data, string $scope): array { return ['categories'=>[['id'=>'uncategorized','name'=>'Uncategorized','bucket'=>'household']]]; }
    function billCategoryOptions(): array { return ['uncategorized' => 'Uncategorized']; }
    function formatMoney(float $amount): string { return '$' . number_format($amount, 2); }
    (static function (): void {
        $auditEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        $auditCategoryConfig = ['buckets'=>['home'=>'Home & living', 'empty'=>'Empty bucket'], 'categories'=>[['id'=>'rent','bucket'=>'home'], ['id'=>'food','bucket'=>'home']]];
        $auditCategoryLabels = ['rent'=>'Rent', 'food'=>'Food', 'legacy'=>'Legacy'];
        $auditAverages = expensesAuditCategoryAverages(['personal'=>['2026-01'=>['items'=>[
            ['type'=>'expense','category'=>'rent','amount_cents'=>30000],
            ['type'=>'expense','category'=>'food','amount_cents'=>20000],
            ['type'=>'expense','category'=>'legacy','amount_cents'=>15000],
            ['type'=>'expense','category'=>'small','amount_cents'=>10000],
        ]]]], 'personal', 2026);
        ob_start(); require __DIR__ . '/../app/expenses-audit-buckets.php'; $html = ob_get_clean();
        auditCheck(substr_count($html, '<section class="audit-bucket-chart">') === 2 && strpos($html, 'Home &amp; living') !== false && strpos($html, '<h3>Other</h3>') !== false, 'Bucket pies group configured categories and retain historical categories');
        auditCheck(strpos($html, '76.9%') !== false && strpos($html, '$500.00 / month') !== false, 'Bucket totals and shares use only qualifying expenses');
        auditCheck(strpos($html, '<path ') !== false && strpos($html, '<circle ') !== false && strpos($html, '$300.00 / mo') !== false, 'Multiple and single slice pies render with readable category averages');
        auditCheck(strpos($html, 'Empty bucket') === false && strpos($html, 'Small') === false, 'Empty buckets and categories at or below the threshold are excluded');
    })();
    $financeScope = 'personal'; $auditMonth = '2026-09'; $data = ['accounts' => $accounts];
    $isAuthenticated = true; $auditError = ''; $audits = $all;
    $audit = $all['personal']['2026-09']; $auditRevision = $audit['revision'];
    $auditRows = [array_merge($row, ['name' => '<script>alert(1)</script>'])];
    $_SESSION = ['audit_csrf' => 'fixture']; $_GET = [];
    foreach ([true, false] as $auditEditing) {
        ob_start(); require __DIR__ . '/../app/expenses-audit-view.php'; $html = ob_get_clean();
        auditCheck(strpos($html, $auditEditing ? 'Save &amp; view report' : 'Net income') !== false, 'Editor and report render');
        auditCheck(strpos($html, $auditEditing ? 'data-field="date" type="date" min="2026-09-01" max="2026-09-30"' : '<td>2026-09-30</td>') !== false, 'Editor date limits and report date render');
        auditCheck(strpos($html, '<script>alert(1)</script>') === false, 'Descriptions cannot inject scripts');
        auditCheck(strpos($html, 'Year-to-date deficit') !== false && strpos($html, '$0.00 income &minus; $10.10 expenses') !== false, 'Year deficit and income/expense totals render in editor and report');
        auditCheck(strpos($html, 'Monthly income and expenses &middot; 2026') !== false && strpos($html, 'stroke-dasharray="7 5"') !== false && strpos($html, 'Sep 2026 Expenses: $10.10') !== false, 'Year chart renders both series and exact point labels');
    }
    $_GET = ['audit_search'=>'LUNCH'];
    ob_start(); require __DIR__ . '/../app/expenses-audit-view.php'; $html = ob_get_clean();
    auditCheck(strpos($html, '1 matching item') !== false && strpos($html, 'value="save_audit_item"') !== false && strpos($html, 'name="item[name]"') !== false, 'Search results render inline editing');
    auditCheck(strpos($html, 'data-audit-select') !== false && strpos($html, 'value="save_audit_categories"') !== false && strpos($html, 'window.confirm') !== false, 'Search results include selection, bulk category form and confirmation');
    $savedAudits = $audits;
    $audits['personal']['2026-09']['items'] = array_fill(0, 60, $items[0]);
    ob_start(); require __DIR__ . '/../app/expenses-audit-view.php'; $html = ob_get_clean();
    auditCheck(substr_count($html, 'type="checkbox" data-audit-select') === 60, 'All matches beyond the former page limit are selectable');
    $audits = $savedAudits;
    $_GET = ['audit_category'=>'uncategorized'];
    ob_start(); require __DIR__ . '/../app/expenses-audit-view.php'; $html = ob_get_clean();
    auditCheck(strpos($html, '1 matching item') !== false && strpos($html, 'value="save_audit_categories"') !== false && substr_count($html, 'name="audit_category" value="uncategorized"') === 2, 'Category-only view offers bulk changes and preserves filter in both save forms');
    $audits['personal']['2025-01'] = ['items'=>[array_merge($items[0], ['category'=>'retired_food'])], 'revision'=>'fixture'];
    $_GET = ['audit_category'=>'retired_food'];
    ob_start(); require __DIR__ . '/../app/expenses-audit-view.php'; $html = ob_get_clean();
    auditCheck(strpos($html, 'Retired Food (deleted)') !== false && strpos($html, '1 matching item') !== false, 'Historical categories from other years can be listed');
    $audits = $savedAudits;
    $_GET = ['audit_category'=>'uncategorized', 'categories_saved'=>'1'];
    $audits['personal']['2026-09']['items'] = [];
    ob_start(); require __DIR__ . '/../app/expenses-audit-view.php'; $html = ob_get_clean();
    auditCheck(strpos($html, '0 matching items') !== false && strpos($html, 'Categories updated for the selected items.') !== false, 'Bulk save confirmation remains visible when the source category is empty');
    $audits = $savedAudits;
    $isAuthenticated = false;
    ob_start(); require __DIR__ . '/../app/expenses-audit-view.php'; $html = ob_get_clean();
    auditCheck(strpos($html, 'Lunch') === false && strpos($html, 'Unlock Money Kata') !== false, 'Locked view hides audit details');
    $beforeMove = loadExpensesAudits($path);
    $sourceAudit = $beforeMove['personal']['2026-09'];
    auditReject(function () use ($path, $sourceAudit) { saveExpensesAudit($path, 'personal', '2026-10', [], $sourceAudit['revision'], '2026-09'); });
    auditReject(function () use ($path) { saveExpensesAudit($path, 'personal', '2026-11', [], 'stale', '2026-09'); });
    auditReject(function () use ($path, $sourceAudit) { saveExpensesAudit($path, 'personal', '2026-13', [], $sourceAudit['revision'], '2026-09'); });
    auditCheck(loadExpensesAudits($path) === $beforeMove, 'Rejected moves leave all audits untouched');
    saveExpensesAudit($path, 'personal', '2026-11', [], $sourceAudit['revision'], '2026-09');
    $afterMove = loadExpensesAudits($path);
    auditCheck(!isset($afterMove['personal']['2026-09']) && isset($afterMove['personal']['2026-11']), 'Move replaces source month with destination');
    auditCheck($afterMove['personal']['2026-11']['items'] === auditItemsForMonth($sourceAudit['items'], '2026-11'), 'Move retains items and shifts dates');
    auditCheck($afterMove['business'] === $beforeMove['business'] && $afterMove['personal']['2026-10'] === $beforeMove['personal']['2026-10'], 'Move preserves other scopes and months');
    auditCheck($afterMove['personal']['2026-11']['created_at'] === $sourceAudit['created_at'] && $afterMove['personal']['2026-11']['revision'] !== $sourceAudit['revision'], 'Move preserves creation time and refreshes revision');
    auditReject(function () use ($path, $sourceAudit) { saveExpensesAudit($path, 'personal', '2026-12', [], $sourceAudit['revision'], '2026-09'); });
    auditReject(function () use ($path, $sourceAudit) { saveExpensesAudit($path, 'personal', '2026-09', $sourceAudit['items'], $sourceAudit['revision']); });
    $dates = [['date' => '2026-01-31'], ['date' => '2026-01-15'], ['date' => ''], ['name' => 'Legacy']];
    $shifted = auditItemsForMonth($dates, '2028-02');
    auditCheck($shifted[0]['date'] === '2028-02-29' && $shifted[1]['date'] === '2028-02-15' && $shifted[2]['date'] === '' && !isset($shifted[3]['date']), 'Leap years and undated items are handled');
    auditCheck(auditItemsForMonth($dates, '2027-02')[0]['date'] === '2027-02-28', 'Shorter months clamp to last day');
    file_put_contents($path, '{broken');
    auditReject(function () use ($path) { saveExpensesAudit($path, 'personal', '2026-09', [], ''); });
    auditCheck(file_get_contents($path) === '{broken', 'Corrupt file is never overwritten');
    echo "Expenses audit tests passed.\n";
} finally {
    if (is_file($path)) { unlink($path); }
    if (is_file($path . '.lock')) { unlink($path . '.lock'); }
}
