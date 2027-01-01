<?php

$headTitle = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' | KHALIL LIBRARY' : 'KHALIL LIBRARY';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($headTitle); ?></title>
    <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/components.css?v=<?php echo (int) @filemtime(__DIR__ . '/../../assets/css/components.css'); ?>">
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?php echo (int) @filemtime(__DIR__ . '/../../assets/css/admin.css'); ?>">
</head>
<body>
