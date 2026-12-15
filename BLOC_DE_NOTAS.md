# Bloc de notas — TuAcademia (nombre provisional)

Para Dimitry. Escrito en español sencillo. Última actualización: 7 de diciembre de 2026 (ver **«Eliminar mi cuenta»**, al final) (ver **Conector con el Panel Tukán Central: dos consultas de solo lectura para el bot de soporte**, al final; antes: **App de iPhone, tercera parte: sin plan, demo ni periodo de prueba**, al final; antes: **App de iPhone, segunda parte** y **Súper usuario por el login normal**).

---

## 1. Qué es

**TuAcademia** es el sistema de **Tukán Software** para **academias**: de baile, de música, de natación y escuelas deportivas.
Sirve para llevar los alumnos, los cursos y horarios, la asistencia, las **pensiones** (con recordatorio por WhatsApp),
los pagos por **DeUna**, transferencia o tarjeta, los **niveles** con examen y certificado, los **recitales** y las **clases particulares**,
y tiene un **portal para los padres**.

- Dirección provisional: **https://tuacademia.tukanec.com**
- Repositorio: **qfcorp/tuacademia** (aparte de TuVocalía; se instala aparte en el VPS).

## 2. De dónde sale

Es una **copia de TuVocalía v38** (rama `v38-apps`, la más nueva, con las apps Android y sus pruebas).
TuVocalía ya tenía casi todo lo de escuelas (alumnos, grupos, asistencia, mensualidades, profesores, evaluaciones,
portal de padres, cinturones de artes marciales). Sobre eso se hizo TuAcademia.

- **No se copió**: la base de datos, las fotos, los respaldos, la llave de firma de Android, el APK, `app/config.php`
  ni los manuales en PDF (tenían la marca TuVocalía y pesaban 141 MB).
- La rama `main` de TuVocalía no tenía nada que no estuviera en `v38-apps` (el flujo de GitHub Actions ya venía).
- No se tocó nada del repositorio de TuVocalía.

## 3. Qué se cambió

1. **Marca**: dice **TuAcademia** en todo lo visible (sitio, encabezados, portada, correos, manifiesto de la app, manual).
   Empresa: **Tukán Software**. Correo de soporte: `soporte@tuacademia.tukanec.com`.
2. **Producto academia**: en `app/bootstrap.php` está el interruptor `'producto' => 'academia'`.
   - Toda cuenta nueva es **academia** (aunque alguien mande "liga", el sistema la crea como academia).
   - Se **apagan** (sin borrar el código): ligas, campeonatos, equipos, árbitros, vocales, delegados, carnet del jugador,
     venta de entradas, olimpiadas y federaciones. Esas páginas no se abren y no salen en el menú ni en la portada.
   - Para volver a tener todo como TuVocalía: en `app/config.php` poner `'producto' => 'ligas'`.
3. **Palabras de academia**: "curso" en vez de "grupo", "disciplina" en vez de "deporte", "pensión" en vez de "mensualidad".
   En baile y música además: "clase" en vez de "entrenamiento", "salón" en vez de "cancha", edades en vez de "Sub-10".
   Las escuelas de fútbol siguen con sus palabras de siempre.
4. **Ficha del alumno**: "posición" y "pie hábil" solo salen si la academia tiene deportes de equipo.
   Nuevos campos: **instrumento** (música), **talla de vestuario** (baile), **carril** (natación) y **nivel actual**.
5. **Planes nuevos** (provisionales, se cambian en Superadministrador → Ventas → Planes):

   | Plan | Mes | Semestre (paga 5, recibe 6) | Año (paga 10, recibe 12) |
   |---|---|---|---|
   | **Básico** | $19 | $95 | $190 |
   | **Completo** | $29 | $145 | $290 + dominio propio |

   - Básico: alumnos, cursos, asistencia, pensiones, portal de padres, avisos, DeUna, Mensajes de hoy y niveles con certificado.
   - Completo: todo (recitales, clases particulares, Payphone, profesores y rol de pago, evaluaciones, tienda, contabilidad, videos…).
   - **Prueba gratis de 7 días** (registro abierto: la academia se crea sola desde la página).
   - Los planes de TuVocalía quedan guardados pero apagados.
6. **App de Google Play: APAGADA** (como en TuSalón). Todo el código está, pero nadie ve precios ni botones de Google.
   Se enciende en `app/config.php` con `'google_play' => true` cuando se decida.
7. **Apps Android**: (13 nov 2026) la app de Google Play es `com.tukansoftware.tuacademia` (tukan-apps), firmada con la **llave de subida
   de Tukán** (su huella ya va en `app/play.php`). Se enciende con `sudo bash /var/www/tuacademia/vps/app_android.sh` y la cuenta del
   revisor se crea con `app/revisor_google.php crear` (ver README_GITHUB.md «App de Android para Google Play»). APK directo: `com.tukan.tuacademia.directo`.
8. **Demo**: en el producto academia la demostración es una **academia de baile y música** (ya no hay liga de demostración).

## 4. Qué se agregó

### Disciplinas nuevas
- **Baile y danza**: ballet, contemporáneo, jazz, salsa, bachata, ritmos latinos, urbano (hip hop, breaking), folclor, tap, danza árabe y "otro estilo".
- **Música**: piano, guitarra, canto, violín, batería, bajo, ukelele, teoría y solfeo, y "otro instrumento".
- Cada una trae sus **tests** (flexibilidad, giros, lectura a primera vista, escalas con metrónomo…), **habilidades** y **ejercicios** para planificar las clases.
- Se venden como módulos ("Baile y danza", "Música") igual que los deportes.

### Niveles con examen y certificado (para cualquier disciplina)
- Se generalizó el sistema de cinturones de artes marciales a **niveles**. Mismo funcionamiento: examen con cobro, resultados, acta y **certificado con código QR** que cualquiera verifica.
- Niveles de fábrica (cada academia los puede cambiar):
  - **Baile**: Iniciación, Básico, Intermedio, Avanzado, Pre-profesional.
  - **Música**: Nivel 1 a Nivel 6.
  - **Natación**: Matronatación (bebés), Adaptación al agua, Nivel 1 Flotación, 2 Crol, 3 Espalda, 4 Pecho, 5 Mariposa, Pre-competitivo, Competitivo.
  - Deportes: Iniciación, Básico, Intermedio, Avanzado, Competitivo. Artes marciales: sus cinturones de siempre.
- Un alumno puede tener nivel en varias disciplinas (por ejemplo, ballet y piano).

### Recitales y presentaciones (plan Completo)
- Crear el evento (recital, presentación, festival, audición o clase abierta).
- Agregar las **coreografías u obras**; si se elige un curso, sus alumnos entran solos. Cada participante con su **talla** y su **papel** (ej: solista).
- **Ensayos** (para todos o para una coreografía), que los padres ven en su portal.
- **Cobros**: inscripción (una sola vez por alumno) y vestuario (por coreografía; cada una puede tener otro valor). Un botón los carga a todos y no duplica.
- Imprimir el **programa** y la **lista de participantes con tallas** (para pedir el vestuario).

### Clases particulares con paquetes (plan Completo)
- Paquetes de **4, 8 y 12 clases** (con precio, días de vigencia y disciplina; se pueden crear otros).
- Vender un paquete a un alumno (se carga el cobro) y armar su **horario 1 a 1** con el profesor (avisa si el profesor ya tiene clase a esa hora).
- **Clases del día**: un toque en ✅ Vino / ❌ Faltó / 📞 Avisó. La clase **se descuenta sola** del paquete. Si faltó sin avisar también se descuenta (se puede cambiar en Parámetros).
- Avisa cuando se termina el paquete y lista los paquetes por terminar, con botón de WhatsApp para ofrecer el siguiente.
- El padre ve en su portal cuántas clases le quedan.

### Cobros
- **DeUna**: en Parámetros se pone el celular de DeUna de la academia. El padre, desde su portal, marca lo que paga (puede ser varios valores juntos), paga por DeUna o transferencia y **sube una sola foto del comprobante**. La academia lo aprueba en **Pagos → Comprobantes** y sale **un recibo** por todo.
- **Payphone** (pago con tarjeta de los padres, plan Completo): **hecho**, igual que en TuSalón. Cada academia pone su Token y Store ID en Parámetros; el padre paga en la cajita de Payphone y al volver el sistema le pregunta a Payphone si se aprobó y por cuánto; si coincide, se cobra y sale el recibo. Probado con un Payphone simulado (aprobado, cancelado, monto distinto, repetido). **Falta probarlo con claves reales**.
- **Mensajes de hoy** (recordatorio de pensiones): pantalla con las familias que tienen pensiones que vencen en los próximos **3 días** (se puede cambiar) o ya vencidas, **un mensaje por familia** (si tiene varios hijos van juntos), listo con saludo, valores, DeUna, datos de transferencia y el enlace al portal. Un toque abre WhatsApp con el mensaje escrito y queda **marcado como enviado**. El menú muestra cuántos faltan. Lo que tiene un comprobante en revisión no sale.
  No es automático (para enviar solo hace falta WhatsApp oficial pagado): lo envía la persona de la academia desde su celular.

### Natación: qué existía y qué se agregó
- **Ya existía (TuVocalía)**:
  - En **ligas**: campeonatos de natación por pruebas (libre, espalda, pecho, mariposa, combinado y relevos), por edad y rama, con **series y carriles**, tiempos al centésimo, medallero y puntos por club (`app/pruebas.php`).
  - En **escuelas**: natación como deporte del grupo, con tests (25 m libre, 50 m libre, 25 m espalda, 25 m pecho, nado continuo 12 minutos), habilidades (crol, espalda, pecho, mariposa, salidas, virajes, respiración), ejercicios por andariveles y **competencias con marca y medalla** (Alumnos → Competencias).
- **Se agregó para escuelas de natación**: los **niveles** de fábrica (de matronatación a competitivo) con examen y certificado, el **carril** de cada alumno en su ficha, el lugar "Piscina" en los cursos, y "festival" como evento para las muestras.
  Lo que no se agregó: torneos internos con carriles dentro de la academia (eso sigue siendo del producto de ligas).

### Fútbol y deportes en modo academia
Funcionan igual que en TuVocalía (grupos por categoría Sub-N, asistencia, evaluaciones, divisiones formativas, partidos del club, cinturones, competencias). Probado. Lo que **les falta** en TuAcademia:
- No pueden mandar un grupo a jugar en una liga (las ligas están apagadas).
- No tienen torneos internos (copa de la escuela) con tabla: solo los partidos del club.
- El manual de escuelas todavía habla de "escuela deportiva" en varias partes.

## 5. Archivos nuevos o con cambios importantes

| Archivo | Qué tiene |
|---|---|
| `app/academia.php` | Todo lo nuevo: disciplinas, palabras, niveles, mensajes, DeUna, Payphone, recitales, paquetes, demo |
| `app/admin/mensajes.php` | Pantalla "Mensajes de hoy" |
| `app/admin/recitales.php` | Recitales y presentaciones |
| `app/admin/particulares.php` | Clases particulares y paquetes |
| `public/payphone.php` | A donde vuelve el padre después de pagar con Payphone |
| `app/publico/landing_academia.php` | Portada de venta para academias |
| `app/db.php` → `esquema_v34()` | Tablas nuevas (`acad_*`) y campos nuevos; planes de TuAcademia |
| `pruebas/academia/prueba_academia.py` | Pruebas de todo lo nuevo |
| `app/tukan_central.php` + `public/tukan_central.php` | Conector con el Panel Tukán Central, protocolos v1 y v2 (§12) |
| `app/cuentas_super.php` | Funciones de las cuentas (crear demo, pagos, anular, alargar, suspender…) que usan el súper panel y el conector (§12.1) |
| `vps/conectar_central.sh` | Comando para conectar con el Panel Tukán Central en el VPS (§12) |
| `pruebas/tukan_central/prueba_central.py` y `prueba_central_v2.py` | Pruebas del conector (v1 y v2) |

