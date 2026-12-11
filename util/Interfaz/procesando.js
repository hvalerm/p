(function () {
    'use strict';

    const tiempoAviso = 1000;
    const acciones = new Set();
    const rastreadores = new WeakMap();
    let aviso = null;
    let estiloAgregado = false;

    function prepararAviso() {
        if (!estiloAgregado) {
            const estilo = document.createElement('style');
            estilo.textContent = [
                '#avisoProcesandoSistema{position:fixed;z-index:1000;bottom:20px;left:50%;',
                'max-width:calc(100% - 32px);padding:14px 20px;border-radius:6px;',
                'background:#216239;color:#fff;box-shadow:0 3px 12px #0003;',
                'text-align:center;pointer-events:none;visibility:hidden;',
                'transform:translate(-50%,calc(100% + 20px));',
                'transition:transform .5s ease,visibility 0s linear .5s}',
                '#avisoProcesandoSistema.visible{visibility:visible;transform:translate(-50%,0);',
                'transition:transform .5s ease,visibility 0s}',
                '@media(prefers-reduced-motion:reduce){#avisoProcesandoSistema{transition:none}}'
            ].join('');
            document.head.appendChild(estilo);
            estiloAgregado = true;
        }

        if (!aviso) {
            aviso = document.createElement('div');
            aviso.id = 'avisoProcesandoSistema';
            aviso.setAttribute('role', 'status');
            aviso.setAttribute('aria-live', 'polite');
            aviso.setAttribute('aria-atomic', 'true');
            aviso.setAttribute('aria-hidden', 'true');
            aviso.textContent = 'Procesando, por favor espere...';
            document.body.appendChild(aviso);
        }
    }

    function actualizarAviso() {
        const hayAccionVisible = Array.from(acciones).some(function (accion) {
            return accion.visible;
        });
        if (!hayAccionVisible) {
            if (aviso) {
                aviso.classList.remove('visible');
                aviso.setAttribute('aria-hidden', 'true');
            }
            return;
        }

        prepararAviso();
        aviso.classList.add('visible');
        aviso.setAttribute('aria-hidden', 'false');
    }

    function iniciarAccion() {
        const accion = { visible: false, temporizador: null };
        acciones.add(accion);
        accion.temporizador = window.setTimeout(function () {
            accion.visible = true;
            actualizarAviso();
        }, tiempoAviso);

        return function finalizarAccion() {
            if (!acciones.has(accion)) return;
            window.clearTimeout(accion.temporizador);
            acciones.delete(accion);
            actualizarAviso();
        };
    }

    function esEnlaceDeNavegacion(enlace, doc) {
        if (!enlace.href || enlace.hasAttribute('download')
            || (enlace.target && enlace.target.toLowerCase() !== '_self')) return false;

        const destino = new URL(enlace.href, doc.baseURI);
        const actual = new URL(doc.defaultView.location.href);
        const esSoloAncla = destino.pathname === actual.pathname
            && destino.search === actual.search
            && destino.hash !== actual.hash;
        return ['http:', 'https:'].includes(destino.protocol)
            && destino.origin === actual.origin
            && !esSoloAncla;
    }

    function buscarFrameDestino(doc, nombre) {
        if (!nombre || ['_self', '_parent', '_top', '_blank'].includes(nombre.toLowerCase())) return null;
        return Array.from(doc.querySelectorAll('iframe, frame')).find(function (frame) {
            return frame.name === nombre || frame.id === nombre;
        }) || null;
    }

    function instalarRastreador(doc) {
        if (!doc || !doc.defaultView) return null;
        const existente = rastreadores.get(doc);
        if (existente) return existente;

        const vista = doc.defaultView;
        const accionesLocales = new Set();
        const accionesNavegacion = new Set();
        let candidatoSolicitud = false;
        let generacionCandidato = 0;

        function agregarAccion(coleccion) {
            const detener = iniciarAccion();
            let activa = true;
            function finalizar() {
                if (!activa) return;
                activa = false;
                accionesLocales.delete(finalizar);
                if (coleccion) coleccion.delete(finalizar);
                detener();
            }
            accionesLocales.add(finalizar);
            if (coleccion) coleccion.add(finalizar);
            return finalizar;
        }

        function marcarSolicitudDeUsuario() {
            candidatoSolicitud = true;
            const generacion = ++generacionCandidato;
            vista.setTimeout(function () {
                if (generacion === generacionCandidato) candidatoSolicitud = false;
            });
        }

        function tomarCandidato() {
            if (!candidatoSolicitud) return null;
            candidatoSolicitud = false;
            generacionCandidato++;
            return agregarAccion();
        }

        function interceptarFetch() {
            if (typeof vista.fetch !== 'function' || vista.fetch.__procesandoInterceptado) return;
            const fetchOriginal = vista.fetch;
            const fetchInterceptado = function () {
                const finalizar = tomarCandidato();
                let resultado;
                try {
                    resultado = fetchOriginal.apply(vista, arguments);
                } catch (error) {
                    if (finalizar) finalizar();
                    throw error;
                }
                if (finalizar) Promise.resolve(resultado).then(finalizar, finalizar);
                return resultado;
            };
            fetchInterceptado.__procesandoInterceptado = true;
            vista.fetch = fetchInterceptado;
        }

        function interceptarXhr() {
            const XHR = vista.XMLHttpRequest;
            if (!XHR || XHR.prototype.send.__procesandoInterceptado) return;
            const enviarOriginal = XHR.prototype.send;
            const enviarInterceptado = function () {
                const finalizar = tomarCandidato();
                if (finalizar) this.addEventListener('loadend', finalizar, { once: true });
                try {
                    return enviarOriginal.apply(this, arguments);
                } catch (error) {
                    if (finalizar) finalizar();
                    throw error;
                }
            };
            enviarInterceptado.__procesandoInterceptado = true;
            XHR.prototype.send = enviarInterceptado;
        }

        doc.addEventListener('click', function (event) {
            const objetivo = event.target instanceof vista.Element
                ? event.target.closest('a[href],button,input[type="submit"],input[type="image"]')
                : null;
            if (!objetivo || objetivo.matches(':disabled')) return;

            marcarSolicitudDeUsuario();
            if (objetivo.matches('a[href]') && esEnlaceDeNavegacion(objetivo, doc)) {
                const finalizar = agregarAccion(accionesNavegacion);
                vista.setTimeout(function () {
                    if (event.defaultPrevented) finalizar();
                });
            }
        }, true);

        doc.addEventListener('submit', function (event) {
            const formulario = event.target;
            marcarSolicitudDeUsuario();
            vista.setTimeout(function () {
                if (event.defaultPrevented) return;
                const enviar = event.submitter;
                const destino = (enviar && enviar.formTarget) || formulario.target || '_self';
                const finalizar = agregarAccion();
                const frame = buscarFrameDestino(doc, destino);
                if (frame) frame.addEventListener('load', finalizar, { once: true });
            });
        }, true);

        const rastreador = {
            detenerTodo: function () {
                Array.from(accionesLocales).forEach(function (finalizar) {
                    finalizar();
                });
                candidatoSolicitud = false;
                generacionCandidato++;
            },
            detenerNavegaciones: function () {
                Array.from(accionesNavegacion).forEach(function (finalizar) {
                    finalizar();
                });
            }
        };
        rastreadores.set(doc, rastreador);
        vista.addEventListener('pagehide', rastreador.detenerTodo);
        interceptarFetch();
        interceptarXhr();
        return rastreador;
    }

    const rastreadorPrincipal = instalarRastreador(document);
    window.addEventListener('pagehide', rastreadorPrincipal.detenerTodo);

    const framePrincipal = document.querySelector('iframe.embebida');
    if (framePrincipal) {
        let rastreadorFrame = null;
        framePrincipal.addEventListener('load', function () {
            if (rastreadorFrame) rastreadorFrame.detenerTodo();
            if (rastreadorPrincipal) rastreadorPrincipal.detenerNavegaciones();
            rastreadorFrame = instalarRastreador(framePrincipal.contentDocument);
        });
        if (framePrincipal.contentDocument
            && framePrincipal.contentDocument.readyState === 'complete') {
            rastreadorFrame = instalarRastreador(framePrincipal.contentDocument);
        }
    }
})();
