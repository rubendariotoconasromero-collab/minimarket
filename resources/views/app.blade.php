<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f172a">
    <title>Minimarket POS</title>
    <script>
        // Sin parpadeo de tema: aplicar la clase antes de cargar Vite/CSS.
        try {
            var esClaro = localStorage.getItem('mm_theme') === 'light';
            if (esClaro) {
                document.documentElement.classList.add('light');
            }
            var metaTema = document.querySelector('meta[name="theme-color"]');
            if (metaTema) metaTema.setAttribute('content', esClaro ? '#eef2f7' : '#0f172a');
        } catch (e) { /* localStorage no disponible: tema oscuro por defecto */ }
    </script>
    @vite(['resources/js/app.js', 'resources/css/app.css'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
