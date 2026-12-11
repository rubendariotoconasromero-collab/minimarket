<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f172a">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#eef2f7">
    <title>Minimarket POS</title>
    <script>
        // Sin parpadeo de tema: aplicar la clase antes de cargar Vite/CSS.
        try {
            if (localStorage.getItem('mm_theme') === 'light') {
                document.documentElement.classList.add('light');
            }
        } catch (e) { /* localStorage no disponible: tema oscuro por defecto */ }
    </script>
    @vite(['resources/js/app.js', 'resources/css/app.css'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
