<?php
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#112d33"><title>Gestor de dudas · Several</title><link rel="stylesheet" href="app.css"></head>
<body><main id="root" aria-busy="true"></main><dialog id="dialog"></dialog><div class="notice" role="status" id="notice" hidden></div><script src="app.js" defer></script><script src="forms.js" defer></script></body></html>