## 6. Cómo correr las pruebas (en una computadora, nunca en el servidor)

```bash
cd tuacademia
bash pruebas/v38/reiniciar.sh                    # base nueva (modo academia) y servidor en http://127.0.0.1:8196
python3 pruebas/academia/prueba_academia.py      # todo lo nuevo de TuAcademia
bash pruebas/v38/reiniciar.sh && python3 pruebas/academia/prueba_arreglos_14oct.py   # arreglos del 14-oct y avisos por Telegram (§13)
python3 pruebas/v38/recorrido.py 1500            # abre todas las páginas de todos los paneles buscando errores de PHP

TA_PRODUCTO=ligas bash pruebas/v38/reiniciar.sh  # modo ligas (como TuVocalía) con Google Play encendido
python3 pruebas/v38/prueba38.py                  # apps Android y cobro con Google Play (simulado)
python3 pruebas/v38/navegador38.py               # Chromium de verdad con el cobro de Google simulado

bash pruebas/v38/reiniciar.sh && python3 pruebas/tukan_central/prueba_central.py      # conector del Panel Tukán Central, v1 (§12)
bash pruebas/v38/reiniciar.sh && python3 pruebas/tukan_central/prueba_central_v2.py   # conector del Panel Tukán Central, v2 (§12.1)
```

Resultados del 13 de octubre de 2026:
- `prueba_academia.py`: **236/236**. `navegador_academia.py`: **19/19**.
- `prueba38.py`: **100/100** (modo ligas). `navegador38.py`: **13/13** (Chromium 141).
- `prueba_central.py` (Panel Tukán Central, v1): **125/125** en modo academia y **121/121** en modo ligas.
- `prueba_central_v2.py` (Panel Tukán Central, v2): **343/343** en modo academia y **338/338** en modo ligas (con el anexo A: pausar y papelera).
- `recorrido.py`: **11.074 páginas, 0 con error de PHP**.

Seguridad de usuarios (21-oct-2026, igual que en TuVocalía): el perfil tiene que estar en `perfiles_para()` de la cuenta al crear
y al cambiar (si no, error y no se guarda nada; antes quedaba «Administrador»), y siempre queda al menos 1 Administrador activo
por academia, escuela o liga. Prueba: `python3 pruebas/usuarios/prueba_usuarios.py` (43/43). Detalle en `README_GITHUB.md`.

## 7. Cómo instalar en el servidor (VPS del ERP)

TuAcademia va **aparte** de TuVocalía: carpeta `/var/www/tuacademia`, contenedor `tuacademia-php`, nginx en el puerto
interno **8096** (TuVocalía usa 8095) y PHP en el **9086**. Base de datos nueva (no se copian datos de TuVocalía).
Las instrucciones paso a paso están en **`vps/vps/INSTRUCCIONES.txt`**. Resumen (PuTTY en el VPS, una línea a la vez):

```
cd
git clone https://github.com/qfcorp/tuacademia.git
sudo bash tuacademia/vps/vps/vps_0_revisar.sh
sudo bash tuacademia/vps/vps/vps_1_preparar.sh
sudo bash tuacademia/vps/vps/vps_2_codigo.sh
```

Después, en **Cloudflare** (navegador): Networks → Tunnels → el túnel del VPS → Public hostname → Add:
`Subdomain: tuacademia`, `Domain: tukanec.com`, `Type: HTTP`, `URL: 127.0.0.1:8096`.

Para actualizar: `cd tuacademia && git pull && cd .. && sudo bash tuacademia/vps/vps/vps_2_codigo.sh`.
(Los comandos no llevan tildes ni ñ, para que se puedan pegar desde el celular.)

## 8. Pendientes

- [ ] **Elegir el nombre definitivo** (ver sección 11) y cambiarlo: Ajustes → Marca, `vps/vps/comun.sh` (SITIO), Cloudflare, Android.
- [x] ~~Llave de firma de Android nueva~~ (13 nov 2026: la app usa la llave de subida de Tukán; falta solo la huella de Google después de la primera subida).
- [ ] **Ícono de la app** de academia (el actual es la pelota de "LIGAS") y capturas para Google Play.
- [ ] **Probar Payphone con claves reales** de una academia (está hecho y probado con un simulador).
- [ ] **Manual en PDF** nuevo (`Manual-TuAcademia-Academias.pdf`); el manual en la web ya tiene la sección 31 de academias. Revisar el texto del manual (todavía dice "escuela deportiva" en varias partes) y las traducciones (inglés, francés, portugués e italiano no tienen los textos nuevos).
- [ ] **Recordatorio automático por WhatsApp** (sin tocar nada): necesita la API oficial de WhatsApp (pagada, unos $0,01 por mensaje). Hoy es "con un toque". (Por **Telegram** ya es automático: §13.)
- [ ] **Bot de Telegram en el servidor**: para que funcionen los avisos a los padres hay que poner el token y el usuario del bot en Superadministrador → Ajustes → Bot de Telegram (§13.4).
- [ ] **Comisión de Payphone**: hoy la academia recibe el pago completo en su cuenta de Payphone; no se cobra comisión de Tukán por esos pagos.
- [ ] Revisar los **precios** provisionales ($19 / $29) y qué va en cada plan.
- [ ] Torneos internos de la academia (fútbol, natación) con tabla o carriles, si los piden.
- [ ] Encender la app de **Google Play** cuando se decida: `sudo bash /var/www/tuacademia/vps/app_android.sh` (pone `'google_play' => true`).
- [ ] Correos de bienvenida y avisos: revisar que el texto hable de academias (algunos todavía dicen "liga o escuela").

## 9. Apps Android: llave de firma nueva

> (13 nov 2026) Ya no hace falta para Google Play: la app `com.tukansoftware.tuacademia` se firma con la llave de subida de Tukán
> (repositorio tukan-apps). Esta sección queda solo para un APK directo propio.

TuAcademia **no** usa la llave de TuVocalía. Para crear la nueva (en una computadora con Java, una sola vez):

```
keytool -genkeypair -v -keystore android/firma/tuacademia.keystore -alias tuacademia -keyalg RSA -keysize 2048 -validity 10000
keytool -list -v -keystore android/firma/tuacademia.keystore -alias tuacademia
```

- Guardar el archivo `.keystore` y su clave en un lugar seguro (**no** va a GitHub; está en `.gitignore`).
- Copiar la línea **SHA256** que muestra el segundo comando y ponerla en `app/config.php` del servidor: `'huella_firma' => 'AA:BB:…'`.
- En GitHub (Settings → Secrets → Actions) crear el secreto `TV_CLAVE_FIRMA` con la clave, y subir el keystore como indique el flujo `android.yml`.

## 10. Resultado de las pruebas (13-oct-2026)

| Prueba | Modo | Resultado |
|---|---|---|
| `pruebas/academia/prueba_academia.py` (todo lo nuevo: baile, música, natación, niveles y certificado, recital y vestuario, paquetes de clases, DeUna, Payphone simulado, Mensajes de hoy, demo, portal de padres) | academia | **236/236** |
| `pruebas/academia/navegador_academia.py` (Chromium: sin errores de JavaScript, sin scroll de lado en el celular, botón de WhatsApp, cajita de Payphone) | academia | **19/19** |
| `pruebas/v38/prueba38.py` (apps Android y Google Play simulado) | ligas | **100/100** |
| `pruebas/v38/navegador38.py` (Chromium con la Digital Goods API simulada) | ligas | **13/13** |
| `pruebas/v38/recorrido.py` (abre todas las páginas: súper, liga, escuela, 3 academias, 2 portales de padres, público) | academia | **11.074 páginas, 0 errores de PHP** |
| `pruebas/tukan_central/prueba_central.py` (conector del Panel Tukán Central v1, ver §12) | academia | **125/125** (en modo ligas: **121/121**) |
| `pruebas/tukan_central/prueba_central_v2.py` (conector del Panel Tukán Central v2, ver §12.1) | academia | **343/343** (en modo ligas: **338/338**; con el anexo A) |

Las pruebas de la v38 (Google Play) se corren en modo **ligas** porque en TuAcademia la app de Google Play está apagada.
Lo que **no** se pudo probar: Payphone con claves reales (no hay cuenta de prueba), compilar las apps Android (no hay llave ni SDK de Android aquí).

## 11. Nombres candidatos (para que Dimitry elija)

| Nombre | A favor | En contra |
|---|---|---|
| **TuAcademia** | Dice exactamente lo que es; sirve para baile, música, natación y deportes | Largo; "academia" suena formal |
| **TuClase** | Corto, fácil de recordar; sirve para clases grupales y particulares | Puede sonar a colegio |
| **TuEscuela** | Muy claro para escuelas deportivas | Suena a colegio; choca con "escuelas" de TuVocalía |
| **TuAula** | Corto, suena a música y estudio | Menos claro para natación y deportes |
| **TuMaestro** | Cálido, va bien con música y baile | Se centra en el profesor, no en la academia |

Todos siguen el estilo de la familia Tukán (TuPass, TuVocalía, TuSalón, TuGuardería). Antes de elegir, revisar que el dominio
`.com` / `.ec` y el usuario en Instagram y Facebook estén libres.

## 12. Conexión con el Panel Tukán Central (panel.tukanec.com)

Desde el **Panel Tukán Central** se ven las cifras de TuAcademia y se entra como superadministrador con un clic, sin escribir la clave
(protocolo v1, igual para todos los programas Tukán). Con el **protocolo v2** (§12.1) el panel también ve y atiende las
solicitudes, las academias, los pagos y las finanzas.

- **Código**: `app/tukan_central.php` (toda la lógica, igual que en TuVocalía) y `public/tukan_central.php` (la dirección `/tukan_central.php`).
- **Conectar** (PuTTY en el VPS). Primero actualizar el programa (trae el conector y deja el comando en `/var/www/tuacademia/vps/`):
  ```
  cd tuacademia && git pull && cd .. && sudo bash tuacademia/vps/vps/vps_2_codigo.sh
  sudo bash /var/www/tuacademia/vps/conectar_central.sh ID SECRETO URL
  ```
  (el segundo comando, con el ID y el SECRETO, lo muestra el panel central para copiar y pegar). Guarda la configuración en
  `/var/www/tuacademia/data/tukan_central.env` (no va a GitHub), se prueba solo y dice **OK** o el error. Se puede repetir sin problema.
- Sin configurar, `/tukan_central.php` responde **404** (código `sin_configurar`) y todo sigue igual.
- **Entrar desde el panel**: si ese correo no existe como superadministrador, se crea solo (con una clave al azar que nadie sabe).
  Si el correo ya es de una academia (cliente), **no** se convierte en super: se rechaza. Arriba en el panel aparece **← Panel Tukán**.
  Queda anotado en la bitácora: "Entró desde el Panel Tukán Central".
