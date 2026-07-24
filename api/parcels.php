<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_login(true);
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $view = (string) ($_GET['view'] ?? 'home');
    $status = (string) ($_GET['status'] ?? 'all');
    if ($view === 'records') {
        $period = (string) ($_GET['period'] ?? 'this_month');
    $ranges = [
        'today' => [date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day'))],
        'yesterday' => [date('Y-m-d 00:00:00', strtotime('-1 day')), date('Y-m-d 00:00:00')],
        'this_month' => [date('Y-m-01 00:00:00'), date('Y-m-01 00:00:00', strtotime('first day of next month'))],
        'last_month' => [date('Y-m-01 00:00:00', strtotime('first day of last month')), date('Y-m-01 00:00:00')],
    ];
    if (!isset($ranges[$period]) && $period !== 'all') $period = 'this_month';
    $parcelFilter = in_array($status, ['pending','picked_up'], true) ? ' AND p.status=?' : '';
    $recordArgs = [$userId]; if ($parcelFilter !== '') $recordArgs[] = $status;
    $periodFilter = '';
    if ($period !== 'all') {
        $periodFilter = ' AND m.received_at>=? AND m.received_at<?';
        $recordArgs[] = $ranges[$period][0];
        $recordArgs[] = $ranges[$period][1];
    }
    $sql = "SELECT COALESCE(p.id,0) id,COALESCE(p.pickup_code,'') pickup_code,COALESCE(p.courier_name,'') courier_name,COALESCE(p.status,'source_only') status,COALESCE(p.needs_review,0) needs_review,m.received_at,p.picked_up_at,s.id station_id,COALESCE(s.name,'') station_name,m.id message_id,m.sender,m.raw_message,m.created_at server_received_at,m.ai_status,m.ai_error,m.ai_model FROM incoming_messages m LEFT JOIN parcels p ON p.message_id=m.id LEFT JOIN stations s ON s.id=p.station_id WHERE m.user_id=?{$parcelFilter}{$periodFilter} ORDER BY m.received_at DESC,m.id DESC,p.id DESC";
    $stmt=db()->prepare($sql);$stmt->execute($recordArgs);$items=$stmt->fetchAll();json_response(['code'=>0,'data'=>['items'=>$items,'count'=>count($items),'period'=>$period,'unparsed_count'=>0]]);
    }
    $where = ['p.user_id=?']; $args = [$userId];
    $where[] = "p.status='pending'";
    $sql = 'SELECT p.id,p.pickup_code,p.courier_name,p.status,p.needs_review,p.received_at,TIMESTAMPDIFF(HOUR,p.received_at,NOW()) age_hours,p.picked_up_at,s.id station_id,COALESCE(s.name,\'未命名驿站\') station_name,COALESCE(s.address,\'\') station_address,m.id message_id,m.sender,m.raw_message,m.created_at server_received_at,m.ai_status,m.ai_error,m.ai_model FROM parcels p JOIN incoming_messages m ON m.id=p.message_id LEFT JOIN stations s ON s.id=p.station_id WHERE ' . implode(' AND ', $where) . ' ORDER BY p.received_at DESC,p.id DESC';
    $stmt = db()->prepare($sql); $stmt->execute($args); $items = $stmt->fetchAll();
    json_response(['code' => 0, 'data' => ['items' => $items, 'unparsed_count' => 0]]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(['code' => 1, 'message' => '仅支持GET或POST'], 405);
require_csrf(); $data = request_json(); $action = (string) ($data['action'] ?? ''); $id = (int) ($data['id'] ?? 0);
if (!in_array($action, ['mark_picked','undo_picked'], true) || $id < 1) json_response(['code' => 1, 'message' => '参数错误'], 422);
if ($action === 'mark_picked') {
    $stmt = db()->prepare("UPDATE parcels SET status='picked_up',picked_up_at=NOW() WHERE id=? AND user_id=? AND status='pending'");
    $stmt->execute([$id,$userId]); $message='已取件';
} else {
    $stmt = db()->prepare("UPDATE parcels SET status='pending',picked_up_at=NULL WHERE id=? AND user_id=? AND status='picked_up'");
    $stmt->execute([$id,$userId]); $message='已恢复待取';
}
if ($stmt->rowCount() !== 1) json_response(['code' => 1, 'message' => '记录不存在或状态已变化'], 404);
json_response(['code' => 0, 'message' => $message]);
