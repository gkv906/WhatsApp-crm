<?php
// routes/bot_flows.php
$u = auth_user();

if ($method === 'GET' && !$id) {
    $rows = db()->query('SELECT * FROM bot_flows ORDER BY priority ASC, created_at DESC')->fetchAll();
    foreach ($rows as &$r) $r['response'] = json_decode($r['response'] ?? '{}', true);
    json_ok($rows);
}
if ($method === 'POST') {
    $b = body(); if (empty($b['name'])) json_err('name required');
    $bid = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO bot_flows (id, name, trigger_type, trigger_value, response, enabled, priority, created_by) VALUES (?,?,?,?,?,?,?,?)')
       ->execute([$bid, $b['name'], $b['trigger_type']??'keyword', $b['trigger_value']??null, json_encode($b['response']??['type'=>'text','body'=>'']), isset($b['enabled'])?(int)$b['enabled']:1, $b['priority']??100, $u['sub']]);
    $stmt = db()->prepare('SELECT * FROM bot_flows WHERE id=?'); $stmt->execute([$bid]);
    $r = $stmt->fetch(); $r['response'] = json_decode($r['response'],true); json_ok($r, 201);
}
if (($method==='PUT'||$method==='PATCH') && $id) {
    $b = body();
    $f=[]; $v=[];
    foreach(['name','trigger_type','trigger_value','enabled','priority'] as $k) { if(isset($b[$k])){$f[]="$k=?";$v[]=$b[$k];} }
    if(isset($b['response'])){$f[]='response=?';$v[]=json_encode($b['response']);}
    if($f){$v[]=$id;db()->prepare('UPDATE bot_flows SET '.implode(',',$f).',updated_at=NOW() WHERE id=?')->execute($v);}
    $stmt=db()->prepare('SELECT * FROM bot_flows WHERE id=?');$stmt->execute([$id]);$r=$stmt->fetch();$r['response']=json_decode($r['response'],true);json_ok($r);
}
if($method==='DELETE'&&$id){db()->prepare('DELETE FROM bot_flows WHERE id=?')->execute([$id]);json_ok(['deleted'=>true]);}

json_err('Not found', 404);