- **Cifras que ve el panel**: solo las **academias** (las demos del sistema no cuentan, y una liga que haya quedado de TuVocalía
  tampoco, porque no es cliente de TuAcademia) en **prueba** (los 7 días gratis), **activas** (pagadas con más de 7 días o sin
  fecha de vencimiento), **por vencer** (pagadas, 7 días o menos), **vencidas** (en días de gracia o ya bloqueadas) y
  **suspendidas** (desactivadas por el super); academias nuevas en 30 días; lo cobrado por suscripciones este mes y el anterior;
  pruebas que vencen en 7 días; pagos vencidos (solo de academias que ya pagaban, no de pruebas). Y estas 8 cifras:
  - **Academias** (todas, sin la demo) · **Alumnos activos** · **Cursos activos**
  - **Clases este mes**: clases de los cursos + clases particulares dadas
  - **Asistencias este mes**: alumnos presentes o atrasados en las clases de los cursos + clases particulares a las que fue el alumno
  - **Pensiones cobradas este mes**: pensiones mensuales pagadas este mes (cuántas, por fecha de pago)
  - **Profesores** (activos) · **Usuarios** (activos: super y usuarios de las academias)
- **Solo desde el panel central** (opcional): `sudo bash /var/www/tuacademia/vps/conectar_central.sh --solo-central 1`.
  El superadministrador ya no entra con su clave (ve un mensaje con el enlace al panel). Las academias, profesores y padres siguen igual.
- **Emergencia** (el panel central no funciona): `sudo bash /var/www/tuacademia/vps/conectar_central.sh --solo-central 0`
  y entrar con correo y clave. Si ese super lo creó el panel central (no tiene clave), ponerle una:
  `sudo docker exec -it -u www-data tuacademia-php php /var/www/tuacademia/app/crear_admin.php`.
  Apagar todo el conector: `sudo bash /var/www/tuacademia/vps/conectar_central.sh --desconectar`.
- **Pruebas** (cada una con la base nueva): `bash pruebas/v38/reiniciar.sh && python3 pruebas/tukan_central/prueba_central.py`
  (v1: **125/125**, modo academia) y `bash pruebas/v38/reiniciar.sh && python3 pruebas/tukan_central/prueba_central_v2.py` (v2 con el anexo A: **343/343**).
  En modo ligas: `TA_PRODUCTO=ligas bash pruebas/v38/reiniciar.sh && python3 pruebas/tukan_central/prueba_central.py` (**121/121**)
  y lo mismo con `prueba_central_v2.py` (**338/338**).

### 12.1 Protocolo v2: lo que el panel central ve y hace

El contrato está en `tukan-central/docs/PROTOCOLO_V2.md`. El panel **pide** y TuAcademia **hace**, con las mismas funciones que usa
el súper panel (`app/cuentas_super.php`). Todo lo que cambia algo queda en la **Bitácora** con «Panel Tukán Central · Dimitry <correo>».
El mismo `app/tukan_central.php` sirve para TuVocalía; en modo academia solo cuentan las **academias**.

- **Clientes**: todas las academias (sin la demo del sistema) con su estado: *prueba*, *por vencer* (pagada, vence en 0 a 7 días),
  *activo* (más de 7 días o sin fecha), *vencido* (incluye los días de gracia) o *suspendido*; plan, fechas, dueño, pagos, alumnos y
  cursos, vendedor y de dónde vino. Los números son los mismos del «estado».
- **Ficha de la academia**: pagos, solicitudes abiertas, últimas acciones, notas internas, mensajes de WhatsApp listos y botones.
- **Solicitudes** (la bandeja del panel): pedidos de demo, **registros nuevos** (la prueba gratis de 7 días), comprobantes de pago,
  tickets de soporte, protección de datos (LOPDP), pagos automáticos (tarjeta, Google Play), seguimiento de pruebas (faltan 2 días,
  vence hoy, terminó sin pagar), renovaciones (vence en 5 días o ya venció), dominio gratis por registrar, comisiones de vendedores
  por pagar y cobros con tarjeta por transferir. Los recordatorios atendidos desde el panel se guardan en `tukan_central_atenciones`.
- **Finanzas**: lo cobrado por mes (por plan, por tiempo y por forma de pago), lo devengado, la gestión de cobros con tarjeta y los
  costos que el programa conoce (comisión de Plux, comisiones de vendedores y la comisión de Google Play, estimada en 15 %).
- **Operaciones** desde el panel: crear demo (siempre academia), alargar prueba, registrar pago, anular pago, aprobar o rechazar
  comprobante, suspender, reactivar, cambiar plan, clave nueva del dueño, nota interna, atender solicitud y responder ticket. Si el panel
  repite una operación (por ejemplo porque se cortó la red), TuAcademia **no** la hace dos veces (tabla `tukan_central_operaciones`).
- **Entrar a una pantalla exacta**: el panel puede abrir directo la ficha de una academia (`/admin.php?p=ligas&editar=12`).
- **Arreglos que vinieron con el v2** (también en las pantallas del súper):
  - **Suspender ya es de verdad**: la academia suspendida ve «Cuenta suspendida. Comuníquese con…», no puede guardar cambios y su página
    pública se oculta. Sus datos se guardan. Reactivar la deja como estaba.
  - **Eliminar un pago** (Ventas) devuelve la fecha de vencimiento a la del pago anterior.
  - **Alargar la demo** (Embudo) ya no pone en demo a una academia que paga, y permite de 1 a 90 días.
  - Cada cuenta guarda **de dónde vino** (`origen`: registro, pedido de demo, súper o panel central) y tiene **notas internas**.
- **Límite**: 120 pedidos por minuto por conexión y 30 rechazados por minuto (después responde 429 «espere un minuto»).
- **En el VPS** no hay que hacer nada nuevo: basta con actualizar el programa. `conectar_central.sh --probar` dice «Protocolo v2: si».

### 12.2 Anexo A (15 oct 2026): pausar y borrar clientes desde el panel central
Pedido de Dimitry: «en clientes se debería poder borrar o pausar por algún motivo». Código en `app/papelera.php` (igual en TuVocalía
y TuAcademia) y las operaciones en `app/tukan_central.php`. Todo queda en la **Bitácora** («Panel Tukán Central · Dimitry <correo>»)
y se puede repetir sin miedo (misma `operacion_id` → no se hace dos veces).
- **Pausar** (`pausar`): se elige el tipo (*falta de pago*, *a pedido del cliente*, *en revisión*, *uso indebido* u *otro*) y se escribe
  el motivo (3 a 300 letras). Es la suspensión de verdad (`activa = 0`) con `suspendida_tipo` y `suspendida_motivo`.
  - Los usuarios de la academia (administrador, profesores; en modo ligas también vocal, árbitro y delegado) ven **«Tu cuenta está pausada»** con el motivo y el botón de
    WhatsApp de Tukán (Ajustes → WhatsApp de ventas). Con *en revisión* o *uso indebido* ven un texto general, no el motivo.
  - Sus clientes (página pública, familias, pagos, carnés, entradas…) ven **«temporalmente no disponible»**.
  - **Reactivar** la quita. *Suspender* (sin tipo) sigue igual que antes: aviso arriba, solo lectura y la página pública da 404.
- **Borrar** (`borrar_cliente`): hay que escribir el **nombre exacto** (o el id) y el motivo.
  1. Se guarda una **copia completa** de la cuenta en `data/borrados/<id>_<AAAAMMDD-HHMMSS>.json.gz` (fuera de la carpeta pública,
     no se puede bajar por la web): todas sus filas, tabla por tabla. Las tablas **se sacan del esquema** de la base (no de una lista
     a mano): las que tienen `liga_id` (o `cliente_id`) y todas las que cuelgan de ellas por claves foráneas (jugadores, eventos,
     asistencia, mensajes de soporte…).
  2. La cuenta pasa a la **papelera** (`ligas.eliminada`): nadie puede entrar (tampoco con la sesión abierta), no sale en Academias (Ligas), Ventas,
     Usuarios, Embudo, Negocio ni en las cifras del panel central (estado, clientes, solicitudes), su página pública da **404** y no
     se le mandan avisos de Telegram ni correos. Lo que pagó **antes** de borrarla sigue en las finanzas de los meses pasados.
  3. **30 días en la papelera**: se puede **restaurar** tal cual estaba (también si estaba pausada), desde el panel central
     (Clientes → Papelera → Restaurar, `restaurar_cliente`) o desde el súper panel (**Academias → 🗑️ Papelera → Restaurar**).
  4. Pasados los 30 días, la **tarea automática** (`app/tareas.php`, una vez al día) la borra de verdad. La copia se guarda **1 año**
     y después también se borra. La **bitácora** de auditoría no se borra nunca (el programa la protege); sus líneas van en la copia.
     Cada cuenta que pasó por la papelera queda anotada en la tabla `ligas_borradas` (restaurada o borrada, con la ruta de la copia).
- **Panel central**: `clientes` con `filtros.estado = "papelera"` (o `estado: "papelera"`) lista la papelera; cada cliente trae
  `papelera: {desde, hasta, motivo, por, copia}` y, si está pausado, `pausa: {tipo, motivo, motivo_cliente, desde}`. La respuesta
  de `clientes` trae además `papelera_total`. La ficha de un cliente trae los botones *Pausar* (o *Cambiar motivo de la pausa*) y
  *Borrar*; la de uno de la papelera, solo *Restaurar*. `capacidades` trae `tipos_pausa` y `revision: 2`.
- **Leer una copia** (por ejemplo para revisar qué tenía): `php -r 'require "app/bootstrap.php"; print_r(papelera_leer_copia("data/borrados/12_20261015-101500.json.gz")["conteo"]);'`
  (formato `tukan-papelera-1`: `{cuenta, motivo, por, conteo, tablas: {tabla: {columnas, filas}}}`).
- **Pruebas (15-oct-2026)**: `prueba_central_v2.py` **343/343** (modo academia) y **338/338** (modo ligas), con efectos reales, copia
  completa, restaurar, borrado definitivo con fecha simulada y con `app/tareas.php`, aislamiento, entrada bloqueada y 404. Siguen bien:
  `prueba_academia.py` 236/236, `navegador_academia.py` 19/19, `prueba_arreglos_14oct.py` 107/107, `prueba38.py` 100/100,
  `navegador38.py` 13/13, `recorrido.py` (5.159 páginas, 0 con error de PHP) y `prueba_central.py` 125/125 y 121/121.

## 13. Arreglos del 14 de octubre de 2026

Salieron al hacer el material de ventas. Todo probado en una copia local (nunca en el servidor) y subido a `main`.

### 13.1 Prueba gratis = 7 días en todo lado
- La página en vivo decía **14 días** porque el ajuste `dias_prueba` guardado en la base del VPS no estaba en 7.
- En el código, todos los valores por defecto pasaron de 30 a **7** (registro, portada, planes, imagen de venta, vendedores, Panel Tukán Central, Ajustes)
  y el manual de academias ya no dice "14 días".
- Al actualizar, la base pasa a la **versión 35** y eso deja `dias_prueba` en **7** una sola vez (después se puede cambiar en Ajustes si se quiere).
- (18 oct 2026) Ya no hay prueba gratis: ver la sección 14. El comando `poner_prueba_7_dias.sh` se quitó.

### 13.2 Textos que quedaron de ligas y escuelas
- La pestaña dice **"Resumen de la academia"** (antes "Resumen de la escuela").
- **Usuarios**: los perfiles de una academia ya no hablan de equipos, campeonatos, fixture ni árbitros (Secretario, Tesorero, Profesor, Equipo de apoyo);
  la nota de abajo habla de profesores y padres, no de árbitros y delegados.
- **Federación**: el botón y la tarjeta ya no salen en TuAcademia (la página tampoco se abre).
- **Requisitos y documentos**: solo sale si alguna disciplina de la academia pide algo **obligatorio** (por ejemplo certificado médico en artes marciales).
  En baile, música y natación no sale.
