<?php

// 不要将敏感信息暴露给用户（错误只写入服务器的错误日志，不在页面显示）
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

try {
    // 安全响应头
    function security_headers(): void
    {
        header('X-Frame-Options: SAMEORIGIN'); // 禁止其它网站嵌入本站页面（点击劫持）
        header('X-Content-Type-Options: nosniff'); // 禁止浏览器猜测资源类型
        // 同源请求保留完整 Referer，跨源请求只发送域名
        // 注意：check() 依赖同源请求的 Referer，不能改为 no-referrer
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: frame-ancestors 'self'"); // 禁止其它网站嵌入本站页面
    }

    // 设置 cookie
    function start_session(): void
    {
        // 所有页面都在输出内容前调用 start_session，在这里统一设置安全响应头
        security_headers();

        session_name('UID');
        ini_set('session.use_strict_mode', 1); // 开启严格模式

        // 设置会话参数
        session_set_cookie_params([
            'lifetime' => 0, // 会话在浏览器关闭时失效
            'path' => '/', // 会话 cookie 的路径
            'domain' => htmlspecialchars($_SERVER['HTTP_HOST'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), // 会话 cookie 的域名
            'secure' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), // 仅通过 HTTPS 传输
            'httponly' => true, // 禁止 JavaScript 访问
            'samesite' => 'Strict', // 防止 CSRF 攻击，使用更严格的策略 Strict Lax
            // 'Partitioned' => true, // 指定分区
            ]);
            
        // 检查会话是否已经启动
        if (session_status() === PHP_SESSION_NONE) {
            session_start(); // 启动会话
        }
        
        // 初始化会话
        if (!isset($_SESSION['initialized'])) {
            session_regenerate_id(true); // 重新生成会话 ID，防止会话固定攻击
            $_SESSION['initialized'] = true; // 设置初始化标志
        }
    }

    // 校验来源地址（Origin 或 Referer）是否为本站：主机必须完全一致，端口必须一致
    // （双方都未填写端口，或填写的端口相同）；协议不比较，反向代理可能在前面终止 HTTPS
    function same_site(string $url): bool
    {
        $parts = parse_url($url);
        // 只接受 http、https 协议，且不允许携带用户信息（如 http://本站@evil.com）
        if ($parts === false || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        // 获取服务器的主机和端口（[IPv6] 的端口写在 ] 之后）
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $port = null;
        if (preg_match('/^(.+):(\d+)$/', $host, $matches) === 1) {
            $host = $matches[1];
            $port = (int)$matches[2];
        }
        if ($host === '') {
            return false;
        }

        if (strcasecmp($parts['host'], $host) !== 0) {
            return false;
        }
        // 端口必须一致：双方都未填写，或填写的端口相同
        $url_port = $parts['port'] ?? null;
        return $url_port === $port;
    }

    // 验证是否为已登录管理员的会话（Cookie 中的会话 ID 与数据库记录的一致）
    function session_valid(): bool
    {
        if (!isset($_COOKIE['UID']) || !is_string($_COOKIE['UID']) || $_COOKIE['UID'] !== session_id()) {
            return false;
        }
        $db = __DIR__ . '/db_dispose.php';
        (file_exists($db)) ? include_once $db : die('File does not exist');
        // Cookie查询
        $db_class = new Db();
        return $db_class->dbCookie();
    }

    // 检查是否已设置 SID cookie 并与当前会话 ID 匹配
    function check(): void
    {
        // 受保护页面不缓存
        header("Cache-Control: no-cache, no-store, must-revalidate"); // HTTP 1.1.
        header("Pragma: no-cache"); // HTTP 1.0.
        header("Expires: 0"); // Proxies.

        // 验证 Origin 或 Referer 头是否来自本站
        $valid_origin = false;
        if (isset($_SERVER['HTTP_ORIGIN'])) {
            $valid_origin = same_site($_SERVER['HTTP_ORIGIN']);
        } elseif (isset($_SERVER['HTTP_REFERER'])) {
            $valid_origin = same_site($_SERVER['HTTP_REFERER']);
        }

        if (!$valid_origin) {
            redirect('/login');
        }

        // 验证会话
        if (!session_valid()) {
            redirect('/login');
        }
    }

    // CSRF 校验（POST 请求必须携带与会话中一致的 token）
    function csrf_check(): void
    {
        if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            die('CSRF token validation failed');
        }
    }

    // 页面跳转
    function redirect(string $flie): void
    {
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = htmlspecialchars($_SERVER['HTTP_HOST'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = $protocol . $host . $flie; // 构建完整 URL
        header('Location: ' . $url);
        exit(); // 确保在重定向后停止脚本执行
    }

    // 等待跳转
    function wait(string $dir): string
    {
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = htmlspecialchars($_SERVER['HTTP_HOST'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = $protocol . $host . $dir; // 构建完整 URL
        return $url;
    }
    
    // 销毁 cookie
    function destroy(): void
    {
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }

        // 清除会话cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        // 清除 SID Cookie
        setcookie('UID', '', time() - 42000, '/');
        
        // 销毁会话
        session_unset();
        session_destroy();
    }
} catch (Exception $i) {
    log_error($i->getMessage(), 'session_id');
}