// Ayudas para escribir colores que siguen el tema (los valores estan en theme.css, seccion "Temas").
//
// En los estilos en linea usa las variables del tema, no colores fijos:
//   style={{ color: 'var(--pb-gold-ink)', background: alpha('var(--pb-gold)', 15) }}

// El mismo color con transparencia. Sirve con variables del tema y con colores fijos.
export const alpha = (color: string, percent: number) => `color-mix(in srgb, ${color} ${percent}%, transparent)`

// Color de una sombra. En el tema oscuro es negro con esa opacidad; en el claro se suaviza sola.
export const shade = (opacity: number) => `rgb(var(--pb-shadow-rgb) / calc(${opacity} * var(--pb-shadow-k)))`

// Color de un brillo (halo) alrededor de un elemento. En el tema claro se atenua para no manchar el fondo.
export const glow = (color: string, percent: number) => `color-mix(in srgb, ${color} calc(${percent}% * var(--pb-glow-k)), transparent)`

// Un color para el tema oscuro y otro para el claro, para los colores sueltos que no estan en la paleta
// (el degradado de una tarjeta concreta, por ejemplo). Se puede usar dentro de un degradado o una sombra.
export const dual = (dark: string, light: string) => `color-mix(in srgb, ${dark} calc(var(--pb-dark) * 100%), ${light})`

// Un color vivo (el acento de un negocio, por ejemplo) usado como texto: en el tema oscuro se queda igual y en el
// claro se oscurece mezclandolo con el color del texto, para que se lea sobre blanco.
export const readable = (color: string) => dual(color, `color-mix(in srgb, ${color} 55%, #0f1a2e)`)

// Colores por nombre: relleno, texto y texto resaltado. `hi` cae en `ink` cuando el color no tiene resaltado.
export type Tone = 'gold' | 'green' | 'red' | 'purple' | 'blue' | 'gray'

export const tone = (name: Tone) => ({
  fill: `var(--pb-${name})`,
  ink: `var(--pb-${name}-ink)`,
  hi: `var(--pb-${name}-hi, var(--pb-${name}-ink))`,
})
