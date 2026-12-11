// Terminos y Condiciones y Aviso de Privacidad de Pase de Batalla. Comunes a user-app y admin-app.
//
// Los datos del responsable y la version estan en LEGAL. Al cambiar un texto, cambia `version` a la fecha del
// cambio: es la version que se guarda cuando alguien acepta, y con una version nueva las apps vuelven a pedir
// la aceptacion a todas las cuentas (ver LegalAcceptance.tsx).
// El aviso sigue la Ley Federal de Proteccion de Datos Personales en Posesion de los Particulares vigente
// (DOF 20-03-2025): su articulo 15 pide identidad y domicilio del responsable, datos tratados, finalidades,
// opciones para limitar el uso, medios para ejercer los derechos ARCO y como se avisan los cambios.
// Son textos redactados para el proyecto; conviene que los revise un abogado antes del lanzamiento.

// Version de los documentos: la fecha de su ultima actualizacion, en formato AAAA-MM-DD.
// Dos cambios el mismo dia necesitan fechas distintas, o quien ya acepto el primero no veria el segundo: por eso
// la version que agrego las apelaciones (escrita el 2026-12-02, como la anterior) lleva la fecha del dia siguiente.
// La del 2026-12-11 quita las piezas de la isla y el credito de los modelos 3D (ahora la isla es una imagen por nivel).
const VERSION = '2026-12-11'

export const LEGAL = {
  responsable: 'el equipo del proyecto Pase de Batalla',
  integrantes: 'José Isaac Santiago Ojeda y Erick Iván Ponce Hernández',
  origen: 'proyecto de estadía de la Universidad Politécnica de la Región Ribereña (UPRR)',
  domicilio: 'Gustavo Díaz Ordaz, Tamaulipas, México',
  contacto: 'pdebatalla54@gmail.com',
  version: VERSION,
  // La misma fecha, escrita para leerse: "1 de diciembre de 2026".
  actualizacion: new Date(`${VERSION}T12:00:00`).toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: 'numeric' }),
}

// Un parrafo (texto) o una lista de puntos (arreglo de textos).
type Bloque = string | string[]

export type SeccionLegal = { titulo: string; contenido: Bloque[] }

export type DocumentoLegal = {
  clave: 'terminos' | 'privacidad'
  titulo: string
  intro: string
  secciones: SeccionLegal[]
}

const { responsable, integrantes, origen, domicilio, contacto } = LEGAL

