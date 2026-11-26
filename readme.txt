=== Elemental · Modo claro ===
Versión: 1.1.0
Requiere: WordPress 6.0+, PHP 7.4+

Modo claro / oscuro para el sitio de Elemental Advisor.

== Novedades 1.1.0 ==
* Conversión automática: cada widget HTML de Elementor (páginas actuales y futuras) obtiene su versión clara sin escribir CSS.
  - Fondos negros -> blanco; fondos azul oscuro (#000687 y familia) -> tinte azul muy claro.
  - Textos blancos -> azul tinta (#0B1035) con la misma transparencia.
  - Colores de marca (púrpura, azul brillante, verde, amarillo, naranja, rojo) se conservan; en textos se oscurecen lo justo para leerse sobre blanco.
  - Texto sobre botones, pastillas o íconos de color se conserva.
  - Resplandores y sombras de color más suaves (ajustable).
  - El modo oscuro queda idéntico (verificado píxel a píxel).
* Excepciones: clases que se quedan oscuras (por defecto ef-root = footer), clases con CSS propio (por defecto ea-root = header), atributo data-ea-oscuro en cualquier elemento y data-ea-claro="no" en un bloque.

== Qué hace ==
* Imprime en el <head> un script que pone <html data-theme="dark|light"> antes de pintar la página (sin parpadeo).
* Cualquier elemento con el atributo data-ea-tema funciona como switch (el header de Elemental trae dos: escritorio y móvil).
* Recuerda la elección del visitante en todas las URLs (localStorage, clave "ea-tema") y sincroniza pestañas abiertas.
* Fundido suave al cambiar (View Transitions); en navegadores sin soporte el cambio es instantáneo.
* Guarda el CSS claro por bloques en Apariencia > Modo claro (editor con resaltado de código).

== Instalación ==
1. Plugins > Añadir nuevo > Subir plugin > elemental-modo-claro.zip > Activar.
2. Al activarlo por primera vez se crean los bloques "Global (página)" y "Header".
3. Pega el header nuevo (header-elemental.html) en el widget HTML del Theme Builder > Header.

== Uso ==
* Cada regla del modo claro debe empezar con html[data-theme="light"].
* Un bloque por sección; el orden de los bloques es el orden de impresión.
* Vista previa sin guardar preferencia: agrega ?ea-tema=light a cualquier URL.
* API JS: eaTema.actual(), eaTema.cambiar('light'|'dark'), eaTema.alternar(). Evento: document 'ea:tema'.

== Caché / optimización ==
Si usas un plugin de caché que retrase o combine JavaScript (LiteSpeed, WP Rocket, etc.), excluye el script con id "ea-tema-init" para que se ejecute de inmediato.

== Desinstalar ==
Al eliminar el plugin desde WordPress se borran sus ajustes.

== Registro de cambios ==
= 1.2.0 =
* Colores vivos en modo claro: los títulos con degradado (background-clip: text) y las palabras resaltadas de los títulos se ven saturados, sin tonos café; los amarillos pasan a naranja y la mezcla del degradado se hace en HSL (pasa por tonos vivos, no por oliva).
* Morados a azul en modo claro: colores, variables, bordes y resplandores morados pasan al azul de marca (los resplandores, a un azul claro suave).
* Dos opciones nuevas en Apariencia > Modo claro > Conversión automática. El modo oscuro no cambia.
