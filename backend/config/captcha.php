<?php

// Comprobacion de que no es un robot en el registro y en "Olvide mi contraseña" (App\Support\Captcha).
// Es un reto de calculo que el telefono resuelve solo, sin servicios de terceros.

return [

    // Hasta que numero puede estar la respuesta de un reto; la app prueba en promedio la mitad. Medido el
    // 2026-12-02: 250000 numeros toman unos 0.2 s en una computadora de escritorio, asi que con 500000 el promedio
    // es de 0.2 s ahi y se calcula que de 1 a 2 s en un telefono economico (la app lo resuelve mientras se llena el
    // formulario). Subirlo hace mas caro registrar cuentas en masa y mas larga la espera de todos.
    'max_number' => (int) env('CAPTCHA_MAX_NUMBER', 500000),

    // Minutos que vale un reto desde que la app lo pide (el tiempo de llenar el formulario).
    'ttl_minutes' => 20,

];