export const TERMINOS: DocumentoLegal = {
  clave: 'terminos',
  titulo: 'Términos y Condiciones',
  intro:
    'Estos términos son las reglas para usar Pase de Batalla, tanto la app para clientes como el panel para negocios. Al crear una cuenta o usar la plataforma los aceptas; si no estás de acuerdo, no la uses.',
  secciones: [
    {
      titulo: 'Qué es Pase de Batalla',
      contenido: [
        'Pase de Batalla es un programa de lealtad para negocios locales. Al comprar en un negocio participante ganas puntos que se juntan en una sola cuenta y que puedes cambiar por recompensas de esos negocios. También tiene niveles, un pase de batalla con bonos e insignias, y una isla ilustrada que cambia conforme subes de nivel.',
        'La plataforma solo maneja puntos. No vende productos, no cobra ni procesa pagos y no guarda datos bancarios.',
      ],
    },
    {
      titulo: 'Quién opera la plataforma',
      contenido: [
        `La plataforma la desarrolla y opera ${responsable}, integrado por ${integrantes}, como ${origen}, con domicilio en ${domicilio}. En estos términos, «nosotros» se refiere a ese equipo.`,
        `Para cualquier duda escribe a ${contacto}.`,
      ],
    },
    {
      titulo: 'Tu cuenta',
      contenido: [
        [
          'Para usar la app necesitas una cuenta con tu nombre, un correo que sea tuyo y una contraseña. Los datos deben ser verdaderos.',
          'Al crear la cuenta te enviamos un código a tu correo para comprobar que es tuyo. Puedes usar la app sin escribirlo, pero para canjear recompensas necesitas verificar tu correo. Si cambias de correo, hay que verificar el nuevo.',
          'La cuenta es personal: una por persona. No la prestes, vendas ni compartas.',
          'Cuida tu contraseña. Lo que se haga desde tu cuenta se considera hecho por ti; si crees que alguien más la usa, cambia tu contraseña y avísanos.',
          'Si eres menor de 18 años, necesitas el permiso de tu madre, padre o tutor para usar la plataforma.',
          'Las cuentas de cliente y las del panel de negocios son distintas: una cuenta de administrador no sirve para juntar puntos.',
        ],
      ],
    },
    {
      titulo: 'Cómo se ganan los puntos',
      contenido: [
        [
          'Ganas puntos al escanear con la app el código QR que el negocio te muestra después de una compra. Cada código dura unos segundos y solo se puede usar una vez.',
          'Cada negocio decide cuántos puntos da cada uno de sus productos, dentro de los límites que fija la plataforma.',
          'Los puntos se juntan en un solo saldo, sin importar en qué negocio los ganaste.',
          'El administrador general de la plataforma también puede otorgar o corregir puntos, por ejemplo para arreglar un error. Esos movimientos quedan registrados en tu historial.',
          'Los puntos no vencen mientras tu cuenta y el programa sigan activos.',
        ],
      ],
    },
    {
      titulo: 'Los puntos no son dinero',
      contenido: [
        'Los puntos no tienen valor en dinero: no se pueden cambiar por efectivo, vender ni pasar a otra cuenta. Solo sirven dentro de la plataforma para canjear recompensas.',
        'Podemos corregir o cancelar los puntos que se hayan obtenido por error, con códigos que no correspondían a una compra real o incumpliendo estos términos.',
      ],
    },
    {
      titulo: 'Niveles, pase de batalla e isla',
      contenido: [
        [
          'Tu nivel depende de los puntos que has ganado en total. Canjear recompensas no te hace bajar de nivel.',
          'Cada nivel del pase entrega un bono de puntos que tú reclamas desde la app. Los bonos se suman a tu saldo, pero no cuentan para subir de nivel.',
          'Tu isla depende de tu nivel: hay 15 islas y se desbloquea una cada 10 niveles. Las insignias y las islas son decorativas: no tienen valor fuera de la app y no se pueden vender ni pasar a otra cuenta.',
          'Podemos ajustar los niveles, los bonos y las islas para mantener el programa equilibrado.',
        ],
      ],
    },
    {
      titulo: 'Recompensas y canjes',
      contenido: [
        [
          'Cada recompensa la ofrece un negocio participante. Ese negocio decide qué ofrece, cuántos puntos cuesta y cuántas hay disponibles, y es el responsable de entregarla y de su calidad.',
          'Al canjear, los puntos se descuentan de tu saldo en ese momento y el negocio recibe el aviso. Después el negocio confirma el canje y te entrega la recompensa.',
          'Mientras no te la haya entregado, el negocio puede cancelar el canje, por ejemplo si ya no tiene el producto. En ese caso tus puntos regresan a tu saldo y la app te avisa, con el motivo si el negocio lo escribió.',
          'Si necesitas cancelar un canje que aún no te entregan, pídeselo al negocio.',
          'Si un negocio se suspende o deja el programa, los canjes que no había entregado se cancelan y se te devuelven los puntos.',
          'Las recompensas no se cambian por dinero. Un canje ya entregado no se puede deshacer.',
        ],
      ],
    },
    {
      titulo: 'Negocios participantes',
      contenido: [
        'Los negocios participantes son independientes de nosotros. Sus productos, precios, promociones, horarios y la atención que recibes son responsabilidad de cada negocio.',
        'Cualquier problema con una compra o con una recompensa se resuelve primero con el negocio. Si no se soluciona, escríbenos y lo revisaremos con el negocio.',
        'La lista de negocios puede cambiar: un negocio puede entrar, suspenderse o salir del programa.',
      ],
    },
    {
      titulo: 'Uso correcto de la plataforma',
      contenido: [
        'No está permitido:',
        [
          'Escanear códigos que no correspondan a una compra tuya o conseguir puntos con engaños.',
          'Crear varias cuentas para juntar más puntos o bonos.',
          'Usar la cuenta de otra persona o prestar la tuya.',
          'Usar programas automáticos, copiar o falsificar códigos QR, o intentar saltarse las medidas de seguridad.',
          'Subir fotos o textos ofensivos, ilegales o que no tengas derecho a usar.',
        ],
        'Si esto ocurre podemos cancelar los puntos y canjes obtenidos de esa forma y suspender o cerrar la cuenta.',
        'Si suspendemos tu cuenta y crees que es un error, puedes apelar: al intentar iniciar sesión la app te ofrece enviar una apelación explicando tu caso. La revisa el administrador general y la respuesta te llega por correo y se muestra en la pantalla de inicio de sesión. Si se rechaza, puedes enviar otra cuando pasen 7 días.',
      ],
    },
    {
      titulo: 'Reglas para los negocios participantes',
      contenido: [
        'Esta sección aplica a quienes usan el panel de administración en nombre de un negocio.',
        [
          'Las cuentas del panel las crea el administrador general de la plataforma. Cada persona usa su propia cuenta y debe cambiar la contraseña temporal que reciba.',
          'Los códigos QR se generan solo por compras reales, con los productos que el cliente compró y respetando los topes de puntos por producto y por compra que fija la plataforma.',
          'El negocio debe entregar las recompensas que sus clientes canjeen, mantener al día sus existencias y confirmar, entregar o cancelar cada canje sin demora.',
          'El costo de las recompensas y de los puntos que el negocio otorga corre por cuenta del negocio.',
          'La información del negocio (nombre, descripción, dirección, teléfono, fotos y enlaces) debe ser verdadera y estar al día. El negocio garantiza que tiene derecho a usar las imágenes y los textos que sube y nos autoriza a mostrarlos en la app.',
          'El panel muestra el nombre y el correo de los clientes que han ganado puntos en el negocio. Esos datos solo se pueden usar para operar el programa de lealtad: no se pueden usar para enviar publicidad ni copiarse o compartirse con terceros sin el consentimiento del cliente.',
          'El administrador general puede suspender o dar de baja a un negocio que incumpla estos términos o que deje de participar. Al suspenderlo se cancelan sus códigos vigentes y sus canjes sin entregar, los puntos de esos canjes regresan a los clientes y sus administradores pierden el acceso. Con la baja, además, se eliminan las cuentas de sus administradores.',
          `Un negocio suspendido puede apelar: cualquiera de sus administradores puede enviar la apelación desde la pantalla de inicio de sesión del panel, y hay una sola en revisión por negocio. La respuesta llega por correo a quien la envió; si se rechaza, se puede enviar otra cuando pasen 7 días. La baja es definitiva: para cualquier aclaración escribe a ${contacto}.`,
        ],
      ],
    },
    {
      titulo: 'Disponibilidad y cambios en la plataforma',
      contenido: [
        'Trabajamos para que la plataforma funcione bien, pero no podemos garantizar que esté disponible todo el tiempo ni libre de errores. Puede haber pausas por mantenimiento o por fallas.',
        'Podemos agregar, cambiar o quitar funciones. Si el programa llegara a terminar, lo avisaremos con anticipación en la app para que puedas usar tus puntos.',
      ],
    },
    {
      titulo: 'Contenido y marcas',
      contenido: [
        'El nombre, el diseño y el contenido de Pase de Batalla están protegidos: no puedes copiarlos ni usarlos fuera de la plataforma sin permiso. Los nombres, logotipos y fotos de cada negocio pertenecen a ese negocio.',
      ],
    },
    {
      titulo: 'Responsabilidad',
      contenido: [
        'En la medida en que la ley lo permita, no respondemos por los productos, servicios o recompensas de los negocios; por las fallas de tu teléfono, de tu conexión a internet o de servicios de terceros; ni por el uso indebido de tu cuenta cuando no se cuidó la contraseña.',
        'Nada de lo que dicen estos términos limita los derechos que la ley mexicana te da como consumidor.',
      ],
    },
    {
      titulo: 'Cerrar tu cuenta',
      contenido: [
        'Puedes dejar de usar la plataforma cuando quieras. Para cerrar tu cuenta de cliente y borrar tus datos, entra a Perfil y elige «Eliminar mi cuenta»: te pide tu contraseña y la cuenta se elimina en ese momento, sin vuelta atrás.',
        `Si no puedes entrar a tu cuenta, o si tu cuenta es del panel de negocios, escribe a ${contacto}; el Aviso de Privacidad explica cómo.`,
        'Al cerrar la cuenta se pierden los puntos, bonos e insignias que tuviera: no se pueden recuperar ni pasar a otra cuenta. Los canjes que el negocio aún no te haya entregado se cancelan.',
        'Después puedes crear una cuenta nueva con el mismo correo, que empieza de cero.',
      ],
    },
    {
      titulo: 'Cambios a estos términos',
      contenido: [
        'Podemos actualizar estos términos. La versión vigente siempre está en la app, con su fecha. Cuando cambien, la app te pedirá aceptarlos de nuevo para seguir usándola.',
        'Guardamos la fecha en que aceptaste y la versión que aceptaste.',
      ],
    },
    {
      titulo: 'Ley aplicable y dudas',
      contenido: [
        'Estos términos se rigen por las leyes de los Estados Unidos Mexicanos.',
        `Si tienes una duda o una queja, escríbenos primero a ${contacto} y buscaremos resolverla de forma directa. Si eres consumidor también puedes acudir a la Procuraduría Federal del Consumidor (Profeco). Lo que no se resuelva así corresponde a las autoridades y tribunales competentes conforme a la ley mexicana.`,
      ],
    },
  ],
}

