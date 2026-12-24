# Idiomas en TuVocalía y TuAcademia

El programa usa su propio traductor (v28), no Tukán Idiomas v2.

- `app/idioma.php`: traduce la página ya armada. El texto en español es la clave.
- `app/idiomas/en.php` (y `fr.php`, `pt.php`, `it.php`): diccionarios. En una clave, `{n}` es un número, `{s}` un texto
  variable y `{f}` una fecha escrita en español («sáb 19 dic», «diciembre 2026»).
- `app/idiomas/js.php`: textos fijos del JavaScript que va dentro de las páginas (clave = texto del código con sus comillas).
- Se traducen además: los mensajes de `confirm()/alert()/prompt()`, el texto de los botones de WhatsApp (`?text=`),
  los correos (en el idioma del destinatario; a los superadministradores en español), y los manuales (`app/manuales/<manual>.<idioma>.html`).
- No se traduce: lo que escribe cada cliente, facturas y textos del SRI, textos legales, el panel del súper usuario
  ni las respuestas de la IA de ayuda.

## Estado

Inglés completo al 24 de diciembre de 2026: 13827 textos en `en.php` (cerca de 3.000 nuevos, la mayoría compartidos con
TuVocalía) y 100 textos de JavaScript.

Pendiente:
- Francés, portugués e italiano no tienen los textos agregados el 24 de diciembre.
- El PDF del manual de academias (`Manual-TuAcademia-Academias.pdf`) solo está en español.
- «Procesando…» de `public/assets/tukan-ui.js` (pieza común a todos los programas) sigue en español.
- Los avisos por Telegram siguen en español.

## Para revisar

Con `'idioma_faltantes' => '/ruta/faltan.txt'` en `app/config.php` (solo en desarrollo) se anotan los textos sin traducción.
