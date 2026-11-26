/* Elemental · Modo claro — se imprime en línea dentro del <head>.
   1) Pone <html data-theme="light|dark"> antes de pintar la página (sin parpadeo).
   2) Cualquier elemento con el atributo data-ea-tema funciona como switch.
   3) Recuerda la elección en todas las URLs y sincroniza pestañas abiertas. */
(function (w, d) {
  var c = w.EA_TEMA_CONFIG || {};
  var html = d.documentElement;
  var CLAVE = c.clave || 'ea-tema';

  function valido(t) { return t === 'light' || t === 'dark'; }
  function leer() { try { return w.localStorage.getItem(CLAVE); } catch (e) { return null; } }
  function guardar(t) { try { w.localStorage.setItem(CLAVE, t); } catch (e) {} }
  function sistemaClaro() { return !!(w.matchMedia && w.matchMedia('(prefers-color-scheme: light)').matches); }
  function movimientoReducido() { return !!(w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches); }

  function inicial() {
    if (!c.activo) return 'dark';
    var url = /[?&]ea-tema=(light|dark)(&|$)/.exec(w.location.search); /* vista previa: ?ea-tema=light */
    if (url) return url[1];
    var guardado = leer();
    if (valido(guardado)) return guardado;
    if (c.inicial === 'system') return sistemaClaro() ? 'light' : 'dark';
    return valido(c.inicial) ? c.inicial : 'dark';
  }

  html.setAttribute('data-theme', inicial());
  if (!c.activo) return;

  function actual() { return html.getAttribute('data-theme') === 'light' ? 'light' : 'dark'; }

  function pintarSwitches() {
    var claro = actual() === 'light' ? 'true' : 'false';
    var botones = d.querySelectorAll('[data-ea-tema]');
    for (var i = 0; i < botones.length; i++) botones[i].setAttribute('aria-checked', claro);
  }

  function aplicar(t, persistir) {
    if (!valido(t)) return;
    html.setAttribute('data-theme', t);
    if (persistir) guardar(t);
    pintarSwitches();
    try { d.dispatchEvent(new CustomEvent('ea:tema', { detail: { tema: t } })); } catch (e) {}
  }

  function cambiar(t) {
    if (!valido(t) || t === actual()) return;
    if (d.startViewTransition && c.duracion > 0 && !movimientoReducido()) {
      d.startViewTransition(function () { aplicar(t, true); });
    } else {
      aplicar(t, true);
    }
  }

  d.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-ea-tema]') : null;
    if (!b) return;
    e.preventDefault();
    cambiar(actual() === 'light' ? 'dark' : 'light');
  });

  if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', pintarSwitches);
  else pintarSwitches();

  w.addEventListener('storage', function (e) {
    if (e.key === CLAVE && valido(e.newValue)) aplicar(e.newValue, false);
  });

  /* API pública: eaTema.actual(), eaTema.cambiar('light'|'dark'), eaTema.alternar() */
  w.eaTema = {
    actual: actual,
    cambiar: cambiar,
    alternar: function () { cambiar(actual() === 'light' ? 'dark' : 'light'); }
  };
})(window, document);