export const PRIVACIDAD: DocumentoLegal = {
  clave: 'privacidad',
  titulo: 'Aviso de Privacidad',
  intro:
    'Este aviso explica qué datos personales usa Pase de Batalla, para qué los usa y cómo puedes controlarlos, conforme a la Ley Federal de Protección de Datos Personales en Posesión de los Particulares.',
  secciones: [
    {
      titulo: 'Quién es responsable de tus datos',
      contenido: [
        `El responsable es ${responsable}, integrado por ${integrantes}, ${origen}, con domicilio en ${domicilio}.`,
        `Para cualquier asunto sobre tus datos personales escribe a ${contacto}. Las solicitudes las atiende el mismo equipo.`,
      ],
    },
    {
      titulo: 'Qué datos usamos',
      contenido: [
        'Si usas la app como cliente:',
        [
          'Datos de tu cuenta: nombre, correo electrónico (y si ya lo verificaste), contraseña (se guarda protegida de forma que nadie puede leerla, ni nosotros) y, si quieres, una foto de perfil.',
          'Tu actividad en el programa: los puntos que ganas y usas, en qué negocio y cuándo; los productos de las compras con las que ganaste puntos; tus canjes de recompensas; tu nivel, los bonos que reclamas y tus insignias; y los avisos que te manda la app.',
        ],
        'Si usas el panel como administrador de un negocio:',
        [
          'Tu nombre, tu correo, tu contraseña y el negocio al que perteneces, además de lo que haces en el panel: los códigos que generas, los canjes que atiendes y los ajustes de puntos.',
          'Los datos del negocio (nombre, descripción, dirección, teléfono, correo, fotos y enlaces) son públicos dentro de la app: los ven todos los clientes.',
        ],
        'De todas las personas guardamos la fecha en que aceptaron estos documentos y la versión que aceptaron, además de datos técnicos: las sesiones abiertas y, en los registros del servidor, la dirección IP, el tipo de navegador o dispositivo y la fecha y hora de acceso.',
        'Si apelas la suspensión de tu cuenta o de tu negocio, guardamos el mensaje que escribes, la respuesta que te damos y las fechas de ambos.',
        'No pedimos ni guardamos datos personales sensibles (como salud, religión, origen étnico u opiniones políticas) ni datos bancarios o de pago: la plataforma no maneja dinero. Tampoco usamos tu ubicación.',
        'La cámara se usa solo para leer el código QR en tu teléfono. La app no guarda ni envía lo que ve la cámara, solo el código leído.',
      ],
    },
    {
      titulo: 'Para qué los usamos',
      contenido: [
        [
          'Crear y administrar tu cuenta, e iniciar y mantener tu sesión.',
          'Registrar los puntos que ganas y usas, calcular tu nivel, guardar tu pase de batalla y mostrarte la isla que te toca.',
          'Gestionar tus canjes de recompensas con el negocio que las ofrece.',
          'Mostrar a cada negocio participante quiénes son sus clientes en el programa, como se explica en la siguiente sección.',
          'Avisarte dentro de la app sobre tus canjes y enviarte por correo el código para verificar tu correo y el enlace para recuperar tu contraseña cuando lo pidas.',
          'Revisar las apelaciones de cuentas o negocios suspendidos y responderlas por correo.',
          'Cuidar la seguridad de la plataforma, detectar errores y prevenir fraudes o abusos.',
          'Elaborar estadísticas generales del programa, sin identificarte.',
        ],
        'Todas estas finalidades son necesarias para la relación que tienes con nosotros al usar la plataforma, por lo que no requieren un consentimiento adicional.',
        'No usamos tus datos para publicidad, no elaboramos perfiles comerciales y no vendemos tus datos. Si algún día quisiéramos usarlos para algo distinto, te pediríamos antes tu consentimiento.',
      ],
    },
    {
      titulo: 'Con quién se comparten',
      contenido: [
        [
          'Negocios participantes: cuando ganas puntos o canjeas una recompensa en un negocio, sus administradores pueden ver tu nombre, tu correo y tus movimientos y canjes en ese negocio. Es necesario para operar el programa, y los negocios están obligados a usar esos datos solo para ese fin.',
          'Proveedores que nos ayudan a operar: el servicio de correo (Gmail, de Google) con el que se envían el código para verificar tu correo, el mensaje para recuperar tu contraseña y la respuesta a una apelación, y el servicio de alojamiento donde está instalada la plataforma. Actúan por nuestra cuenta y solo para ese fin.',
          'Autoridades, cuando una ley o la orden de una autoridad competente lo exija.',
        ],
        'Fuera de estos casos no transferimos tus datos a terceros. Si llegáramos a necesitarlo, te pediríamos antes tu consentimiento.',
      ],
    },
    {
      titulo: 'Tus derechos y cómo limitar el uso de tus datos',
      contenido: [
        'Tienes derecho a acceder a tus datos, a rectificarlos si están mal, a cancelarlos (pedir que se borren) y a oponerte a que se usen: son los derechos ARCO. También puedes revocar tu consentimiento o pedir que limitemos el uso o la divulgación de tus datos.',
        'Desde la app: en Perfil (o en Mi cuenta, en el panel) puedes ver y corregir tus datos y cambiar tu contraseña. Si eres cliente, en Perfil también puedes eliminar tu cuenta tú mismo, con «Eliminar mi cuenta».',
        `Por correo: escribe a ${contacto} con lo siguiente:`,
        [
          'Tu nombre y el correo de tu cuenta, o el medio por el que quieres recibir la respuesta.',
          'Un documento que acredite tu identidad o, si escribes en nombre de otra persona, que acredite que la representas.',
          'Qué derecho quieres ejercer y sobre qué datos.',
          'Cualquier dato que nos ayude a encontrar tu información. Si pides una corrección, indica el cambio y adjunta lo que lo respalde.',
        ],
        'Te responderemos en un máximo de 20 días hábiles desde que recibamos tu solicitud y, si procede, la cumpliremos dentro de los 15 días hábiles siguientes. Estos plazos pueden ampliarse una sola vez por un periodo igual cuando el caso lo justifique. El trámite es gratuito.',
        'Tus datos son necesarios para que la cuenta funcione. Por eso, cancelarlos, oponerte a su uso o revocar tu consentimiento implica cerrar tu cuenta, con lo que se pierden sus puntos.',
        'Si no recibes respuesta o no estás de acuerdo con ella, puedes acudir a la Secretaría Anticorrupción y Buen Gobierno dentro de los 15 días hábiles siguientes.',
      ],
    },
    {
      titulo: 'Cuánto tiempo los conservamos',
      contenido: [
        'Conservamos tus datos mientras tu cuenta esté activa. Si cierras tu cuenta, borramos tus datos personales o los dejamos sin relación contigo, salvo los que debamos conservar por una obligación legal.',
        'Al eliminar tu cuenta de cliente se borran en ese momento tu nombre, tu correo, tu contraseña, tu foto, los niveles que reclamaste, tus avisos, tus sesiones, las apelaciones que hayas enviado y la constancia de los términos que aceptaste. Tus movimientos de puntos y tus canjes se conservan sin tu nombre ni tu correo, como «Cuenta eliminada», porque forman parte del historial y de las estadísticas de los negocios; ya no se pueden relacionar contigo.',
        'Las sesiones vencen solas después de un tiempo y los códigos QR que nadie usó se eliminan periódicamente.',
      ],
    },
    {
      titulo: 'Cómo los protegemos',
      contenido: [
        'Aplicamos medidas de seguridad técnicas y administrativas: las contraseñas se guardan protegidas, las sesiones vencen, cada tipo de cuenta solo ve lo que le corresponde y se limita el número de intentos de acceso.',
        'Ningún sistema es infalible. Si ocurriera una vulneración de seguridad que afecte de forma importante tus derechos, te avisaremos sin demora para que puedas tomar medidas.',
      ],
    },
    {
      titulo: 'Cookies y almacenamiento en tu dispositivo',
      contenido: [
        [
          'La plataforma no usa cookies de publicidad ni rastreadores. Guarda en tu navegador solo lo necesario para funcionar: tu sesión, el tema (claro u oscuro), tu preferencia de sonido y los archivos que permiten abrir la app más rápido o sin conexión.',
          'Al abrir el enlace para recuperar tu contraseña, el servidor puede usar una cookie técnica de sesión.',
          'Las tipografías vienen incluidas en la propia app: no se descargan de otros servidores.',
        ],
      ],
    },
    {
      titulo: 'Menores de edad',
      contenido: [
        'La plataforma no está pensada para niñas y niños. Si eres menor de 18 años, úsala con el permiso de tu madre, padre o tutor, quienes pueden escribirnos para consultar o borrar tus datos.',
      ],
    },
    {
      titulo: 'Cambios a este aviso',
      contenido: [
        'Si este aviso cambia, publicaremos la nueva versión en esta misma sección de la app, con su fecha de actualización, y la app te pedirá aceptarla para seguir usándola.',
      ],
    },
  ],
}

