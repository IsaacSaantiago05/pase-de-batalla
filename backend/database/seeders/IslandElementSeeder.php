<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catalogo de piezas de la isla 3D: las que se ganan por nivel (PIEZAS) y las mascotas que regalan los negocios
 * (REGALOS). `recurso` es el modelo que dibuja la app del cliente: el nombre del archivo en
 * apps/user-app/public/island/modelos (sin .glb), o "casa", que la app arma con bloques.
 *
 * Se puede correr las veces que haga falta: actualiza las piezas que ya existen (por recurso, o por nombre en
 * las tres piezas originales) y agrega las nuevas, sin tocar lo que cada cliente ya desbloqueo o coloco.
 */
class IslandElementSeeder extends Seeder
{
    /**
     * nivel del pase que pide cada pieza => [nombre, categoria, recurso, descripcion]
     *
     * @var list<array{0: int, 1: string, 2: string, 3: string, 4: string}>
     */
    public const PIEZAS = [
        [1, 'Casa', 'ESTRUCTURA', 'casa', 'Tu primera casa, de tablas de madera y techo de ladrillo.'],
        [1, 'Árbol', 'DECORACION', 'Tree_1', 'Un árbol de copa cuadrada para dar sombra.'],
        [2, 'Flores amarillas', 'DECORACION', 'Flowers_1', 'Un manojo de flores amarillas.'],
        [3, 'Pasto alto', 'DECORACION', 'Grass_Big', 'Pasto que creció de más.'],
        [4, 'Roca', 'DECORACION', 'Rock1', 'Una roca chica.'],
        [5, 'Perro', 'MASCOTA', 'Dog', 'Tu primera mascota.'],
        [6, 'Cerca de madera', 'DECORACION', 'Fence_Center', 'Un tramo de cerca.'],
        [7, 'Pollito', 'MASCOTA', 'Chick', 'Un pollito amarillo.'],
        [8, 'Arbusto', 'DECORACION', 'Bush', 'Un arbusto redondo.'],
        [9, 'Flores azules', 'DECORACION', 'Flowers_2', 'Flores azules de tallo largo.'],
        [10, 'Aventurero', 'PERSONAJE', 'Character_Male_1', 'Llega con la insignia de bronce.'],
        [12, 'Gato', 'MASCOTA', 'Cat', 'Un gato gris.'],
        [14, 'Planta', 'DECORACION', 'Plant_2', 'Hojas verdes a ras de suelo.'],
        [16, 'Caja de madera', 'TERRENO', 'Block_Crate', 'Un bloque de caja de madera.'],
        [18, 'Gallina', 'MASCOTA', 'Chicken', 'Una gallina que picotea el pasto.'],
        [20, 'Árbol frondoso', 'DECORACION', 'Tree_2', 'Un árbol de copa alta.'],
        [22, 'Bambú', 'DECORACION', 'Bamboo_Mid', 'Tallos de bambú.'],
        [24, 'Aventurera', 'PERSONAJE', 'Character_Female_1', 'Una aventurera que saluda.'],
        [26, 'Cerdo', 'MASCOTA', 'Pig', 'Un cerdo rosa.'],
        [28, 'Roca grande', 'DECORACION', 'Rock2', 'Una roca grande.'],
        [30, 'Cofre', 'ESTRUCTURA', 'Chest_Closed', 'Un cofre cerrado.'],
        [32, 'Hongo', 'DECORACION', 'Mushroom', 'Hongos rojos.'],
        [34, 'Oveja', 'MASCOTA', 'Sheep', 'Una oveja esponjosa.'],
        [36, 'Bloque de ladrillo', 'TERRENO', 'Block_Brick', 'Un bloque de ladrillo rojo.'],
        [38, 'Erizo', 'MASCOTA', 'Hedgehog', 'Un erizo pequeño.'],
        [40, 'Duende', 'PERSONAJE', 'Goblin', 'Un duende verde.'],
        [42, 'Espada de madera', 'DECORACION', 'Sword_Wood', 'Una espada clavada en el suelo.'],
        [44, 'Carrito de mina', 'ESTRUCTURA', 'Cart', 'Un carrito de mina vacío.'],
        [46, 'Mapache', 'MASCOTA', 'Raccoon', 'Un mapache curioso.'],
        [48, 'Planta grande', 'DECORACION', 'Plant_3', 'Hojas grandes a ras de suelo.'],
        [50, 'Explorador', 'PERSONAJE', 'Character_Male_2', 'Llega con la insignia de plata.'],
        [53, 'Bambú alto', 'DECORACION', 'Bamboo', 'Bambú más alto que una casa.'],
        [56, 'Cristal', 'DECORACION', 'Crystal_Small', 'Cristales morados.'],
        [59, 'Bloque de hielo', 'TERRENO', 'Block_Ice', 'Un bloque de hielo.'],
        [62, 'Caballo', 'MASCOTA', 'Horse', 'Un caballo café.'],
        [65, 'Árbol seco', 'DECORACION', 'DeadTree_2', 'Un árbol sin hojas.'],
        [68, 'Esqueleto', 'PERSONAJE', 'Skeleton', 'Un esqueleto amistoso.'],
        [71, 'Espada de piedra', 'DECORACION', 'Sword_Stone', 'Una espada de piedra clavada en el suelo.'],
        [74, 'Lobo', 'MASCOTA', 'Wolf', 'Un lobo gris.'],
        [77, 'Bloque de nieve', 'TERRENO', 'Block_Snow', 'Un bloque cubierto de nieve.'],
        [80, 'Zombi', 'PERSONAJE', 'Zombie', 'Un zombi que solo quiere pasear.'],
        [83, 'Cofre abierto', 'ESTRUCTURA', 'Chest_Open', 'Un cofre abierto lleno de tesoro.'],
        [86, 'Bloque de queso', 'TERRENO', 'Block_Cheese', 'Un bloque de queso.'],
        [89, 'Mago', 'PERSONAJE', 'Wizard', 'Un mago de sombrero puntiagudo.'],
        [92, 'Árbol grande', 'DECORACION', 'Tree_3', 'El árbol más grande del bosque.'],
        [95, 'Espada de oro', 'DECORACION', 'Sword_Gold', 'Una espada de oro clavada en el suelo.'],
        [98, 'Bloque de cristal', 'TERRENO', 'Block_Crystal', 'Un bloque con cristales.'],
        [100, 'Exploradora', 'PERSONAJE', 'Character_Female_2', 'Llega con la insignia de oro.'],
        [104, 'Yeti', 'PERSONAJE', 'Yeti', 'Un yeti de las montañas.'],
        [108, 'Cristal gigante', 'DECORACION', 'Crystal_Big', 'Un cristal morado gigante.'],
        [112, 'Bloque de metal', 'TERRENO', 'Block_Metal', 'Un bloque de metal.'],
        [116, 'Árbol seco grande', 'DECORACION', 'DeadTree_3', 'Un árbol seco de ramas largas.'],
        [120, 'Caballero esqueleto', 'PERSONAJE', 'Skeleton_Armor', 'Un esqueleto con armadura.'],
        [125, 'Llave dorada', 'DECORACION', 'Key', 'Una llave dorada.'],
        [130, 'Demonio', 'PERSONAJE', 'Demon', 'Un demonio rojo.'],
        [135, 'Espada de diamante', 'DECORACION', 'Sword_Diamond', 'Una espada de diamante clavada en el suelo.'],
        [140, 'Pico de diamante', 'DECORACION', 'Pickaxe_Diamond', 'Un pico de diamante.'],
        [145, 'Gigante', 'PERSONAJE', 'Giant', 'Un gigante de piedra.'],
        [150, 'Bloque de diamante', 'TERRENO', 'Block_Diamond', 'Llega con la insignia de diamante.'],
    ];

