<?php
// Existing role sources are deliberately retained; no duplicate privileged grants.
function tmthRoleLabels(): array
{
    return ['admin'=>'Administrator','chairman'=>'Chairman','board'=>'Board Member',
        'hr'=>'HR Manager','accountant'=>'Accountant','employee'=>'Employee',
        'volunteer'=>'Volunteer','donor'=>'Donor','gp'=>'Doctor','training'=>'Trainer',
        'applicant_stories'=>'Applicant story staff'];
}

function tmthRoleQuery(PDO $db, string $sql, array $params=[]): PDOStatement
{
    $q=$db->prepare($sql);
    $q->execute($params);
    return $q;
}

function tmthRoleOptional(PDO $db, string $sql, array $params=[]): array
{
    try { return tmthRoleQuery($db,$sql,$params)->fetchAll(PDO::FETCH_ASSOC); }
    catch (PDOException $e) {
        if ($e->getCode()==='42S02' || ($e->getCode()==='HY000' && str_contains($e->getMessage(),'no such table'))) return [];
        throw $e;
    }
}

// Live role lookup; no cached grants in the session. Existing assignments are
// read in place, including for accounts created before the migration.
function tmthAssignedRoles(PDO $db, int $id): array
{
    $u=tmthRoleQuery($db,'SELECT id,role,status,is_guest,email FROM users WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
    if (!$u || $u['status']!=='active' || !empty($u['is_guest'])) return [];
    $roles=['donor'];
    if ($u['role']==='admin') $roles[]='admin';
    foreach (['accountant'=>'tmth_accountants','hr'=>'tmth_ops_hr','applicant_stories'=>'tmth_applicant_story_staff'] as $role=>$table) {
        if (tmthRoleOptional($db,"SELECT user_id FROM $table WHERE user_id=?",[$id])) $roles[]=$role;
    }
    foreach (tmthRoleOptional($db,'SELECT program FROM tmth_program_staff WHERE user_id=?',[$id]) as $r) {
        if (in_array($r['program'],['gp','training'],true)) $roles[]=$r['program'];
    }
    foreach (tmthRoleOptional($db,"SELECT payload FROM tmth_ops_records WHERE staff_user=? AND kind='employees' AND state IN ('Active','Onboarding','On leave')",[$id]) as $r) {
        $data=json_decode($r['payload'],true);
        if (!empty($u['email']) && strcasecmp((string)($data['email']??''),trim($u['email']))===0) $roles[]='employee';
    }
    foreach (tmthRoleQuery($db,'SELECT role_key,enabled FROM tmth_role_overrides WHERE user_id=?',[$id]) as $r) {
        $role=$r['role_key'];
        if (in_array($role,['chairman','board','volunteer'],true) && (int)$r['enabled']===1) $roles[]=$role;
        if (in_array($role,['employee','donor'],true) && !(int)$r['enabled']) $roles=array_diff($roles,[$role]);
    }
    return array_values(array_intersect(array_keys(tmthRoleLabels()),$roles));
}

function tmthSessionRoles(PDO $db): array
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['password_authenticated']) || !empty($_SESSION['guest_user'])) return [];
    $roles=tmthAssignedRoles($db,(int)$_SESSION['user_id']);
    // An already logged-in user newly promoted to admin must authenticate
    // again, so the existing MFA check cannot be bypassed.
    if (in_array('admin',$roles,true)) {
        $grant=tmthAdminGrant($db,(int)$_SESSION['user_id']);
        if (($_SESSION['user_role']??'')!=='admin' || !hash_equals($grant,(string)($_SESSION['tmth_admin_grant']??''))) {
            $roles=array_values(array_diff($roles,['admin']));
        }
    }
    return $roles;
}

function tmthDefaultRole(array $roles): ?string
{
    foreach (['admin','gp','accountant','training','applicant_stories','hr','employee','chairman','board','volunteer','donor'] as $role) {
        if (in_array($role,$roles,true)) return $role;
    }
    return null;
}

function tmthActiveRole(PDO $db): ?string
{
    $roles=tmthSessionRoles($db);
    if (!array_key_exists('tmth_active_role',$_SESSION)) {
        $_SESSION['tmth_active_role']=tmthDefaultRole($roles);
    }
    $role=$_SESSION['tmth_active_role'];
    // Revocation does not silently elevate the user into a different role.
    if (!in_array($role,$roles,true)) {
        $_SESSION['tmth_active_role']=null;
        return null;
    }
    return $role;
}

