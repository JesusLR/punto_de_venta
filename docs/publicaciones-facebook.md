# Publicaciones de Facebook

## Formato de cada día del calendario

En cada tarjeta del calendario aparece **Qué publicar este día**, con solo dos opciones: **Reel** o **Publicación con imágenes**. Pulsa **Guardar formato** para programar ese día con la opción elegida. Conserva la hora, filtros y cantidad del horario asociado; los videos usan la cantidad ya configurada del calendario (de tres a seis piezas). No se agregan controles de hora ni se crea otro calendario. Se requiere el permiso de publicar y que el horario de ese día aún no haya pasado.

El formato puede elegirse cualquier día, sin limitar los reels a los martes. Una preparación pendiente se invalida al cambiar de formato para que no bloquee la nueva selección. El historial de envíos ya realizados se conserva. La migración `2026_12_10_000001_customize_facebook_calendar_days.php` guarda el responsable de los reels elegidos por día; al desplegar aplica `php artisan migrate --force` y limpia las vistas.

## Sustituir piezas y mejorar las descripciones de videos

Cada secuencia de **Cambiar piezas seleccionadas** conserva las piezas ya mostradas, incluidas las descartadas en cambios anteriores. No vuelven a proponerse mientras continúes esa selección. Las versiones de un video comparten el historial, incluso al volver a una versión anterior. Si no quedan suficientes alternativas nuevas dentro de los filtros, la operación no cambia la selección actual ni recupera piezas descartadas. Se requiere la migración aditiva `2026_12_08_000002_track_facebook_replacement_history.php` (`php artisan migrate --force` al desplegar).

En la vista previa de una publicación del horario o del calendario, abre **Cambiar una o varias piezas de esta selección**, marca las que quieras cambiar y pulsa **Cambiar piezas seleccionadas**. El sistema conserva las demás, excluye todas las piezas de la selección original y elige alternativas con existencias y foto válida, según la regla, categorías y materiales del horario. En selección manual busca alternativas dentro de las categorías y materiales permitidos. Si no hay suficientes, se conserva la selección original completa y se informa al intentar el cambio.

Puedes marcar **Usar también esta selección en el próximo envío programado de este horario** si tienes permiso para publicar. Así la vista previa y el siguiente envío usan las mismas piezas; sin marcarlo, el cambio solo corresponde a la vista previa. En días del calendario hay que usar la vista previa de ese día, y debe tener un horario futuro. Si cambian los filtros, el formato, las existencias o las fotos antes de enviar, el intento se omite y se registra el motivo. No se modifican las publicaciones ya enviadas. La vista previa anterior vence al sustituirla para impedir que se publiquen ambas por accidente.

En un video listo, abre **Cambiar imágenes del video**, elige el horario cuyos filtros se usarán y marca una o varias piezas. Se crea una nueva versión pendiente de generar, sin precios, conservando el archivo original. Si pertenece a un envío automático que todavía no empezó, la nueva versión sustituye al video pendiente del calendario; en los demás casos se crea una copia independiente para revisar y enviar manualmente. La publicación automática debe estar activa para generar esa nueva versión. El cron existente se ocupa de generarla.

Las historias nuevas muestran **Referencia · CÓDIGO** discretamente debajo de la foto. Las descripciones propuestas para los videos incluyen un texto general, cada referencia junto con el nombre real de su pieza y la invitación a consultar por WhatsApp con el teléfono configurado. Se respetan las plantillas de introducción del calendario y los textos manuales ya guardados; los cambios no editan contenido que ya esté publicado en Facebook.

La migración `2026_12_08_000001_add_facebook_selection_replacements.php` agrega el origen de la selección de los videos y las selecciones del próximo envío. Es aditiva; al desplegar ejecuta `php artisan migrate --force`, `php artisan config:clear` y `php artisan view:clear`, y conserva el cron y el webhook existentes.

## Publicar un video ya generado y revisar resultados inciertos

En **Mis videos → Ver video → Publicar reel ahora**, revisa o edita el texto y confirma el envío. También puedes abrir el video desde su registro en el historial. Se reutiliza el MP4 listo, sin regenerarlo, aunque su envío automático haya sido omitido o la fecha del calendario ya haya pasado. El programador lo enviará en el siguiente minuto y registrará un nuevo intento manual con el permiso existente `publish_facebook`. Si sustituyes un envío automático que aún no comenzó, ese intento automático se omite para no duplicarlo.

Los registros **Incierta · revisar** ya no bloquean otros horarios, publicaciones, productos ni videos, y no impiden activar la automatización o un calendario. Conservan su revisión individual. Para el **mismo video**, un envío ya publicado, en proceso o incierto no puede reenviarse; si está incierto, revisa Facebook y confirma que no se publicó antes de solicitar otro intento. No se realizan reintentos automáticos de ese intento.

Se comprueban otra vez las existencias, fotos, descripción, material, referencia y el archivo MP4 antes del envío. Si cambiaron, genera otro video. La solicitud manual caduca a los treinta minutos si no se procesa. La pausa general sigue impidiendo generar videos nuevos, pero puedes publicar expresamente un MP4 que ya estaba terminado. No hay migraciones nuevas para este cambio; conserva el cron existente.

**Pausa general:** si Publicación automática está pausada, no se generan videos manuales ni automáticos, tampoco con `php artisan facebook:videos --id=ID`. Los pendientes permanecen en espera. Si se pausa durante una generación, se detiene FFmpeg y se devuelve el video a pendiente. Los archivos ya terminados se conservan. Para generar vistas previas de video también hay que activar el control general.

## Reels automáticos en el calendario

En **Calendario de 4 semanas → Videos de los martes**, selecciona **Generar y publicar como reel automáticamente**, elige de 3 a 6 piezas y guarda. Esta opción requiere los permisos existentes `manage_facebook` y `publish_facebook`. Aplica a los martes de hoy en adelante del calendario seleccionado. Los demás días y los otros horarios conservan su funcionamiento. La migración agrega la opción inicialmente desactivada y no cambia ni activa calendarios existentes.

Se reutilizan la regla actual del horario, categorías, materiales, disponibilidad, sin incluir precios en el video ni el precio automático de la plantilla; puedes editar la plantilla del martes desde su tarjeta. El sistema prepara el MP4 hasta diez minutos antes y comienza el envío a la hora del horario, en America/Mexico_City. Meta puede tardar unos minutos adicionales en procesarlo. Si no está listo, hay un margen de quince minutos desde la hora programada; después se omite. No se recuperan automáticamente horarios perdidos durante una caída del cron.

