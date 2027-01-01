<?php if (!isset($salaryRows)) exit; ?>
<section>
<h2>Monthly salaries</h2>
<form class="tools" method="get">
<input type="hidden" name="view" value="pay">
<label>Pay month <input type="month" required name="month" value="<?= opsEscape($month) ?>"></label>
<button>Show month</button>
<a href="?view=employees">Manage employees</a>
</form>
<p>Unprepared amounts use the current monthly salary. Review partial months, leave and deductions before approval.</p>
<div class="fields">
<?php foreach ($salaryTotals as $status=>$total): ?>
<div><?= opsEscape($status) ?><br><strong><?= opsBdt($total) ?></strong></div>
<?php endforeach; ?>
</div>
<?php if (!$salaryRows): ?><p>No salaries for this month. Set a positive salary on an active employee profile to start.</p><?php endif; ?>
<?php foreach ($salaryRows as $row): ?>
<div class="entry">
<a href="?view=employees&amp;id=<?= $row['id'] ?>"><?= opsEscape($row['name']) ?> #<?= $row['id'] ?></a>
<strong><?= opsBdt($row['amount']) ?></strong>
<?php if ($row['pay']): ?>
<a href="?view=pay&amp;id=<?= (int)$row['pay'] ?>"><?= opsEscape($row['state']) ?> · View payslip</a>
<?php else: ?>
<a href="?view=pay&amp;parent=<?= $row['id'] ?>&amp;month=<?= opsEscape($month) ?>#salary-form">Prepare salary</a>
<?php endif; ?>
</div>
<?php endforeach; ?>
</section>