function tmthRoleIs(PDO $db, string $role): bool
{
    return tmthActiveRole($db)===$role;
}

function tmthRoleDestination(?string $role): string
{
    return ['admin'=>'admin/index.php','hr'=>'admin/operations.php','accountant'=>'admin/accounting.php',
        'employee'=>'employee.php','donor'=>'dashboard.php','gp'=>'admin/gp_dashboard.php',
        'training'=>'admin/program_requests.php','applicant_stories'=>'new_applicant_stories.php',
        'chairman'=>'role_dashboard.php','board'=>'role_dashboard.php','volunteer'=>'role_dashboard.php'][$role]??'roles.php';
}

function tmthAdminGrant(PDO $db,int $id): string
{
    return (string)tmthRoleQuery($db,"SELECT assignment FROM tmth_role_overrides WHERE user_id=? AND role_key='admin'",[$id])->fetchColumn();
}

// Initialize the role only after password and optional MFA verification.
function tmthRoleLogin(PDO $db,array $user): void
{
    unset($_SESSION['tmth_active_role'],$_SESSION['tmth_role_token'],$_SESSION['tmth_admin_grant']);
    if ($user['role']==='admin' && empty($_SESSION['guest_user'])) {
        $_SESSION['tmth_admin_grant']=tmthAdminGrant($db,(int)$user['id']);
    }
    tmthRoleAuditBestEffort($db,(int)$user['id'],tmthActiveRole($db)??'none','login');
}

function tmthRoleAudit(PDO $db, int $actor, string $role, string $event, ?int $target=null, string $detail=''): void
{
    tmthRoleQuery($db,'INSERT INTO tmth_role_audit(actor_id,active_role,event_name,target_id,detail) VALUES(?,?,?,?,?)',
        [$actor,$role,$event,$target,substr($detail,0,500)]);
}

function tmthRoleAuditBestEffort(PDO $db, int $actor, string $role, string $event, ?int $target=null, string $detail=''): void
{
    try { tmthRoleAudit($db,$actor,$role,$event,$target,$detail); }
    catch (Throwable $e) { error_log('TMTH role audit unavailable'); }
}

function tmthRoleToken(): string
{
    return $_SESSION['tmth_role_token']??=bin2hex(random_bytes(32));
}

function tmthRoleSwitch(PDO $db,string $role,string $token): void
{
    if (!hash_equals(tmthRoleToken(),$token) || !in_array($role,tmthSessionRoles($db),true)) {
        throw new InvalidArgumentException('Role unavailable or session expired.');
    }
    $previous=tmthActiveRole($db)??'none';
    tmthRoleAudit($db,(int)$_SESSION['user_id'],$previous,'role_switch',null,$role);
    if (session_status()===PHP_SESSION_ACTIVE) session_regenerate_id(true);
    $_SESSION['tmth_active_role']=$role;
    unset($_SESSION['tmth_role_token']);
}

// Record authenticated activity without request bodies, URLs containing query
// parameters, credentials or clinical/financial payloads.
function tmthAuditRequest(PDO $db): void
{
    if (empty($_SESSION['user_id'])) return;
    $account=tmthRoleQuery($db,'SELECT status FROM users WHERE id=?',[(int)$_SESSION['user_id']])->fetchColumn();
    if ($account!=='active') {
        $_SESSION=[];
        session_regenerate_id(true);
        return;
    }
    if (empty($_SESSION['password_authenticated']) || !empty($_SESSION['guest_user'])) return;
    $actor=(int)$_SESSION['user_id'];
    $role=tmthActiveRole($db)??'none';
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    $path=basename((string)($_SERVER['SCRIPT_NAME']??''));
    $area=basename(dirname((string)($_SERVER['SCRIPT_NAME']??'')))==='admin'?'admin/':'';
    register_shutdown_function(static function() use($db,$actor,$role,$method,$path,$area) {
        tmthRoleAuditBestEffort($db,$actor,$role,'request',null,$method.' '.$area.$path.' '.(http_response_code()?:200));
    });
}

function tmthLockAdmins(PDO $db): void
{
    // SQLite test transactions serialize writes; production uses InnoDB row locks.
    $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'':' FOR UPDATE';
    tmthRoleQuery($db,"SELECT id FROM users WHERE role='admin' ORDER BY id".$lock)->fetchAll();
    if (!tmthRoleIs($db,'admin')) throw new InvalidArgumentException('Administrator access required.');
}

