<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$deploy=is_file($root.'/deploy.sh')?(file_get_contents($root.'/deploy.sh')?:''):'';
$template=file_get_contents($root.'/config.example.php')?:'';
$nginx=is_file($root.'/deploy/nginx-security.conf')?(file_get_contents($root.'/deploy/nginx-security.conf')?:''):'';
$readme=is_file($root.'/DEPLOY-BAOTA.md')?(file_get_contents($root.'/DEPLOY-BAOTA.md')?:''):'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($deploy,'取件助手宝塔部署脚本'),'deployment script has clear identity');
ck(str_contains($deploy,'--check'),'deployment script supports non-destructive check mode');
ck(str_contains($deploy,'includes/config.php'),'deployment validates configured application file');
ck(str_contains($deploy,'database/install.sql'),'deployment imports complete fresh schema');
ck(str_contains($deploy,'CREATE DATABASE/USE'),'deployment strips privileged schema selectors for Baota database');
ck(str_contains($deploy,'migrate_*.sql'),'deployment applies upgrades for existing databases');
ck(str_contains($deploy,'vendor/autoload.php'),'deployment checks Composer runtime');
ck(str_contains($deploy,'/etc/cron.d/express-pickup-notifications'),'deployment installs scheduled notifications');
ck(str_contains($deploy,'send_daily_notifications.php'),'cron invokes the production notification worker');
ck(str_contains($deploy,'flock'),'cron prevents overlapping runs');
ck(str_contains($deploy,'notification_preferences'),'deployment verifies schema business table');
ck(str_contains($deploy,'CREATE DATABASE/USE'),'deployment strips privileged schema selectors for Baota database');
ck(str_contains($deploy,'--no-tablespaces')&&str_contains($deploy,'已有数据库自动备份失败'),'existing database backup works with restricted Baota users and fails safely');
ck(str_contains($template,"const DB_HOST = '127.0.0.1'")&&str_contains($template,'APP_BASE_URL'),'config template is ready for Baota database values');
ck(str_contains($nginx,'location ^~ /includes/')&&str_contains($nginx,'location ^~ /database/')&&str_contains($nginx,'location ^~ /deploy/'),'Nginx snippet blocks sensitive directories');
ck(str_contains($readme,'宝塔')&&str_contains($readme,'bash deploy.sh'),'Baota instructions explain the actual flow');
ck(str_contains($readme,'PHP 8.3')&&str_contains($readme,'MySQL 8.0'),'requirements are documented');
$builder=is_file($root.'/deploy/build-package.sh')?(file_get_contents($root.'/deploy/build-package.sh')?:''):'';
ck(str_contains($builder,'rm -f "$STAGE/$NAME/includes/config.php"'),'package excludes production config');
ck(str_contains($builder,"-name '*.bak*'")&&str_contains($builder,"-name '.initial_credentials'"),'package excludes backups and generated credentials');
ck(!str_contains($builder,'backups tests'),'package allowlist does not include project backups or tests');
