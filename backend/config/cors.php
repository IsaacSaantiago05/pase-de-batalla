<?php

// Que paginas pueden llamar a la API desde un navegador.
//
// En el entorno local se acepta cualquier origen, para probar desde otro puerto o desde un celular de la red.
// Fuera de el solo entran las dos apps (FRONTEND_USER_URL y FRONTEND_ADMIN_URL) y lo que se agregue en
// CORS_ALLOWED_ORIGINS, separado por comas.
//
// La API se usa con tokens en el encabezado Authorization, sin cookies: por eso `supports_credentials` es false.

// De una direccion deja solo el origen: esquema, host y puerto.
$origin = static function (?string $url): ?string {
    $parts = parse_url(trim((string) $url));

    if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
        return null;
    }

    return strtolower($parts['scheme'].'://'.$parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
};

$origins = array_values(array_unique(array_filter(array_map($origin, [
    env('FRONTEND_USER_URL', 'http://localhost:5173'),
    env('FRONTEND_ADMIN_URL', 'http://localhost:5174'),
    ...explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
]))));

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => env('APP_ENV', 'production') === 'local' ? ['*'] : $origins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    // El navegador recuerda diez minutos la respuesta a la consulta previa (OPTIONS) de cada ruta.
    'max_age' => 600,

    'supports_credentials' => false,

];
