<?php
declare(strict_types=1);
/**
 * 宝塔部署配置模板
 * 1. 复制到 includes/config.php
 * 2. 填写宝塔中已创建的数据库和网站地址
 * 3. APP_KEY/VAPID 可保留 AUTO_GENERATE，deploy.sh 首次运行时自动生成
 */
const DB_HOST = '127.0.0.1';
const DB_NAME = '请修改为宝塔数据库名';
const DB_USER = '请修改为宝塔数据库用户';
const DB_PASS = '请修改为宝塔数据库密码';
const APP_KEY_HEX = 'AUTO_GENERATE';
const APP_BASE_URL = 'https://your-domain.com';
const COOKIE_NAME = 'pickup_login';
const VAPID_PUBLIC_KEY = 'AUTO_GENERATE';
const VAPID_PRIVATE_KEY = 'AUTO_GENERATE';
const VAPID_SUBJECT = APP_BASE_URL;
