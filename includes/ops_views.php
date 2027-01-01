<?php
require_once __DIR__.'/operations.php';

function opsEscape($v): string
{
    return programEscape((string)$v);
}
function opsForm(string $kind,array $values,string $token,?array $record=[],array $parents=[],bool $public=false): void
{
    $spec=opsSchema()[$kind];
    $id=(int)($record['id']??0);
    $selected=$values['state']??$record['state']??$spec[1][0];
    ?>
    <form method="post" class="ops-form">
    <input type="hidden" name="token" value="<?= $token ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="revision" value="<?= (int)($record['revision']??0) ?>">
    <?php if ($public): ?>
        <input type="hidden" name="parent" value="<?= (int)($values['parent']??0) ?>">
    <?php elseif ($kind==='pay' && !$id && isset($parents[(int)($values['parent']??0)])):
        $employeeId=(int)$values['parent']; ?>
        <input type="hidden" name="parent" value="<?= $employeeId ?>">
        <p>Employee <strong><?= opsEscape($parents[$employeeId]) ?></strong> · <a href="?view=pay&amp;month=<?= opsEscape($values['period']??'') ?>">Choose another employee</a></p>
    <?php elseif (isset($spec[3]) && !$id): ?>
        <label><?= opsEscape(opsSchema()[$spec[3]][0]) ?><select required name="parent"><option value="">Select record</option>
        <?php foreach ($parents as $pid=>$name): ?><option value="<?= (int)$pid ?>" <?= (int)($values['parent']??0)===$pid?'selected':'' ?>><?= opsEscape($name) ?></option><?php endforeach; ?>
        </select></label>
    <?php endif; ?>
    <div class="fields">
    <?php foreach (opsFields($kind,$public) as $k=>[$label,$limit,$required,$type]):
        if ($kind==='pay' && in_array($k,['payment','paid_on','method'],true) && ($record['state']??'')!=='Approved') continue;
        $v=opsEscape($values[$k]??'');
        $lock=($kind==='pay' && ($record['state']??'')==='Approved' && in_array($k,['period','base','extras','deductions'],true)) ||
            ($id && $kind==='applications' && isset(opsFields('applications',true)[$k])) ||
            ($id && $kind==='jobs' && $record['state']!=='Draft' && $k!=='end');
        $attrs='name="'.$k.'" maxlength="'.$limit.'"'.($required?' required':'').($lock?' readonly':'');
        ?>
        <label class="<?= $type==='textarea'?'wide':'' ?>"><?= opsEscape($label) ?><?= $required?' *':'' ?>
        <?php if ($type==='textarea'): ?>
            <textarea <?= $attrs ?> rows="<?= $k==='cv'?8:4 ?>"><?= $v ?></textarea>
        <?php elseif (strpos($type,',')!==false): ?>
            <select <?= $attrs ?>><?php foreach (explode(',',$type) as $option): ?><option <?= $option===$v?'selected':'' ?>><?= $option ?></option><?php endforeach; ?></select>
        <?php else:
            $amount=in_array($type,['hours','money','signed'],true);
            $htmlType=$amount||$type==='year'?'number':$type; ?>
            <input <?= $attrs ?> type="<?= $htmlType ?>" value="<?= $v ?>" <?= $amount?'step="0.01"':'' ?> <?= $amount && $type!=='signed'?'min="0"':'' ?>>
        <?php endif; ?></label>
    <?php endforeach; ?></div>
    <?php if ($public): ?>
        <label><input type="checkbox" name="consent" value="yes" required> I agree that TMTH may store this application, review it and contact me about it.</label>
    <?php else: ?>
        <?php if ($kind==='employees'): ?><label><input type="checkbox" name="confirm_account" value="yes"> I verified this person controls the linked account. Linking grants payslip and attendance access.</label><?php endif; ?>
        <label>Status<select name="state">
        <?php foreach ($spec[1] as $status):
            if ($kind==='pay' && ((!$id && $status!=='Draft') || ($status==='Paid' && $record['state']!=='Approved'))) continue; ?>
        <option <?= $selected===$status?'selected':'' ?>><?= $status ?></option>
        <?php endforeach; ?></select></label>
        <label>Internal action note <?= $id?'*':'' ?><input name="reason" maxlength="800" <?= $id?'required':'' ?> value="<?= opsEscape($values['reason']??'') ?>"></label>
    <?php endif; ?>
    <button><?= $public?'Submit application':'Save record' ?></button>
    </form>
    <?php
}
function opsTitle(array $row): string
{
    $data=opsData($row);
    return '#'.$row['id'].' · '.reset($data);
}
function opsPrintData(string $kind,array $data): void
{
    echo '<dl class="fields">';
    foreach (opsFields($kind) as $key=>[$label]) {
        if (!isset($data[$key])) continue;
        echo '<div><dt>'.opsEscape($label).'</dt><dd class="copy">'.opsEscape($data[$key]).'</dd></div>';
    }
    echo '</dl>';
}
function opsAnnual(PDO $db,string $year): array
{
    $from=$year.'-01-01';
    $to=$year.'-12-31';
    $totals=opsBalance($db,$from,$to);
    $activities=hubQuery($db,'SELECT COUNT(*) FROM tmth_completed_activities WHERE completed_on BETWEEN ? AND ?',[$from,$to])->fetchColumn();
    $hours=$meetings=$hires=0;
    foreach (hubQuery($db,"SELECT kind,state,payload FROM tmth_ops_records WHERE kind IN ('meetings','employees','service')") as $row) {
        $d=opsData($row);
        if ($row['kind']==='service' && $row['state']==='Verified' && substr($d['day'],0,4)===$year) $hours+=opsMoney($d['hours']);
        if ($row['kind']==='meetings' && $row['state']==='Approved' && substr($d['when'],0,4)===$year) $meetings++;
        if ($row['kind']==='employees' && substr($d['start'],0,4)===$year && $d['start']<=accountingToday()) $hires++;
    }
    return [
        'Donations'=>opsBdt($totals['donations']),'Other income'=>opsBdt($totals['income']),
        'Expenses'=>opsBdt($totals['expenses']),'Net movement'=>opsBdt($totals['donations']+$totals['income']-$totals['expenses']),
        'Completed activities'=>$activities,'Verified volunteer hours'=>number_format($hours/100,2),
        'Meetings with approved minutes'=>$meetings,'Employee starts'=>$hires
    ];
}
