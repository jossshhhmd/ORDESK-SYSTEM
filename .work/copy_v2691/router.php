<?php
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit;}
$files=['/add.html'=>'add.html','/edit.html'=>'edit.html','/related.html'=>'related.html','/profile.html'=>'profile.html'];
if(isset($files[$path])){header('Content-Type: text/html; charset=utf-8');readfile($root.'/output/playwright/v2691/'.$files[$path]);return;}
if(preg_match('~^/assets/[a-zA-Z0-9_.-]+\.css$~D',$path)&&is_file($root.$path)){header('Content-Type: text/css');readfile($root.$path);return;}
http_response_code(404);
