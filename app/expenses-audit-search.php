<?php
(static function () use ($audits, $financeScope, $auditMonth, $auditEscape, $data, $auditCategoryConfig, $auditError): void {
    $query = $_POST['audit_search'] ?? $_GET['audit_search'] ?? '';
    $query = is_string($query) ? trim($query) : '';
    $matches = searchExpensesAudits($audits, $financeScope, $query);
    $page = max(1, (int)($_GET['search_page'] ?? 1));
    $page = min($page, max(1, (int)ceil(count($matches) / 50)));
    $results = array_slice($matches, ($page - 1) * 50, 50);
?>
<section class="panel" id="audit-search" aria-labelledby="audit-search-title">
<h2 class="stage-title" id="audit-search-title">Search audit items</h2>
<p>Search descriptions across all saved <?= $financeScope ?> audits, including other years.</p>
<form method="get" class="audit-toolbar">
<input type="hidden" name="page" value="audit"><input type="hidden" name="finance_scope" value="<?= $financeScope ?>"><input type="hidden" name="month" value="<?= $auditEscape($auditMonth) ?>">
<div><label for="audit-search-query">Description keyword</label><input type="search" id="audit-search-query" name="audit_search" value="<?= $auditEscape($query) ?>" placeholder="e.g. groceries" required></div>
<button type="submit">Search</button>
<?php if ($query !== ''): ?><a href="<?= $auditEscape(financeScopeUrl('finance.php?page=audit&month=' . $auditMonth)) ?>#audit-search">Clear</a><?php endif; ?>
</form>
<?php if (isset($_GET['item_saved']) && $auditError === ''): ?><p class="notice" role="status">Item saved. Search results and audit totals have been updated.</p><?php endif; ?>
<?php if ($query !== ''): ?>
<p role="status"><?= count($matches) ?> matching item<?= count($matches) === 1 ? '' : 's' ?><?= count($matches) > 50 ? ' · Page ' . $page . ' of ' . ceil(count($matches) / 50) : '' ?>.</p>
<?php foreach ($results as $match):
    $item = $match['item'];
    $failed = $auditError !== '' && ($_POST['action'] ?? '') === 'save_audit_item' && ($_POST['audit_month'] ?? '') === $match['month'] && (string)($_POST['item_index'] ?? '') === (string)$match['index'];
    $row = $failed && is_array($_POST['item'] ?? null) ? $_POST['item'] : $item + ['amount'=>number_format($item['amount_cents'] / 100, 2, '.', '')];
    $accounts = array_column($data['accounts'], 'name', 'id') + [$item['account_id']=>$item['account_name']];
    $categories = auditCategoryOptions($auditCategoryConfig, [$item]);
    $value = static function ($key) use ($row, $auditEscape): string { return $auditEscape(is_scalar($row[$key] ?? '') ? $row[$key] ?? '' : ''); };
?>
<article class="audit-search-row">
<div><strong><?= $auditEscape($item['name']) ?></strong><p><?= $auditEscape(($item['date'] ?? '') ?: $match['month'] . ' (undated)') ?> &middot; <?= ucfirst($item['type']) ?> &middot; <?= $auditEscape(formatMoney($item['amount_cents'] / 100)) ?> &middot; <?= $auditEscape($item['account_name']) ?></p></div>
<details <?= $failed ? 'open' : '' ?>><summary class="secondary-button" aria-label="Edit <?= $auditEscape($item['name']) ?>">Edit</summary>
<form method="post" action="<?= $auditEscape(financeScopeUrl('finance.php?page=audit')) ?>#audit-search">
<input type="hidden" name="action" value="save_audit_item"><input type="hidden" name="finance_scope" value="<?= $financeScope ?>"><input type="hidden" name="audit_month" value="<?= $match['month'] ?>"><input type="hidden" name="item_index" value="<?= $match['index'] ?>"><input type="hidden" name="audit_revision" value="<?= $auditEscape($failed ? ($_POST['audit_revision'] ?? '') : $match['revision']) ?>"><input type="hidden" name="audit_csrf" value="<?= $auditEscape($_SESSION['audit_csrf']) ?>"><input type="hidden" name="audit_search" value="<?= $auditEscape($query) ?>">
<div class="audit-item">
<label>Description<input name="item[name]" maxlength="240" value="<?= $value('name') ?>" required></label>
<label>Amount ($)<input name="item[amount]" type="number" min="0.01" max="999999999.99" step="0.01" value="<?= $value('amount') ?>" required></label>
<label>Date (optional)<input name="item[date]" type="date" min="<?= $match['month'] ?>-01" max="<?= date('Y-m-t', strtotime($match['month'] . '-01')) ?>" value="<?= $value('date') ?>"></label>
<?php foreach (['type'=>['Type',['expense'=>'Expense','income'=>'Income']], 'account_id'=>['Account',$accounts], 'category'=>['Category',$categories]] as $field => [$label,$options]): ?>
<label><?= $label ?><select name="item[<?= $field ?>]" required><?php foreach ($options as $key => $name): ?><option value="<?= $auditEscape($key) ?>" <?= ($row[$field] ?? '') === $key ? 'selected' : '' ?>><?= $auditEscape($name) ?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
</div><button type="submit">Save item</button>
</form></details>
</article>
<?php endforeach; ?>
<?php if (count($matches) > 50): ?><nav class="audit-toolbar" aria-label="Search result pages"><?php foreach ([$page - 1=>'Previous', $page + 1=>'Next'] as $next => $label): if ($next < 1 || $next > ceil(count($matches) / 50)) { continue; } ?><a href="<?= $auditEscape(financeScopeUrl('finance.php?page=audit&month=' . $auditMonth . '&audit_search=' . rawurlencode($query) . '&search_page=' . $next)) ?>#audit-search"><?= $label ?></a><?php endforeach; ?></nav><?php endif; ?>
<?php endif; ?>
</section>
<style>.audit-search-row { border-top:1px solid var(--line); padding:16px 0; }.audit-search-row p { color:var(--muted); margin:8px 0; }.audit-search-row summary { cursor:pointer; width:fit-content; padding:8px 16px; }.audit-search-row form { margin-top:16px; }.audit-search-row .audit-item { margin-bottom:12px; }#audit-search-query { min-height:44px; padding:8px 12px; max-width:100%; background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; }</style>
<?php })(); ?>
