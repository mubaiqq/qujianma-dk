<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/version.php';
require_admin();
$id=(int)($_GET['id']??0);if($id<1){http_response_code(404);exit('用户不存在');}
$pdo=db();
$sql="SELECT u.id,u.username,u.created_at,u.updated_at,
 (SELECT COUNT(*) total_parcels FROM parcels WHERE user_id=u.id) total_parcels,
 (SELECT COUNT(*) FROM parcels WHERE user_id=u.id AND status='pending') pending_parcels,
 (SELECT COUNT(*) FROM parcels WHERE user_id=u.id AND status='picked_up') picked_parcels,
 (SELECT COUNT(*) total_stations FROM stations WHERE user_id=u.id) total_stations,
 (SELECT COUNT(*) FROM incoming_messages WHERE user_id=u.id) total_messages,
 (SELECT COUNT(*) FROM incoming_messages WHERE user_id=u.id AND ai_status='failed') failed_messages,
 (SELECT COUNT(*) FROM ai_providers WHERE user_id=u.id) ai_count,
 (SELECT COUNT(*) active_ai_count FROM ai_providers WHERE user_id=u.id AND is_active=1) active_ai_count,
 (SELECT COUNT(*) FROM api_tokens WHERE user_id=u.id AND revoked_at IS NULL) active_api_tokens,
 (SELECT COUNT(*) FROM push_subscriptions WHERE user_id=u.id) push_devices,
 (SELECT MAX(last_used_at) FROM login_tokens WHERE user_id=u.id) last_seen_at
 FROM users u WHERE u.id=?";
$q=$pdo->prepare($sql);$q->execute([$id]);$user=$q->fetch();if(!$user){http_response_code(404);exit('用户不存在');}
$q=$pdo->prepare('SELECT display_name,model_name,is_active,last_test_status,last_test_message,last_tested_at FROM ai_providers WHERE user_id=? ORDER BY is_active DESC,id DESC');$q->execute([$id]);$providers=$q->fetchAll();
function detail_time(?string $value):string{return $value?date('Y-m-d H:i',strtotime($value)):'暂无记录';}
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#f2f5f9"><title><?=e($user['username'])?> · 用户详情</title><link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css?v=6.7.2"><link rel="stylesheet" href="/admin/admin.css?v=<?=e(APP_ASSET_VERSION)?>"></head><body><main class="admin-shell detail-shell"><header class="detail-header"><a href="/admin/"><i class="fa-solid fa-chevron-left"></i></a><div><span>用户详情</span><h1><?=e($user['username'])?></h1><p>ID <?=(int)$user['id']?><?php if((int)$user['id']===1):?> · 管理员<?php endif;?></p></div></header><section class="detail-summary"><div class="detail-avatar"><?=e(mb_substr($user['username'],0,1,'UTF-8'))?></div><div><strong><?=e($user['username'])?></strong><span>注册：<?=e(detail_time($user['created_at']))?></span><span>最近活动：<?=e(detail_time($user['last_seen_at']))?></span></div></section><section class="detail-grid"><article><i class="fa-solid fa-key"></i><strong><?=(int)$user['total_parcels']?></strong><span>全部取件码</span></article><article class="pending"><i class="fa-solid fa-box"></i><strong><?=(int)$user['pending_parcels']?></strong><span>当前未取件</span></article><article><i class="fa-solid fa-circle-check"></i><strong><?=(int)$user['picked_parcels']?></strong><span>已取件</span></article><article><i class="fa-solid fa-shop"></i><strong><?=(int)$user['total_stations']?></strong><span>驿站数量</span></article><article><i class="fa-regular fa-message"></i><strong><?=(int)$user['total_messages']?></strong><span>识别记录</span></article><article class="<?=((int)$user['failed_messages']>0)?'warn':''?>"><i class="fa-solid fa-triangle-exclamation"></i><strong><?=(int)$user['failed_messages']?></strong><span>识别失败</span></article></section><section class="detail-panel"><div class="panel-title"><div><h2>连接状态</h2><p>只展示配置状态，不显示任何密钥</p></div></div><div class="status-rows"><div><span><i class="fa-solid fa-link"></i>有效 API 连接</span><strong><?=(int)$user['active_api_tokens']?> 个</strong></div><div><span><i class="fa-regular fa-bell"></i>通知设备</span><strong><?=(int)$user['push_devices']?> 台</strong></div><div><span><i class="fa-solid fa-wand-magic-sparkles"></i>大模型</span><strong class="<?=((int)$user['active_ai_count']>0)?'green':'gray'?>"><?=((int)$user['active_ai_count']>0)?'已启用':'未启用'?></strong></div></div></section><section class="detail-panel"><div class="panel-title"><div><h2>大模型配置</h2><p>共 <?=(int)$user['ai_count']?> 个配置</p></div></div><?php if(!$providers):?><div class="admin-empty"><i class="fa-solid fa-robot"></i><span>该用户尚未配置大模型</span></div><?php else:?><div class="provider-summary-list"><?php foreach($providers as $p):?><article><i class="fa-solid fa-robot"></i><div><strong><?=e($p['display_name'])?></strong><span><?=e($p['model_name'])?></span><small>最近测试：<?=e(detail_time($p['last_tested_at']))?><?php if($p['last_test_message']):?> · <?=e($p['last_test_message'])?><?php endif;?></small></div><em class="<?=((int)$p['is_active']===1)?'active':''?>"><?=((int)$p['is_active']===1)?'使用中':'未启用'?></em></article><?php endforeach;?></div><?php endif;?></section></main></body></html>
