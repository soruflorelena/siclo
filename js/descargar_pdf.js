/*
 * SICLO: genera el PDF de un formato (.hoja) y lo descarga directo a la carpeta de Descargas,
 * sin abrir la ventana de impresión. Usa html2pdf.js (incluida en js/html2pdf.bundle.min.js).
 *
 * - Desde un formato: botón "Descargar PDF" (llama a sicloDescargarPDF()).
 * - Desde el detalle del reporte: el formato se carga en un marco oculto con ?descargar=1,
 *   genera el PDF y se lo envía a la página del detalle, que hace la descarga.
 */
(function () {
    function opciones(nombre) {
        return {
            margin: [12, 15, 12, 15],
            filename: nombre,
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' },
            jsPDF: { unit: 'mm', format: 'letter', orientation: 'portrait' },
            pagebreak: { mode: ['css', 'legacy'] }
        };
    }

    function hoja() {
        return document.querySelector('.hoja');
    }

    function nombreArchivo() {
        return document.body.getAttribute('data-pdf') || 'formato.pdf';
    }

    // Descarga desde la propia página del formato
    window.sicloDescargarPDF = function (boton) {
        const texto = boton ? boton.textContent : '';
        if (boton) { boton.disabled = true; boton.textContent = 'Generando PDF…'; }
        return html2pdf().set(opciones(nombreArchivo())).from(hoja()).save()
            .catch(function () { alert('No se pudo generar el PDF. Intenta con el botón Imprimir.'); })
            .then(function () { if (boton) { boton.disabled = false; boton.textContent = texto; } });
    };

    // Dentro de un marco oculto: genera el PDF y lo envía a la página que lo pidió
    window.sicloGenerarParaPadre = function () {
        html2pdf().set(opciones(nombreArchivo())).from(hoja()).outputPdf('blob')
            .then(function (blob) {
                window.parent.postMessage({ tipo: 'siclo-pdf', nombre: nombreArchivo(), blob: blob }, window.location.origin);
            })
            .catch(function () {
                window.parent.postMessage({ tipo: 'siclo-pdf-error' }, window.location.origin);
            });
    };

    // Página del detalle: botones con data-formato="formato_x.php?folio=..."
    window.sicloBotonesPDF = function () {
        let activo = null;

        function terminar() {
            if (!activo) { return; }
            activo.boton.disabled = false;
            activo.boton.textContent = activo.texto;
            activo.marco.remove();
            clearTimeout(activo.limite);
            activo = null;
        }

        window.addEventListener('message', function (e) {
            if (e.origin !== window.location.origin || !activo || !e.data) { return; }
            if (e.data.tipo === 'siclo-pdf') {
                const url = URL.createObjectURL(e.data.blob);
                const enlace = document.createElement('a');
                enlace.href = url;
                enlace.download = e.data.nombre;
                document.body.appendChild(enlace);
                enlace.click();
                enlace.remove();
                setTimeout(function () { URL.revokeObjectURL(url); }, 10000);
                terminar();
            } else if (e.data.tipo === 'siclo-pdf-error') {
                terminar();
                alert('No se pudo generar el PDF.');
            }
        });

        document.querySelectorAll('[data-formato]').forEach(function (boton) {
            boton.addEventListener('click', function () {
                if (activo) { return; }
                const marco = document.createElement('iframe');
                marco.setAttribute('aria-hidden', 'true');
                marco.style.cssText = 'position: fixed; left: -10000px; top: 0; width: 900px; height: 1200px; border: 0;';
                marco.src = boton.getAttribute('data-formato') + '&descargar=1';
                activo = {
                    boton: boton,
                    texto: boton.textContent,
                    marco: marco,
                    limite: setTimeout(function () { terminar(); alert('El PDF tardó demasiado. Intenta de nuevo.'); }, 30000)
                };
                boton.disabled = true;
                boton.textContent = 'Generando PDF…';
                document.body.appendChild(marco);
            });
        });
    };
})();
