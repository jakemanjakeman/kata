<?php
(static function () use ($auditAverages, $auditCategoryConfig, $auditCategoryLabels, $auditEscape): void {
    $parents = array_column($auditCategoryConfig['categories'], 'bucket', 'id');
    $buckets = [];
    foreach ($auditCategoryConfig['buckets'] ?? [] as $id => $name) {
        $buckets[$id] = ['name'=>$name, 'categories'=>[], 'total'=>0];
    }
    foreach ($auditAverages['categories'] as $category) {
        $parent = $parents[$category['category']] ?? '';
        if (!isset($buckets[$parent])) {
            $parent = '__historical';
            $buckets[$parent] = $buckets[$parent] ?? ['name'=>'Other', 'categories'=>[], 'total'=>0];
        }
        $buckets[$parent]['categories'][] = $category;
        $buckets[$parent]['total'] += $category['total_cents'];
    }
    $total = array_sum(array_column($buckets, 'total'));
?>
<div class="audit-bucket-pies" aria-label="Parent bucket shares of included audit expenses">
<?php foreach ($buckets as $bucket): if ($bucket['total'] === 0) { continue; } ?>
<section class="audit-bucket-chart">
<h3><?= $auditEscape($bucket['name']) ?></h3>
<strong class="audit-bucket-share"><?= number_format($bucket['total'] / $total * 100, 1) ?>%</strong>
<p><?= $auditEscape(formatMoney($bucket['total'] / $auditAverages['months'] / 100)) ?> / month</p>
<svg viewBox="0 0 200 200" role="img" aria-label="<?= $auditEscape($bucket['name']) ?> category breakdown">
<?php $position = -M_PI / 2; foreach ($bucket['categories'] as $index => $category):
    $share = $category['total_cents'] / $bucket['total'];
    $end = $position + $share * 2 * M_PI;
    $color = 'hsl(' . (($index * 137 + 215) % 360) . ',65%,52%)';
    $label = ($auditCategoryLabels[$category['category']] ?? ucwords(str_replace('_', ' ', $category['category']))) . ': ' . formatMoney($category['average_cents'] / 100) . ' / month, ' . number_format($share * 100, 1) . '% of bucket';
    $path = sprintf('M 100 100 L %.6F %.6F A 90 90 0 %d 1 %.6F %.6F Z', 100 + 90 * cos($position), 100 + 90 * sin($position), $share > 0.5 ? 1 : 0, 100 + 90 * cos($end), 100 + 90 * sin($end));
?>
<?php if (count($bucket['categories']) === 1): ?>
<circle cx="100" cy="100" r="90" fill="<?= $color ?>"><title><?= $auditEscape($label) ?></title></circle>
<?php else: ?>
<path d="<?= $path ?>" fill="<?= $color ?>"><title><?= $auditEscape($label) ?></title></path>
<?php endif; $position = $end; endforeach; ?>
</svg>
<ul>
<?php foreach ($bucket['categories'] as $index => $category): ?>
<li><span class="audit-bucket-swatch" style="background:hsl(<?= ($index * 137 + 215) % 360 ?>,65%,52%)" aria-hidden="true"></span><span><?= $auditEscape($auditCategoryLabels[$category['category']] ?? ucwords(str_replace('_', ' ', $category['category']))) ?></span><strong><?= $auditEscape(formatMoney($category['average_cents'] / 100)) ?> / mo</strong></li>
<?php endforeach; ?>
</ul>
</section>
<?php endforeach; ?>
</div>
<style>
.audit-bucket-pies { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:16px; margin:20px 0; }
.audit-bucket-chart { min-width:0; text-align:center; padding:16px; border:1px solid var(--line); border-radius:8px; background:var(--panel); }
.audit-bucket-chart h3 { margin:0 0 4px; font-size:18px; }
.audit-bucket-share { display:block; font-size:clamp(32px,4vw,48px); line-height:1.1; }
.audit-bucket-chart svg { display:block; width:min(100%,160px); margin:auto; }
.audit-bucket-chart ul { list-style:none; padding:0; margin:16px 0 0; text-align:left; }
.audit-bucket-chart li { display:grid; grid-template-columns:12px 1fr auto; align-items:center; gap:8px; margin:10px 0; font-size:.85rem; overflow-wrap:anywhere; }
.audit-bucket-swatch { width:12px; height:12px; border-radius:3px; }
@media(max-width:480px) { .audit-bucket-pies { grid-template-columns:minmax(0,1fr); } }
</style>
<?php })(); ?>
