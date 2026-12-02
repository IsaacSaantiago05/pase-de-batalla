<?php

// Proxies de confianza: el servidor intermedio (proxy inverso, balanceador o CDN) que recibe las peticiones y
// se las pasa a la API.
//
// Sin esto, detras de un proxy Laravel toma la direccion del proxy como si fuera la del visitante: los limites
// de intentos por IP se vuelven uno solo para todos, y cree que la peticion llego por http aunque el visitante
// use https (las direcciones de las fotos saldrian con http y el navegador las bloquearia).
//
// TRUSTED_PROXIES acepta las IP o rangos del proxy separados por comas (por ejemplo "10.0.0.0/8,172.16.0.0/12"),
// o "*" para confiar en quien entregue la peticion. Usa "*" solo si a la API no se puede llegar sin pasar por
// el proxy. Vacio = no hay proxy y no se confia en ninguno.

return [

    'proxies' => env('TRUSTED_PROXIES'),

];
