# Typebot para el número compartido de la joyería

Integración propia en Laravel 7 / PHP 7.4, separada del bot antiguo. No instala
el conector Typebot de OpenWA, que inicia conversaciones automáticamente.

## Comportamiento

- Desactivado inicialmente. No se cambia ninguna credencial existente.
- Solo la sesión seleccionada en Inicio de sesión recibe eventos.
- JOYERIA o JOYERIA: quiero información activa un chat. Se puede cambiar la palabra.
- Un saludo normal no crea un cliente, no guarda su texto y no llega a Typebot.
- Grupos, estados, mensajes viejos, multimedia entrante y eventos sin identificador se ignoran.
- SALIR/CANCELAR finaliza; AGENTE/ASESOR/HUMANO pausa sin reactivación por el cliente.
- Un administrador puede pausar, excluir o permitir una nueva activación. No fuerza mensajes.
- 30 minutos de inactividad terminan el flujo; el siguiente mensaje normal se ignora.
- Los mensajes del dueño desde el teléfono pausan un flujo activo, mediante message.sent.
  Esto depende de que el motor entregue ese evento y de que el trabajador esté funcionando.
  Una respuesta que ya está en proceso puede terminar antes de aplicar la pausa.
- Los identificadores privados @lid no equivalen al teléfono. Excluye también la fila @lid;
  no se intenta adivinar la identidad por los últimos dígitos.
- Fallos del proveedor o envíos inciertos pausan el bot sin reintentos automáticos.
- Configuración y pausa invalidan mensajes pendientes. Los chats en atención humana o
  excluidos conservan su estado al cambiar la configuración.

## Preparar Typebot

1. Crea un bot en tu instancia de Typebot y publícalo.
2. Configura un bloque de texto: Bienvenido a Joyería Colibrí. Elige una opción.
3. Añade un bloque Buttons / choice con opciones Catálogo, Horarios, Asesor.
4. En Catálogo envía la URL pública del catálogo de tu tienda; en Horarios coloca
   los datos reales; en Asesor indica Escribe AGENTE para atención personal.
5. Termina cada rama o vuelve al menú mediante conexiones del editor.
6. Copia el ID público de Share / Compartir (no el ID privado del editor).

Se soportan texto enriquecido a texto plano, entrada de texto, email, número,
teléfono, URL, fecha y opciones simples convertidas a números. No se ejecutan
scripts del navegador, cobros, formularios web, streaming, carga de archivos ni
burbujas multimedia. Un bloque no compatible pasa el chat a atenció humana.
La consulta por código devuelve únicamente datos públicos de productos activos con
existencias: descripción, código, material, categoría, precio público y enlace al
catálogo. No se consultan ni revelan costos de compra, proveedores, saldos, apartados
o datos privados de clientes. Esas consultas requieren una integración posterior
que verifique al comprador.

### Plantilla en español con consulta por código

Importa `docs/plantillas/typebot-joyeria-colibri-importar.json` como un bot nuevo en
Typebot. Contiene siete opciones: consultar por código, catálogo, regalos, búsqueda
de piezas, consulta de reparación, ubicación/horarios y asesor. Revisa la vista
previa, publica y copia su nuevo ID público a `/whatsapp/typebot`. No basta con
importar: el flujo debe estar publicado y el panel debe usar ese ID.

El archivo de importación es una copia portátil sin IDs de instalación. Las
coordenadas del diagrama son números, incluidos los valores negativos; guardarlos
como texto causa `input validation failed`. El archivo anterior terminado en
`-prueba.json` también conserva el flujo con esas coordenadas corregidas.

Al iniciar el chat, Laravel proporciona nombre de tienda, enlace del catálogo,
ubicación, horarios y teléfono desde APP_NAME/APP_URL y Configuración de portada.
Los valores de ejemplo de la plantilla solo permiten previsualizarla en la web;
por WhatsApp se sustituyen por la configuración real. Los regalos y búsquedas
recogen preferencias y muestran un resumen al cliente; no crean oportunidades,
ventas ni reparaciones en el punto de venta. El cliente comparte el resumen al
solicitar atención personal.

Después de la activación, la opción 1 solicita un código exacto. Su entrada usa la
variable con ID `colibriCodigoProducto`: conservar ese ID al editar la plantilla.
Laravel resuelve la consulta directamente, sin publicar una API de inventario ni
dar acceso a la base de datos a Typebot; después devuelve el flujo al menú. Esta
consulta real funciona en WhatsApp, no dentro del Preview web de Typebot.

