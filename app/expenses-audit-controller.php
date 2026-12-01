<?php
require_once __DIR__ . '/expenses-audit.php';
$auditPath = kataStoragePath('expenses-audits.json');
$auditMonth = (string)($_POST['audit_month'] ?? $_GET['month'] ?? $now->format('Y-m'));
$auditError = '';
$audits = [];
if (!auditMonthValid($auditMonth)) { $auditMonth = $now->format('Y-m'); $auditError = 'Choose a valid month.'; }
if ($isAuthenticated) {
    try { $audits = loadExpensesAudits($auditPath); }
    catch (RuntimeException $exception) { $auditError = $exception->getMessage(); }
}
$audit = $audits[$financeScope][$auditMonth] ?? null;
$auditEditing = $audit === null || isset($_GET['edit']);
$auditRevision = $audit['revision'] ?? '';
$auditRows = [];
foreach ($audit['items'] ?? [] as $item) {
    $item['amount'] = number_format($item['amount_cents'] / 100, 2, '.', '');
    $auditRows[] = $item;
}
if (!isset($_SESSION['audit_csrf'])) { $_SESSION['audit_csrf'] = bin2hex(random_bytes(32)); }
if ($isAuthenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_audit_categories') {
    try {
        if ($auditError !== '') { throw new RuntimeException($auditError); }
        if (!is_string($_POST['audit_csrf'] ?? null) || !hash_equals($_SESSION['audit_csrf'], $_POST['audit_csrf'])) { throw new RuntimeException('Your session changed. Reload the page before saving.'); }
        $selection = is_string($_POST['audit_selection'] ?? null) ? json_decode($_POST['audit_selection'], true) : null;
        if (!is_array($selection) || !is_string($_POST['category'] ?? null)) { throw new RuntimeException('Select search results and a category before saving.'); }
        saveExpensesAuditCategories($auditPath, $financeScope, $selection, $_POST['category'], budgetConfiguration($data, $financeScope));
        $query = is_string($_POST['audit_search'] ?? null) ? $_POST['audit_search'] : '';
        $categoryFilter = is_string($_POST['audit_category'] ?? null) ? $_POST['audit_category'] : '';
        header('Location: ' . financeScopeUrl('finance.php?page=audit&month=' . rawurlencode($auditMonth) . '&audit_category=' . rawurlencode($categoryFilter) . '&audit_search=' . rawurlencode($query) . '&categories_saved=1') . '#audit-search');
        exit;
    } catch (RuntimeException $exception) { $auditError = $exception->getMessage(); }
}
if ($isAuthenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_audit_item') {
    try {
        if ($auditError !== '') { throw new RuntimeException($auditError); }
        if (!is_string($_POST['audit_csrf'] ?? null) || !hash_equals($_SESSION['audit_csrf'], $_POST['audit_csrf'])) { throw new RuntimeException('Your session changed. Reload the page before saving.'); }
        $index = filter_var($_POST['item_index'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if ($index === false || !is_array($_POST['item'] ?? null)) { throw new RuntimeException('Choose a valid audit item.'); }
        saveExpensesAuditItem($auditPath, $financeScope, $auditMonth, $index, $_POST['item'], $data['accounts'], budgetConfiguration($data, $financeScope), (string)($_POST['audit_revision'] ?? ''));
        $query = is_string($_POST['audit_search'] ?? null) ? $_POST['audit_search'] : '';
        $categoryFilter = is_string($_POST['audit_category'] ?? null) ? $_POST['audit_category'] : '';
        header('Location: ' . financeScopeUrl('finance.php?page=audit&month=' . rawurlencode($auditMonth) . '&audit_category=' . rawurlencode($categoryFilter) . '&audit_search=' . rawurlencode($query) . '&item_saved=1') . '#audit-search');
        exit;
    } catch (RuntimeException $exception) { $auditError = $exception->getMessage(); }
}
if ($isAuthenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'move_audit') {
    try {
        if ($auditError !== '') { throw new RuntimeException($auditError); }
        if (!hash_equals($_SESSION['audit_csrf'], (string)($_POST['audit_csrf'] ?? ''))) { throw new RuntimeException('Your session changed. Reload the page before saving.'); }
        $targetMonth = (string)($_POST['target_month'] ?? '');
        saveExpensesAudit($auditPath, $financeScope, $targetMonth, [], (string)($_POST['audit_revision'] ?? ''), $auditMonth);
        header('Location: ' . financeScopeUrl('finance.php?page=audit&month=' . rawurlencode($targetMonth) . '&saved=1'));
        exit;
    } catch (RuntimeException $exception) { $auditError = $exception->getMessage(); }
}
if ($isAuthenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_audit') {
    $auditEditing = true;
    $auditRows = is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [];
    $auditRevision = (string)($_POST['audit_revision'] ?? '');
    try {
        if ($auditError !== '') { throw new RuntimeException($auditError); }
        if (!hash_equals($_SESSION['audit_csrf'], (string)($_POST['audit_csrf'] ?? ''))) { throw new RuntimeException('Your session changed. Reload the page before saving.'); }
        if (($_POST['audit_complete'] ?? '') !== '1') { throw new RuntimeException('The submitted audit was incomplete. Reduce the number of items and try again.'); }
        $items = validateAuditItems($auditRows, $data['accounts'], auditCategoryOptions(budgetConfiguration($data, $financeScope), $audit['items'] ?? []), $audit['items'] ?? [], $auditMonth);
        saveExpensesAudit($auditPath, $financeScope, $auditMonth, $items, $auditRevision);
        header('Location: ' . financeScopeUrl('finance.php?page=audit&month=' . rawurlencode($auditMonth) . '&saved=1'));
        exit;
    } catch (RuntimeException $exception) { $auditError = $exception->getMessage(); }
}