- **Carnet, ficha, portal de padres e informe**: en ballet, música, natación… se ve la **edad** ("7 años") en vez de "Sub-7". En fútbol y deportes de equipo sigue "Sub-7".
- **"Mensualidad" → "pensión"** y **"la escuela" → "la academia"** en todas las ayudas y textos del panel y del portal (ej.: "Descuento por segunda disciplina … esa pensión lleva este descuento").
- La cinta de la demo dice "Cree su academia gratis" (antes "Cree su liga gratis"); "Recomiende y gane" y "Mi plan" ya no hablan de ligas ni campeonatos.

### 13.3 Fotos de la demo
- `app/demo/fotos_clase/clase1..6.jpg` ahora son **ilustraciones propias** de clase de ballet (2), piano, salsa, guitarra y canto (las de antes eran de fútbol).
  El dibujo de cada una está en `app/demo/fuentes_ilustraciones/` (se pueden volver a generar).
- La academia de demostración ahora tiene **clases de las últimas 3 semanas** con asistencia, lo que se trabajó y esas fotos (antes no tenía ninguna clase).
  La demo se vuelve a crear sola cada madrugada, así que en el servidor se ve al día siguiente de actualizar (o al momento con el botón de reiniciar demos del súper).

### 13.4 Avisos por Telegram a los padres (nuevo)
Usa el **mismo bot y la misma cola** de Telegram que ya tenía el sistema (no hay que instalar nada).
- **Portal de padres** → tarjeta **"Avisos por Telegram"** → botón **Conectar Telegram**. Se abre el bot, la familia toca INICIAR y queda conectada.
  El mismo botón sirve para papá y mamá (hasta 4 Telegram por familia). Se puede **Desconectar** desde el mismo portal.
- **Avisos automáticos** (la academia elige cuáles en **Dinero → Avisos por Telegram**):
  - **Pensión por vencer**: N días antes (3 por defecto; se cambia ahí mismo, de 0 a 15).
  - **Pensión vencida**: al día siguiente de vencer si sigue pendiente (solo lo que venció en los últimos 30 días, para no mandar deudas viejas al activarlo).
  - **Pago recibido**: al cobrar en efectivo, aprobar un comprobante (DeUna / transferencia) o con tarjeta, con el número de recibo.
  - **Falta a clase**: cuando el profesor marca "Faltó" en la asistencia (de hoy o de ayer) y en clases particulares "Faltó sin avisar".
  - **Comunicados**: la academia escribe un mensaje para todas las familias o para un curso.
- **Nunca se repite** un aviso (cada uno queda anotado en `acad_tg_avisos`). Si la familia ya subió el comprobante, no se le recuerda.
- **Si Telegram falla nada se rompe**: el cobro, la asistencia o el comunicado se guardan igual; el mensaje queda en la cola y la tarea automática lo reintenta cada minuto (hasta 5 veces).
- Los avisos de pensiones salen una vez al día (a partir de las 8:00) con la tarea automática que ya existe.
- Requisitos: el bot configurado en **Superadministrador → Ajustes → Bot de Telegram** (token y usuario del bot) y el módulo "Avisos por Telegram" en el plan
  (los dos planes de TuAcademia ya lo traen). Si no está el bot, la academia ve un aviso y los padres no ven el botón.
- **Archivos**: `app/acad_telegram.php` (toda la lógica), `app/admin/avisos_padres.php` (pantalla de la academia), tarjeta en `public/familia.php`,
  `/start famCODIGO` en `app/avisos.php`, base versión 35 en `app/db.php` (`esc_familias.tg_codigo`, `acad_tg_chats`, `acad_tg_avisos`, `ligas.acad_tg`).
- **Textos de venta**: la portada y el módulo "Avisos por Telegram a los padres" describen exactamente esto; el plan Básico dice "Avisos a los padres por Telegram".

### 13.5 Pruebas (14-oct-2026)
| Prueba | Modo | Resultado |
|---|---|---|
| `pruebas/academia/prueba_arreglos_14oct.py` (nueva: 7 días, textos, fotos, Telegram simulado: conectar, por vencer, días configurables, vencida, pago, falta, particular, comunicados, activar/desactivar, sin repetir, Telegram caído, desconectar) | academia | **108/108** |
| `pruebas/academia/prueba_academia.py` | academia | **236/236** |
| `pruebas/academia/navegador_academia.py` | academia | **19/19** |
| `pruebas/tukan_central/prueba_central.py` / `prueba_central_v2.py` | academia | **125/125** / **262/262** |
| `pruebas/tukan_central/prueba_central.py` / `prueba_central_v2.py` | ligas | **121/121** / **258/258** |
| `pruebas/v38/prueba38.py` / `navegador38.py` | ligas | **100/100** / **13/13** |
| `pruebas/v38/recorrido.py 1500` | academia | **5.319 páginas, 0 con error de PHP** |

El simulador (`pruebas/v38/simulador_google.php`) ahora también hace de **Telegram** (`'telegram_api'` en el `app/config.php` de pruebas).
Capturas revisadas en celular (390 px) y computadora (1440 px): sin scroll de lado.

### 13.6 Cómo actualizar el servidor
Una línea a la vez en PuTTY (VPS):
```
cd tuacademia && git pull && cd .. && sudo bash tuacademia/vps/vps/vps_2_codigo.sh
```
Para los avisos a los padres: Superadministrador → Ajustes → **Bot de Telegram** (token de @BotFather y usuario del bot), si todavía no está.

## 14. Programas modulares (Anexo B) y «nada se da gratis, todo se pide demo» (18 oct 2026)

Pedido de Dimitry: «todos los programas deben ser modulares para encender o apagar las funciones que necesita el cliente, para
poder cobrar más o menos» y «nada se da gratis, todo se pide demo». El código de los módulos está en `app/modulos_catalogo.php`
(**el mismo archivo en TuVocalía y TuAcademia**), y el conector en `app/tukan_central.php` (también igual en los dos).

### 14.1 Módulos por academia
- **Lo básico** (alumnos, cursos, asistencia, pensiones con recibo, página pública, usuarios) lo tiene toda academia: no se apaga.
- Cada **módulo** tiene **precio al mes**, **depende de** y **grupo**. Precios de fábrica (USD al mes): Carnets 3 · Portal de padres 4 ·
  Entrenamientos 3 · Evaluaciones 4 · Divisiones formativas 5 (necesita Evaluaciones) · Niveles y certificados 4 · Recitales 3 ·
  Clases particulares 3 · Cobros con tarjeta 5 · Payphone 4 (necesita Portal de padres) · Tienda 3 · Contabilidad 4 · Avisos por
  Telegram 3 · Videos 3 · Dominio propio 2 · Profesores y rol de pago 4 · Subida desde Excel 2. Se cambian en
  **Módulos deportivos → 🧩 Funciones y precios**. Las disciplinas (baile, música…) siguen con sus precios de siempre.
- **Activos = (los del plan − los quitados) + los extra.** **Mensual = plan + extra − descuentos** (o un **precio acordado** fijo).
- **Apagar no borra nada**: se esconden menús, páginas, portal de padres (diario, desarrollo, libreta, niveles, recitales, clases
  particulares, carnet), PDF, Payphone y avisos. Al encender vuelve todo como estaba.
- La **demo** tiene todos los módulos, salvo que el súper los elija.
- **Mi plan → 🧩 Mis módulos**: la academia ve lo encendido y lo que puede agregar con su precio, y toca **Pedir este módulo**.
  El pedido llega por Telegram al súper, a **Ligas → Editar → Pedidos de módulos** y al Panel Tukán Central (`cambio_modulos`).
- **Súper**: Ligas → Editar → **Módulos de la cuenta** (interruptores, descuento, precio acordado y total).
- **Panel Tukán Central (revisión 3)**: acción `modulos`, `cliente.modulos`, `cambiar_modulos`, `guardar_modulos`, solicitudes
  `cambio_modulos` (Aprobar / No aprobar), `finanzas.por_modulo` y `crear_demo` con `plan` y `modulos`.

### 14.2 Sin prueba gratis
- Se quitó el **registro abierto** (`app/publico/registro.php`) y la prueba gratis: los enlaces viejos `/registro` llevan a
  **Solicitar demo**. El pedido sale en Ventas → Demos y en el Panel Tukán Central; Tukán crea la demo.
- Los botones dicen **Solicitar demo** / **Pedir demo** (también en inglés, francés, portugués e italiano). «Meses gratis» pasó a
  **«ahorra 1 mes / 2 meses»**, «dominio gratis» a **«dominio incluido»** y el premio por recomendar a **«meses de descuento»**.
- Las academias que ya existen (y las demos de prueba del VPS) siguen igual, con todos sus datos.

### 14.3 Pruebas (18-oct-2026)
| Prueba | Resultado |
|---|---|
| `prueba_academia.py` | **239/239** |
| `navegador_academia.py` | **19/19** |
| `prueba_arreglos_14oct.py` | **105/105** (se quitaron las revisiones de la prueba gratis) |
| `prueba38.py` / `navegador38.py` (modo ligas) | **100/100** / **13/13** |
| `recorrido.py` | 5.789 páginas sin errores PHP |
| `tukan_central/prueba_central.py` (academia / ligas) | **125/125** / **121/121** |
| `tukan_central/prueba_central_v2.py` (academia / ligas) | **380/380** / **374/374** |
| `tukan_central/prueba_modulos.py` (academia / ligas) | **61/61** / **62/62** (nueva) |

Puertos de prueba usados: 8412 (web) y 8413 (simulador). Capturas: `TA_PUERTO=8412 python3 pruebas/tukan_central/capturas_modulos.py`.

### 14.4 Cómo actualizar el servidor
Una línea en PuTTY (VPS):
```
cd tuacademia && git pull && cd .. && sudo bash tuacademia/vps/vps/vps_2_codigo.sh
```
La base se actualiza sola (tablas `modulos_catalogo` y `modulos_pedidos`, columnas nuevas en `ligas`); no se borra nada.


## 15. Sin precios del software para el cliente y sin «gratis» (20 oct 2026)

Regla de Dimitry: **los precios del software Tukán nunca se publican; siempre se pide cotización**. Nunca se escribe «gratis»
ni «prueba gratis»: solo hay demos, y en textos de venta se dice «meses de regalo».

- **Quién ve precios**: solo el súper usuario (`ver_precios_software()` en `app/modulos_catalogo.php`) y el Panel Tukán Central.
- **Mi plan de la academia**: ve solo **lo que ya paga por su plan** (y las opciones para renovar ese mismo plan). El otro plan,
  los módulos que no tiene y las disciplinas adicionales dicen **Por cotización / Pedir cotización**.
  - Módulos: **Solicitar este módulo** (el pedido `cambio_modulos` de siempre).
  - Planes y disciplinas: **Pedir cotización** crea un ticket «Pagos, plan o factura» (le llega al súper por Telegram y al
    Panel Tukán Central como solicitud `soporte`). La misma cotización no se repite.
  - Si intenta contratar otro plan con comprobante o tarjeta, el programa le pide cotizar.
  - En la **demo** no se ve el precio de ningún plan (tampoco en el aviso ni en el correo de vencimiento: «el valor de su plan se lo cotizamos»).
- Sin precio por disciplina en «Agregue más deportes», sin «% de descuento» y sin `data-precio` escondido en el HTML.
- **«gratis» → «sin costo»** en todo lo que se ve (polla, pases, inscripciones, cortesías, derechos de datos, ayudas) y en los
  diccionarios de los 5 idiomas; «Gratis, sin Telegram ni WhatsApp» → «No necesita Telegram ni WhatsApp».