    /**
     * Mascotas que regalan los negocios (modelos "Cube Pets" de Kenney): [nombre, recurso, descripcion]. No se ganan
     * por nivel: cada negocio elige una en "Mi negocio" y sus clientes la reciben al ganar puntos ahi por primera vez.
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    public const REGALOS = [
        ['Castor', 'Pet_Beaver', 'Un castor de dientes grandes.'],
        ['Abeja', 'Pet_Bee', 'Una abeja que no pica.'],
        ['Conejo', 'Pet_Bunny', 'Un conejo de orejas largas.'],
        ['Gatito', 'Pet_Cat', 'Un gatito de ojos grandes.'],
        ['Oruga', 'Pet_Caterpillar', 'Una oruga verde.'],
        ['Pollita', 'Pet_Chick', 'Una pollita amarilla.'],
        ['Vaca', 'Pet_Cow', 'Una vaca con manchas.'],
        ['Cangrejo', 'Pet_Crab', 'Un cangrejo rojo.'],
        ['Venado', 'Pet_Deer', 'Un venado con astas.'],
        ['Perrito', 'Pet_Dog', 'Un perrito café.'],
        ['Elefante', 'Pet_Elephant', 'Un elefante de trompa corta.'],
        ['Pez', 'Pet_Fish', 'Un pez naranja.'],
        ['Zorro', 'Pet_Fox', 'Un zorro de cola larga.'],
        ['Jirafa', 'Pet_Giraffe', 'Una jirafa chaparrita.'],
        ['Jabalí', 'Pet_Hog', 'Un jabalí con colmillos.'],
        ['Koala', 'Pet_Koala', 'Un koala gris.'],
        ['León', 'Pet_Lion', 'Un león de melena grande.'],
        ['Mono', 'Pet_Monkey', 'Un mono travieso.'],
        ['Panda', 'Pet_Panda', 'Un panda blanco y negro.'],
        ['Perico', 'Pet_Parrot', 'Un perico rojo.'],
        ['Pingüino', 'Pet_Penguin', 'Un pingüino de traje.'],
        ['Cerdito', 'Pet_Pig', 'Un cerdito rosa.'],
        ['Oso polar', 'Pet_Polar', 'Un oso polar blanco.'],
        ['Tigre', 'Pet_Tiger', 'Un tigre rayado.'],
    ];

    /** Nombres que tenian las tres piezas originales, antes de tener modelo. */
    private const NOMBRES_ANTERIORES = [
        'casa' => ['Casa'],
        'Tree_1' => ['Arbol', 'Árbol'],
        'Dog' => ['Perro'],
    ];

