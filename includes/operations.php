<?php
require_once __DIR__.'/accountability.php';
require_once __DIR__.'/ops_security.php';
require_once __DIR__.'/ops_schema.php';
require_once __DIR__.'/payroll.php';
require_once __DIR__.'/ops_evidence.php';

function opsData(array $record): array
{
    return json_decode($record['payload'],true,16,JSON_THROW_ON_ERROR);
}
function opsGet(PDO $db,string $kind,int $id): array
{
    $record=hubQuery($db,'SELECT * FROM tmth_ops_records WHERE kind=? AND id=?',[$kind,$id])->fetch(PDO::FETCH_ASSOC);
    if (!$record) throw new InvalidArgumentException('Record not found.');
    return $record;
}
function opsMoney(string $amount): int
{
    if (!preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',$amount,$m)) throw new InvalidArgumentException('Enter a valid amount with up to two decimal places.');
    return ($m[1] ? -1 : 1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
}
function opsBdt(int $p): string
{
    return 'BDT '.($p<0?'-':'').number_format(intdiv(abs($p),100)).'.'.sprintf('%02d',abs($p)%100);
}
function opsFields(string $kind,bool $public=false): array
{
    $specs=array_map('opsSpec',opsSchema()[$kind][2]);
    if ($public) $specs=array_slice($specs,0,$kind==='applications'?5:4,true);
    return $specs;
}
function opsInput(string $kind,array $input,bool $public): array
{
    $fields=opsFields($kind,$public);
    $data=workflowFields($fields,$input);
    if ($kind==='jobs' && count(preg_split('/[\r\n]+/',$data['criteria']))>30) throw new InvalidArgumentException('Use up to 30 job requirements.');
    foreach ($fields as $key=>[$label,,, $type]) {
        $v=$data[$key];
        if ($v===null) continue;
        if (in_array($type,['money','signed','hours'],true)) {
            $value=opsMoney($v);
            if (($type!=='signed' && $value<0) || ($type==='hours' && $value>2400)) throw new InvalidArgumentException($label);
        }
        if (($type==='date' && !workflowDate($v)) ||
            ($type==='datetime-local' && (!preg_match('/^[0-9-]{10}T([01]\d|2[0-3]):[0-5]\d$/D',$v) || !workflowDate(substr($v,0,10)))) ||
            ($type==='year' && !preg_match('/^20\d\d$/D',$v)) ||
            ($type==='month' && !workflowDate($v.'-01')) ||
            ($type==='number' && !preg_match('/^[1-9]\d{0,9}$/D',$v)) ||
            ($type==='email' && !filter_var($v,FILTER_VALIDATE_EMAIL)) ||
            (strpos($type,',')!==false && !in_array($v,explode(',',$type),true))) throw new InvalidArgumentException($label);
    }
    if (isset($data['start'],$data['end']) && $data['end']<$data['start']) throw new InvalidArgumentException('Check the date range.');
    if (isset($data['currency']) && !preg_match('/^[A-Z]{3}$/D',$data['currency'])) throw new InvalidArgumentException('Use a three-letter currency code.');
    return $data;
}
function opsBalance(PDO $db,string $from,string $to,?string $category=null): array
{
    $events=accountingEvents();
    $params=[$from,$to];
    if ($category!==null) $params[]=$category;
    $row=hubQuery($db,"SELECT
        COALESCE(SUM(CASE WHEN kind='donation' THEN movement ELSE 0 END),0) AS donations,
        COALESCE(SUM(CASE WHEN kind='income' THEN movement ELSE 0 END),0) AS income,
        COALESCE(SUM(CASE WHEN kind='expense' THEN movement ELSE 0 END),0) AS expenses
        FROM ($events) e WHERE event_date BETWEEN ? AND ?".($category!==null?' AND category=?':''),$params)->fetch(PDO::FETCH_ASSOC);
    return array_map('opsMoney',$row);
}
function opsMovement(PDO $db,array $d): ?int
{
    if (empty($d['ledger'])) return null;
    $events=accountingEvents();
    $row=hubQuery($db,"SELECT kind,movement FROM ($events) e WHERE id=? AND event=?",[$d['ledger'],$d['event']])->fetch(PDO::FETCH_ASSOC);
    return $row ? ($row['kind']==='expense'?-1:1)*opsMoney($row['movement']) : null;
}
function opsInsert(PDO $db,string $kind,?int $parent,string $state,array $data,?int $actor,?string $key): int
{
    hubQuery($db,'INSERT INTO tmth_ops_records(kind,parent_id,state,payload,author_id,unique_ref) VALUES(?,?,?,?,?,?)',
        [$kind,$parent,$state,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor,$key]);
    return (int)$db->lastInsertId();
}
function opsCheckState(string $kind,string $state,array $data): void
{
    $requirements=[
        'applications'=>['Interview'=>['interview'],'Offered'=>['feedback','offer'],'Hired'=>['feedback','offer','accepted','start']],
        'employees'=>['Exited'=>['exit_date','exit_notes']],
        'meetings'=>['Held'=>['attendance','minutes'],'Approved'=>['attendance','minutes']],
        'resolutions'=>['Implemented'=>['result']],
        'reviews'=>['Completed'=>['notes']],
        'pay'=>['Paid'=>['payment','paid_on','method']],
        'members'=>['Active'=>['start','end']],
        'partners'=>['Signed'=>['checks','agreement','start','end']],
        'grants'=>['Awarded'=>['award','restrictions','next'],'Reporting'=>['award','restrictions','next'],'Closed'=>['report']],
    ];
    foreach ($requirements[$kind][$state]??[] as $field) {
        if (!isset($data[$field])) throw new InvalidArgumentException('Complete '.opsFields($kind)[$field][0].' first.');
    }
}
function opsSave(PDO $db,string $kind,?int $actor,array $post): int
{
    $public=$actor===null;
    $schema=opsSchema();
    if (!isset($schema[$kind]) || ($public && !in_array($kind,OPS_PUBLIC,true))) throw new InvalidArgumentException('Unknown register.');
    if (!$public && in_array($kind,OPS_HR,true) && !hubQuery($db,'SELECT user_id FROM tmth_ops_hr WHERE user_id=?',[$actor])->fetchColumn()) throw new InvalidArgumentException('HR access required.');
    $spec=$schema[$kind];
    $id=$public?0:(int)($post['id']??0);
    $old=$id?opsGet($db,$kind,$id):null;
    $state=$public?$spec[1][0]:($post['state']??'');
    if (!in_array($state,$spec[1],true)) throw new InvalidArgumentException('Choose a valid status.');
    if ($public && ($post['consent']??'')!=='yes') throw new InvalidArgumentException('Please confirm consent.');
    $parent=null;
    if (isset($spec[3])) {
        $parent=(int)($old['parent_id']??($post['parent']??0));
        $link=opsGet($db,$spec[3],$parent);
    }
    $d=opsInput($kind,$post,$public);
    $note=workflowFields(['reason'=>['Provide an action note, up to 800 characters.',800,(bool)$id]],$post)['reason'];
    if ($public) $note=null;
    $key=null;
    $staff=null;
    opsCheckState($kind,$state,$d);
    if ($kind==='applications') {
        $job=opsData($link);
        if (!$old && ($state!=='Applied' || $link['state']!=='Open' || $job['end']<accountingToday())) throw new InvalidArgumentException('Applications are closed.');
        if ($old) {
            $paths=['Applied'=>['Shortlisted'],'Shortlisted'=>['Interview'],'Interview'=>['Offered'],'Offered'=>['Hired']];
            if (!isset($paths[$old['state']]) || !in_array($state,[$old['state'],'Declined','Withdrawn',...$paths[$old['state']]],true)) {
                throw new InvalidArgumentException('Follow the hiring stages in order. Closed applications are final.');
            }
            $d=array_slice(opsData($old),0,5,true)+$d;
        }
        $key='application:'.$parent.':'.hash('sha256',strtolower($d['email']));
    }
    if ($kind==='jobs' && $old && $old['state']!=='Draft') {
        $before=opsData($old);
        foreach (['title','criteria','description','salary','team','contract','location'] as $f) {
            if ($before[$f]!==$d[$f]) throw new InvalidArgumentException('Create a new vacancy to change published criteria or terms.');
        }
        if ($state==='Draft') throw new InvalidArgumentException('Close published jobs instead.');
    }
    if ($kind==='employees') {
        if ($state!=='Exited' && isset($d['account'])) {
            $staff=(int)$d['account'];
            $email=hubQuery($db,"SELECT email FROM users WHERE id=? AND status='active' AND COALESCE(is_guest,0)=0",[$staff])->fetchColumn();
            if (!$email || strcasecmp($d['email'],trim($email))!==0) throw new InvalidArgumentException('Choose an active, non-guest employee account with the same email address.');
            if ($staff!==(int)($old['staff_user']??0) && ($post['confirm_account']??'')!=='yes') throw new InvalidArgumentException('Verify employee identity and confirm the account link.');
        }
        $key='employee:'.hash('sha256',strtolower($d['email']));
        if ($state==='Exited' && $d['exit_date']<$d['start']) throw new InvalidArgumentException('Exit date precedes start.');
    }
    if ($kind==='attendance') $key="attendance:$parent:".$d['day'];
    if ($kind==='pay') {
        if ($old && (int)$old['revision']!==(int)($post['revision']??0)) {
            throw new InvalidArgumentException('Salary changed. Reload and review it before saving.');
        }
        $key="pay:$parent:".$d['period'];
        if (payrollNet($d)<=0 || payrollNet($d)>999999999999) throw new InvalidArgumentException('Net pay must be positive and fit the ledger.');
        if ($state==='Paid') {
            if ($d['paid_on']>accountingToday()) throw new InvalidArgumentException('Payment date cannot be in the future.');
            $ref='salary:'.hash('sha256',$d['method'].':'.strtolower($d['payment']));
        } elseif (isset($d['payment']) || isset($d['paid_on']) || isset($d['method'])) {
            throw new InvalidArgumentException('Enter payment details only when marking an approved salary Paid.');
        }
    }
    if ($kind==='budgets') $key='budget:'.$d['year'].':'.hash('sha256',strtolower($d['category']));
    if (in_array($kind,['budgets','pay'],true)) {
        $last=$spec[1][2];
        $previous=$old['state']??'Draft';
        if ($previous===$last || ($state===$last && $previous!=='Approved')) throw new InvalidArgumentException('Check approval status. Final records are locked.');
        if ($state!=='Draft') {
            if (!$old || ($state==='Approved' && (int)$old['author_id']===$actor)) throw new InvalidArgumentException('Save a draft first. A different administrator must approve it.');
            $previousData=opsData($old);
            if ($kind==='pay') {
                foreach (['payment','method','paid_on'] as $field) $previousData[$field]=$d[$field];
            }
            if ($d!=$previousData) throw new InvalidArgumentException('Return changes to draft before approval.');
        }
    }
    if ($kind==='bank') {
        if ($state==='Matched') {
            if (opsMovement($db,$d)!==opsMoney($d['amount'])) throw new InvalidArgumentException('Select a posted movement with the exact signed amount.');
            $key='bank:'.$d['ledger'].':'.$d['event'];
        }
    }
    $db->beginTransaction();
    try {
        if ($kind==='pay') {
            $employee=hubQuery($db,"SELECT state,payload FROM tmth_ops_records WHERE kind='employees' AND id=? FOR UPDATE",[$parent])->fetch();
            if (!$employee || !payrollEligible($employee,$d['period'])) throw new InvalidArgumentException('Check employment dates, active status and monthly salary.');
        }
        if ($kind==='bank') {
            $ref='line:'.hash('sha256',strtolower($d['reference']));
        }
        if ($old) {
            $q=hubQuery($db,'UPDATE tmth_ops_records SET state=?,payload=?,unique_ref=?,line_ref=?,revision=revision+1,author_id=? WHERE id=? AND revision=?',
                [$state,json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$key,$ref??null,
                 $state==='Draft'?$actor:$old['author_id'],$id,(int)($post['revision']??0)]);
            if (!$q->rowCount()) throw new InvalidArgumentException('Record changed. Reload and try again.');
        } else {
            $id=opsInsert($db,$kind,$parent,$state,$d,$actor,$key);
            if (isset($ref)) hubQuery($db,'UPDATE tmth_ops_records SET line_ref=? WHERE id=?',[$ref,$id]);
        }
        if ($kind==='employees') {
            hubQuery($db,'UPDATE tmth_ops_records SET staff_user=? WHERE id=?',[$staff,$id]);
        }
        if ($kind==='pay' && $state==='Paid') {
            $ledger=payrollPost($db,$id,(int)$post['revision'],$actor,$d);
            $d['ledger']=$ledger;
            hubQuery($db,'UPDATE tmth_ops_records SET payload=? WHERE id=?',[json_encode($d,JSON_THROW_ON_ERROR),$id]);
            opsAudit($db,$actor,'pay',$id,'Posted salary','Ledger #'.$ledger);
        }
        if ($kind==='applications' && $state==='Hired') {
            $employee=opsInsert($db,'employees',$id,'Onboarding',[
                'name'=>$d['name'],'email'=>$d['email'],'phone'=>$d['phone'],'role'=>$job['title'],'team'=>$job['team'],
                'location'=>$job['location'],'contract'=>$job['contract'],'start'=>$d['start']
            ],$actor,'employee:'.hash('sha256',strtolower($d['email'])));
            opsAudit($db,$actor,'employees',$employee,'Created from accepted offer','Application #'.$id);
        }
        opsAudit($db,$actor,$kind,$id,($old?$old['state']:'Created').' → '.$state,$note??'');
        $db->commit();
        return $id;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($e instanceof PDOException && $e->getCode()==='23000') throw new InvalidArgumentException('Duplicate or conflicting record. Review existing entries.');
        throw $e;
    }
}

function opsEmployee(PDO $db,int $user): ?array
{
    $row=hubQuery($db,"SELECT r.*,u.email AS account_email FROM tmth_ops_records r
        JOIN users u ON u.id=r.staff_user WHERE r.kind='employees' AND r.state IN ('Active','Onboarding','On leave')
        AND u.id=? AND u.status='active' AND COALESCE(u.is_guest,0)=0",[$user])->fetch(PDO::FETCH_ASSOC);
    if (!$row || strcasecmp(opsData($row)['email'],trim((string)$row['account_email']))!==0) return null;
    return $row;
}
function opsRequestLeave(PDO $db,int $user,array $post): void
{
    $d=opsInput('leave',$post,false);
    $db->beginTransaction();
    try {
        $person=opsEmployee($db,$user);
        if (!$person || $d['start']<opsData($person)['start']) throw new InvalidArgumentException('Check your account and start date.');
        foreach (hubQuery($db,"SELECT payload FROM tmth_ops_records WHERE parent_id=? AND kind='leave' AND state IN ('Requested','Approved')",[$person['id']]) as $r) {
            $existing=opsData($r);
            if ($existing['start']<=$d['end'] && $existing['end']>=$d['start']) throw new InvalidArgumentException('There is already a request covering these dates.');
        }
        $id=opsInsert($db,'leave',$person['id'],'Requested',$d,$user,null);
        opsAudit($db,$user,'leave',$id,'Employee requested leave');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