- **Pantalla de ingreso** en modo academia: «Aquí ingresan con su correo y contraseña el dueño o la dueña de la academia, la
  secretaría y los profesores…». En modo ligas (TuVocalía) sigue el texto de siempre.
- **Manuales**: Mi plan reescrito en los 5 idiomas (sin tabla de precios), capturas nuevas con los valores tapados, capítulo 14
  del manual de TuAcademia al día, captura nueva del ingreso y PDF regenerados.
- **Pruebas** (20 oct 2026): `prueba_academia` **259/259** (ya no busca precios en la portada: revisa que NO haya), `navegador_academia`
  **19/19**, `recorrido` sin errores PHP, `prueba_arreglos_14oct` **105/105**, conector v1 **125/125** y **121/121**, v2 **380/380** y
  **374/374**, `prueba_modulos` **75/75** (academia) y **76/76** (ligas), `prueba38` **100/100** y `navegador38` **13/13** (modo ligas).
  - `prueba38` en esta computadora necesita `TA_SIM=8462` porque `pruebas/v38/cuenta_servicio.json` (no va a GitHub) quedó con ese puerto.
- Servidor: solo `cd tuacademia && git pull && cd .. && sudo bash tuacademia/vps/vps/vps_2_codigo.sh` (no hay tablas nuevas).


## 16. Ayuda, Asistente IA y «Enviar por correo» (21 oct 2026)

Guías del Panel: `tukan-central/compartido/LEEME_IA.md` y `LEEME_CORREO.md`. Las librerías están copiadas **sin cambios** en
`app/tukan_ia.php` y `app/tukan_correo.php`; lo del programa está en `app/asistente_ia.php` (**el mismo archivo que en TuVocalía**).

- **Ayuda para todos** (menú Mi cuenta → ❓ Ayuda y el botón verde ❓ Ayuda → «Pregunte cómo se hace algo»): «¿En qué le ayudamos?»
  responde con una pregunta frecuente guardada (sin costo), con la IA y el manual de TuAcademia (`app/manuales/academia.html`, copia de
  `docs/manual/manual.html` que deja `generar.sh`; una prueba revisa que sean iguales) o, si no se puede gastar, con el manual tal cual +
  WhatsApp 098 366 2181. Hasta 10 preguntas por minuto.
- **Preguntas frecuentes** (súper: `admin.php?p=ayuda_faq`): Por revisar, Aprobar, Editar, Borrar y Agregar. Con CSRF y bitácora.
- **Asistente IA** (módulo `asistente_ia`, grupo Extras; **incluido en el plan más caro (Completo)**, en los demás planes es un extra **por cotización**; no entra en la demo):
  **Informe del avance del alumno para los padres** (asistencia de 3 meses, nivel y notas del profesor) y **Mensaje de cobro amable**
  (pensiones pendientes del alumno y sus hermanos, con el total exacto). Botones en la ficha del alumno. Siempre se revisa antes de
  enviarlo por WhatsApp. Si no se puede: «En este momento no pudimos procesar el texto automáticamente; puede hacerlo a mano aquí: …».
  En modo ligas (como TuVocalía) son la crónica del partido y la foto de la hoja de vocalía.
- **Nunca** se le dice al cliente «límite», «cupo» ni «saldo».
- **Gasto y tope**: tabla `tukan_ia_gasto` por academia y mes; tope `ligas.ia_tope_usd` (vacío = $0.50 sin el módulo y 30 respuestas nuevas
  al mes, $4.00 con el módulo, venga en el plan o comprado aparte; una demo (`es_prueba = 1` o `es_demo = 1`) $0.50 en total aunque tenga todos los módulos (21 oct 2026); -1 = sin tope propio). Las tablas y columnas se crean solas.
  Migración que se puede repetir (`ia_plan_alto`, ajuste una sola vez): el plan activo más caro queda `*,asistente_ia`.
- **Panel Tukán Central** (revisión 4, Anexo C): `ia_uso` y `ejecutar ia_tope` (botón «Tope de IA del mes» en la ficha de la academia).
- **Enviar por correo** en «Demo lista» (súper → Ligas → Crear): «Su demo de TuAcademia está lista». La contraseña va sellada (no se guarda),
  queda en la bitácora «Envió la demo por correo a …» sin la contraseña. Usa el correo de Tukán o, si no está, el correo propio del programa
  (Ajustes). Sin ninguno: «Configure el correo de Tukán».
- **En el VPS (Docker)**: el contenedor no ve `/etc`, así que la clave de la IA y el correo van en `data/tukan-ia.env` y `data/tukan-correo.env`:
  `sudo bash /var/www/tuacademia/vps/configurar_ia_correo.sh` (ver `vps/vps/INSTRUCCIONES.txt`). También sirven las variables de entorno o
  `app/config.php` (`'tukan_ia_env'`, `'tukan_correo_env'` o las claves `TUKAN_IA_CLAVE`, `TUKAN_SMTP_HOST`… como valores).
- **Manual**: capítulo 15 «Ayuda y Asistente IA» (preguntas frecuentes pasa a 16) y PDF regenerado. Textos nuevos en los 5 idiomas.
- **Pruebas** (21 oct 2026, todas con base nueva; `TA_SIM=8462`):
  modo academia: prueba_academia 259/259, navegador_academia 19/19 (sobre la misma base), recorrido 1500 páginas sin error,
  arreglos 105/105, central 125/125, central v2 380/380, módulos 76/76, usuarios 43/43, **prueba_ia 88/88**;
  modo ligas: prueba38 100/100, navegador38 13/13, central 121/121, central v2 374/374, módulos 77/77, usuarios 43/43, **prueba_ia 104/104**.
  `pruebas/ia/prueba_ia.py` usa los servidores de mentira del Panel (`tukan-central/tests/anthropic_falso.py` y `smtp_falso.py`).

## 17. Planes de $20 y $45 (28 oct 2026)

Decisión de Dimitry, igual en toda la familia Tukán menos TuVocalía (que tendrá otros precios; ese repositorio no se tocó).

- **Solo dos planes.** **Básico $20 al mes** ($100 por 6 meses, $200 por 1 año) = la base + **3 módulos que elige el cliente**;
  cada módulo más **$5 al mes**. **Completo $45** ($225 / $450) = todos los módulos, con el **Asistente IA incluido** (con su tope de $4 al mes).
- **Asistente IA en el Básico: $5 al mes** (antes $0 «por cotización») y **no cuenta** entre los 3 elegidos.
- **Disciplinas adicionales** (`ligas.deportes`): siguen igual (el plan trae 1; cada una más con su precio y descuento) y **fuera** de los 3 elegidos.
- **Cómo se calcula** (`modulos_cliente()` y `precio_extras_plan()` en `app/modulos_catalogo.php`, el mismo cálculo que el Panel Tukán Central):
  los primeros `planes.modulos_elegir` módulos extra del cliente (en el orden del catálogo, sin el Asistente IA) van incluidos; los demás cuestan
  `planes.precio_modulo_extra` (vacío = su precio del catálogo). `planes.modulos = '-'` quiere decir «el plan no trae módulos» (vacío sigue siendo «todos»).
- **`ligas.modulos_elegidos` no cambió**: sigue siendo la marca «el súper eligió los módulos de la demo». Lo que elige el cliente son sus
  `modulos_extra` (los primeros 3 no se cobran).
- **Cambio en la base UNA sola vez** (`planes_20_45()`, marca `planes_20_45` en ajustes; solo en modo academia): precios y módulos de los dos planes,
  Asistente IA a $5, otros planes de academias ocultos. Quien ya pagaba el Básico conserva sus módulos (carnets, portal de padres, avisos y niveles,
  menos los que se le habían quitado) pasándolos a sus extras: cuentan entre los 3, y **si eran 4, el cuarto cuesta $5 (pasa de $19 a $25)**.
  Una cuenta en otro plan pasa al Completo (o al Básico con sus módulos si su plan era más barato que el Básico). Las demos con todo encendido no cambian.
  Si después Dimitry cambia precios o planes en **Ventas → Planes**, no se pisan.
- **Pantallas**: Mi plan dice «Su plan trae 3 módulos a su elección: le quedan X por elegir»; los elegidos dicen «Elegido · Incluido»; los que puede
  elegir dicen «Puede elegirlo en su plan» (botón «Elegir este módulo») y **nunca muestran precio** (lo que no tiene sigue «por cotización»).
  De lo que sí tiene ve lo que paga. Planes y precios (súper) tiene «Módulos que elige el cliente» y «Cada módulo más». Ligas → Editar dice
  cuáles son los elegidos. La portada, el folleto y la tabla comparativa dicen «3 módulos a su elección» (sin precios).
- **Panel Tukán Central** (conector v2): `planes` y `modulos` traen `modulos_elegir` y `precio_modulo_extra` en cada plan, y `modulos` trae
  `fuera_del_cupo: ["asistente_ia"]` (el Panel calcula el total en vivo). `cliente.modulos` trae `plan`, `modulos_elegir`, `elegidos_plan`,
  `por_elegir`, `precio_por_extra` y `precio_modulo_extra` («elegidos» sigue siendo sí/no, como antes). `guardar_modulos` acepta
  `modulos_elegir` (0 a 50) y `precio_modulo_extra` (o null) por plan. `finanzas.por_modulo` cuenta $0 por los elegidos.
- **Google Play** (apagado): precio web ÷ 0,85 redondeado a ,99. Básico $20/$100/$200 → **$23,99 / $117,99 / $235,99**; Completo $45/$225/$450 →
  **$52,99 / $264,99 / $529,99** (tabla en súper → Google Play). Solo se venden los dos planes; lo demás lo enciende y cobra Tukán. En modo ligas sigue el factor de siempre.
- Los precios **nunca se publican al cliente**. Manual (capítulos 1, 14 y 15) y guía «Primeros pasos» actualizados, PDF de 27 páginas.
- **Pruebas**: `prueba_modulos.py` sección 9 (migración, $20/$25/$30/$45, Asistente IA, disciplinas, Mi plan, súper, portada) y
  `prueba_central_v2.py` sección 9d (conector). `prueba_academia.py` revisa los precios nuevos ($45 / $450, y que la portada no los muestre).
  `prueba_central.py`: la prueba del token «vencido hace 25 s» tomaba la hora antes de 17 pedidos y fallaba con la máquina cargada (también
  sin estos cambios); ahora toma la hora justo antes.
- **Resultados (28 oct 2026, base nueva en cada una, puertos 8365/8366)** — antes → después:
  modo academia: prueba_academia 259/259 → **259/259**, navegador_academia **19/19**, arreglos 105/105 → **105/105**,
  central 124/125 (falla de hora de la prueba) → **125/125**, central v2 380/380 → **394/394**, módulos 76/76 → **108/108**,
  usuarios 43/43 → **43/43**, IA 92/92 → **92/92**, recorrido **6.065 páginas, 0 con error de PHP**;
  modo ligas: módulos 77/77 → **79/79**, central v2 374/374 → **378/378**, central 120/121 → **121/121**, prueba38 100/100 → **100/100**,
  IA 108/108 → **108/108**.

## 18. Mi plan con tarjeta por el panel Tukán (5 nov 2026)

Pedido de Dimitry: «TuVocalía y TuAcademia deben unirse… con sus diferentes precios y formas».
- Archivo nuevo **`app/pagos_central.php`**: «Mi plan» le pide el cobro al panel (`plux_api.php`, token firmado con el secreto de
  `data/tukan_central.env`). El panel lo crea en Tukán Pagos (Plux), y al pagar registra el pago aquí (protocolo v2) y emite la factura.
