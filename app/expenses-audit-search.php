<?php
(static function () use ($audits, $financeScope, $auditMonth, $auditEscape, $data, $auditCategoryConfig, $auditError): void {
    $query = $_POST['audit_search'] ?? $_GET['audit_search'] ?? '';
    $query = is_string($query) ? trim($query) : '';
    $categoryFilter = $_POST['audit_category'] ?? $_GET['audit_category'] ?? '';
    $categoryFilter = is_string($categoryFilter) ? $categoryFilter : '';
    $filterCategories = auditCategoryOptions($auditCategoryConfig);
    foreach ($audits[$financeScope] ?? [] as $savedAudit) {
        $filterCategories += auditCategoryOptions($auditCategoryConfig, $savedAudit['items'] ?? []);
    }
    if ($categoryFilter !== '' && !isset($filterCategories[$categoryFilter])) {
        $filterCategories[$categoryFilter] = 'Previously selected category';
    }
    $matches = searchExpensesAudits($audits, $financeScope, $query, $categoryFilter);
    $bulkFailed = $auditError !== '' && ($_POST['action'] ?? '') === 'save_audit_categories';
    $previousSelection = [];
    if ($bulkFailed && is_string($_POST['audit_selection'] ?? null)) {
        $submittedSelection = json_decode($_POST['audit_selection'], true);
        foreach (is_array($submittedSelection) ? $submittedSelection : [] as $selected) {
            if (is_array($selected) && is_string($selected['month'] ?? null) && is_int($selected['index'] ?? null) && is_string($selected['revision'] ?? null)) {
                $previousSelection[$selected['month'] . ':' . $selected['index'] . ':' . ($selected['revision'] ?? '')] = true;
            }
        }
    }
?>
<section class="panel" id="audit-search" aria-labelledby="audit-search-title">
<h2 class="stage-title" id="audit-search-title">Search audit items</h2>
<p>Search descriptions or choose a category across all saved <?= $financeScope ?> audits, including other years. Leave the keyword blank to view every item in a category.</p>
<form method="get" class="audit-toolbar">
<input type="hidden" name="page" value="audit"><input type="hidden" name="finance_scope" value="<?= $financeScope ?>"><input type="hidden" name="month" value="<?= $auditEscape($auditMonth) ?>">
<div><label for="audit-search-query">Description keyword (optional)</label><input type="search" id="audit-search-query" name="audit_search" value="<?= $auditEscape($query) ?>" placeholder="e.g. groceries"></div>
<div><label for="audit-category-filter">Category</label><select id="audit-category-filter" name="audit_category"><option value="">All categories</option><?php foreach ($filterCategories as $id => $name): ?><option value="<?= $auditEscape($id) ?>" <?= $categoryFilter === (string)$id ? 'selected' : '' ?>><?= $auditEscape($name) ?></option><?php endforeach; ?></select></div>
<button type="submit">Show items</button>
<?php if ($query !== '' || $categoryFilter !== ''): ?><a href="<?= $auditEscape(financeScopeUrl('finance.php?page=audit&month=' . $auditMonth)) ?>#audit-search">Clear</a><?php endif; ?>
</form>
<?php if (isset($_GET['item_saved']) && $auditError === ''): ?><p class="notice" role="status">Item saved. Search results and audit totals have been updated.</p><?php endif; ?>
<?php if ($query !== '' || $categoryFilter !== ''): ?>
<p role="status"><?= count($matches) ?> matching item<?= count($matches) === 1 ? '' : 's' ?>.</p>
<?php if (isset($_GET['categories_saved']) && $auditError === ''): ?><p class="notice" role="status">Categories updated for the selected items.</p><?php endif; ?>
<?php if ($matches !== []): ?><div class="audit-toolbar"><button type="button" id="audit-select-all">Select all results</button><button type="button" class="secondary-button" id="audit-select-none">Uncheck all</button><span id="audit-selected-count" role="status"></span></div><?php endif; ?>
<?php foreach ($matches as $match):
    $item = $match['item'];
    $failed = $auditError !== '' && ($_POST['action'] ?? '') === 'save_audit_item' && ($_POST['audit_month'] ?? '') === $match['month'] && (string)($_POST['item_index'] ?? '') === (string)$match['index'];
    $row = $failed && is_array($_POST['item'] ?? null) ? $_POST['item'] : $item + ['amount'=>number_format($item['amount_cents'] / 100, 2, '.', '')];
    $accounts = array_column($data['accounts'], 'name', 'id') + [$item['account_id']=>$item['account_name']];
    $categories = auditCategoryOptions($auditCategoryConfig, [$item]);
    $value = static function ($key) use ($row, $auditEscape): string { return $auditEscape(is_scalar($row[$key] ?? '') ? $row[$key] ?? '' : ''); };
?>
<article class="audit-search-row">
<label class="audit-result-select"><input type="checkbox" data-audit-select data-month="<?= $match['month'] ?>" data-index="<?= $match['index'] ?>" data-revision="<?= $auditEscape($match['revision']) ?>" <?= !$bulkFailed || isset($previousSelection[$match['month'] . ':' . $match['index'] . ':' . $match['revision']]) ? 'checked' : '' ?>> Select <?= $auditEscape($item['name']) ?></label>
<p>Category: <?= $auditEscape($categories[$item['category']] ?? $item['category']) ?></p>
<div><strong><?= $auditEscape($item['name']) ?></strong><p><?= $auditEscape(($item['date'] ?? '') ?: $match['month'] . ' (undated)') ?> &middot; <?= ucfirst($item['type']) ?> &middot; <?= $auditEscape(formatMoney($item['amount_cents'] / 100)) ?> &middot; <?= $auditEscape($item['account_name']) ?></p></div>
<details <?= $failed ? 'open' : '' ?>><summary class="secondary-button" aria-label="Edit <?= $auditEscape($item['name']) ?>">Edit</summary>
<form method="post" action="<?= $auditEscape(financeScopeUrl('finance.php?page=audit')) ?>#audit-search">
<input type="hidden" name="audit_category" value="<?= $auditEscape($categoryFilter) ?>">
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
<?php if ($matches !== []): ?>
<form method="post" id="audit-bulk-category" class="audit-toolbar" action="<?= $auditEscape(financeScopeUrl('finance.php?page=audit')) ?>#audit-search">
<input type="hidden" name="audit_category" value="<?= $auditEscape($categoryFilter) ?>">
<input type="hidden" name="action" value="save_audit_categories"><input type="hidden" name="finance_scope" value="<?= $financeScope ?>">
<input type="hidden" name="audit_month" value="<?= $auditEscape($auditMonth) ?>"><input type="hidden" name="audit_search" value="<?= $auditEscape($query) ?>"><input type="hidden" name="audit_csrf" value="<?= $auditEscape($_SESSION['audit_csrf']) ?>"><input type="hidden" name="audit_selection" id="audit-selection">
<div><label for="audit-new-category">New category for selected items</label><select name="category" id="audit-new-category" required><option value="">Choose category</option><?php foreach (auditCategoryOptions($auditCategoryConfig) as $id => $name): ?><option value="<?= $auditEscape($id) ?>"><?= $auditEscape($name) ?></option><?php endforeach; ?></select></div>
<button type="submit" id="audit-apply-category" disabled>Apply category</button>
</form>
<noscript><p>Enable JavaScript to select results and change their categories together.</p></noscript>
<script>
(() => {
    const form = document.getElementById('audit-bulk-category');
    const boxes = Array.from(document.querySelectorAll('[data-audit-select]'));
    const button = document.getElementById('audit-apply-category');
    const selected = () => boxes.filter(box => box.checked);
    function update() {
        const count = selected().length;
        document.getElementById('audit-selected-count').textContent = `${count} of ${boxes.length} selected`;
        button.disabled = count === 0;
    }
    boxes.forEach(box => box.addEventListener('change', update));
    document.getElementById('audit-select-all').onclick = () => { boxes.forEach(box => box.checked = true); update(); };
    document.getElementById('audit-select-none').onclick = () => { boxes.forEach(box => box.checked = false); update(); };
    form.addEventListener('submit', event => {
        const rows = selected();
        const category = document.getElementById('audit-new-category');
        if (!rows.length || !window.confirm(`Change the category of ${rows.length} selected item${rows.length === 1 ? '' : 's'} to "${category.selectedOptions[0].textContent}"?`)) { event.preventDefault(); return; }
        document.getElementById('audit-selection').value = JSON.stringify(rows.map(box => ({month: box.dataset.month, index: Number(box.dataset.index), revision: box.dataset.revision})));
    });
    update();
})();
</script>
<style>.audit-result-select { position:static; width:auto; height:auto; overflow:visible; clip:auto; display:flex; align-items:center; gap:8px; }.audit-result-select input { width:20px; height:20px; }</style>
<?php endif; ?>

<?php endif; ?>
</section>
<style>.audit-search-row { border-top:1px solid var(--line); padding:16px 0; }.audit-search-row p { color:var(--muted); margin:8px 0; }.audit-search-row summary { cursor:pointer; width:fit-content; padding:8px 16px; }.audit-search-row form { margin-top:16px; }.audit-search-row .audit-item { margin-bottom:12px; }#audit-search-query { min-height:44px; padding:8px 12px; max-width:100%; background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; }</style>
<?php })(); ?>