    public function run(): void
    {
        $piezas = [
            ...array_map(fn (array $pieza): array => [...$pieza, false], self::PIEZAS),
            // Las de regalo no usan el nivel; todas son mascotas.
            ...array_map(fn (array $regalo): array => [1, $regalo[0], 'MASCOTA', $regalo[1], $regalo[2], true], self::REGALOS),
        ];

        foreach ($piezas as [$nivel, $nombre, $categoria, $recurso, $descripcion, $esRegalo]) {
            $datos = [
                'nombre' => $nombre,
                'categoria' => $categoria,
                'descripcion' => $descripcion,
                'recurso' => $recurso,
                'nivel_requerido' => $nivel,
                'es_regalo' => $esRegalo,
                'estado' => true,
                'updated_at' => now(),
            ];

            $id = DB::table('elementos_isla')->where('recurso', $recurso)->value('id')
                ?? DB::table('elementos_isla')
                    ->whereNull('recurso')
                    ->whereIn('nombre', self::NOMBRES_ANTERIORES[$recurso] ?? [$nombre])
                    ->value('id');

            if ($id !== null) {
                DB::table('elementos_isla')->where('id', $id)->update($datos);
            } else {
                DB::table('elementos_isla')->insert($datos + ['created_at' => now()]);
            }
        }
    }
}