function tmthRoleOverride(PDO $db,int $target,string $role,bool $grant,string $assignment,int $actor): void
{
    // Target account is locked by the caller. Replace only the selected role.
    tmthRoleQuery($db,'DELETE FROM tmth_role_overrides WHERE user_id=? AND role_key=?',[$target,$role]);
    tmthRoleQuery($db,'INSERT INTO tmth_role_overrides(user_id,role_key,enabled,assignment,updated_by) VALUES(?,?,?,?,?)',
        [$target,$role,(int)$grant,$assignment,$actor]);
}

function tmthRoleManage(PDO $db,int $target,string $role,bool $grant,string $assignment=''): void
{
    $actor=(int)($_SESSION['user_id']??0);
    if (!tmthRoleIs($db,'admin') || !isset(tmthRoleLabels()[$role])) throw new InvalidArgumentException('Administrator access required.');
    if ($target===$actor && $role==='admin' && !$grant) throw new InvalidArgumentException('You cannot revoke your own administrator role.');
    if (strlen($assignment)>500) throw new InvalidArgumentException('Assignment must be at most 500 bytes.');
    $db->beginTransaction();
    try {
        // Serialize role administration and recheck actor after locking.
        tmthLockAdmins($db);
        $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'':' FOR UPDATE';
        $u=tmthRoleQuery($db,'SELECT * FROM users WHERE id=?'.$lock,[$target])->fetch(PDO::FETCH_ASSOC);
        if (!$u) throw new InvalidArgumentException('Account not found.');
        if ($grant && ($u['status']!=='active' || !empty($u['is_guest']) || empty($u['email']) || password_verify('123456',$u['password']))) {
            throw new InvalidArgumentException('Use an active registered account with an email and personal password.');
        }
        // The legacy GP/training identity and password-recovery flows are limited
        // to regular accounts. Do not convert those accounts into administrators.
        if ($grant && (($role==='admin' && tmthRoleOptional($db,'SELECT program FROM tmth_program_staff WHERE user_id=?',[$target])) ||
                (in_array($role,['gp','training'],true) && $u['role']==='admin'))) {
            throw new InvalidArgumentException('Administrator and legacy Doctor/Trainer roles require separate accounts; other roles can be combined.');
        }
        if ($role==='admin') {
            $newRole=$grant?'admin':'user';
            if ($u['role']!==$newRole) {
                tmthRoleOverride($db,$target,'admin',$grant,bin2hex(random_bytes(24)),$actor);
                tmthRoleQuery($db,'UPDATE users SET role=? WHERE id=?',[$newRole,$target]);
            }
        } elseif (in_array($role,['accountant','hr','applicant_stories'],true)) {
            $table=['accountant'=>'tmth_accountants','hr'=>'tmth_ops_hr','applicant_stories'=>'tmth_applicant_story_staff'][$role];
            if ($grant) {
                if (!tmthRoleQuery($db,"SELECT user_id FROM $table WHERE user_id=?",[$target])->fetchColumn()) {
                    if ($role==='applicant_stories') tmthRoleQuery($db,"INSERT INTO $table(user_id,granted_by) VALUES(?,?)",[$target,$actor]);
                    else tmthRoleQuery($db,"INSERT INTO $table(user_id) VALUES(?)",[$target]);
                }
            } else tmthRoleQuery($db,"DELETE FROM $table WHERE user_id=?",[$target]);
        } elseif (in_array($role,['gp','training'],true)) {
            if ($grant) {
                $existing=tmthRoleOptional($db,'SELECT program FROM tmth_program_staff WHERE user_id=?',[$target]);
                if ($existing && $existing[0]['program']!==$role) throw new InvalidArgumentException('Revoke the current programme role before assigning another (legacy programme restriction).');
                if (!$existing) tmthRoleQuery($db,'INSERT INTO tmth_program_staff(user_id,program) VALUES(?,?)',[$target,$role]);
            } else tmthRoleQuery($db,'DELETE FROM tmth_program_staff WHERE user_id=? AND program=?',[$target,$role]);
        } else {
            tmthRoleOverride($db,$target,$role,$grant,$grant && $role==='volunteer'?$assignment:'',$actor);
            if ($grant && $role==='employee' && !in_array('employee',tmthAssignedRoles($db,$target),true)) {
                throw new InvalidArgumentException('HR must verify and link an active employee record first.');
            }
        }
        tmthRoleAudit($db,$actor,'admin',$grant?'role_granted':'role_revoked',$target,$role);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
