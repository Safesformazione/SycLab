<?php
/**
 * <head> condiviso: Tailwind CDN + Alpine.js (nessuna build npm).
 * Variabili attese: $pageTitle (string).
 */
$appName = (string) config('app.name', 'SycLab');
?>
<!doctype html>
<html lang="it" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($pageTitle ?? '') !== '' ? $pageTitle . ' · ' . $appName : $appName) ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23142340'/%3E%3Cpath d='M9 16.5l4.5 4.5L23 11' fill='none' stroke='%2334d399' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>
        tailwind.config = {
            theme: { extend: {
                colors: { navy: {
                    50:'#f2f6fc',100:'#e1eaf7',200:'#c3d4ee',300:'#97b3df',400:'#648bc9',
                    500:'#3f69ae',600:'#2e5391',700:'#26427a',800:'#1f3562',900:'#142340',950:'#0b1528'
                } },
                fontFamily: { sans: ['ui-sans-serif','system-ui','-apple-system','Segoe UI','Roboto','Helvetica Neue','Arial','sans-serif'] }
            } }
        };
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>