// Aviso de privacidad simplificado para el registro (los datos se piden por un medio electronico): quien es el
// responsable y su domicilio, que datos usa, para que y como limitar su uso. El integral esta en PRIVACIDAD.
export const AVISO_SIMPLIFICADO = `El responsable de tus datos es ${responsable}, con domicilio en ${domicilio}. Usamos tu nombre, tu correo, tu contraseña y la actividad de tu cuenta (puntos, canjes y nivel) para crear tu cuenta y operar el programa de lealtad; los negocios donde ganes puntos verán tu nombre y tu correo. No los usamos para publicidad. Para limitar su uso o ejercer tus derechos escribe a ${contacto}.`

// Texto del documento. `encabezado` es el nivel de los titulos de seccion: h2 en una pagina (el titulo de la
// pantalla es el h1) y h3 dentro de un dialogo (cuyo titulo ya es h2).
export function TextoLegal({ documento, encabezado: Encabezado = 'h2' }: { documento: DocumentoLegal; encabezado?: 'h2' | 'h3' }) {
  return (
    <div className="flex flex-col gap-5 text-sm leading-relaxed text-ink-70">
      <div className="flex flex-col gap-2">
        <p>{documento.intro}</p>
        <p className="text-xs text-ink-50">Última actualización: {LEGAL.actualizacion}</p>
      </div>

      {documento.secciones.map((seccion, indice) => (
        <section className="flex flex-col gap-2" key={seccion.titulo}>
          <Encabezado className="font-display text-base font-bold leading-snug tracking-wide text-ink">
            {indice + 1}. {seccion.titulo}
          </Encabezado>
          {seccion.contenido.map((bloque, i) =>
            typeof bloque === 'string' ? (
              <p key={i}>{bloque}</p>
            ) : (
              <ul className="flex list-disc flex-col gap-1.5 pl-5" key={i}>
                {bloque.map((punto) => (
                  <li key={punto}>{punto}</li>
                ))}
              </ul>
            ),
          )}
        </section>
      ))}
    </div>
  )
}
