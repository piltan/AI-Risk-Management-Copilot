
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <meta
        name="csrf-token"
        content="{{ csrf_token() }}"
    >

    <title>AI Risk Management Copilot</title>

    @vite('resources/js/app.ts')
</head>

<body>
    <!-- محل اتصال برنامه Vue -->
    <div id="app"></div>
</body>
</html>
