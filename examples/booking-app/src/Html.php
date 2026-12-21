<?php

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function page(string $title, string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . '</title>'
        . '<style>body{font:16px/1.5 system-ui,sans-serif;max-width:720px;margin:32px auto;padding:0 16px;color:#1f2328}'
        . 'a,button{color:#0b5cad}button{font:inherit;cursor:pointer}.error{background:#fdecea;padding:12px;border-radius:8px}'
        . '.ok{background:#e8f5e9;padding:12px;border-radius:8px}li{margin:4px 0}code{background:#f3f4f6;padding:1px 4px}</style>'
        . '</head><body><p><a href="/">← Подключения</a></p><h1>' . e($title) . '</h1>' . $body . '</body></html>';
    exit;
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 302);
    exit;
}