La publicación es un **reel público** de la página indicada en `FACEBOOK_PAGE_ID`, con el token de página existente. Se utiliza la [API oficial de Reels de Meta](https://developers.facebook.com/docs/video-api/guides/reels-publishing/), versión configurada (actualmente v27.0): `/{page_id}/video_reels` para iniciar, carga binaria por HTTPS a `rupload.facebook.com`, y finalización con `upload_phase=finish`, `video_state=PUBLISHED`. Requiere `pages_show_list`, `pages_read_engagement`, `pages_manage_posts` y la tarea `CREATE_CONTENT`. El token se mantiene exclusivamente en el servidor. No hace falta un enlace público al MP4.

Los productos, fotos, material, precio, filtros, textos, página y controles de activación se vuelven a comprobar antes de enviar y antes de finalizar en Meta. Si cambian, se omite el reel completo. El MP4 conserva el diseño de las historias, referencias, materiales y cierre de marca/contacto, sin precios ni música. Usa H.264, 1080 × 1920, 25 fps y GOP de dos segundos. Las fotos originales no se modifican.

**Activación en Ubuntu**, tras bajar los cambios:

```bash
cd /var/www/punto_venta
sudo apt update
sudo apt install ffmpeg
sudo -u www-data /usr/bin/ffmpeg -version
composer dump-autoload -o
php artisan migrate --force
php artisan config:clear
php artisan view:clear
```

Mantén en `.env` `FFMPEG_BINARY=/usr/bin/ffmpeg` y los valores existentes de Facebook, incluido `FACEBOOK_ALLOW_LIVE_PUBLISHING=true` para el envío real. No cambies las variables ni el registro del webhook de WhatsApp. `www-data` necesita escritura en `storage` y `bootstrap/cache`. No ejecutes comandos `fresh`, `refresh` ni `rollback` para desplegar.

Se conserva **una sola entrada de cron**, si ya está instalada no añadas otra:

```cron
* * * * * cd /var/www/punto_venta && /usr/bin/php artisan schedule:run >> /var/www/punto_venta/storage/logs/scheduler.log 2>&1
```

El programador ejecuta `facebook:reels` y `facebook:videos` en segundo plano cada minuto. El primero reserva la ocurrencia y publica; el segundo genera un MP4 pendiente por vez, priorizando los automáticos. Se combinan bloqueos de proceso, actualizaciones condicionales y la clave única compartida con los horarios normales para evitar duplicados. No publiques una segunda copia manual del video si el historial indica envío en curso.

Primero puedes usar **Vista previa de este día**: crea una copia de video para revisar y descargar que **no está vinculada al envío automático**. En Laragon procesa la vista previa con `php artisan facebook:videos`; en Ubuntu basta esperar al cron. Después activa la opción de los martes y comprueba que estén activos también el calendario, el horario y la publicación automática general, que exista una publicación manual confirmada sin que los registros inciertos anteriores lo bloqueen. La primera publicación real sigue dependiendo de esas configuraciones del panel; este despliegue no envía ni activa nada por sí solo.

El historial muestra **Reel**, las piezas, **Preparando video**, omisiones, rechazos y el ID de video de Meta desde que se conoce. Un ID asignado o un video `ready` no significan publicación confirmada. Después de finalizar la carga se consulta `GET /{video_id}?fields=status` hasta confirmar que la fase de publicación está completada y publicada. Se realizan consultas de solo lectura en lotes de hasta veinte registros por ejecución, incluyendo registros anteriores; ante una interrupción o respuesta incierta, no se repiten inicio, carga ni finalización. Si no se confirma, revisa Facebook y resuelve el registro desde el historial. Los registros inciertos no bloquean otros envíos; únicamente se conserva la revisión del intento afectado. La revisión manual de un reel se habilita después de veinte minutos.

Se limita localmente a treinta intentos de reels por página/configuración en veinticuatro horas. Conserva espacio para los MP4 privados y mantén un solo cron activo del proyecto. Si se revocan los permisos del usuario que configuró los videos, se detienen sus próximos envíos automáticos. Volver a preparación manual o pausar el calendario cancela los reels pendientes al validarlos, sin eliminar archivos o publicaciones anteriores.

Publicaciones con uno o varios productos, una foto JPEG/PNG real por producto y un único texto conjunto, en una página de Facebook. Se administra en **Configuraciones → Publicaciones de Facebook** (`/facebook/publicaciones`). No publica en perfiles personales ni Instagram.

## Varios productos en una publicación

### Reglas y categorías

Cada horario también permite **Todos los materiales** o **Elegir uno o varios**. Los materiales elegidos se combinan con las categorías: una pieza debe cumplir ambos filtros. Se aplica a recién agregado, catálogo, sin aparecer, variada y manual. El buscador de selección manual utiliza los mismos filtros. Si cambia el material de una pieza o se modifica el filtro antes de enviar, la disponibilidad se vuelve a comprobar y se omite el conjunto que ya no cumpla la selección.

La migración `2026_12_02_000001_add_facebook_slot_materials.php` conserva todos los horarios existentes y deja inicialmente todos los materiales permitidos. En Ubuntu aplica `php artisan migrate --force` al desplegar. En el catálogo público `/api/catalogoProductos` hay un selector independiente de material; se combina con categoría, búsqueda y orden sin recargar la página. **Limpiar** restablece también el material a Todos.

**Selección variada** alterna categorías antes de tomar una segunda pieza de la misma. Primero agota candidatos que no se han publicado recientemente y después permite recientes si hacen falta. Si solo una categoría tiene productos elegibles, completa con ella. Respeta las categorías marcadas, existencias y fotos válidas.

**Selección manual** muestra un buscador por nombre o código con productos activos, con stock y foto JPEG/PNG válida. Agrega entre 1 y 20 piezas; se conserva el orden en que las agregas y puedes quitarlas antes de guardar. La cantidad del horario se ajusta al número de piezas elegidas. Se aplican las categorías seleccionadas. La selección manual es deliberada y no se sustituye por otros productos para cumplir el intervalo contra repeticiones: si una pieza ya no es elegible, se omite todo el conjunto. Sigue aplicándose la protección contra envíos duplicados, uso único de la vista previa y estados inciertos. Un horario manual activo volverá a utilizar la misma lista en días posteriores, hasta que la cambies o pauses ese horario.

La migración `2026_12_01_000005_add_facebook_manual_products.php` añade la lista de productos por horario y conserva las reglas existentes. Al desplegar, ejecuta `php artisan migrate --force`. No se activa ningún horario nuevo. El buscador requiere el mismo permiso de administrar Facebook y no tiene acceso a credenciales.

La regla de selección y las categorías se configuran por separado. En **Categorías** puedes elegir **Todas las categorías**, o **Elegir una o varias** y marcar las casillas deseadas. Ese filtro se aplica con cualquiera de las reglas: **Recién agregado**, **Más tiempo sin aparecer** o **Del catálogo** (nombre actualizado de la antigua regla de categoría). “Todas” no obliga a incluir una pieza de cada categoría: permite escoger del catálogo completo siguiendo la prioridad de la regla.

Como configuración inicial sugerida: 10:00 con Recién agregado; 15:00 con Más tiempo sin aparecer; ambos con todas las categorías, entre 3 y 5 productos y 14 días para evitar repeticiones. El horario de 19:00 puede permanecer pausado. Estas recomendaciones no cambian automáticamente tus horarios guardados.

La migración `2026_12_01_000004_add_facebook_slot_categories.php` conserva la categoría seleccionada en los horarios antiguos de categoría y deja sin restricción los demás. Aplica `php artisan migrate --force` al desplegar. Si eliges varias categorías, los productos pueden pertenecer a cualquiera de ellas. Si cambias el filtro y una pieza de una vista previa deja de cumplirlo, se omite el conjunto y debes generar otra vista previa.

Cada horario tiene **Productos por publicación**, de 1 a 20 (límite de este módulo). El valor inicial se mantiene en 1 para conservar el comportamiento anterior. Por ejemplo, cambia a 3, guarda y genera otra vista previa: verás hasta tres productos con sus fotografías y un texto principal general. Se incluyen menos productos si no hay suficientes elegibles. La vista previa muestra siempre el conjunto exacto.

### Biblioteca y textos de las plantillas por ocasión

En el bloque **Plantillas para cada ocasión**, elige una plantilla y pulsa **Cargar en los textos**. Esto rellena el texto principal y la descripción de fotos en el formulario, sin guardar ni enviar nada. Revisa o ajusta los textos, pulsa **Guardar configuración** y genera una vista previa nueva. Los horarios, reglas, categorías y cantidades se conservan.

**Administrar plantillas** abre la biblioteca. Puedes crear, editar y eliminar tus propias plantillas con nombre, ocasión y ambos textos. Al crear una nueva se proponen los mensajes de la configuración actual para que puedas guardarlos con otro nombre. Se incluyen cinco ejemplos: General, Navidad, San Valentín, Día de las Madres y Cumpleaños/Aniversarios. Puedes adaptarlos a tu negocio. No contienen descuentos, condiciones de entrega ni características inventadas de productos.

Las plantillas requieren `manage_facebook`, reutilizan los mismos campos permitidos de los mensajes y respetan la opción de ocultar precios. Editar o borrar una plantilla guardada no cambia el texto que ya copiaste a la configuración; debes volver a cargarla y guardar si quieres usar sus cambios. No se activan automáticamente por fecha.

La migración `2026_12_01_000006_create_facebook_message_templates.php` crea y llena únicamente la biblioteca, sin modificar los textos actuales, los horarios ni la activación. En Ubuntu aplica `php artisan migrate --force` al desplegar. No requiere nuevas credenciales ni permisos de Meta, y no soluciona un rechazo de autorización de Meta: ese acceso sigue dependiendo del token y los permisos de la página.

La migración `2026_12_01_000003_add_facebook_post_template.php` separa las dos plantillas e instala textos con un tono de joyería y emojis discretos. El **texto principal** es una invitación general para los clientes, sin repetir fichas de productos. Admite `{tienda}`, `{catalogo}` y `{cantidad}`. La **descripción de cada foto** usa la descripción, material, código, precio opcional y enlace al producto. Admite `{descripcion}`, `{codigo}`, `{categoria}`, `{material}`, `{precio}`, `{enlace}` y `{tienda}`. Las líneas opcionales sin material/código/precio se omiten para evitar etiquetas vacías.

Ambas plantillas se pueden editar desde el panel y se muestran por separado en la vista previa. Cambiar una de ellas invalida las vistas previas ya aprobadas. Aplica la migración al actualizar en Ubuntu con `php artisan migrate --force`; conserva el historial e instala los nuevos textos en las dos plantillas. Genera una vista previa nueva antes de enviar.

Para mantener independientes el texto general y el texto de cada imagen, el flujo actual carga todas las fotos con `published=false` y crea un solo POST a `/feed`, **incluso si se selecciona una sola pieza**. Cada foto recibe su propia descripción y el feed recibe únicamente el mensaje general. Los registros anteriores siguen siendo consultables. Cada descripción y el mensaje principal se limitan a 6.000 caracteres; no se inventan características, descuentos ni promociones.

La migración adicional `2026_12_01_000002_add_multiple_products_to_facebook_publications.php` añade la cantidad por horario y una tabla de integrantes. Conserva los envíos anteriores, sus IDs y la configuración; pausa el interruptor general e invalida las vistas previas antiguas. Ejecuta `php artisan migrate --force` al desplegar, genera una nueva vista previa y vuelve a activar los horarios solamente después de revisarla. Las publicaciones reales anteriores siguen contando para evitar repeticiones, al igual que todos los productos incluidos en conjuntos nuevos.

Se sigue el [flujo oficial de Meta para publicaciones con fotos adjuntas](https://developers.facebook.com/docs/graph-api/reference/page/photos/): cargar cada foto con `published=false`, conservar los IDs confirmados y hacer **un solo POST a `/feed`** con `message` y `attached_media`. No se publican las fotos individualmente en el feed. No se reintenta ninguna etapa automáticamente ni se publica un grupo incompleto si falla una carga. Los archivos confirmados quedan registrados en el historial aunque una etapa posterior falle; no se borran automáticamente en Facebook.

Antes de comenzar, antes de cada carga y justo antes del POST público se comprueban nuevamente todos los productos, fotos y texto. Si una pieza pierde existencias o cambia, se omite el conjunto entero; genera otra vista previa. Las simulaciones siguen siendo totalmente locales, incluso con varias fotos.

Las solicitudes son secuenciales, con un máximo de 30 segundos por petición: hasta veinte cargas y un POST público. En producción, verifica que PHP y el proxy permitan terminar esa operación si configuras conjuntos grandes. Si se interrumpe o el resultado no es concluyente, queda **Incierta** y no se reintenta ese envío automáticamente. La revisión manual se habilita tras **un plazo de 8 a 13 minutos para varias fotos**, según la cantidad, o dos para una sola, para no resolver un intento mientras su carga todavía puede estar ejecutándose.

### Datos de prueba solo para Windows/Laragon local

`FacebookLocalDemoSeeder` está separado del seeder general. Rechaza ambientes distintos de `local`, sistemas distintos de Windows y conexiones MySQL fuera de `localhost`/loopback. No debe ejecutarse en Ubuntu. Hace copias de fotos existentes con nombres `fb_demo_...` para que puedas editar los productos de prueba sin borrar fotos originales. Crea, si no existen, ocho productos con códigos `FB-DEMO-001` a `FB-DEMO-008` y descripción **PRUEBA LOCAL**. Conserva los productos originales.

Incluye seis activos con stock (uno con fecha antigua para probar la regla de recientes), uno sin stock y uno inactivo. Configura tres productos para el primer horario y, cuando hay categoría disponible, también para el segundo; deja la automatización pausada. No contacta a Meta ni genera movimientos de ventas/finanzas. Ejecutarlo de nuevo no duplica los códigos:

```bash
composer dump-autoload
php artisan db:seed --class=FacebookLocalDemoSeeder
```

Los productos de prueba se identifican por su código y pueden aparecer en el catálogo **local** si están activos con stock. No hagas una publicación real de esas piezas salvo que quieras que aparezcan en tu página real. Para probar sin enviar nada, utiliza **Simular envío**.

## Configuración inicial y permisos del sistema

La migración `2026_12_01_000001_create_facebook_publications_tables.php` crea tres tablas propias, dos permisos y tres horarios. No modifica productos ni elimina registros existentes. La publicación automática inicia **pausada** y el servidor tampoco permite envíos reales por defecto.

| Hora de Ciudad de México | Regla inicial | Estado del horario |
| --- | --- | --- |
| 10:00 | Recién agregado | Activo, condicionado al interruptor general |
| 15:00 | Del catálogo | Activo; todas las categorías inicialmente |
| 19:00 | Más tiempo sin aparecer | Pausado |

Todos los horarios y reglas se pueden modificar; son tres espacios configurables. Puedes incluir todas las categorías o seleccionar varias. Si eliges la opción de selección manual, marca al menos una categoría. Los cambios guardados se usan en la siguiente ejecución, sin reiniciar trabajadores.

Los permisos son `manage_facebook` (configurar, consultar historial, generar vistas previas) y `publish_facebook` (simular, publicar manualmente y resolver resultados inciertos). Las acciones de publicación requieren **ambos**. La migración los asigna al rol `admin`; se pueden asignar a otros roles desde Roles y Permisos. Activar la automatización también requiere ambos permisos.

## API oficial y obtención del token

Documentación oficial consultada el 1 de diciembre de 2026:

- [Versiones de Graph API](https://developers.facebook.com/docs/graph-api/changelog/): se fija `v27.0`, versión actual consultada. Actualizarla deliberadamente después de revisar compatibilidad.
- [Page Photos](https://developers.facebook.com/docs/graph-api/reference/page/photos/): `POST /{page-id}/photos`, foto local mediante multipart `source`, texto en `caption` y `published=true`. Se necesita un **Page Access Token**, una persona autorizante con tarea `CREATE_CONTENT` y permisos `pages_manage_posts`, `pages_read_engagement` y `pages_show_list`.
- [Inicio de Pages API](https://developers.facebook.com/docs/pages-api/getting-started/): obtención de las páginas autorizadas y su token con `/me/accounts` (o `/{user-id}/accounts`).
- [Tokens de larga duración](https://developers.facebook.com/docs/facebook-login/guides/access-tokens/get-long-lived/): obtener primero un token de usuario de larga duración y después el token de su página. Un token de página de larga duración puede no tener fecha fija de vencimiento, pero puede revocarse; revisa su validez y permisos.
- [App Review](https://developers.facebook.com/docs/app-review/): comprueba en el panel de tu aplicación el nivel de acceso, revisión, modo y verificación del negocio que Meta exige para tu caso. Ser administrador de la página no sustituye los permisos de la aplicación.

Pasos en Meta, bajo control del propietario:

1. Crea/selecciona la aplicación en Meta for Developers y configura el acceso a Pages/Facebook Login que corresponda a tu aplicación. La persona que autorice debe administrar la página y poder crear contenido.
2. En Graph API Explorer selecciona **tu aplicación**, genera un token de usuario y solicita `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`. Autoriza expresamente la página de la joyería.
3. Para una prueba inicial puedes seleccionar la opción de token de página del Explorer. Para el servidor, sigue la guía oficial de larga duración: canjea el token de usuario mediante `GET /v27.0/oauth/access_token` con `grant_type=fb_exchange_token`, `client_id`, `client_secret` y `fb_exchange_token`. Haz el canje en un entorno privado del servidor; no copies secretos a comandos que queden en el historial, repositorios o conversaciones.
4. Con el token de usuario de larga duración, consulta `GET /v27.0/me/accounts?fields=id,name,access_token,tasks`. Elige la entrada cuyo **nombre e ID** correspondan a la página de la joyería y verifica `CREATE_CONTENT`. El `access_token` de **esa entrada** es el token de página que utilizará este módulo. No uses el ID de la aplicación ni el token de usuario como credencial de publicación.
5. Comprueba permisos y validez con [Access Token Debugger](https://developers.facebook.com/tools/debug/accesstoken/). Conserva el token exclusivamente en el `.env` privado del servidor. Si Meta revoca el acceso, genera otro y reemplázalo allí.

No necesitas guardar el App Secret ni el token de usuario en este proyecto: únicamente el token de página obtenido. Las solicitudes de este módulo usan HTTPS y `Authorization: Bearer`, sin credenciales en la URL. No hay un campo para introducir o consultar el token en el panel. No se almacenan cuerpos de respuesta ni mensajes crudos de Meta/excepciones en el historial.

## Despliegue en Ubuntu

Los comandos siguientes asumen el proyecto en `/var/www/punto_venta`, PHP compatible con el proyecto y servidor web bajo `www-data`. Ajusta esa ruta y el usuario si tu instalación usa otros. Conserva el `.env` y las fotos del servidor al actualizar; `public/img/productos` no está en Git.

1. Haz respaldo de la base y de las fotos. Para MySQL, usa tus nombres reales; `-p` solicita la contraseña sin incluirla en el comando:

   ```bash
   mysqldump --single-transaction -u TU_USUARIO -p TU_BASE > ~/punto_venta_antes_facebook.sql
   cd /var/www/punto_venta
   tar -czf ~/punto_venta_fotos_antes_facebook.tar.gz public/img/productos
   ```

2. Actualiza el código y dependencias usando el usuario de despliegue, no Composer como root:

   ```bash
   cd /var/www/punto_venta
   git pull --ff-only
   composer install --no-dev --prefer-dist --optimize-autoloader
   ```

3. Edita el `.env` del servidor con un editor, sin imprimirlo. Añade las variables de [facebook.env.example](facebook.env.example):

   ```dotenv
   FACEBOOK_GRAPH_VERSION=v27.0
   FACEBOOK_PAGE_ID=ID_NUMERICO_DE_LA_PAGINA
   FACEBOOK_PAGE_ACCESS_TOKEN=TOKEN_DE_PAGINA_PRIVADO
   FACEBOOK_ALLOW_LIVE_PUBLISHING=false
   ```

   Configura además `APP_ENV=production`, `APP_DEBUG=false` y `APP_URL` con la URL pública real del sitio, pues se usa para el enlace al catálogo. El `.env` debe ser legible por PHP/cron y estar fuera del acceso web y de Git; no lo incluyas en capturas, tickets ni respaldos públicos. No actives registros HTTP de cabeceras/cuerpos para estas solicitudes.

4. Aplica migraciones y limpia las vistas/configuración:

   ```bash
   cd /var/www/punto_venta
   sudo -u www-data /usr/bin/php artisan config:clear
   sudo -u www-data /usr/bin/php artisan migrate --force
   sudo -u www-data /usr/bin/php artisan view:clear
   sudo -u www-data /usr/bin/php artisan migrate:status
   sudo -u www-data /usr/bin/php artisan route:list --path=facebook
   ```

   Utiliza **migrate**, nunca `migrate:fresh`, `refresh` ni `reset` en producción. No reviertas esta migración para pausar: su `down()` elimina el historial propio del módulo. No hace falta ejecutar seeders generales ni recompilar JavaScript para este cambio.

5. Verifica que `www-data` pueda leer las fotos y escribir `storage`/`bootstrap/cache`. En el panel revisa los permisos de los usuarios y confirma que el estado general sea **Pausada**.

6. Instala cron para el usuario de PHP. Primero localiza PHP con `command -v php`; los ejemplos usan `/usr/bin/php`:

   ```bash
   sudo crontab -u www-data -e
   ```

   Añade **una sola vez**, preservando las entradas existentes:

   ```cron
   * * * * * cd /var/www/punto_venta && /usr/bin/php artisan schedule:run >> /var/www/punto_venta/storage/logs/scheduler.log 2>&1
   ```

   Comprueba la instalación:

   ```bash
   sudo crontab -u www-data -l
   sudo -u www-data /usr/bin/php /var/www/punto_venta/artisan schedule:run
   ```

   No requiere `queue:work`. El programador ejecuta `facebook:dispatch` cada minuto, compara la hora en `America/Mexico_City` y no recupera horarios perdidos. El huso horario del sistema operativo puede ser UTC. Usa la misma base MySQL/InnoDB en todos los procesos del proyecto para compartir bloqueos e historial. El cron del sistema también ejecutará otras tareas que tenga el proyecto (por ejemplo, las de mantenimiento existentes).

## Prueba controlada y primera publicación

Si Meta rechaza un intento con código 100, el código por sí solo no identifica el parámetro. Ejecuta `php artisan config:clear` y luego `php artisan facebook:check` desde la carpeta del proyecto. Este comando hace únicamente `GET /me?fields=id` con el token del servidor y compara su identidad con `FACEBOOK_PAGE_ID`; no publica, no muestra el token y funciona con el envío real deshabilitado. Si no coinciden, obtén un token de la página correcta. Si coinciden, comprueba los permisos y tarea `CREATE_CONTENT` con las herramientas de Meta; esta consulta no demuestra autorización para publicar. Los nuevos rechazos incluyen subcódigo y una orientación fija cuando se reconoce la causa, sin guardar el mensaje crudo de Meta. Los intentos anteriores conservan su diagnóstico original.

1. Mantén el estado general **Pausada** y `FACEBOOK_ALLOW_LIVE_PUBLISHING=false`.
2. Entra en **Publicaciones de Facebook**. Elige todas las categorías o marca las que quieras incluir para cada horario. Guarda las plantillas, la opción de precio y los intervalos. Ningún guardado publica contenido.
3. Genera una vista previa. Debes ver las fotos y el texto final con un enlace correcto al catálogo. Recién agregado toma los últimos productos disponibles de las categorías y materiales elegidos, aunque sus altas tengan más de una semana. Las fotografías deben ser JPEG/PNG reales y válidas, de hasta 10 MB; una imagen adicional válida puede suplir una principal ausente.
4. Pulsa **Simular envío · sin publicar**. El historial debe mostrar **Simulada**. Esta operación es local: no contacta a Meta, no genera un ID falso y no cuenta como publicación real ni como primera publicación. Una vista previa se utiliza una sola vez.
5. Solo cuando decidas publicar: cambia `FACEBOOK_ALLOW_LIVE_PUBLISHING=true` en el `.env`, ejecuta `sudo -u www-data /usr/bin/php artisan config:clear` y deja el estado general **Pausada**. Si tu despliegue usa `config:cache`, regenera esa caché después de editar el `.env`.
6. Genera **otra** vista previa. Comprueba el ID de página mostrado contra el que verificaste en Meta y revisa foto/texto. Escribe **PUBLICAR** y pulsa **Publicar ahora en Facebook**. Este es el primer envío real y depende exclusivamente de tu acción.
7. Confirma la publicación en la página y el estado **Publicada** con ID en el historial. Si aparece **Incierta**, no publiques otra copia: sigue el procedimiento de revisión de abajo.
8. Tras comprobar la primera publicación manual, vuelve a la configuración. Deja activos los horarios que quieras, selecciona sus reglas/categorías, mantén el de 19:00 pausado si no lo necesitas y cambia el estado general a **Activa**. Guarda antes de los horarios deseados. La activación se rechaza si falta la primera publicación manual confirmada, la configuración del servidor, el permiso de publicar o hay un envío incierto.

Para detener envíos futuros, guarda el estado **Pausada**. Como corte adicional, establece `FACEBOOK_ALLOW_LIVE_PUBLISHING=false` y limpia/regenera la configuración. Una petición que ya está en tránsito puede completarse: pausar no retira publicaciones existentes.

## Selección, historial y duplicados

- Se reutiliza `Producto`, sus relaciones `Categorias`, `Materiales`, `imagenesAdicionales` y los archivos de `public/img/productos`. `productos.img` es la foto principal y `producto_imagenes.archivo` contiene los nombres adicionales. No se generan imágenes ni se usan logos como sustitutos.
- Solo entran productos activos, con existencias mayores a cero, descripción no vacía y archivo local válido. Se comprueban ruta real, lectura, tamaño y contenido JPEG/PNG; se rechazan rutas externas, directorios superiores, imágenes corruptas y nombres de logo/default conocidos.
- “Recién agregado” ordena por `productos.created_at` descendente y después por ID descendente, sin límite de días. Si se piden 10 productos, toma los últimos 10 elegibles de las categorías y materiales elegidos, con existencias e imagen válida. En esta regla no se altera el orden por publicaciones recientes: prevalece la fecha de alta. Los registros sin fecha quedan después de los fechados, ordenados por ID; no se modifican fechas históricas. La columna antigua `new_days` se conserva por compatibilidad y ya no limita esta selección.
- Las categorías elegidas restringen la selección a cualquiera de las marcadas; Todas elimina esa restricción. “Más tiempo sin aparecer” prioriza los nunca publicados y después la fecha más antigua de publicación confirmada. La prioridad contra repeticiones usa 14 días inicialmente y es editable; puede repetirse si no existe otra pieza elegible con foto. Solo las publicaciones **reales confirmadas** afectan esa prioridad.
- La plantilla usa valores reales de descripción, código, categoría, material, precio de venta, tienda y enlace de búsqueda del catálogo. Ocultar el precio vacía `{precio}`. Se conserva la regla pública existente: oro distinto de broquel muestra “Precio: consultar”. No escribas precios fijos ni datos inventados en el texto libre de la plantilla. Las descripciones se limitan a 1.500 caracteres y los textos finales mayores de 6.000 no son elegibles; edita la descripción/plantilla si es necesario.
- Las vistas previas duran 15 minutos. Cambios en foto (incluido su contenido), texto, precio visible o página invalidan la instantánea; se registra una omisión y debes generar otra. Justo antes de enviar se revalidan producto activo, existencias, foto y texto.
- El historial conserva fecha, nombre/ID del producto, origen manual/horario, estado, motivo e IDs de Facebook. Las fechas se muestran en Ciudad de México. Las vistas previas sin usar no cuentan como envíos; las simulaciones y omisiones sí aparecen.
- Antes de llamar a Meta se confirma en la base una reserva **Incierta**. Un bloqueo de la fila de configuración serializa las reservas manuales y automáticas; una clave única por **horario, fecha y hora local** evita repetir una misma ejecución. Si después de publicar a las 15:00 cambias ese horario a las 16:00, podrá publicar nuevamente a las 16:00 del mismo día. Volver a una hora ya procesada ese día no repite su envío. No se recuperan horas pasadas. Los registros anteriores se conservan y no se repite una ejecución con clave antigua creada en el mismo minuto de la actualización. `withoutOverlapping` es una segunda protección. No dependemos de una cola con reintentos.
- Se hace una petición por foto y, para conjuntos de varias fotos, una petición final al feed; no hay reintentos ni redirecciones. Un rechazo explícito de Meta registra **Rechazada** con HTTP/código numérico; el cuerpo y sus mensajes no se conservan. Timeout, desconexión, respuesta no interpretable, error 5xx o caída del proceso dejan **Incierta**; los siguientes envíos reales quedan bloqueados para revisión. Incluso si Meta publicó pero falló el guardado local, la reserva incierta evita el reenvío.
- Puedes publicar nuevamente la misma foto y texto desde otra vista previa sin esperar 15 minutos. Cada vista previa sigue siendo de uso único y se mantiene el bloqueo de envíos simultáneos o inciertos.

### Resolver una publicación incierta

Espera al menos el plazo indicado en el historial (dos minutos para una foto y de 8 a 13 para varias) desde el intento para que haya terminado la operación. Abre la página de Facebook y verifica las fotos/texto y su hora. En **Historial → Revisar en Facebook**:

- Si existe, selecciona **Sí se publicó**, introduce el ID de publicación/foto real y confirma que revisaste la página. Queda **Publicada**.
- Si verificaste que no existe, selecciona **No se publicó** y confirma. Queda **Revisada · no publicada**. No reenvía ese intento ni recupera el horario de ese día. Si decides publicar una copia nueva, genera otra vista previa y hazlo manualmente.
- Si no puedes determinarlo, conserva **Incierta**. No se libera automáticamente por tiempo ni se reintenta.

La revisión guarda el ID del usuario que resolvió el caso. No marques un caso como no publicado sin revisar Facebook: Meta no ofrece a este envío un identificador de idempotencia que permita garantizar un segundo POST sin duplicados.

## Pruebas automatizadas sin publicaciones reales

En un entorno de desarrollo con dependencias de pruebas y `pdo_sqlite`:

```bash
php vendor/phpunit/phpunit/phpunit tests/Feature/FacebookPublicationsTest.php
```

La base es SQLite **en memoria**, las fotos son temporales y las respuestas de Meta están simuladas mediante `Http::fake`. Se verifican permisos, configuración inicial, selección/stock/fecha/categoría, fotos adicionales y corruptas, política de precio, vista previa, simulación, confirmación explícita, revalidación, éxito/rechazo/timeout, estados inciertos, revisión y deduplicación diaria. Las pruebas nunca utilizan un token real ni envían publicaciones a una página.

Selección diaria: todas las reglas automáticas priorizan productos distintos a la última publicación exitosa del mismo horario en un día anterior (America/Mexico_City). Si faltan alternativas, completan con productos anteriores. Un poco de todo alterna categorías y prioriza novedades no publicadas recientemente. Mayor precio ordena por precio de venta descendente después de aplicar la rotación. Selección manual conserva exactamente las piezas elegidas. La rotación de productos no cambia las imágenes almacenadas.

## Automatización de mensajes, ventas y seguimiento

Desplegar esta actualización requiere `php artisan migrate --force`, que agrega columnas de plantillas y una tabla de reportes; no elimina registros ni activa horarios. Después ejecutar `php artisan view:clear` y `php artisan config:clear`. Conservar la entrada de cron existente de `schedule:run` cada minuto; no agregar otra.

En cada horario, marcar las plantillas deseadas en **Mensajes de este horario**. Ninguna utiliza los textos generales; una utiliza siempre esa plantilla; varias rotan por fecha de Ciudad de México en el orden de la lista, con un desplazamiento por horario. Crear varias plantillas generales para uso diario y reservar las de temporada para cuando corresponda. Guardar configuración antes de previsualizar. Las vistas previas conservan una copia de la plantilla seleccionada aunque cambie el día o se edite la plantilla; inventario, foto y precio se vuelven a validar. Eliminar todas las plantillas seleccionadas hace que se utilicen los textos generales.

La regla **Novedades + más vendidos + catálogo** reparte aproximadamente 40 % novedades, 30 % más vendidos por unidades en los últimos 30 días y 30 % piezas nunca publicadas o sin mostrarse desde hace más tiempo. Redondea para cantidades pequeñas, evita duplicados y completa con otros grupos si faltan candidatos. Primero procura renovar las piezas respecto a la última publicación de un día anterior; las cuotas son orientativas, no obligan a repetir. Respeta categorías, materiales, existencias, estado activo e imagen válida. Las ventas existentes identifican productos por código de barras: solo los códigos únicos en el catálogo se utilizan para calcular más vendidos, evitando atribuir ventas a productos equivocados. Las ventas eliminadas no participan. No modifica ventas ni inventario.

El programador ejecuta `facebook:monitor` todos los días a las 08:00 CDMX: consulta la identidad del token (solo lectura), guarda un resultado seguro y avisa de token inválido, página incorrecta o problemas de conexión. No puede predecir la fecha de vencimiento ni confirmar permisos de escritura. Los rechazos, envíos inciertos y tres o más omisiones automáticas en 24 horas aparecen en **Avisos y resumen semanal**, también en la campana para usuarios con `manage_facebook`. Los avisos descartados vuelven a mostrarse al día siguiente si continúa el problema. No se envían correos ni WhatsApp y no hay reintentos de publicaciones inciertas. Una comprobación con más de 26 horas de antigüedad genera aviso de cron.

Cada lunes a las 08:05 CDMX, `facebook:monitor --weekly` guarda un resumen de la semana anterior (lunes a domingo), con publicadas, rechazadas, omitidas, inciertas, simuladas y las diez piezas más mostradas. El panel muestra el periodo móvil actual y los últimos ocho resúmenes guardados; una notificación interna anuncia el nuevo resumen. Ejecutar dos veces el comando actualiza el mismo reporte, sin duplicarlo.

Prueba controlada después de migrar: guardar plantillas y regla por horario, generar vista previa y usar **Simular envío**. Esto no contacta a Meta. `php artisan facebook:monitor --weekly` prueba el reporte sin contactar a Meta. `php artisan facebook:monitor` comprueba la conexión mediante GET, sin publicar. No ejecutar `facebook:dispatch` como prueba si hay horarios activos y envío real habilitado. La activación de horarios y los envíos reales permanecen bajo control del administrador.

## Referencias y calendario editorial de cuatro semanas

Las nuevas vistas previas añaden a cada foto su código real si la plantilla no lo
incluye, una invitación a consultar por WhatsApp y, si existe un teléfono válido en
Configuración Portada (`contact_phone`), un enlace a ese número. El mensaje usa la
palabra de activación configurada seguida de `: CODIGO referencia`. El texto
principal incluye las referencias de la selección y un enlace para iniciar el bot.
Sin teléfono válido se conserva la invitación, sin inventar un número. Las historias
verticales también muestran la referencia. No se modifican publicaciones históricas;
las vistas previas anteriores deben regenerarse porque cambia el texto y su huella.

Desde Publicaciones de Facebook > Calendario de 4 semanas, crear un plan con fecha
de inicio y uno de los horarios existentes. Se generan 28 días y 16 plantillas
editables. El plan inicia **en pausa** y puede previsualizarse y simularse sin
activarlo. Selección inicial:

| Día | Contenido | Ejecución |
| --- | --- | --- |
| Lunes | Piezas recién agregadas | Catálogo automático |
| Martes | Video corto mostrando una pieza | Preparación/publicación manual |
| Miércoles | Ideas para regalo | Selección variada automática |
| Jueves | Consejo de cuidado o materiales | Preparación/publicación manual |
| Viernes | Favoritos y más vendidos | Regla mixta con ventas reales de 30 días |
| Sábado | Empaque, reparación o experiencia de cliente | Preparación/publicación manual |
| Domingo | Piezas disponibles y atención | Historias automáticas |

El plan activo sustituye regla y destino de **ese horario**, manteniendo su hora,
cantidad, filtros y precio. No altera los otros horarios. En días manuales suspende
los envíos automáticos de ese horario y muestra una tarea en el calendario y en los
avisos/campana. Marcar la tarea completada es una confirmación del administrador;
no carga archivos ni publica videos, consejos o testimonios. Preparar contenido real,
verificar consejos y obtener autorización de clientes cuando corresponda.

Pausar el plan o llegar al final de sus 28 días devuelve el horario a su configuración
habitual: **no pausa la publicación automática general**. Se requiere el permiso de
publicar, servidor listo, primera publicación manual y ausencia de envíos inciertos
para activar. También deben estar activos la automatización general y el horario.
No se permite superponer dos calendarios activos en un mismo horario/periodo.
Cada día tiene notas, plantilla editable y botón de vista previa. Las entregas se
asocian al día y conservan estados individuales. Las claves de ocurrencia existentes
siguen impidiendo duplicar el mismo horario/fecha/hora, incluso al activar un plan.

Desplegar la migración aditiva `2026_12_07_000001_create_facebook_editorial_calendar`
con `php artisan migrate --force`, seguido de `php artisan view:clear` y
`php artisan config:clear`. No se activa ningún plan ni se cambia la programación
existente al migrar. El cron de schedule:run ya instalado es suficiente. Primero
revisar teléfono, generar un plan, previsualizar y simular sus días; activar solo
después de revisar el contenido. No ejecutar facebook:dispatch como prueba con
envío real habilitado.

## Historias de Facebook

La migración `2026_12_03_000002_add_facebook_stories` agrega destino, límite de historias, archivos privados y relación entre entregas. Los horarios y registros existentes conservan **Publicación** (`feed`): no se activan historias ni se alteran existencias o fotos del catálogo.

En cada horario, **Dónde publicar** permite elegir **Publicación**, **Historias** o **Publicación e historias**. **Máximo de historias** acepta 1–20 (inicialmente 3); se toman las primeras piezas de la selección, hasta ese máximo y sin superar las piezas disponibles. Cada pieza produce una historia independiente. En modo combinado se procesa primero la publicación y después las historias. Los filtros, reglas de selección, renovación diaria, permisos `manage_facebook` / `publish_facebook`, confirmación manual y bloqueo por resultados inciertos se reutilizan.

Cada historia es un JPEG vertical 1080×1920 con fotografía real completa (sin recortar), nombre de la pieza, nombre de la aplicación y precio opcional. Respeta ocultar precios, oro con precio a consultar y precios menores a $10 como **Puede variar**. El texto principal y las plantillas de descripción se utilizan en las publicaciones; las historias llevan el diseño vertical mostrado en su vista previa, sin añadir un caption aparte. Las fotos fuente deben ser JPEG/PNG válidas de hasta 10 MB y 16 megapíxeles para esta composición.

El servidor requiere **PHP GD con JPEG, PNG y FreeType** y la fuente DejaVuSans incluida por Dompdf (ya es dependencia del proyecto). Instalar GD para la versión real de PHP CLI y web; por ejemplo, en un servidor que usa PHP 7.4: `sudo apt install php7.4-gd`. Reiniciar el servicio PHP-FPM o Apache que utilice esa versión y comprobar `php -r 'var_dump(function_exists("imagettftext"));'`. No requiere Imagick ni servicios de IA. `storage/app/facebook-stories` debe ser escribible por el usuario de PHP/cron; nunca exponer esta carpeta mediante un enlace público.

Las imágenes generadas se conservan en almacenamiento privado con nombre UUID y SHA-256. La vista previa sirve exactamente los mismos bytes que se cargan a Meta y comprueba propietario y hash. No se modifican los originales. Los archivos permanecen para conservar la vista previa y diagnóstico; contemplar esta carpeta en respaldo y espacio disponible.

La vista previa ofrece **Solo publicación**, **Solo historias** y **Publicación e historias** cuando ambos destinos están preparados. Se puede publicar primero un destino y luego el otro, mientras no venza la vista previa; los destinos no seleccionados mantienen su estado. También se puede simular cada destino por separado. Los botones de destinos ya procesados dejan de mostrarse y el servidor rechaza reenvíos. Para disponer de ambas opciones, configurar el horario con **Publicación e historias** antes de generar la vista previa. Esta elección puntual no modifica el destino de los envíos automáticos del horario.

El envío sigue la [API oficial de historias de Meta](https://developers.facebook.com/documentation/video-api/page-stories-api): cargar una foto nueva en `/{page-id}/photos` con `published=false` y después llamar `/{page-id}/photo_stories` con su `photo_id`. Se usa el token de página del servidor, permisos `pages_manage_posts`, `pages_read_engagement`, `pages_show_list` y tarea `CREATE_CONTENT` de quien autorizó. No se reutiliza un ID de foto publicado en el feed. No se publican videos en esta versión.

Cada publicación e historia tiene registro, estado e IDs propios en el historial. El lote se reserva bajo bloqueo antes de cualquier HTTP; dos clics o dos ejecuciones del cron no lo vuelven a enviar. Si una entrega falla o es incierta se detienen las restantes, conservando los éxitos anteriores. Revisar **cada registro incierto** directamente en Facebook; no volver a enviar todo el lote para recuperar una historia fallida. Las reservas de un lote usan un plazo de revisión que contempla las cargas de todo el lote. La renovación diaria considera todas las piezas confirmadas de ese lote. Los reportes cuentan cada entrega (publicación o historia) y sus apariciones de productos por separado.

Despliegue Ubuntu desde la carpeta del proyecto:

```bash
php artisan migrate --force
php artisan view:clear
php artisan config:clear
```

Mantener el cron existente de `schedule:run` cada minuto. Para probar sin publicar: mantener la publicación automática pausada, elegir destino y máximo de historias, guardar, generar una vista previa del horario, revisar las imágenes verticales y pulsar **Simular** para el destino deseado. La simulación consume únicamente los destinos elegidos sin contactar a Meta. Para una prueba real controlada generar otra vista previa y confirmar **PUBLICAR** en el destino elegido; solo después activar los horarios deseados. No ejecutar `facebook:dispatch` como prueba con envío real y horarios activos.
# Videos verticales del catálogo

En **Publicaciones de Facebook → Crear video** se prepara un MP4 vertical con 3 a 6 piezas, tomando la regla, categorías y materiales de un horario guardado. Si es selección manual, se usan las primeras piezas hasta la cantidad solicitada. Los horarios pueden estar pausados: generar un video no los activa. El martes del calendario también tiene acceso a esta pantalla.

Cada pieza aparece cinco segundos, con transiciones de 0.6 segundos, material y referencia, sin precios. El cierre dura tres segundos e incluye el nombre de la aplicación y el teléfono configurado. El video es 1080 × 1920, H.264, sin música y descargable para subirlo manualmente como video o reel. No se llama a Meta ni se publica automáticamente. Generar o descargar no marca como completada la tarea del calendario.

## Instalar y desplegar los videos en Ubuntu

Desde `/var/www/punto_venta`, después de bajar los cambios:

```bash
sudo apt update
sudo apt install ffmpeg
/usr/bin/ffmpeg -version
composer dump-autoload -o
php artisan migrate --force
php artisan config:clear
php artisan view:clear
sudo -u www-data /usr/bin/ffmpeg -version
```

En el `.env` del servidor se puede fijar la ruta del ejecutable:

```env
FFMPEG_BINARY=/usr/bin/ffmpeg
```

Se requiere PHP GD con soporte TrueType, espacio para MP4 y permiso de escritura de `www-data` en `storage` y `bootstrap/cache`, como el resto de Laravel. Los archivos son privados en `storage/app/facebook-videos`; no requieren `storage:link`. El ejecutable descargado en el ambiente local Windows queda en `storage/app/ffmpeg` y no se incorpora al repositorio.

El cron de Laravel existente debe mantenerse, sin duplicarlo:

```cron
* * * * * cd /var/www/punto_venta && /usr/bin/php artisan schedule:run >> /var/www/punto_venta/storage/logs/scheduler.log 2>&1
```

La tarea `facebook:videos` procesa un pendiente por ejecución, mediante un bloqueo global y una transición condicional de estado. Se ejecuta en segundo plano y limita cada FFmpeg a diez minutos; una generación interrumpida se marca fallida tras veinte minutos. No reintenta videos ya terminados. Cada usuario puede tener un video en espera o generación a la vez, y solo puede consultar y descargar sus propios videos con el permiso existente de Facebook. Se revisa stock y foto tanto antes como después de generar: si cambian, se descarta el resultado.

Para una prueba controlada, crea un video desde el panel y espera al siguiente minuto. Para procesarlo inmediatamente, sustituye `ID` por el número de la dirección de la vista previa:

```bash
sudo -u www-data /usr/bin/php artisan facebook:videos --id=ID
```

En Laragon sin cron, ejecuta `php artisan facebook:videos` desde la carpeta del proyecto después de solicitarlo en el panel. Revisa la vista previa y descarga el MP4. Su publicación queda completamente bajo tu control. Los videos descargados conservan los datos del momento de creación: revisa disponibilidad y precios antes de compartirlos. Los archivos se conservan; incluye esta carpeta en tu política de espacio y respaldos.
