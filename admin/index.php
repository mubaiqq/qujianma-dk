<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/version.php';
require_admin();
$pdo=db();
$totalUsers=(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$sql="SELECT u.id,u.username,u.created_at,
 (SELECT COUNT(*) FROM parcels WHERE user_id=u.id) parcel_count,
 (SELECT COUNT(*) FROM parcels WHERE user_id=u.id AND status='pending') pending_count,
 (SELECT COUNT(*) FROM parcels WHERE user_id=u.id AND status='picked_up') picked_count,
 (SELECT COUNT(*) FROM stations WHERE user_id=u.id) station_count,
 (SELECT COUNT(*) FROM incoming_messages WHERE user_id=u.id) message_count,
 (SELECT COUNT(*) FROM ai_providers WHERE user_id=u.id) ai_count,
 (SELECT COUNT(*) FROM ai_providers WHERE user_id=u.id AND is_active=1) active_ai_count,
 (SELECT MAX(last_used_at) FROM login_tokens WHERE user_id=u.id) last_seen_at
 FROM users u ORDER BY u.id=1 DESC,u.created_at DESC,u.id DESC";
$users=$pdo->query($sql)->fetchAll();
function admin_time(?string $value):string{return $value?date('Y-m-d H:i',strtotime($value)):'暂无记录';}
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#f2f5f9"><title>用户管理 · 取件助手</title><link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css?v=6.7.2"><link rel="stylesheet" href="/admin/admin.css?v=<?=e(APP_ASSET_VERSION)?>"></head><body><main class="admin-shell"><header class="admin-header"><div><span>取件助手后台</span><h1>用户管理</h1><p>管理员绑定用户 ID 1，仅查看账号使用概况。</p></div><a href="/"><i class="fa-solid fa-arrow-up-right-from-square"></i>返回主程序</a></header><section class="admin-overview"><article><i class="fa-solid fa-users"></i><div><strong><?=$totalUsers?></strong><span>当前用户</span></div></article><article><i class="fa-solid fa-box"></i><div><strong><?=array_sum(array_map(fn($u)=>(int)$u['pending_count'],$users))?></strong><span>全站未取件</span></div></article><article><i class="fa-solid fa-wand-magic-sparkles"></i><div><strong><?=count(array_filter($users,fn($u)=>(int)$u['active_ai_count']>0))?></strong><span>已启用大模型</span></div></article></section><section class="admin-section-head"><div><h2>全部用户</h2><p>点击用户查看详细统计和 AI 配置状态</p></div><span><?=$totalUsers?> 人</span></section><section class="admin-user-list"><?php foreach($users as $u):?><a class="admin-user-card" href="/admin/user.php?id=<?=(int)$u['id']?>"><span class="admin-avatar"><?=e(mb_substr($u['username'],0,1,'UTF-8'))?></span><div class="admin-user-main"><div class="admin-user-title"><strong><?=e($u['username'])?></strong><?php if((int)$u['id']===1):?><em>管理员</em><?php endif;?></div><p>ID <?=(int)$u['id']?> · 注册于 <?=e(admin_time($u['created_at']))?></p><div class="admin-user-stats"><span><b><?=(int)$u['parcel_count']?></b> 取件码</span><span><b><?=(int)$u['pending_count']?></b> 未取</span><span><b><?=(int)$u['station_count']?></b> 驿站</span><span class="<?=((int)$u['active_ai_count']>0)?'ok':'muted'?>"><i class="fa-solid fa-circle"></i><?=((int)$u['active_ai_count']>0)?'AI 已启用':'AI 未配置'?></span></div></div><i class="fa-solid fa-chevron-right admin-chevron"></i></a><?php endforeach;?></section></main></body></html>
