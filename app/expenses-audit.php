<?php
declare(strict_types=1);

function auditMonthValid(string $month): bool
{
    return preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month) === 1;
}

function searchExpensesAudits(array $audits, string $scope, string $query, string $category = ''): array
{
    $query = trim($query);
    if ($query === '' && $category === '') { return []; }
    $matches = [];
    $months = $audits[$scope] ?? [];
    krsort($months);
    foreach ($months as $month => $audit) {
        foreach ($audit['items'] ?? [] as $index => $item) {
            if (($query === '' || stripos($item['name'], $query) !== false)
                && ($category === '' || $item['category'] === $category)) {
                $matches[] = ['month'=>$month, 'index'=>$index, 'item'=>$item, 'revision'=>$audit['revision']];
            }
        }
    }
    return $matches;
}

function saveExpensesAuditItem(string $path, string $scope, string $month, int $index, array $row, array $accounts, array $config, string $revision): void
{
    $audit = loadExpensesAudits($path)[$scope][$month] ?? null;
    if (!$audit || !isset($audit['items'][$index]) || $revision !== $audit['revision']) {
        throw new RuntimeException('This audit changed. Search again before editing the item.');
    }
    $items = validateAuditItems([$row], $accounts, auditCategoryOptions($config, [$audit['items'][$index]]), [$audit['items'][$index]], $month);
    if (count($items) !== 1) { throw new RuntimeException('Enter the item details before saving.'); }
    $audit['items'][$index] = $items[0];
    saveExpensesAudit($path, $scope, $month, $audit['items'], $revision);
}