- El precio sale igual que antes (mensual, trimestral, semestral, anual, meses de regalo, combo, módulos). Dice **+ IVA**: con tarjeta
  se suma el IVA. Casilla «Cobrar solo cada período» = suscripción. Bloque **💳 Pagos con tarjeta** con «Pagar ahora» y «Cancelar».
- Si el panel no tiene prendido TuAcademia en Configurar pagos con Plux, Mi plan queda como antes (transferencia / Plux propio).
  En la app de Google Play no se muestra (Play cobra aparte).
- Los cobros de la academia a sus familias NO pasan por aquí (siguen con su Plux propio).
- Manuales: academia.html (cap. 14), escuelas.html (s17) y ligas.html (s19) en español.
- Pendiente: el código de planes todavía usa los de TuVocalía; los de $20 / $45 (§17) se aplican al definir la lista en el panel.
- (10 nov 2026) Cancelar la suscripción con tarjeta: **sin fecha límite de 2 días** (pedido de Dimitry). Se cancela al momento, también en Plux, hasta el mismo día del cobro; conserva lo pagado.
- (6 nov 2026) Cancelar la suscripción con tarjeta: hasta **2 días antes del cobro** (Mi plan muestra la fecha); después queda
  «Cancelación programada» y se cancela sola tras ese cobro. Se cancela sola también en Plux (API de Plux, 6 nov); solo si Plux no la encuentra le llega un correo a Tukán. Plan de Plux por valor
  (plan + extras) en el panel.

## 7 nov 2026 — Legal (auditoría de 20 puntos)
- **Cancelar mi plan** (módulo común `TukanCancelarPlan.php`, copia igual a la de tukan-central/herramientas/cancelar_plan): sección al final de Mi plan con casilla de confirmar y motivo; no borra nada, sigue hasta el último día pagado; guarda en `tukan_cancelaciones` y avisa al Panel (`plux_api.php` acción `cancelar_plan`), que cancela las suscripciones Plux, lo muestra en Inicio y avisa por Telegram. «Seguir con mi plan» lo deshace. En la app de Google Play solo explica cómo cancelar en Google Play.
- **Aceptar términos y privacidad** (módulo común `TukanLegal.php`): aviso arriba para el dueño/administrador hasta que acepte (casilla + Aceptar, se guarda en `tukan_aceptaciones` con versión `2026-10-27` de tukansoftware.com/terminos.html); enlaces **Términos · Privacidad** en el menú y en la pantalla de entrar.
- Manual: capítulo nuevo «Términos, privacidad y cancelar tu plan» y PDF regenerado (`SOLO_PDF=1`).
- Pruebas nuevas en las pruebas de pantallas (cancelar, seguir, aceptar términos, casilla de reserva).

## Precios del 10 nov 2026: Básico $12,99 y Completo $25 (decisión de Dimitry, Excel «Precios y planes Tukán»)
- TuAcademia queda igual que los demás programas. Todos los precios son más IVA.
  - **Básico $12,99 al mes** ($64,95 por 6 meses, $129,90 por 1 año): la base + 3 módulos a elegir; cada módulo más $5.
  - **Completo $25 al mes** ($125 / $250): todo, con el Asistente IA.
- Antes eran $20 y $45 (28 oct).
- Se cambia **una sola vez** (`planes_1299_25()`, marca `planes_1299_25`), solo en modo academia y solo si el precio seguía en $20 / $45.
- Se apagan los planes viejos que venían de TuVocalía: **Liga Grande, Escuela Básico y Escuela Completo**. No se borran de la base.
- El Panel ya no recibe los planes apagados que no tienen clientes (`tc2_planes()`).
- Google Play (apagado): Básico $15,99 / $76,99 / $152,99; Completo $29,99 / $147,99 / $294,99.
- Pruebas (10 nov): `prueba_modulos.py` 108/108, `prueba_central_v2.py` 394/394, `prueba_central.py` 125/125, `prueba_tufactura.py` 19/0, `prueba_academia.py` 258/259.
  - La que falla es vieja y depende de la fecha: «familia Ruiz: con la que vence en 2 días…».

## Demos automáticas de 3 días (10 nov 2026, pedido de Dimitry)
El Panel Tukán Central crea la demo solo y le manda la clave al correo del interesado; aquí está la parte del programa
(`app/demos_auto.php`, el mismo archivo que TuVocalía).
- **Pida su demo** (`index.php?v=solicitar`): 6 datos obligatorios (en el navegador y en el servidor, con el error en rojo junto a
  cada campo y sin perder lo escrito): nombre y apellido, nombre de la academia, celular (un solo teléfono, sin fijo: 09XXXXXXXX o
  +5939XXXXXXXX), dirección, ciudad y correo. Dice «Le enviaremos la clave de su demo a este correo: escríbalo bien.» y «La demo dura 3 días».
- El Panel los recibe en la solicitud `demo_pedida` con las claves `nombre`, `nombre_comercial`, `celular`, `telefono` (igual al celular), `direccion`,
  `ciudad`, `email`. Al guardar, el programa **avisa al Panel al instante** (`/demo_aviso.php`, token v2 tipo «demo», máximo 5 s; si el
  Panel no contesta, el pedido queda igual y lo ve en 15 minutos).
- Gracias: «¡Listo! Estamos preparando su demo: toma entre 5 y 10 minutos aproximadamente. Cuando esté lista le llega al correo su clave, el manual y la guía de primeros pasos. Revise también la carpeta de spam.» (10 nov, 19:48: Dimitry pidió avisar que toma 5 a 10 minutos; el formulario también lo dice)
- **PDF públicos**: `/manual.pdf` (`Manual_TuAcademia.pdf`) y `/primeros_pasos.pdf` (`Primeros_Pasos_TuAcademia.pdf`), desde `docs/`.
- En la demo, el **Resumen** muestra «Su demo dura hasta el dd/mm. Descargue el manual y la guía de primeros pasos» con dos botones;
  en **❓ Ayuda** están los mismos botones para todas las academias. Manual (cap. 15) actualizado y PDF regenerado.
- **«3 días en todo»** (decisión de Dimitry): toda demo dura 3 días (formulario, Panel y la que el súper crea a mano; si no escribe
  los días, 3). `dias_demo` (7 → 3) y `dias_prueba` (7 → 3) cambian una sola vez; si Tukán había puesto otro valor, se respeta. Alargar sigue igual.
- Prueba nueva: `bash pruebas/v38/reiniciar.sh && python3 pruebas/demos_auto/prueba_demos_auto.py` → **97/97**.

## Identidad gráfica común de Tukán (10 nov 2026, pedido de Dimitry: «misma lógica y misma identidad gráfica»)
- Todo el panel de la academia (`admin.php`) usa el **kit común** `public/assets/tukan-ui.css` + `tukan-ui.js` (idéntico en todos los
  programas: no se edita aquí) con el **rojo de TuAcademia en tukansoftware.com** (`#E1292F`, tono de pantalla de `#E5484D` para contraste AA;
  decisión de Dimitry 10 nov: el color de la web; el CSS viejo era el verde copiado de TuVocalía). Detalle en **`docs/LINEA_GRAFICA.md`**.
- Barra de arriba roja con logo (o «TA»), nombre de la academia y «TuAcademia · tipo · Plan»; menú de la izquierda azul noche con
  secciones (Principal, Alumnos, Dinero, Configuración, Mi cuenta) y emoji; en el celular ☰ y la barra de abajo de siempre.
- **Resumen** nuevo: saludo según la hora, tira con el aviso más importante (demo con «Ver Mi plan»), **Primeros pasos** con
  «Hacerlo» y «Ocultar» (por academia), cifras en tarjetas oscuras, «Hoy tienen clase», «Pagos vencidos» (6 + enlace), cumpleaños,
  lesionados y accesos rápidos. **Factura electrónica** ahora sale con la barra y el menú. Solicitar demo con tarjeta y botón del kit.
- No cambian: página pública, portal de los padres, PDF y correos. No cambia ningún dato ni función.
- Manual: capítulo 2 (Entrar y el Resumen) con el texto nuevo, todas las capturas y los PDF regenerados con `docs/manual/generar/generar.sh`.
- Prueba nueva: `TA_PUERTO=9350 TA_SIM=9351 bash pruebas/v38/reiniciar.sh && TA_PUERTO=9350 python3 pruebas/identidad_grafica/prueba_identidad.py`.
- Pruebas con la rama (base nueva en cada una, puertos 9350/9351): prueba_academia **258/259** (la única falla es la vieja conocida
  «familia Ruiz», igual en main), navegador_academia **19/19**, prueba_arreglos_14oct **105/105**, prueba38 **100/100** y navegador38
  **13/13** (modo ligas), conector v1 **125/125**, v2 **394/394**, módulos **108/108**, cancelar plan **11/11**, usuarios **43/43**,
  IA **92/92**, demos automáticas **97/97**, TuFactura **19/19**, identidad gráfica **39/39** (modo academia y modo ligas),
  recorrido 20 min sin errores de PHP, Plux 3DS **4/4**.

## App de iPhone: sin precios ni pagos (regla de Apple), se reconoce por TukanIOS (13 nov 2026)

Regla de Apple 3.1.1: dentro de la app de iPhone no se puede ver **ningún precio** de TuAcademia (planes, módulos, suscripciones), ni botones,
enlaces o formularios para pagar, contratar, cotizar, mejorar o cancelar, ni textos que digan dónde pagar. Código: **`app/app_ios.php`**
(el mismo archivo en TuVocalía).
- **Cómo se reconoce**: el User-Agent de la app trae `TukanIOS` (ej. `… TukanIOS/1.0.0`), o la cookie `canal=ios` que deja la dirección con la que
  abre la app, **`/app.php?origen=ios`** (`?origen=web` la quita). En el iPhone `<html>` lleva `class="tukan-ios"` (se pone sola en todas las páginas).
- `en_app_ios()`; `en_app_tienda()` = Google Play **o** iPhone (en `app/play.php`): se usa donde antes se escondía solo en Google Play (cotizar,
  páginas de venta, «Solicitar este módulo»). El **cobro con Google Play nunca va en el iPhone** (`en_app_play()` da no; `play.php` se niega).
- **Mi plan** en el iPhone: solo «Tu plan: … Activo hasta …», «Tu periodo de prueba: activo hasta …», «Tu periodo de prueba terminó.» o «Tu plan …
  venció el …», los límites y los módulos encendidos. Sin precios, planes, cotizar, pedir módulos, pagar, transferencia, historial de pagos ni cancelar.
- **Avisos** sin valor, datos para pagar, «Contratar mi plan», «Renovar ahora», «renueve» ni WhatsApp de ventas (vencimiento, demo terminada,
  cuenta vencida, suspendida o pausada, «solo cuentas pagadas»). Sin «Agregue más deportes», «agréguelo en Mi plan» ni «cambie de plan».
  Portada, pedir demo, planes y comparar llevan a `app.php`. El manual y la Ayuda, sin los capítulos de Mi plan, renovar, cancelar y cotizar.
- **POST** de pago, cotización, pedido de módulo, cambio o cancelación del plan → «Esta acción no está disponible en la app.»; `pagar.php` y
  `plux_pagar.php` de la suscripción tampoco abren. Las **pensiones, matrículas y cobros de la academia a sus alumnos sí se ven y se cobran**.
- **Servidor**: viene con el código; se instala con el comando de siempre:
  `cd $HOME/tuacademia && git pull && cd $HOME && sudo bash tuacademia/vps/vps/vps_2_codigo.sh`
