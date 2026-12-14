<?php

// HTML 白名单过滤：用于输出管理员填写的 HTML 内容（主页正文、标签内容）
// 只保留允许的标签和属性，所有标签都根据解析结果重新生成，其余内容全部丢弃
function html_filter(string $html): string
{
    // 允许的标签 => 标签专属的属性（$common 中的属性对所有标签都允许）
    $tag_attributes = array(
        'a' => array('href', 'target', 'rel'),
        'img' => array('src', 'alt', 'width', 'height'),
        'audio' => array('src', 'controls', 'loop', 'muted'),
        'video' => array('src', 'controls', 'loop', 'muted', 'poster', 'width', 'height'),
        'source' => array('src', 'type'),
        'ol' => array('start'),
        'li' => array('value'),
        'td' => array('colspan', 'rowspan'),
        'th' => array('colspan', 'rowspan', 'scope'),
    );
    $plain_tags = array('abbr', 'article', 'aside', 'b', 'blockquote', 'br', 'caption', 'code', 'dd', 'del', 'details', 'dfn', 'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'ins', 'kbd', 'main', 'mark', 'nav', 'p', 'picture', 'pre', 'q', 's', 'samp', 'section', 'small', 'span', 'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'tfoot', 'thead', 'time', 'tr', 'u', 'ul', 'var');
    $common = array('class', 'id', 'style', 'title', 'dir', 'lang');
    // 没有结束标签的标签
    $void = array('br', 'hr', 'img', 'source');
    // 标签和其中的内容整体丢弃（脚本、样式、内嵌框架等）
    $dropped = array('script', 'style', 'textarea', 'title', 'xmp', 'plaintext', 'iframe', 'frame', 'frameset', 'noembed', 'noframes', 'noscript', 'object', 'embed', 'applet', 'template', 'svg', 'math');

    $html = str_replace("\0", '', $html); // 删除空字节
    $result = '';
    $length = strlen($html);
    $pos = 0;
    while ($pos < $length) {
        $start = strpos($html, '<', $pos);
        if ($start === false) {
            // 标签之后的文本
            $result .= substr($html, $pos);
            break;
        }
        // 标签之前的文本
        if ($start > $pos) {
            $result .= substr($html, $pos, $start - $pos);
        }

        $next = ($start + 1 < $length) ? $html[$start + 1] : '';
        if (preg_match('/^[A-Za-z]$/', $next) === 1) {
            // 开始标签
            $tag = html_filter_tag($html, $start + 1);
            if ($tag === null) {
                break; // 标签没有闭合，浏览器会忽略这个标签
            }
            $name = $tag[0];
            $pos = $tag[2];
            if (in_array($name, $dropped, true)) {
                // 丢弃到对应的结束标签
                $close = stripos($html, '</' . $name, $pos);
                $end = ($close === false) ? false : strpos($html, '>', $close);
                $pos = ($end === false) ? $length : $end + 1;
            } elseif (isset($tag_attributes[$name]) || in_array($name, $plain_tags, true)) {
                $allowed = $tag_attributes[$name] ?? array();
                $result .= html_filter_build($name, $tag[1], $allowed, $common);
            }
            // 其它标签：丢弃标签，保留其中的内容
        } elseif ($next === '/' && $start + 2 < $length && preg_match('/^[A-Za-z]$/', $html[$start + 2]) === 1) {
            // 结束标签
            $tag = html_filter_tag($html, $start + 2);
            if ($tag === null) {
                break;
            }
            $name = $tag[0];
            $pos = $tag[2];
            if ((isset($tag_attributes[$name]) || in_array($name, $plain_tags, true)) && !in_array($name, $void, true)) {
                $result .= '</' . $name . '>';
            }
        } elseif ($next === '!' || $next === '?') {
            // 注释、声明、处理指令：与浏览器一致，丢弃到结束位置
            if (substr($html, $start, 4) === '<!--') {
                $end = strpos($html, '-->', $start + 4);
                $pos = ($end === false) ? $length : $end + 3;
            } else {
                $end = strpos($html, '>', $start + 2);
                $pos = ($end === false) ? $length : $end + 1;
            }
        } else {
            // 文本中的 '<'：转义
            $result .= '&lt;';
            $pos = $start + 1;
        }
    }
    return $result;
}