function saveExpensesAuditCategories(string $path, string $scope, array $selection, string $category, array $config): void
{
    if (!in_array($scope, ['personal', 'business'], true) || !isset(auditCategoryOptions($config)[$category])) {
        throw new RuntimeException('Choose a current category.');
    }
    if ($selection === []) { throw new RuntimeException('Select at least one search result.'); }
    $lock = fopen($path . '.lock', 'c');
    if (!$lock) { throw new RuntimeException('Could not lock audits for saving.'); }
    $temporary = null;
    try {
        if (!flock($lock, LOCK_EX)) { throw new RuntimeException('Could not lock audits for saving.'); }
        $all = loadExpensesAudits($path);
        $months = [];
        foreach ($selection as $selected) {
            if (!is_array($selected) || !is_string($selected['month'] ?? null) || !auditMonthValid($selected['month'])
                || !is_int($selected['index'] ?? null) || $selected['index'] < 0 || !is_string($selected['revision'] ?? null)) {
                throw new RuntimeException('Invalid selection. Search again before saving.');
            }
            $month = $selected['month'];
            $index = $selected['index'];
            if (!isset($all[$scope][$month]['items'][$index]) || $all[$scope][$month]['revision'] !== $selected['revision']) {
                throw new RuntimeException('A selected audit changed. Search again before saving. No categories were changed.');
            }
            $all[$scope][$month]['items'][$index]['category'] = $category;
            $months[$month] = true;
        }
        foreach ($months as $month => $_) {
            $all[$scope][$month]['revision'] = bin2hex(random_bytes(16));
            $all[$scope][$month]['updated_at'] = date(DATE_ATOM);
        }
        $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $temporary = tempnam(dirname($path), 'audit-');
        if ($json === false || $temporary === false || file_put_contents($temporary, $json) === false || !rename($temporary, $path)) {
            throw new RuntimeException('Could not save the audit. Check that the data folder is writable.');
        }
    } finally {
        if (is_string($temporary) && is_file($temporary)) { unlink($temporary); }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function auditCategoryOptions(array $config, array $previous = []): array
{
    $options = array_column($config['categories'], 'name', 'id');
    $options += ['uncategorized' => 'Uncategorized'];
    foreach ($previous as $item) {
        $id = $item['category'];
        if (!isset($options[$id])) {
            $options[$id] = ($config['retired_categories'][$id] ?? ucwords(str_replace('_', ' ', $id))) . ' (deleted)';
        }
    }
    return $options;
}

function loadExpensesAudits(string $path): array
{
    if (!is_file($path)) { return []; }
    $raw = file_get_contents($path);
    $decoded = $raw === false ? null : json_decode($raw, true);
    if (!is_array($decoded)) { throw new RuntimeException('Could not read saved audits. The file has not been changed.'); }
    return $decoded;
}

function validateAuditItems(array $rows, array $accounts, array $categories, array $previous = [], string $month = ''): array
{
    if (count($rows) > 1000) { throw new RuntimeException('Keep each audit to 1,000 items or fewer.'); }
    $accountNames = array_column($accounts, 'name', 'id');
    foreach ($previous as $item) {
        if (!isset($accountNames[$item['account_id']])) {
            $accountNames[$item['account_id']] = $item['account_name'];
        }
    }
    $items = [];
    foreach ($rows as $index => $row) {
        if (!is_array($row)) { throw new RuntimeException('Invalid audit item.'); }
        $name = trim((string)($row['name'] ?? ''));
        $amount = trim((string)($row['amount'] ?? ''));
        $type = (string)($row['type'] ?? 'expense');
        $account = (string)($row['account_id'] ?? '');
        $category = (string)($row['category'] ?? 'uncategorized');
        $date = trim((string)($row['date'] ?? ''));
        if ($name === '' && $amount === '' && $account === '' && $category === 'uncategorized' && $date === '') { continue; }
        if ($date !== '') {
            $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date || ($month !== '' && $parsedDate->format('Y-m') !== $month)) {
                throw new RuntimeException('Choose a valid item date within the month being audited.');
            }
        }
        if ($name === '' || strlen($name) > 240 || !in_array($type, ['income', 'expense'], true)
            || !preg_match('/^[0-9]{1,9}(\.[0-9]{1,2})?$/D', $amount) || (float)$amount <= 0
            || !isset($accountNames[$account]) || !isset($categories[$category])) {
            throw new RuntimeException('Each item needs a description (up to 240 characters), income or expense type, a positive amount with at most two decimal places, an account, and a category.');
        }
        $items[] = ['name' => $name, 'date' => $date, 'type' => $type, 'amount_cents' => (int)round((float)$amount * 100),
            'account_id' => $account, 'account_name' => $accountNames[$account], 'category' => $category];
    }
    return $items;
}

function auditItemsForMonth(array $items, string $month): array
{
    if (!auditMonthValid($month)) { throw new RuntimeException('Choose a valid audit month.'); }
    $lastDay = (int)(new DateTimeImmutable($month . '-01'))->format('t');
    foreach ($items as &$item) {
        if (($item['date'] ?? '') !== '') {
            $day = min((int)substr($item['date'], 8, 2), $lastDay);
            $item['date'] = $month . '-' . sprintf('%02d', $day);
        }
    }
    unset($item);
    return $items;
}

function saveExpensesAudit(string $path, string $scope, string $month, array $items, string $revision, ?string $sourceMonth = null): void
{
    if (!in_array($scope, ['personal', 'business'], true) || !auditMonthValid($month) || ($sourceMonth !== null && !auditMonthValid($sourceMonth))) {
        throw new RuntimeException('Choose a valid audit month.');
    }
    $lock = fopen($path . '.lock', 'c');
    if (!$lock) { throw new RuntimeException('Could not lock audits for saving.'); }
    $temporary = null;
    try {
        if (!flock($lock, LOCK_EX)) { throw new RuntimeException('Could not lock audits for saving.'); }
        $all = loadExpensesAudits($path);
        $old = $all[$scope][$sourceMonth ?? $month] ?? [];
        if ($sourceMonth !== null && $old === []) {
            throw new RuntimeException('The original audit no longer exists. Open its latest report and try again.');
        }
        if (($old['revision'] ?? '') !== $revision) {
            throw new RuntimeException('This month was saved in another tab. Open its latest report before editing again. Your submitted items remain below.');
        }
        if ($sourceMonth !== null) {
            if ($sourceMonth !== $month && isset($all[$scope][$month])) {
                throw new RuntimeException('An audit already exists for that month. Choose another month; neither audit has been changed.');
            }
            $items = auditItemsForMonth($old['items'], $month);
            unset($all[$scope][$sourceMonth]);
        }
        $all[$scope][$month] = ['items' => $items, 'revision' => bin2hex(random_bytes(16)),
            'created_at' => $old['created_at'] ?? date(DATE_ATOM), 'updated_at' => date(DATE_ATOM)];
        $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $temporary = tempnam(dirname($path), 'audit-');
        if ($json === false || $temporary === false || file_put_contents($temporary, $json) === false || !rename($temporary, $path)) {
            throw new RuntimeException('Could not save the audit. Check that the data folder is writable.');
        }
    } finally {
        if (is_string($temporary) && is_file($temporary)) { unlink($temporary); }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function expensesAuditMonthlyTotals(array $audits, string $scope, int $year): array
{
    $months = [];
    for ($number = 1; $number <= 12; $number++) {
        $key = sprintf('%04d-%02d', $year, $number);
        $items = $audits[$scope][$key]['items'] ?? [];
        $report = expensesAuditReport($items);
        $months[] = ['month' => $key, 'has_items' => $items !== [],
            'income' => $report['income'], 'expense' => $report['expense']];
    }
    return $months;
}

function expensesAuditYearTotals(array $audits, string $scope, int $year): array
{
    $totals = ['income' => 0, 'expense' => 0, 'net' => 0, 'months' => 0];
    foreach ($audits[$scope] ?? [] as $month => $audit) {
        if (substr((string)$month, 0, 4) !== (string)$year || empty($audit['items'])) { continue; }
        $report = expensesAuditReport($audit['items']);
        $totals['income'] += $report['income'];
        $totals['expense'] += $report['expense'];
        $totals['months']++;
    }
    $totals['net'] = $totals['income'] - $totals['expense'];
    return $totals;
}

function expensesAuditCategoryAverages(array $audits, string $scope, int $year): array
{
    $months = 0;
    $totals = [];
    foreach ($audits[$scope] ?? [] as $month => $audit) {
        if (substr((string)$month, 0, 4) !== (string)$year || empty($audit['items'])) { continue; }
        $months++;
        foreach ($audit['items'] as $item) {
            if (($item['type'] ?? '') !== 'expense') { continue; }
            $category = (string)($item['category'] ?? 'uncategorized');
            $totals[$category] = ($totals[$category] ?? 0) + (int)$item['amount_cents'];
        }
    }
    arsort($totals, SORT_NUMERIC);
    $categories = [];
    foreach ($totals as $category => $total) {
        if ($total <= 10000 * $months) { continue; }
        $categories[] = ['category' => $category, 'total_cents' => $total, 'average_cents' => (int)round($total / $months)];
    }
    return ['months' => $months, 'categories' => $categories];
}

function expensesAuditReport(array $items): array
{
    $report = ['income' => 0, 'expense' => 0, 'net' => 0, 'categories' => [], 'accounts' => []];
    foreach ($items as $item) {
        $type = $item['type'];
        $amount = $item['amount_cents'];
        $report[$type] += $amount;
        foreach (['categories' => $item['category'], 'accounts' => $item['account_id']] as $group => $key) {
            if (!isset($report[$group][$key])) { $report[$group][$key] = ['income' => 0, 'expense' => 0]; }
            $report[$group][$key][$type] += $amount;
        }
    }
    $report['net'] = $report['income'] - $report['expense'];
    return $report;
}
