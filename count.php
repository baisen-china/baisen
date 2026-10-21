<?php
/**
 * 访客计数器（服务端文件计数）
 * -----------------------------------------------------------
 * 工作原理（与 index.html 放在同一目录）：
 *   页面每次打开/刷新 -> 请求 count.php
 *   -> 读取同目录 count.txt 的计数值
 *   -> 计数值 +1
 *   -> 写回 count.txt
 *   -> 以 JSON 返回最新计数值
 *
 * 特性：
 *   - flock 文件锁：多人同时刷新不会漏计（读-改-写全程加锁）
 *   - count.txt 不存在或内容异常时，从 $base 基数开始
 *   - 无任何缓存头，保证每次刷新都真正累加
 *   - 返回 JSON：{"ok":true,"count":90001}
 *
 * 注意：count.txt 需要 PHP 进程有写权限
 *   （Linux 主机如写入失败，可执行 chmod 666 count.txt）
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$base = 90000;                       // 计数基数
$file = __DIR__ . '/count.txt';      // 计数文件（与本脚本同目录）

$fp = @fopen($file, 'c+');           // c+：文件不存在则创建，不清空
if ($fp === false) {
    echo json_encode(['ok' => false, 'error' => 'cannot open count.txt']);
    exit;
}

if (flock($fp, LOCK_EX)) {           // 拿独占锁，开始读-改-写
    fseek($fp, 0);
    $raw   = stream_get_contents($fp);
    $count = is_numeric(trim($raw)) ? (int) trim($raw) : 0;
    if ($count < $base) {            // 文件为空/异常/被改小 -> 回到基数
        $count = $base;
    }
    $count++;

    ftruncate($fp, 0);               // 清空后写入新值
    fseek($fp, 0);
    fwrite($fp, (string) $count);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    echo json_encode(['ok' => true, 'count' => $count]);
} else {
    // 加锁失败（极少数情况）：不累加，只返回当前值，避免重复计数
    fclose($fp);
    $count = (int) trim(@file_get_contents($file));
    echo json_encode(['ok' => true, 'count' => max($count, $base)]);
}
