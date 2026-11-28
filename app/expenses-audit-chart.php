<?php
(static function () use ($audits, $financeScope, $auditYear, $auditEscape): void {
$chartMonths = expensesAuditMonthlyTotals($audits, $financeScope, $auditYear);
$chartLabels = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$chartMax = max(100, max(array_column($chartMonths, 'income')), max(array_column($chartMonths, 'expense')));
$chartStep = pow(10, floor(log10($chartMax / 4)));
$chartStep = ceil($chartMax / 4 / $chartStep) * $chartStep;
$chartCeiling = $chartStep * 4;
$chartPaths = [];
foreach (['income', 'expense'] as $series) {
    $path = ''; $connected = false;
    foreach ($chartMonths as $index => $month) {
        if (!$month['has_items']) { $connected = false; continue; }
        $x = 125 + $index * 75;
        $y = 270 - $month[$series] / $chartCeiling * 240;
        $path .= ($connected ? ' L ' : ' M ') . $x . ' ' . round($y, 2);
        $connected = true;
    }
    $chartPaths[$series] = $path;
}
?>
<style>
.audit-year-chart { width:100%; min-width:0; margin-top:28px; padding-top:24px; border-top:1px solid var(--line); }
.audit-year-chart h3 { margin:0 0 12px; }
.audit-chart-legend { display:flex; flex-wrap:wrap; gap:24px; margin:12px 0; }
.audit-chart-legend span { display:flex; align-items:center; gap:8px; }
.audit-chart-legend i { display:inline-block; width:28px; border-top:3px solid; }
.audit-chart-income { color:#168268; }
.audit-chart-expense { color:#c45a27; }
.night-mode .audit-chart-income { color:#58d6b4; }
.night-mode .audit-chart-expense { color:#ffa16f; }
.audit-chart-scroll { width:100%; overflow-x:auto; }
.audit-chart-svg { display:block; width:100%; min-width:640px; height:auto; color:var(--ink); }
.audit-chart-svg text { fill:currentColor; font:13px sans-serif; }
.audit-chart-svg .audit-chart-grid { stroke:var(--line); }
.audit-chart-svg path { fill:none; stroke:currentColor; stroke-width:3; vector-effect:non-scaling-stroke; }
.audit-chart-svg circle { fill:var(--panel); stroke:currentColor; stroke-width:2; }
.audit-chart-svg circle:focus { outline:none; stroke-width:4; }
.audit-year-chart table { width:100%; }
</style>
<section class="audit-year-chart" aria-labelledby="audit-chart-title">
<h3 id="audit-chart-title">Monthly income and expenses &middot; <?= $auditYear ?></h3>
<div class="audit-chart-legend"><span><i class="audit-chart-income" aria-hidden="true"></i>Income</span><span><i class="audit-chart-expense" style="border-top-style:dashed" aria-hidden="true"></i>Expenses</span></div>
<p class="subtitle" id="audit-chart-description">Saved monthly audit totals in dollars. Months without items are shown as gaps. Hover over a point or open the monthly totals below for exact amounts.</p>
<div class="audit-chart-scroll">
<svg class="audit-chart-svg" viewBox="0 0 980 320" role="img" aria-labelledby="audit-chart-title audit-chart-description">
<?php for ($tick = 0; $tick <= 4; $tick++): $y = 270 - $tick * 60; ?>
<line class="audit-chart-grid" x1="125" x2="950" y1="<?= $y ?>" y2="<?= $y ?>" />
<text x="113" y="<?= $y + 4 ?>" text-anchor="end"><?= $auditEscape(formatMoney($tick * $chartStep / 100)) ?></text>
<?php endfor; ?>
<?php foreach ($chartLabels as $index => $label): ?>
<text x="<?= 125 + $index * 75 ?>" y="300" text-anchor="middle"><?= $label ?></text>
<?php endforeach; ?>
<?php foreach (['income'=>'Income', 'expense'=>'Expenses'] as $series => $label): ?>
<g class="audit-chart-<?= $series ?>">
<path d="<?= $auditEscape($chartPaths[$series]) ?>" <?= $series === 'expense' ? 'stroke-dasharray="7 5"' : '' ?> />
<?php foreach ($chartMonths as $index => $month): if (!$month['has_items']) { continue; }
$pointLabel = $chartLabels[$index] . ' ' . $auditYear . ' ' . $label . ': ' . formatMoney($month[$series] / 100); ?>
<circle cx="<?= 125 + $index * 75 ?>" cy="<?= round(270 - $month[$series] / $chartCeiling * 240, 2) ?>" r="4" tabindex="0" aria-label="<?= $auditEscape($pointLabel) ?>"><title><?= $auditEscape($pointLabel) ?></title></circle>
<?php endforeach; ?>
</g>
<?php endforeach; ?>
</svg>
</div>
<details><summary>Monthly totals</summary>
<table><thead><tr><th scope="col">Month</th><th scope="col">Income</th><th scope="col">Expenses</th></tr></thead><tbody>
<?php foreach ($chartMonths as $index => $month): ?>
<tr><th scope="row"><?= $chartLabels[$index] ?></th><td><?= $month['has_items'] ? $auditEscape(formatMoney($month['income'] / 100)) : 'No items' ?></td><td><?= $month['has_items'] ? $auditEscape(formatMoney($month['expense'] / 100)) : 'No items' ?></td></tr>
<?php endforeach; ?>
</tbody></table>
</details>
</section>
<?php })(); ?>