También puede escribirse `CODIGO ABC123` en un chat activo o iniciar con
`JOYERIA: CODIGO ABC123` (sustituir JOYERIA por la palabra configurada). Un código
aislado o el comando CODIGO no activa conversaciones personales. MENU reinicia el
menú dentro de un chat activo, AGENTE pasa a atención humana y SALIR finaliza.
Si el código es ambiguo o no está disponible, se informa sin elegir una pieza al
azar. Las piezas de oro que no son broqueles muestran precio a consultar; los
precios menores a $10 dicen Puede variar. No se muestran unidades internas exactas.

Las selecciones numéricas conservan el valor interno de los botones cuando difiere
de su etiqueta. Se pide texto enriquecido a Typebot y se admite también una
respuesta de texto Markdown. Si hay una respuesta vacía o un error, el chat pasa
a atención humana y muestra un diagnóstico seguro en `/whatsapp/typebot`, sin
guardar respuestas privadas del proveedor ni credenciales. Tras corregirlo,
seleccionar Permitir nueva activación y volver a enviar la palabra de activación.

Al desplegar estos cambios, reiniciar el trabajador de Typebot (si está en primer
plano, Ctrl+C y ejecutar nuevamente el comando de queue:work de abajo). No se
requieren migraciones nuevas y no se envían mensajes ni se activa el bot al importar.

## Configuración y despliegue

Respalda la base y .env. Publica estos cambios del proyecto punto_de_venta.
Ejecuta solo la nueva migración para no mezclar migraciones históricas pendientes:

    php artisan migrate --path=database/migrations/2026_11_12_000001_create_whatsapp_typebot_tables.php --force

Genera un secreto independiente (no la clave de integración):

    openssl rand -hex 32

En .env de punto_de_venta:

    APP_URL=https://tu-dominio-del-punto-de-venta
    OPENWA_WEBHOOK_SECRET=secreto-generado
    TYPEBOT_API_TOKEN=

El token de Typebot solo es necesario si tu bot lo requiere; no se almacena en
campos de pantalla. Conserva OPENWA_URL, OPENWA_SYSTEM_KEY y la sesión existente.
No publiques secretos y conserva APP_KEY: los datos transitorios se cifran con ella.

    php artisan config:clear
    php artisan queue:work typebot --queue=whatsapp-typebot --tries=1 --timeout=90 --sleep=1

Mantén UN trabajador para esta cola (Supervisor/systemd en producción); no añadas
otros consumidores ni cambies retry_after=180. Supervisa que esté vivo. El receptor
solo encola y responde rápido. No hay tareas programadas ni mensajes de prueba
enviados al activar. Los timeouts se hacen cumplir con pcntl en Linux.

En el panel, Configuraciones > Chatbot Typebot:

1. Selecciona la sesión de la joyería en Inicio de sesión.
2. Completa origen HTTPS, ID público, palabra e inactividad.
3. Pulsa Registrar webhook en OpenWA. APP_URL debe ser público HTTPS; OpenWA
   necesita poder conectar al receptor. No desactives su protección de URLs locales.
4. Deshabilita Typebot Connector y otros respondedores automáticos para ese número
   en OpenWA. No basta con este módulo si otro plugin responde a todos.
5. Activa desde este panel y prueba primero con un número de pruebas autorizado.

La ruta existente /api/whatsapp/webhook verifica X-OpenWA-Signature
(sha256=HMAC del cuerpo original), la sesión y el evento firmado. Sin secreto
rechaza con 503; firma incorrecta 401; otra sesión 403. No admite el webhook antiguo
sin firma. La inscripción se hace con las rutas de integración de OpenWA ya añadidas.

Las tablas nuevas no alteran clientes, ventas, apartados ni historial antiguo.
Solo se almacena el estado de chats activados/excluidos; los cuerpos de mensajes
se cifran mientras están pendientes y se borran al terminar. Huellas de deduplicación
evitan responder dos veces a una misma entrega. No se reintentan envíos de resultado
desconocido; un error requiere revisión y reactivación humana.

Si usas comunicaciones por HTTP entre servidores, configura HTTPS antes de manejar
credenciales y conversaciones reales. El endpoint Typebot exige origen público HTTPS.

## Comprobar sin enviar mensajes reales

    php vendor/bin/phpunit --filter Typebot

Las pruebas crean SQLite en memoria y simulan HTTP de Typebot y OpenWA. La base
real y los destinatarios reales no se usan.

## Desactivar

Selecciona Desactivado en Chatbot Typebot. Conserva el webhook: el receptor
verifica la firma y descarta los eventos sin almacenarlos. El envío manual de PDF
de ventas y apartados sigue funcionando. No uses queue:retry para eventos con
resultado incierto y no borres tablas si contienen trabajos pendientes.