// 解析从 $pos 开始的标签（$pos 指向标签名的第一个字符），标签的切分规则与浏览器一致
// 返回 [标签名, [[属性名, 属性值], ...], 标签之后的位置]；标签没有闭合时返回 null
function html_filter_tag(string $html, int $pos): ?array
{
    $length = strlen($html);
    $space = " \t\n\r\f";

    // 标签名
    $i = $pos;
    while ($i < $length && strpos($space . '/>', $html[$i]) === false) {
        $i++;
    }
    $name = strtolower(substr($html, $pos, $i - $pos));

    // 属性
    $attributes = array();
    while (true) {
        // 跳过空白
        while ($i < $length && strpos($space, $html[$i]) !== false) {
            $i++;
        }
        if ($i >= $length) {
            return null;
        }
        $char = $html[$i];
        if ($char === '>') {
            return array($name, $attributes, $i + 1);
        }
        if ($char === '/') {
            $i++; // 单独的 '/' 被浏览器忽略，后面继续解析属性
            continue;
        }

        // 属性名（'=' 开头时第一个字符也属于属性名）
        $start = $i;
        $i++;
        while ($i < $length && strpos($space . '/>=', $html[$i]) === false) {
            $i++;
        }
        $attr_name = strtolower(substr($html, $start, $i - $start));

        // 属性值
        $attr_value = '';
        while ($i < $length && strpos($space, $html[$i]) !== false) {
            $i++;
        }
        if ($i < $length && $html[$i] === '=') {
            $i++;
            while ($i < $length && strpos($space, $html[$i]) !== false) {
                $i++;
            }
            if ($i >= $length) {
                return null;
            }
            if ($html[$i] === '"' || $html[$i] === "'") {
                // 带引号的属性值
                $quote = $html[$i];
                $i++;
                $end = strpos($html, $quote, $i);
                if ($end === false) {
                    return null;
                }
                $attr_value = substr($html, $i, $end - $i);
                $i = $end + 1;
            } else {
                // 不带引号的属性值
                $start = $i;
                while ($i < $length && strpos($space . '>', $html[$i]) === false) {
                    $i++;
                }
                if ($i >= $length) {
                    return null;
                }
                $attr_value = substr($html, $start, $i - $start);
            }
        }
        $attributes[] = array($attr_name, $attr_value);
    }
}

// 根据解析结果重新生成开始标签，只保留允许的属性
function html_filter_build(string $name, array $attributes, array $allowed, array $common): string
{
    $result = '<' . $name;
    $used = array();
    foreach ($attributes as $attribute) {
        $attr_name = $attribute[0];
        // 同名属性只保留第一个（与浏览器一致）
        if (in_array($attr_name, $used, true) || (!in_array($attr_name, $allowed, true) && !in_array($attr_name, $common, true))) {
            continue;
        }
        $used[] = $attr_name;
        $built = html_filter_attribute($attr_name, $attribute[1]);
        if ($built !== null) {
            $result .= ' ' . $built;
        }
    }
    return $result . '>';
}

// 校验属性值并重新生成属性，不允许的值返回 null
function html_filter_attribute(string $name, string $value): ?string
{
    $flags = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5;
    // 先解码实体，输出时再转义一次，保证浏览器只会解码一次
    $value = html_entity_decode($value, $flags, 'UTF-8');
    $escape = function (string $text): string {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };

    if (in_array($name, array('href', 'src', 'poster'), true)) {
        // 链接：只允许 http、https、mailto 协议和相对地址
        // 去掉浏览器解析地址时会忽略的字符后判断协议
        $url = str_replace(array("\0", "\t", "\n", "\r"), '', $value);
        $check = preg_replace('/[\x00-\x20\x7F]/', '', $url);
        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*):/', $check, $matches) === 1 && !in_array(strtolower($matches[1]), array('http', 'https', 'mailto'), true)) {
            return null;
        }
        return $name . '="' . $escape($url) . '"';
    }

    if (in_array($name, array('controls', 'loop', 'muted'), true)) {
        return $name; // 布尔属性
    }

    if ($name === 'style') {
        // 样式：不允许加载外部资源的函数和旧版 IE 中可执行脚本的写法
        $style = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
        if (preg_match('/url\s*\(|image\s*\(|image-set\s*\(|cross-fade\s*\(|element\s*\(|canvas\s*\(|paint\s*\(|expression\s*\(|behavior|binding|javascript|vbscript|[@\\\\<>&]/', strtolower($style)) === 1) {
            return null;
        }
        return 'style="' . $escape($style) . '"';
    }

    if (in_array($name, array('width', 'height', 'colspan', 'rowspan'), true)) {
        $valid = preg_match('/^\d{1,6}%?$/', $value) === 1;
    } elseif (in_array($name, array('start', 'value'), true)) {
        $valid = preg_match('/^-?\d{1,9}$/', $value) === 1;
    } elseif ($name === 'target') {
        $valid = in_array(strtolower($value), array('_blank', '_self', '_parent', '_top'), true);
        $value = strtolower($value);
    } elseif ($name === 'dir') {
        $valid = in_array(strtolower($value), array('ltr', 'rtl', 'auto'), true);
        $value = strtolower($value);
    } elseif ($name === 'scope') {
        $valid = in_array(strtolower($value), array('row', 'col', 'rowgroup', 'colgroup'), true);
        $value = strtolower($value);
    } elseif ($name === 'type') {
        $valid = preg_match('/^[a-zA-Z0-9!#$&^_.+-]+\/[a-zA-Z0-9!#$&^_.+-]+$/', $value) === 1;
    } elseif ($name === 'rel') {
        $valid = preg_match('/^[a-zA-Z0-9_\- ]*$/', $value) === 1;
    } elseif ($name === 'lang') {
        $valid = preg_match('/^[a-zA-Z0-9-]*$/', $value) === 1;
    } else {
        // alt、title、class、id：任意文本
        $valid = true;
    }
    return $valid ? $name . '="' . $escape($value) . '"' : null;
}
