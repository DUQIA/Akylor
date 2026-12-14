<?php

$file = dirname(__DIR__) . '/language.php';
$db_file = dirname(dirname(__DIR__)) . '/db_dispose.php';
$log_file = dirname(dirname(__DIR__)) . '/log.php';
$id_file = dirname(dirname(__DIR__)) . '/session_id.php';

if (file_exists($file) && file_exists($db_file) && file_exists($log_file) && file_exists($id_file)) {
    require $file; // 仅在文件存在的情况下包含
    require $db_file;
    require $log_file;
    require_once $id_file;
} else {
    die('File does not exist');
}
$language = LANGUAGE;
$translations = TRANSLATIONS;

// 启动会话
start_session();

// CSRF 保护
$csrf_token = !isset($_SESSION['csrf_token']) ? bin2hex(random_bytes(32)) : $_SESSION['csrf_token']; // 生成 CSRF token
$_SESSION['csrf_token'] = $csrf_token; // 存储 token

// 检查会话
check();

try {
    // 检查、修改 密码
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check(); // CSRF 保护
        $old_pass = (string)filter_input(INPUT_POST, 'old_pass', FILTER_DEFAULT); // 密码不做任何处理
        $new_pass = (string)filter_input(INPUT_POST, 'new_pass', FILTER_DEFAULT);
        $db_class = new Db();
        $pass = $db_class->dbPass($old_pass, $new_pass);
        $pass === FALSE ?: destroy();
    }
}
catch (Exception $e) {
    log_error($e->getMessage(), 'admin-pass');
}
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($language, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($translations['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></title>
    <link rel="icon" type="image/ico" href="../../Akylor.ico">
    <link rel="stylesheet" type="text/css" href="../css/style.css">
    <link rel="stylesheet" type="text/css" href="../css/form-style.css">
    <link rel='stylesheet' type='text/css' href='../../css/loading.css'>
    <script src="../js/style.js"></script>
    <script src="../js/form-style.js"></script>
    <script src="../../js/loading.js"></script>
</head>
    <body>
        <div class="loading"></div>
        <div class="container">
            <?php
                $menu = dirname(__DIR__). '/menu.php';
                (file_exists($menu)) ? include $menu : die('File does not exist');
            ?>
            <div class="main">
                <div class="header">
                    <span class="header-title">
                        <button type="button" class="content-item select"><?php echo htmlspecialchars($translations['pass'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></button>
                    </span>
                </div>
                <div class="layout">
                    <div id="pass" class="item show">
                        <div class="page">
                            <div class="content">
                                <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                                    <input type='hidden' name='csrf_token' value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"> <!-- CSRF token -->
                                    <!-- 修改密码 -->
                                    <h3>修改密码</h3>
                                    <div class="arrange">
                                        <div class="appose">
                                            <div class="pass-show-hide">
                                                <label for="old_pass">旧密码</label>
                                                <input type="password" name="old_pass" id="old_pass" maxlength="20" size="20" placeholder="请输入旧密码" autocomplete="off" required>
                                                <button type="button" class="toggle"><img src="../../svg/preview-open.svg" alt="preview" class="toggle_password"></button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="arrange">
                                        <div class="appose">
                                            <div class="pass-show-hide">
                                                <label for="new_pass">新密码</label>
                                                <input type="password" name="new_pass" id="new_pass" maxlength="20" size="20" placeholder="请输入新密码" autocomplete="off" required>
                                                <button type="button" class="toggle"><img src="../../svg/preview-open.svg" alt="preview" class="toggle_password"></button>
                                            </div>
                                        </div>
                                    </div>
                                <!-- 提交按钮 -->
                                <input type="submit" value='<?php echo htmlspecialchars($translations['home_submit'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>'>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="footer">
                    <?php
                        $footer = dirname(__DIR__) . '/footer.php';
                        (file_exists($footer)) ? include $footer : die('File does not exist');
                    ?>
                </div>
            </div>
        </div>
    </body>
</html>