- Prueba: `TA_PUERTO=8641 TA_SIM=8642 bash pruebas/v38/reiniciar.sh && TA_PUERTO=8641 python3 pruebas/app_iphone/prueba_app_iphone.py` → **58/58**.

- 13 nov 2026: **Aviso de datos reales en el formulario de demo** (pedido de Dimitry): sin datos verdaderos no se prepara la demo. Prueba nueva (`data-aviso-datos-reales`).

## App de iPhone, segunda parte: el superadministrador y todas las pantallas sin precios del software (25 nov 2026)

Lo de la app de iPhone (13 nov) estaba en la rama `app-iphone-sin-precios`, que nunca se había unido a `main`: ahora sí, junto con lo que
TuVocalía ya tenía aprobado por Apple (23 nov) y una revisión de **todas** las pantallas del dueño y del superadministrador.
Regla: en el iPhone no se ve ningún precio, plan para contratar, botón ni enlace de pago **del software Tukán**. Lo que la academia cobra a sus
alumnos (Pagos, pensiones, Tienda, Contabilidad, Factura electrónica, rol de pago de profesores) **sí se sigue viendo**. En la web y en Android, igual que antes.
- **Superadministrador** (`PAGINAS_NEGOCIO_IOS` en `app/app_ios.php`): en el iPhone no salen en el menú ni se abren Negocio, Ventas, Planes,
  Vendedores, Disciplinas (precios), Embudo, Ajustes, Cobros, Recomiende y gane y **Google Play** → «Esta sección no está disponible en la app.»
  (`public/admin.php`, `app/menu.php`). `ver_precios_software()` da **no** en el iPhone aunque sea el súper.
- **Academias (lista del súper)**: en el iPhone solo se ve la lista y «Entrar al panel»; **crear o editar una cuenta** (planes, precios de módulos,
  combos, «Registrar pago / renovar») no se abre ni se guarda (solo «Restaurar» de la papelera).
- **Novedades**: en el iPhone se esconden las que hablan del plan (precios, contratar, renovar, cotizar, comprobante, descuentos por recomendar).
- **Soporte**: en el iPhone no salen ni se abren los tickets «Pagos, plan o factura» (cotizaciones del plan), ni ese tipo al abrir un ticket;
  la demo no muestra el WhatsApp de ventas ni «Solicitar mi demo». **Bitácora**: sin cotizaciones, pagos a Tukán ni cambios de plan/vencimiento.
- **Parámetros y Avisos por Telegram**: sin «Ver planes» ni «Está en el plan Completo». **Ingreso** (login): sin «Solicite una demo».
- Mensajes del panel en el iPhone sin «Solicite su demo», «para renovar», «al contratar», «plan pagado» ni «planes completos».
- **Manual** en el iPhone: además de lo de antes, sin la nota «¿Todavía no usa TuAcademia? Pida su demo», sin «cuentas pagadas de los planes
  completos», «hace falta el plan…», recomendar y ganar descuentos, la imagen «Elegir los deportes al contratar» ni el botón **Descargar PDF**
  (los PDF traen el capítulo de Mi plan). `/manual.pdf` y `/primeros_pasos.pdf` no se descargan en el iPhone; la tira de la demo va sin los PDF.
- **Ayuda (IA)**: si la respuesta (de la IA o de una pregunta frecuente) habla de precios, contratar, renovar o cotizar, en el iPhone sale
  «Esa consulta no está disponible en la app. En ⭐ Mi plan puede ver su plan…».
- Prueba `pruebas/app_iphone/prueba_app_iphone.py` → **113/113** (antes 58): secciones 7 a 10 nuevas, con una **revisión estricta** de todas las
  pantallas del dueño (por vencer y en demo), del súper y del súper dentro de una academia: sin «$» ni «precio» del software, USD, «planes»,
  contratar, mejorar el plan, cotizar, renovar ni URLs de pago; y la misma revisión en la web sí los encuentra (la web sigue igual).
- Las demás pruebas, con la base nueva en cada una: app de iPhone en modo ligas **113/113**, prueba_academia **258/259** (la vieja «familia Ruiz»,
  igual en main), arreglos_14oct **105/105**, app_android **73/73**, demos automáticas **98/98**, identidad gráfica **39/39**, TuFactura **19/19**,
  usuarios **43/43**, conector v1 **125/125**, v2 **394/394**, módulos **108/108**, cancelar plan **11/11**, prueba38 (modo ligas) **100/100**,
  recorrido sin errores de PHP. IA **91/92**: la única falla («las librerías son copias SIN cambios de tukan-central/compartido») es igual en main.
  navegador_academia se queda esperando un recital (igual en main).
- **Servidor** (NO se instaló; hacerlo cuando Dimitry diga), en PuTTY del VPS del ERP:
  `cd $HOME/tuacademia && git pull && cd $HOME && sudo bash tuacademia/vps/vps/vps_2_codigo.sh`

## Súper usuario: entra por el login normal con su clave y código de 2 pasos del Panel Tukán (25 nov 2026, también en la app de iPhone)
- Antes: el superadministrador solo entraba con el botón «Entrar» del Panel Tukán Central; en el login normal (el que abre la app) decía «Correo o contraseña incorrectos».
- Ahora: en `app/admin/login.php`, si el ingreso local falla, el correo es válido y el programa está conectado al Panel Tukán, se le pregunta al panel (`tc_verificar_super()` en `app/tukan_central.php`, POST firmado v2 tipo `super` a `/super_api.php`, Anexo C del protocolo). El programa NO guarda ni compara la clave: la revisa el panel (misma clave, mismo código de 2 pasos, mismo bloqueo de 5 fallos/15 min).
- Si sale bien, `tc_ingreso_super_login()` abre la sesión igual que el SSO (busca o crea el superadministrador con ese correo, `tukan_central` en la sesión, «← Panel Tukán») y anota en la bitácora con la IP. Si falta el código, la pantalla pide «Código de 2 pasos» sin contarlo como intento fallido. Panel caído: mensaje de siempre.
- Reglas: la clave de un usuario de cliente (liga o escuela) NUNCA se manda al panel (solo se consulta cuando el correo no existe o es de un superadministrador); un correo de cliente nunca se vuelve superadministrador. Con `TUKAN_SOLO_CENTRAL=1` el súper local con su clave sola sigue bloqueado, pero con clave y código del Panel entra (así sirve en la app).
- Sirve igual en TuVocalía (mismo código). Pruebas: `pruebas/tukan_central/prueba_super_login.py` (30; panel de mentira `panel_super_simulado.php`; base nueva con `pruebas/v38/reiniciar.sh`). `prueba_central.py` (125) y `prueba_usuarios.py` (43) siguen bien.
- **Falta:** poner en el servidor el `location = /super_api.php` en nginx del Panel Central (los servidores ya instalados lo necesitan a mano) y desplegar primero el Panel Central. La app no se recompila.

## Inicio gráfico del superadministrador (29 nov 2026, pedido de Dimitry)
- Antes: el súper entraba y saltaba directo a la lista «Academias». Ahora `admin.php` le muestra el Inicio gráfico (`app/admin/inicio.php`): saludo, 4 cifras (clientes activos, demos nuevas, pagos por revisar, tickets) y **botones grandes** a cada sección de Superadministrador (`html_botones_inicio('botones-super')`: 3 columnas en celular, 6 en escritorio). El menú lateral tiene «Inicio» arriba. Kit común sin tocar; cache-bust `estilo.css?v=333`.
- Pruebas: `TA_PUERTO=9350 TA_SIM=9351 bash pruebas/v38/reiniciar.sh` y `TA_PUERTO=9350 python3 pruebas/identidad_grafica/prueba_identidad.py` (40 OK). Sin desplazamiento lateral a 390 px.
- Servidor: `cd $HOME/tuacademia && git pull && cd $HOME && sudo bash tuacademia/vps/vps/vps_2_codigo.sh`. Misma mejora hecha en TuVocalía.

## App de iPhone, tercera parte: sin plan, demo ni periodo de prueba (29 nov 2026, igual que TuGym y TuCondominio)
Regla 3.1.1 de Apple y del dueño: en la app de iPhone (`en_app_ios()`) NO se ve NADA de planes, precios de Tukán, demo, periodo de prueba ni
enlaces para pedir demo o comprar. Lo que la academia cobra a SUS alumnos (pensiones, tienda, paquetes) sí se ve.
- Barra de arriba: solo «TuAcademia · Academia de …» (sin «· Demo» ni «· Plan …») — `tk_linea_plan()` en `app/layout.php`.
- Tira de la demo: «⏳ Su acceso termina en N días (dd/mm).» (sin «Demo», «Su demo dura…» ni botón) — `html_tarjeta_demo()`; aviso de
  vencimiento: «⏰ Su acceso a TuAcademia termina en N días» (sin «demo» ni «suscripción») — `html_aviso_vencimiento()`.
- Mi plan en el iPhone: «Tu cuenta está activa hasta el …» en la demo (antes «Tu periodo de prueba…»), título «Tu cuenta» o el nombre del plan sin
  «Plan»; demo terminada: «Tu acceso terminó. Tus datos están guardados.» — `app/app_ios.php`.
- «Su plan no incluye …» / «Esta función no está disponible durante el periodo de prueba» / «En las cuentas pagadas…» → «… no está activo en
  esta cuenta» (admin.php, `motivo_solo_pagadas`, `exigir_modulo_panel`, avisos a padres, parámetros, entradas, planificación, fixture
  completo, portales). Menú «Parámetros» (sin «y plan»). Ayuda: sin el WhatsApp de ventas y sin «mientras prueba su demo». Protección de datos:
  sin «Solicitud de demo», registro ni vendedores en la lista de formularios.
- Prueba nueva: `pruebas/app_iphone/prueba_ios_estricta.py` (después de `bash pruebas/v38/reiniciar.sh`): recorre todos los enlaces
  `admin.php?p=…` de la academia en demo, la de por vencer y la de demo terminada con «TukanIOS» y falla si sale plan, demo, periodo de prueba,
  precios de Tukán, «Solicitar» o cómo comprar (15/15). `prueba_app_iphone.py` actualizada (113/113). Las demás: demos_auto 98, identidad 40,
  módulos 108, cancelar plan 11, usuarios 43, app Android 73, central v2 394, recorrido 0 páginas con error; prueba_academia 258/259 y prueba_ia
  con 1 falla del manual, las dos ya estaban así en main.
- Servidor: `cd $HOME/tuacademia && git pull && cd $HOME && sudo bash tuacademia/vps/vps/vps_2_codigo.sh` (no toca la base).


---

## 29 nov 2026 — Conector con el Panel Tukán Central: dos consultas de SOLO LECTURA para el bot de soporte
- Nuevas operaciones de «ejecutar» (firmadas v2 como las demás, con `cliente_id`): **`consultar_clases_hoy`** (datos: `fecha` opcional AAAA-MM-DD, por defecto hoy; usa `horario_particular_del_dia`: clases particulares 1 a 1 con alumno, profesor, lugar y si ya se marcó) y **`consultar_deudores`** (sin datos; alumnos activos con pagos VENCIDOS en `esc_cargos`, de mayor a menor, con el total, usando `estado_pagos`; no cuenta los «por vencer» ni lo ya pagado).
- Devuelven `resultado.mensajes` = lista de textos listos para WhatsApp (cada uno de 3500 letras o menos, máximo 6, español, emojis simples; si no caben dice «…y N más»), más `total` y la lista estructurada. Sin datos: «No hay clases particulares…» / «No hay pagos vencidos…».
- **No escriben nada**: ni en las tablas del negocio ni en la bitácora (`tc2_ejecutar` salta la línea de bitácora cuando la operación devuelve `bitacora = ''`); solo queda la fila de idempotencia en `tukan_central_operaciones`. Solo ven la academia del `cliente_id`. Una academia suspendida da 403 como las demás.
- Archivos: `app/tukan_central_lectura.php` (nuevo, se carga al final de `app/tukan_central.php`), `app/tukan_central.php` (lista `TC_OPERACIONES` y 2 casos en `tc2_operacion`).
- Pruebas: `pruebas/tukan_central/prueba_central_lectura.py` (24: mensajes, orden, fecha, acotado a su academia, 90 deudores caben en ≤ 6 mensajes, operación desconocida 403, cliente que no existe 404, firma mala 401, ninguna tabla cambia) y `prueba_central_v2.py` ajustada (21 operaciones). Corridas limpias: central v1 125/125 y 121/121 (modo ligas), v2 394/394 y 378/378 (ligas), módulos 108/108 y 79/79.
- Manuales y presentaciones: sin cambios (son consultas internas del bot, el cliente no las ve).


