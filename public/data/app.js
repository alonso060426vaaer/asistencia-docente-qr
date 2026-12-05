/* ==========================================================================
   Comportamiento común de las vistas (sin librerías, JavaScript que entiende
   cualquier navegador desde ~2017: nada de ?. ni ??).
   - Menú lateral: abrir/cerrar en teléfono, plegar en PC (se recuerda).
   - Ventana de confirmación propia en vez de confirm() del navegador.
   - Ver/ocultar contraseña, buscador y filtro de tablas, reloj en vivo.
   ========================================================================== */
(function () {
    'use strict';

    var raiz = document.documentElement;

    function cerca(el, selector) {
        var coincide = Element.prototype.matches || Element.prototype.msMatchesSelector || Element.prototype.webkitMatchesSelector;
        while (el && el.nodeType === 1) {
            if (coincide.call(el, selector)) { return el; }
            el = el.parentNode;
        }
        return null;
    }

    function guardar(clave, valor) {
        try { localStorage.setItem(clave, valor); } catch (e) { /* modo privado */ }
    }

    /* ---------- Menú lateral ---------- */
    function abrirMenu() { raiz.classList.add('menu-abierto'); }
    function cerrarMenu() { raiz.classList.remove('menu-abierto'); }

    /* ---------- Ventanas (modales) ---------- */
    var formularioPorConfirmar = null;

    function abrirModal(modal) {
        if (!modal) { return; }
        modal.classList.add('show');
        var foco = modal.querySelector('[autofocus], input:not([type=hidden]), .btn-secundario');
        if (foco) { setTimeout(function () { try { foco.focus(); } catch (e) {} }, 60); }
    }

    function cerrarModal(modal) {
        if (modal) { modal.classList.remove('show'); }
    }

    function confirmar(boton) {
        var modal = document.getElementById('uiConfirmar');
        var formulario = boton.form || cerca(boton, 'form');
        if (!modal || !formulario) { return; }
        formularioPorConfirmar = formulario;
        document.getElementById('uiConfirmarTitulo').textContent = boton.getAttribute('data-confirmar-titulo') || '¿Estás seguro?';
        document.getElementById('uiConfirmarTexto').textContent = boton.getAttribute('data-confirmar') || 'Esta acción no se puede deshacer.';
        document.getElementById('uiConfirmarAceptar').textContent = boton.getAttribute('data-confirmar-boton') || 'Eliminar';
        abrirModal(modal);
    }

    /* ---------- Clics (un solo escuchador para todo) ---------- */
    document.addEventListener('click', function (ev) {
        var t = ev.target;

        if (cerca(t, '[data-abrir-menu]')) { abrirMenu(); return; }
        if (cerca(t, '[data-cerrar-menu]')) { cerrarMenu(); return; }

        if (cerca(t, '[data-plegar]')) {
            raiz.classList.toggle('lateral-plegada');
            guardar('asistencia_lateral', raiz.classList.contains('lateral-plegada') ? 'plegada' : 'abierta');
            return;
        }

        var botonConfirmar = cerca(t, '[data-confirmar]');
        if (botonConfirmar) { ev.preventDefault(); confirmar(botonConfirmar); return; }

        if (t.id === 'uiConfirmarAceptar') {
            var f = formularioPorConfirmar;
            formularioPorConfirmar = null;
            cerrarModal(document.getElementById('uiConfirmar'));
            if (f) { f.submit(); }
            return;
        }

        var cerrar = cerca(t, '[data-cerrar-modal]');
        if (cerrar) { cerrarModal(cerca(cerrar, '.modal')); return; }

        /* Tocar el fondo oscuro cierra la ventana */
        if (t.classList && t.classList.contains('modal') && t.classList.contains('show') && !t.hasAttribute('data-fija')) {
            cerrarModal(t);
            return;
        }

        var verClave = cerca(t, '[data-ver-clave]');
        if (verClave) {
            var campo = document.getElementById(verClave.getAttribute('data-ver-clave'));
            if (campo) {
                var mostrar = campo.type === 'password';
                campo.type = mostrar ? 'text' : 'password';
                verClave.setAttribute('aria-pressed', mostrar ? 'true' : 'false');
                verClave.setAttribute('aria-label', mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña');
                var ojo = verClave.querySelector('.ver-si');
                var ojoNo = verClave.querySelector('.ver-no');
                if (ojo && ojoNo) { ojo.style.display = mostrar ? 'none' : ''; ojoNo.style.display = mostrar ? '' : 'none'; }
                campo.focus();
            }
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape' && ev.key !== 'Esc') { return; }
        cerrarMenu();
        var abiertos = document.querySelectorAll('.modal.show');
        for (var i = 0; i < abiertos.length; i++) {
            if (!abiertos[i].hasAttribute('data-fija')) { cerrarModal(abiertos[i]); }
        }
    });

    /* Si se agranda la ventana a PC, el menú de teléfono se cierra solo */
    window.addEventListener('resize', function () {
        if (window.innerWidth >= 1024) { cerrarMenu(); }
    });

    /* ---------- Buscador y filtro de listas ---------- */
    function normalizar(texto) {
        texto = String(texto || '').toLowerCase();
        if (texto.normalize) { texto = texto.normalize('NFD').replace(/[̀-ͯ]/g, ''); }
        return texto;
    }

    function filtrar(destino) {
        var lista = document.querySelector(destino);
        if (!lista) { return; }
        var buscador = document.querySelector('[data-filtrar="' + destino + '"]');
        var selector = document.querySelector('[data-filtrar-estado="' + destino + '"]');
        var q = normalizar(buscador ? buscador.value : '');
        var estado = selector ? selector.value : '';
        var items = lista.querySelectorAll('[data-buscar]');
        var visibles = 0;
        for (var i = 0; i < items.length; i++) {
            var it = items[i];
            var okTexto = q === '' || normalizar(it.getAttribute('data-buscar')).indexOf(q) !== -1;
            var okEstado = estado === '' || it.getAttribute('data-estado') === estado;
            var ver = okTexto && okEstado;
            it.style.display = ver ? '' : 'none';
            if (ver) { visibles++; }
        }
        var vacio = document.querySelector('[data-sin-resultados="' + destino + '"]');
        if (vacio) { vacio.style.display = visibles === 0 && items.length > 0 ? '' : 'none'; }
        var cuenta = document.querySelector('[data-cuenta="' + destino + '"]');
        if (cuenta) { cuenta.textContent = String(visibles); }
    }

    function enlazarFiltros() {
        var campos = document.querySelectorAll('[data-filtrar], [data-filtrar-estado]');
        for (var i = 0; i < campos.length; i++) {
            (function (campo) {
                var destino = campo.getAttribute('data-filtrar') || campo.getAttribute('data-filtrar-estado');
                var evento = campo.tagName === 'SELECT' ? 'change' : 'input';
                campo.addEventListener(evento, function () { filtrar(destino); });
            })(campos[i]);
        }
    }

    /* ---------- Reloj en vivo (terminal de marcación) ---------- */
    function dos(n) { return n < 10 ? '0' + n : String(n); }

    function iniciarReloj() {
        var reloj = document.querySelector('[data-reloj]');
        if (!reloj) { return; }
        var hora = reloj.querySelector('[data-reloj-hora]');
        var seg = reloj.querySelector('[data-reloj-seg]');
        var fecha = reloj.querySelector('[data-reloj-fecha]');
        var dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        var meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre'];
        function pintar() {
            var d = new Date();
            if (hora) { hora.textContent = dos(d.getHours()) + ':' + dos(d.getMinutes()); }
            if (seg) { seg.textContent = dos(d.getSeconds()); }
            if (fecha) { var texto = dias[d.getDay()] + ', ' + d.getDate() + ' de ' + meses[d.getMonth()] + ' de ' + d.getFullYear(); fecha.textContent = texto.charAt(0).toUpperCase() + texto.slice(1); }
        }
        pintar();
        setInterval(pintar, 1000);
    }

    enlazarFiltros();
    iniciarReloj();
})();
