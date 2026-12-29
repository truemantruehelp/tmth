<?php
function opsAudit(PDO $db, ?int $actor, string $kind, ?int $id, string $event, string $detail=''): void
{
    $db->prepare('INSERT INTO tmth_ops_events(actor_id,kind,record_id,event_name,detail) VALUES(?,?,?,?,?)')
        ->execute([$actor,$kind,$id,$event,$detail]);
}

// RFC 6238, standard SHA-1, 30 seconds, six digits.
function opsCode(string $key, int $tick): string
{
    $mac=hash_hmac('sha1',pack('J',$tick),$key,true);
    $offset=ord($mac[19])&15;
    $num=unpack('N',substr($mac,$offset,4))[1]&0x7fffffff;
    return sprintf('%06d',$num%1000000);
}
function opsBase32(string $key): string
{
    $bits='';
    foreach (str_split($key) as $c) $bits.=sprintf('%08b',ord($c));
    $out='';
    foreach (str_split($bits,5) as $part) $out.='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec(str_pad($part,5,'0'))];
    return $out;
}
function opsKey(): string
{
    $key = trim((string)getenv('TMTH_MFA_KEY'));
    if (!$key) $key=trim((string)@file_get_contents(dirname(__DIR__,2).'/tmth-mfa.key'));
    if (!function_exists('sodium_crypto_secretbox') || !preg_match('/^[a-f0-9]{64}$/D',$key)) {
        throw new RuntimeException('Authenticator key unavailable.');
    }
    return hex2bin($key);
}
function opsEnroll(PDO $db,int $actor,string $secret,string $code): void
{
    $tick=intdiv(time(),30);
    if (!hash_equals(opsCode($secret,$tick),$code)) throw new InvalidArgumentException('Check your authenticator code and clock.');
    $nonce=random_bytes(24);
    $box=base64_encode($nonce.sodium_crypto_secretbox($actor.':'.$secret,$nonce,opsKey()));
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO tmth_ops_mfa(user_id,secret_box,last_tick) VALUES(?,?,?)')->execute([$actor,$box,$tick]);
        opsAudit($db,$actor,'security',null,'Authenticator enabled');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
function opsLoginCheck(PDO $db,array $user,string $code): bool
{
    if ($user['role']!=='admin') return true;
    $actor=(int)$user['id'];
    try {
        $q=$db->prepare('SELECT * FROM tmth_ops_mfa WHERE user_id=?');
        $q->execute([$actor]);
        $mfa=$q->fetch(PDO::FETCH_ASSOC);
        if ($mfa) {
            if ((int)$mfa['retry_at']>time()) return false;
            $box=base64_decode($mfa['secret_box'],true);
            $raw=sodium_crypto_secretbox_open(substr($box,24),substr($box,0,24),opsKey());
            if (!$raw || strpos($raw,$actor.':')!==0) return false;
            $secret=substr($raw,strlen($actor.':'));
            $tick=intdiv(time(),30);
            $valid=false;
            foreach ([$tick,$tick-1,$tick+1] as $n) {
                if (hash_equals(opsCode($secret,$n),$code)) {
                    $update=$db->prepare('UPDATE tmth_ops_mfa SET last_tick=?,failures=0,retry_at=0 WHERE user_id=? AND last_tick<? AND retry_at<=?');
                    $update->execute([$n,$actor,$n,time()]);
                    $valid=$update->rowCount()===1;
                    break;
                }
            }
            if (!$valid) {
                $db->prepare('UPDATE tmth_ops_mfa SET retry_at=CASE WHEN failures>=4 THEN ? ELSE retry_at END,
                    failures=CASE WHEN failures>=4 THEN 0 ELSE failures+1 END WHERE user_id=?')->execute([time()+300,$actor]);
                opsAudit($db,$actor,'security',null,'Authenticator challenge failed');
                return false;
            }
        }
        opsAudit($db,$actor,'security',null,'Admin login verified');
        return true;
    } catch (Throwable $e) {
        error_log('TMTH admin verification failed. Check Operations migration and MFA key.');
        return false;
    }
}
