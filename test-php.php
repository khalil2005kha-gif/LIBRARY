
<?php
$name = "خليل";
$project = "KHALIL LIBRARY";
$date = date("Y-m-d");
$time = date("H:i:s");
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>اختبار PHP</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Tahoma, sans-serif;
            background: #f1f5f9;
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            background: white;
            width: 100%;
            max-width: 500px;
            padding: 35px;
            border-radius: 18px;
            text-align: center;
            box-shadow: 0 10px 35px #00000010;
        }

        .icon {
            font-size: 55px;
            margin-bottom: 15px;
        }

        h1 {
            color: #0284c7;
        }

        .success {
            background: #dcfce7;
            color: #15803d;
            padding: 12px;
            border-radius: 10px;
            margin: 20px 0;
        }

        .info {
            background: #f8fafc;
            padding: 15px;
            border-radius: 10px;
            margin-top: 15px;
            line-height: 2;
            text-align: right;
        }

        button {
            background: #0284c7;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            cursor: pointer;
            margin-top: 20px;
            font-size: 15px;
        }

        button:hover {
            background: #0369a1;
        }
    </style>
</head>

<body>

<div class="container">

    <div class="icon">📚</div>

    <h1>أهلاً <?php echo htmlspecialchars($name); ?></h1>

    <h2><?php echo htmlspecialchars($project); ?></h2>

    <div class="success">
        ✅ PHP يعمل بنجاح على جهازك!
    </div>

    <div class="info">
        <strong>معلومات الاختبار:</strong><br>
        اسم المستخدم: <?php echo htmlspecialchars($name); ?><br>
        تاريخ اليوم: <?php echo $date; ?><br>
        الوقت: <?php echo $time; ?><br>
        إصدار PHP: <?php echo PHP_VERSION; ?>
    </div>

    <button onclick="location.reload()">
        تحديث الصفحة
    </button>

</div>

</body>
</html>
