/* Elemental · Modo claro — pantalla de ajustes */
(function ($) {
  var $lista = $('#ea-bloques');
  var plantilla = $('#ea-tpl-bloque').html() || '';
  var ajustesEditor = window.EA_TEMA_EDITOR || null;
  var contador = Date.now();

  function crearEditor(textarea) {
    if (!ajustesEditor || !window.wp || !wp.codeEditor) return;
    var ed = wp.codeEditor.initialize(textarea, ajustesEditor);
    $(textarea).data('ea-editor', ed);
  }
  function refrescar($bloque) {
    var ed = $bloque.find('textarea.ea-css').data('ea-editor');
    if (ed && ed.codemirror) ed.codemirror.refresh();
  }

  $lista.find('textarea.ea-css').each(function () { crearEditor(this); });

  $('#ea-agregar').on('click', function () {
    var $nuevo = $(plantilla.replace(/__i__/g, 'n' + (contador++)));
    $lista.append($nuevo);
    crearEditor($nuevo.find('textarea.ea-css')[0]);
    $nuevo.find('.ea-bloque__nombre').trigger('focus');
  });

  $lista.on('click', '.ea-quitar', function () {
    if (window.confirm('¿Quitar este bloque? Se elimina al guardar los cambios.')) {
      $(this).closest('.ea-bloque').remove();
    }
  });
  $lista.on('click', '.ea-subir', function () {
    var $b = $(this).closest('.ea-bloque');
    $b.prev('.ea-bloque').before($b);
    refrescar($b);
  });
  $lista.on('click', '.ea-bajar', function () {
    var $b = $(this).closest('.ea-bloque');
    $b.next('.ea-bloque').after($b);
    refrescar($b);
  });
  $lista.on('click', '.ea-plegar', function () {
    var $b = $(this).closest('.ea-bloque');
    $b.toggleClass('is-plegado');
    $(this).attr('aria-expanded', $b.hasClass('is-plegado') ? 'false' : 'true');
    if (!$b.hasClass('is-plegado')) refrescar($b);
  });
  $lista.on('change', '.ea-bloque__activo input', function () {
    $(this).closest('.ea-bloque').toggleClass('is-inactivo', !this.checked);
  });

  /* CodeMirror escribe en el textarea antes de enviar */
  $('#ea-form').on('submit', function () {
    $lista.find('textarea.ea-css').each(function () {
      var ed = $(this).data('ea-editor');
      if (ed && ed.codemirror) ed.codemirror.save();
    });
  });
})(jQuery);
