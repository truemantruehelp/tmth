<?php
function payrollEligible(array $employee, string $month): bool
{
    $profile = opsData($employee);
    return in_array($employee['state'], ['Active','On leave','Exited'], true)
        && substr($profile['start'],0,7) <= $month
        && substr($profile['end'] ?? '9999-12-31',0,7) >= $month
        && substr($profile['exit_date'] ?? '9999-12-31',0,7) >= $month
        && opsMoney($profile['salary'] ?? '0') > 0;
}

function payrollNet(array $data): int
{
    return opsMoney($data['base']) + opsMoney($data['extras']) - opsMoney($data['deductions']);
}

function payrollPost(PDO $db, int $id, int $revision, int $actor, array $data): int
{
    $net = payrollNet($data);
    accountingSaveDraft($db, [
        'entry_date'=>$data['paid_on'], 'method'=>$data['method'],
        'amount'=>sprintf('%d.%02d', intdiv($net,100), $net%100),
        'kind'=>'expense', 'category'=>'Salaries',
        'reference'=>"Payroll #$id", 'notes'=>'Salary for '.$data['period']
    ], $actor, "payroll:$id:$revision");
    $ledger = (int)$db->lastInsertId();
    accountingUpdate($db,'post',$ledger,$actor,'');
    return $ledger;
}

function payrollMonth(PDO $db, string $month): array
{
    $records = [];
    foreach (hubQuery($db,"SELECT * FROM tmth_ops_records WHERE kind='pay' AND unique_ref LIKE ?",["pay:%:$month"]) as $pay) {
        $records[$pay['parent_id']] = $pay;
    }
    $rows = [];
    $totals = ['Unprepared'=>0,'Draft'=>0,'Approved'=>0,'Paid'=>0];
    foreach (hubQuery($db,"SELECT id,payload,state FROM tmth_ops_records WHERE kind='employees' ORDER BY id") as $employee) {
        $id = (int)$employee['id'];
        $pay = $records[$id] ?? null;
        if (!$pay && !payrollEligible($employee,$month)) continue;
        $profile = opsData($employee);
        $state = $pay['state'] ?? 'Unprepared';
        $amount = $pay ? payrollNet(opsData($pay)) : opsMoney($profile['salary']);
        $totals[$state] += $amount;
        $rows[] = ['id'=>$id,'name'=>$profile['name'],'state'=>$state,'amount'=>$amount,'pay'=>$pay['id'] ?? null];
    }
    return [$rows,$totals];
}