---

## 4 dic 2026 — Auditoría de idiomas (v31): inglés completo en los textos de pantalla
- Se recorrió el panel completo en inglés (súper, liga, escuela, 3 academias y portales de padres, ~700 páginas por cuenta) con `idioma_faltantes` y se tradujeron al **inglés ~1.650 textos** que faltaban (menús, ayudas, planes, módulos, preguntas frecuentes, textos de portales, fechas «sáb 5 dic» → «Sat 5 Dec», meses, etiquetas de la bitácora). Quedan en `app/idiomas/en.php` (bloque «(v31) completado»).
- Selector 🌐 agregado a `public/vendedor.php`, `public/delegado.php` y `public/vocal.php` (en producto academia el portal del delegado/vocalía da 404 porque el módulo está apagado: el selector se probó solo por sintaxis y en la página 404 que usa el layout). Portal del vendedor probado en inglés.
- Prueba nueva: `php pruebas/idiomas/prueba_idiomas.php` (18/18: diccionarios cargan, mismos `{n}`/`{s}`, `tr()` y `traducir_html()`, selector en los 3 portales). Se corrigió una entrada vieja de en.php con dos `{n}` de más.
- NO se tradujeron a propósito: datos de demostración y semillas de `db.php` (cursos, tests, ejercicios, nombres de alumnos), claves técnicas, nombres propios.
- **Pendiente**: francés, portugués e italiano siguen con los textos que ya tenían (los ~1.650 nuevos solo están en inglés); textos de PDF/correos; app Android: es un TWA y el nombre «TuAcademia» no cambia, no hay `strings.xml` con texto en español que traducir (el texto de la ficha de Google Play sigue en español, `android/tienda/ficha_google_play.md`).
- Resultado de pruebas: prueba_academia 259/259, prueba_idiomas 18/18, recorrido en inglés sin errores PHP (el «Notice:» que marca el recorrido en `/manual/*` es la palabra inglesa «Notice:» del manual traducido, no un error).


---

## 4 dic 2026 — Avisos de Tukán (ventana al entrar + campanita 🔔 para administradores)
- Se conectó el módulo de **Avisos de Tukán** (mensajes que Dimitry escribe en Tukán Central → Más → Avisos): una ventana al entrar (máximo **una por día**) y la campanita 🔔 con todos los avisos. Mismo diseño del piloto TuVocalía (que es el programa hermano) y TuFlota.
- Solo los **administradores** (rol liga, perfil admin). No lo ven: otros perfiles, árbitros, súper (ni mirando una cuenta), cuentas demo ni la app de iPhone.
- **Módulo `avisos_tukan`** sin precio, en todos los planes (`modulos_incluidos_siempre()` en `app/avisos_tukan.php`: también en planes con lista corta o «-», como el Básico), fuera de las listas de venta (`modulos_a_la_venta()`: landing, comparar, plan, editor de planes, imagen del plan). Se apaga por cuenta. El módulo `avisos` de siempre sigue siendo Telegram.
- Archivos nuevos: `app/tukan_avisos.php` (copia SIN cambios de `tukan-central/compartido/`, versión 1), `app/avisos_tukan.php`, `app/idiomas/avisos_tukan.php` (en, fr, pt, it; se carga desde `diccionario()`), `pruebas/avisos_tukan/`. Tocados: `bootstrap.php`, `layout.php`, `idioma.php`, `v12.php`, `modulos_catalogo.php`, `admin/planes.php`, `publico/*`, `imagenes.php`, `public/admin.php` (`tukan_avisos_iniciar()` ANTES del CSRF y del idioma).
- Instalación: `vps_1_preparar.sh` y `vps_2_codigo.sh` crean `data/avisos` (dueño www-data). El conector sale de `data/tukan_central.env` (ya lo escribe `conectar_central.sh`).
- Pruebas: `bash pruebas/avisos_tukan/prueba_avisos.sh` (Chromium real + Central de prueba, 47/47); `prueba_modulos.py` 108/108 y `prueba_central_v2.py` 394/394 (se ajustaron: el plan Básico ahora trae `avisos_tukan`); `prueba_idiomas.php` 18/18.
- Manuales: sección en el manual de academias (cap. 15, PDF de 34 páginas regenerado con `pdf.py`, sin recapturar) y en los manuales de ligas y escuelas (5 idiomas). La presentación no cambia (no es un módulo que se venda).
- Se sincronizó `docs/manual/manual.html` con `app/manuales/academia.html` (le faltaba la línea de clientes del exterior sin IVA).
- **No probado**: modo `producto=ligas` de TuAcademia con avisos (solo modo academia); en el servidor real no se probó (no se despliega); los manuales de ligas/escuelas en PDF no se regeneran aquí (no hay generador en este repo).

## 7 dic 2026 — «Eliminar mi cuenta» (regla 5.1.1(v) de Apple), en la web y en la app de iPhone

- **Qué es:** `admin.php?p=eliminar_cuenta` (`app/admin/eliminar_cuenta.php`). Enlace «Eliminar mi cuenta» en **Mi cuenta y seguridad** y en el menú de **Mi cuenta**. Explica qué pasa, pide la contraseña actual y escribir **ELIMINAR**. No tiene precios ni planes, así que se ve igual en el iPhone (no está en `PAGINAS_NEGOCIO_IOS`).
- **Usuario normal** (profesor, secretaría… o un administrador cuando hay otro administrador activo): se desactiva y se anonimiza su fila de `usuarios` (activo = 0, correo `eliminado-<id>-<hora>@borrado.invalid`, nombre «Usuario eliminado», clave al azar, sin doble verificación ni Telegram), se anota en la bitácora, se cierra la sesión y sale la confirmación. La academia y los alumnos no se tocan.
- **Dueño / último administrador activo:** es cerrar la academia. Se usa `borrar_cuenta()` (papelera: copia en `data/borrados/`, recuperable 30 días y luego se borra de verdad) y después se anonimiza el usuario. La confirmación dice que los datos se borran a los 30 días y que escriba a info@tukansoftware.com para deshacerlo. Para recuperarla hay que restaurar la cuenta desde la papelera (Panel Tukán / `restaurar_cuenta()`) y devolverle el usuario desde la copia, porque el usuario ya quedó anonimizado.
- **Superadministrador:** no puede (mensaje). **Revisor** (`revisor.google@tukanec.com`, también el de Apple): eliminación SIMULADA: mismo flujo y misma confirmación, cierra la sesión pero no borra nada (queda «SIMULADA» en la bitácora).
- **Portal de padres** (`public/familia.php`): tienen cuenta propia (cédula + clave de 4 a 6 números), así que hay «Eliminar mi cuenta de padres» (borra la clave y desconecta Telegram; los datos de los hijos los conserva la academia y se piden con `index.php?v=derechos`).
- Inglés en `app/idiomas/eliminar_cuenta.php` (se carga como el de avisos de Tukán). También se agregó la ruta a `area_pagina`, `paginas_base`, el perfil «evento», la ayuda contextual y las excepciones de `public/admin.php` (2 pasos obligatorios, cuenta vencida y perfil «Solo consulta» no la bloquean; la demo del sistema no puede eliminarse).
- **Pruebas:** `pruebas/app_iphone/prueba_eliminar_cuenta.py` (62/62). Deja cuentas creadas: córrala después de las otras o reinicie antes (`prueba_ios_estricta.py` y `prueba_app_iphone.py` ya dependían de partir de una base limpia).
- **No cubierto:** los portales de árbitro, delegado y vendedor (`arbitro.php`, `delegado.php`, `vendedor.php`) no tienen este botón (no se usan en TuAcademia); el registro del profesor en `profesores` conserva sus datos de la academia; la bitácora no se borra (es de auditoría).

- (11 dic 2026) **Bienvenida de Tukán**: saludo con botón a WhatsApp de soporte para el administrador de una cuenta de 30 días o menos (`ligas.creado`). Módulo `bienvenida_tukan` sin precio, en todos los planes (`modulos_incluidos_siempre()`). Archivos: `app/tukan_bienvenida.php` (copia sin cambios), `app/bienvenida_tukan.php`, `app/idiomas/bienvenida_tukan.php`; prueba `pruebas/bienvenida_tukan/prueba_bienvenida.php` (36/36). Se ajustaron `prueba_modulos.py` y `prueba_central_v2.py` (el Básico «-» ahora trae también `bienvenida_tukan`). Detalle en README_GITHUB.md.
- (12 dic 2026) **🔗 Achicar enlaces**: pantalla Mi cuenta → Achicar enlaces, botón bajo las cajas de texto y correos achicados (salvo contraseñas y accesos), con la pieza común `app/tukan_acortador.php` (copia sin cambios) y `app/acortador_tukan.php`. Módulo `acortador` sin precio, en todos los planes. Servidor: `sudo bash /var/www/tuacademia/vps/conectar_acortador.sh` (deja `data/tukan-acortador.env`, que el contenedor sí ve). Prueba `pruebas/acortador_tukan/prueba_acortador.php`. Se ajustaron `prueba_modulos.py` y `prueba_central_v2.py` (el Básico «-» trae también `acortador`). Detalle en README_GITHUB.md.

## 15 dic 2026 — Apple rechazó otra vez la app de iPhone (2.1(a): cuentas de Padres y de Academia)

Apple (12 dic) dijo que no pudo entrar a las cuentas de **Padres** y de **Academia**: quiere una cuenta por cada tipo de acceso.
Ahora `php app/revisor_google.php crear` (lo corre `clave_revisor.sh` de tukan-iphone) arma en la Academia Ejemplo Tukán:
- **Dueño**: revisor.google@tukanec.com con la clave del revisor (como antes).
- **Profesor**: profesor.revisor@tukanec.com con **la misma clave** (la profesora Lucía Mena).
- **Portal de padres**: cédula **0999999999** y clave = los **últimos 6 números** de la clave del revisor (si tiene menos de 4 números: 2580).
  La familia de ejemplo (Emilia y Renata Andrade Proaño) pasa a esa cédula. La misma regla la usa tukan-iphone para escribirle la clave a Apple.
- «Eliminar mi cuenta» es **simulada** para las 3 (solo cierra la sesión), así el siguiente revisor puede entrar.
- Prueba: `bash pruebas/v38/reiniciar.sh && python3 pruebas/app_iphone/prueba_revisor_cuentas.py` (29/29).
- Servidor: `cd $HOME/tuacademia && git pull && cd $HOME && sudo bash tuacademia/vps/vps/vps_2_codigo.sh` y después correr otra vez
  `clave_revisor.sh` (pide la clave del revisor dos veces) para que se creen el profesor y la familia.
