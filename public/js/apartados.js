$(document).ready(function () {
    $.ajaxSetup({
        headers: {
            "X-CSRF-Token": $("meta[name=csrf-token]").attr("content"),
        },
    });

    $('#cTipoBusquedaApartado').select2({
        width: '100%',
    });
    $('#cEstadoApartado').select2({
        width: '100%',
    });
    $('#modalProductos').on('shown.bs.modal.apartadosSelect2', function () {
        inicializarSelectProductoApartado();
    }).on('hide.bs.modal.apartadosSelect2', function () {
        var select = $(this).find('#id_producto_apartado');
        if (select.data('select2')) select.select2('close');
    });

    $("#gridApartados").bootstrapTable({
        url: "/gridApartados/gridApartados",
        classes: "table-striped",
        method: "post",
        contentType: "application/x-www-form-urlencoded",
        pagination: true,
        pageSize: 10,
        search: true,
        queryParams: function (p) {
            return {
                cTipoBusqueda: $("#cTipoBusquedaApartado").val(),
                cEstadoApartado: $("#cEstadoApartado").val(),
                // cFechaInicioApartado: $("#cFechaInicioApartado").val(),
                // cFechaFinApartado: $("#cFechaFinApartado").val(),
            };
        },
        columns: [{
            field: "id",
            title: "ID",
            visible: false
        }, {
            field: "id",
            title: "Nombre del apartado",
            formatter: "folioApartadoFormatter",
        }, {
            field: "cliente",
            title: "Cliente",
        }, {
            field: "total",
            title: "Total",
            formatter: "montoTotalApartadoFormatter",
        }, {
            field: "abonado",
            title: "Abonado",
            formatter: "montoAbonadoApartadoFormatter",
        }, {
            field: "saldo",
            title: "Saldo",
            formatter: "montoSaldoApartadoFormatter",
        }, {
            field: "estado",
            title: "Estado",
            formatter: "estadoApartadoFormatter",
        }, {
            field: "created_at",
            title: "Fecha",
            formatter: "fechaApartadoFormatter",
        }, {
            field: "acciones",
            title: "",
            width: 240,
            formatter: "accionesApartadoFormatter",
        }],
    });

    // configurarRangoSemanaFechas();

    // Abrir automáticamente historial de abonos si viene el parámetro ver_abonos en la URL
    const urlParams = new URLSearchParams(window.location.search);
    const verAbonosId = urlParams.get('ver_abonos');
    if (verAbonosId) {
        verHistorialAbonos(verAbonosId);
    }
});

$("#cTipoBusquedaApartado").on("change", function () {
    $("#gridApartados").bootstrapTable("refresh");
});

// $("#cEstadoApartado, #cFechaInicioApartado, #cFechaFinApartado").on("change", function () {
//     limitarRangoSemana();
//     $("#gridApartados").bootstrapTable("refresh");
// });
$("#cEstadoApartado").on("change", function () {
    // limitarRangoSemana();
    $("#gridApartados").bootstrapTable("refresh");
});

// function configurarRangoSemanaFechas() {
//     var hoy = obtenerFechaISO(new Date());
//     var haceSieteDias = new Date();
//     haceSieteDias.setDate(haceSieteDias.getDate() - 6);

//     $("#cFechaFinApartado").val(hoy);
//     $("#cFechaInicioApartado").val(obtenerFechaISO(haceSieteDias));
// }

// function limitarRangoSemana() {
//     var fechaInicio = $("#cFechaInicioApartado").val();
//     var fechaFin = $("#cFechaFinApartado").val();

//     if (!fechaInicio || !fechaFin) {
//         return;
//     }

//     var inicio = new Date(fechaInicio + "T00:00:00");
//     var fin = new Date(fechaFin + "T00:00:00");

//     if (inicio > fin) {
//         $("#cFechaFinApartado").val(fechaInicio);
//         return;
//     }

//     var milisegundosPorDia = 1000 * 60 * 60 * 24;
//     var diferenciaDias = Math.floor((fin - inicio) / milisegundosPorDia) + 1;

//     if (diferenciaDias > 7) {
//         var nuevoInicio = new Date(fin);
//         nuevoInicio.setDate(fin.getDate() - 6);
//         $("#cFechaInicioApartado").val(obtenerFechaISO(nuevoInicio));
//     }
// }

function obtenerFechaISO(fecha) {
    var anio = fecha.getFullYear();
    var mes = String(fecha.getMonth() + 1).padStart(2, "0");
    var dia = String(fecha.getDate()).padStart(2, "0");
    return anio + "-" + mes + "-" + dia;
}

function fechaApartadoFormatter(value, row) {
    const fecha = new Date(row.created_at);

    // Extraer el día, mes y año
    const dia = fecha.getDate();
    const mes = fecha.getMonth() + 1; // Los meses en JavaScript son base 0, así que sumamos 1
    const anio = fecha.getFullYear();
    const horas = fecha.getHours();
    const minutos = fecha.getMinutes();
    const segundos = fecha.getSeconds();

    // Formatear la fecha en formato d/m/y
    const fechaFormateada = `${dia}/${mes}/${anio} ${horas}:${minutos}:${segundos}`;

    return fechaFormateada;
}

function folioApartadoFormatter(value, row) {
    if(row.nombre_apartado == null){
         return "Detalle de venta Apartado #" + row.id;
    }else{
        return row.nombre_apartado;
    }
   
}

function montoTotalApartadoFormatter(value, row) {
    return "$" + (Math.round(parseFloat(row.total) * 100) / 100).toFixed(2);
}

function montoAbonadoApartadoFormatter(value, row) {
    return "$" + (Math.round(parseFloat(row.abonado) * 100) / 100).toFixed(2);
}

function montoSaldoApartadoFormatter(value, row) {
    const saldo = Math.round(parseFloat(row.saldo) * 100) / 100;
    const color = saldo > 0 ? "#e74c3c" : "#27ae60";
    return '<strong style="color: ' + color + ';">$' + saldo.toFixed(2) + '</strong>';
}

function estadoApartadoFormatter(value, row) {
    if (row.estado === 'LIQUIDADO') {
        return '<span class="badge badge-success">LIQUIDADO</span>';
    }
    if (row.estado === 'CANCELADO') {
        return '<span class="badge badge-danger">CANCELADO</span>';
    }
    return '<span class="badge badge-warning">ABIERTO</span>';
}

function accionesApartadoFormatter(value, row) {
    let html = '';

    html += '<button type="button" style="margin-right: 2px;" class="btn btn-light" title="Cambiar nombre de apartado" onclick="abrirModalNombreApartado(' + row.id + ', \'' + escaparTexto(row.nombre_apartado) + '\', ' + row.id_cliente + ')"><i class="fas fa-pen"></i></button>';

    if (row.estado === 'ABIERTO') {
        html += '<button type="button" style="margin-right: 2px;" class="btn btn-primary" title="Abonar" onclick="abrirModalAbono(' + row.id + ', \'' + escaparTexto(row.cliente) + '\', ' + row.total + ', ' + row.abonado + ', ' + row.saldo + ')"><i class="fas fa-money-bill"></i></button>';
        if (hasPermission('manage_apartados')) {
            html += '<button type="button" style="margin-right: 2px;" class="btn btn-warning" title="Cancelar apartado" onclick="cancelarApartado(' + row.id + ')"><i class="fas fa-ban"></i></button>';
        }
    }

    html += '<button type="button" style="margin-right: 2px;" class="btn btn-info" title="Ver productos" onclick="verProductosApartado(' + row.id + ')"><i class="fas fa-box"></i></button>';
    html += '<button type="button" style="margin-right: 2px;" class="btn btn-secondary" title="Ver historial de abonos" onclick="verHistorialAbonos(' + row.id + ')"><i class="fas fa-history"></i></button>';
    html += '<button type="button" style="margin-right: 2px;" class="btn btn-danger" title="Descargar PDF Historial de abonos" onclick="descargarPdfApartado(' + row.id + ')"><i class="fas fa-file-pdf"></i></button>';
    html += '<button type="button" style="margin-right: 2px;" class="btn btn-success" title="Enviar PDF Historial de abonos por WhatsApp" onclick="enviarPdfWhatsApp(' + row.id + ', \'' + escaparTexto(row.telefono) + '\')"><i class="fab fa-whatsapp"></i></button>';

    if (row.estado === 'LIQUIDADO') {
        html += '<button type="button" style="margin-right: 2px;" class="btn btn-success" title="Ejecutar venta" onclick="ejecutarApartado(' + row.id + ')"><i class="fas fa-check"></i></button>';
    }

    return '<div class="workspace-row-actions">' + html + '</div>';
}

function escaparTexto(texto) {
    return (texto || '').replace(/'/g, "\\'");
}

function redondearMonto(valor) {
    return Math.round((parseFloat(valor) || 0) * 100) / 100;
}

function normalizarMonto(valor) {
    let texto = (valor || "").toString().trim().replace(/\s+/g, "").replace(/,/g, ".");
    texto = texto.replace(/[^\d.]/g, "");

    const partes = texto.split(".");
    if (partes.length > 2) {
        texto = partes.shift() + "." + partes.join("");
    }

    return texto;
}

function normalizarTelefonoMx(valor) {
    const soloDigitos = (valor || '').toString().replace(/\D/g, '');

    if (soloDigitos.startsWith('521') && soloDigitos.length > 10) {
        return soloDigitos.substring(3);
    }

    if (soloDigitos.startsWith('52') && soloDigitos.length > 10) {
        return soloDigitos.substring(2);
    }

    if (soloDigitos.startsWith('1') && soloDigitos.length === 11) {
        return soloDigitos.substring(1);
    }

    return soloDigitos;
}

function abrirModalAbono(id, cliente, total, abonado, saldo) {
    const saldoDisponible = redondearMonto(saldo);

    $("#id_apartado_abono").val(id);
    $("#folio-abono").text("#" + id);
    $("#cliente-abono").text(cliente);
    $("#total-abono").text("$" + parseFloat(total).toFixed(2));
    $("#abonado-abono").text("$" + parseFloat(abonado).toFixed(2));
    $("#saldo-abono").html('$' + saldoDisponible.toFixed(2));
    $("#monto_abono")
        .attr("max", saldoDisponible.toFixed(2))
        .attr("data-max", saldoDisponible.toFixed(2))
        .val("");
    $("#max-abono").text("Máximo: $" + saldoDisponible.toFixed(2));
    $("#fecha_abono").val(obtenerFechaActual());
    $("#tipo_pago_abono").val("EFECTIVO");
    $("#observaciones_abono").val("");

    $("#modalAbono").modal("show");
}

$(document).on("input", "#monto_abono", function () {
    const valorNormalizado = normalizarMonto($(this).val());

    if ($(this).val() !== valorNormalizado) {
        $(this).val(valorNormalizado);
    }
});
function abrirModalNombreApartado(id, nombre, idCliente) {
    $("#id_apartado_nombre").val(id);
    $("#nombre-apartado").val(nombre);
    $("#cliente-apartado").val(idCliente);
    $("#modalNombreApartado").modal("show");
}

function obtenerFechaActual() {
    var ahora = new Date();
    var offset = ahora.getTimezoneOffset();
    var fechaLocal = new Date(ahora.getTime() - (offset * 60000));

    return fechaLocal.toISOString().slice(0, 10);
}

function verHistorialAbonos(id) {
    $.ajax({
        url: "/apartados/ver-abonos/" + id,
        type: "get",
        success: function (html) {
            $("#historialAbonosBody").html(html);
            $("#modalHistorialAbonos").modal("show");
        },
        error: function () {
            swal.fire({
                title: "Error",
                text: "No se pudo cargar el historial de abonos.",
                icon: "error",
                showConfirmButton: true,
                confirmButtonText: "Aceptar",
            });
        }
    });
}

function eliminarAbono(idAbono, idApartado) {
    swal.fire({
        title: "¿Eliminar abono?",
        text: "Esta acción no se puede deshacer.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Sí, eliminar",
        confirmButtonColor: "#a72828",
        cancelButtonText: "Cancelar",
    }).then((result) => {
        if (!result.isConfirmed) return;

        $.ajax({
            url: "/apartados/eliminar-abono",
            type: "post",
            dataType: "json",
            data: {
                id_abono: idAbono,
            },
            success: function (data) {
                if (data.lSuccess) {
                    swal.fire({
                        title: "Apartados",
                        text: data.cMensaje,
                        icon: "success",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                    verHistorialAbonos(idApartado);
                    $("#gridApartados").bootstrapTable("refresh");
                } else {
                    swal.fire({
                        title: "Error",
                        text: data.cMensaje,
                        icon: "error",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                }
            },
            error: function () {
                swal.fire({
                    title: "Error",
                    text: "Ocurrió un error al eliminar el abono.",
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            },
        });
    });
}

function editarFechaAbono(idAbono, idApartado, fechaActual) {
    swal.fire({
        title: "Editar fecha de abono",
        input: "date",
        inputValue: fechaActual || obtenerFechaActual(),
        showCancelButton: true,
        confirmButtonText: "Guardar",
        confirmButtonColor: "#28a745",
        cancelButtonText: "Cancelar",
        inputAttributes: {
            max: obtenerFechaActual(),
        },
        inputValidator: (value) => {
            if (!value) {
                return "Debes seleccionar una fecha";
            }
        }
    }).then((result) => {
        if (!result.isConfirmed) return;

        $.ajax({
            url: "/apartados/editar-fecha-abono",
            type: "post",
            dataType: "json",
            data: {
                id_abono: idAbono,
                fecha_abono: result.value,
            },
            success: function (data) {
                if (data.lSuccess) {
                    swal.fire({
                        title: "Apartados",
                        text: data.cMensaje,
                        icon: "success",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                    verHistorialAbonos(idApartado);
                    if ($("#gridApartados").length) {
                        $("#gridApartados").bootstrapTable("refresh");
                    }
                    if ($("#gridVentas").length) {
                        $("#gridVentas").bootstrapTable("refresh");
                    }
                } else {
                    swal.fire({
                        title: "Error",
                        text: data.cMensaje,
                        icon: "error",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                }
            },
            error: function () {
                swal.fire({
                    title: "Error",
                    text: "Ocurrió un error al editar la fecha del abono.",
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            },
        });
    });
}

function inicializarSelectProductoApartado() {
    var modal = $('#modalProductos');
    var select = modal.find('#id_producto_apartado');
    if (!select.length || select.data('select2')) return;
    select.select2({width: '100%', dropdownParent: modal, language: 'es'});
}

function verProductosApartado(id) {
    $.ajax({
        url: "/apartados/ver-productos/" + id,
        type: "get",
        success: function (html) {
            var previous = $('#productosBody').find('#id_producto_apartado');
            if (previous.data('select2')) previous.select2('destroy');
            $("#productosBody").html(html);
            // Refreshing products in an already open modal does not fire shown.bs.modal.
            if ($('#modalProductos').hasClass('show')) inicializarSelectProductoApartado();
            $("#modalProductos").modal("show");
        },
        error: function () {
            swal.fire({
                title: "Error",
                text: "No se pudieron cargar los productos del apartado.",
                icon: "error",
                showConfirmButton: true,
                confirmButtonText: "Aceptar",
            });
        }
    });
}

function agregarProductoAApartado() {
    var idApartado = $("#id_apartado_producto").val();
    var idProducto = $("#id_producto_apartado").val();
    var cantidad = $("#cantidad_producto_apartado").val();

    if (!idProducto) {
        swal.fire({
            title: "Apartados",
            text: "Selecciona un producto para agregar.",
            icon: "warning",
            showConfirmButton: true,
            confirmButtonText: "Aceptar",
        });
        return;
    }

    $.ajax({
        url: "/apartados/agregar-producto",
        type: "post",
        dataType: "json",
        data: {
            id_apartado: idApartado,
            id_producto: idProducto,
            cantidad: cantidad,
        },
        success: function (data) {
            if (data.lSuccess) {
                swal.fire({
                    title: "Apartados",
                    text: data.cMensaje,
                    icon: "success",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
                verProductosApartado(idApartado);
                $("#gridApartados").bootstrapTable("refresh");
            } else {
                swal.fire({
                    title: "Error",
                    text: data.cMensaje,
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            }
        },
        error: function () {
            swal.fire({
                title: "Error",
                text: "Ocurrió un error al agregar el producto al apartado.",
                icon: "error",
                showConfirmButton: true,
                confirmButtonText: "Aceptar",
            });
        },
    });
}

function descargarPdfApartado(id) {
    window.open('/apartados/pdf/' + id, '_blank');
}

function cancelarApartado(id) {
    swal.fire({
        title: "¿Cancelar apartado?",
        text: "El apartado quedará marcado como cancelado.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Sí, cancelar",
        confirmButtonColor: "#a72828",
        cancelButtonText: "No",
    }).then((result) => {
        if (!result.isConfirmed) return;

        $.ajax({
            url: "/apartados/cancelar",
            type: "post",
            dataType: "json",
            data: {
                id_apartado: id,
            },
            success: function (data) {
                if (data.lSuccess) {
                    swal.fire({
                        title: "Apartados",
                        text: data.cMensaje,
                        icon: "success",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                    $("#gridApartados").bootstrapTable("refresh");
                } else {
                    swal.fire({
                        title: "Error",
                        text: data.cMensaje,
                        icon: "error",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                }
            },
            error: function () {
                swal.fire({
                    title: "Error",
                    text: "Ocurrió un error al cancelar el apartado.",
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            },
        });
    });
}

function ejecutarApartado(id) {
    swal.fire({
        title: "¿Ejecutar venta?",
        text: "El apartado se convertirá en venta final.",
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, ejecutar",
        cancelButtonText: "Cancelar",
    }).then((result) => {
        if (!result.isConfirmed) return;

        $.ajax({
            url: "/apartados/ejecutar",
            type: "post",
            dataType: "json",
            data: {
                id_apartado: id,
            },
            success: function (data) {
                if (data.lSuccess) {
                    swal.fire({
                        title: "Apartados",
                        text: data.cMensaje,
                        icon: "success",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                    $("#gridApartados").bootstrapTable("refresh");
                } else {
                    swal.fire({
                        title: "Error",
                        text: data.cMensaje,
                        icon: "error",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                }
            },
            error: function () {
                swal.fire({
                    title: "Error",
                    text: "Ocurrió un error al ejecutar la venta.",
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            },
        });
    });
}

$("#formAbono").on("submit", function (e) {
    e.preventDefault();

    const montoNormalizado = normalizarMonto($("#monto_abono").val());
    const montoAbono = redondearMonto(montoNormalizado);
    const saldoMaximo = redondearMonto($("#monto_abono").attr("data-max"));

    if (!montoNormalizado || isNaN(montoAbono) || montoAbono < 0.01) {
        swal.fire({
            title: "Error",
            text: "Ingresa un monto válido. Puedes usar decimales.",
            icon: "error",
            showConfirmButton: true,
            confirmButtonText: "Aceptar",
        });
        return;
    }

    if (saldoMaximo > 0 && montoAbono - saldoMaximo > 0.009) {
        swal.fire({
            title: "Error",
            text: "El monto del abono no puede ser mayor al saldo.",
            icon: "error",
            showConfirmButton: true,
            confirmButtonText: "Aceptar",
        });
        return;
    }

    $.ajax({
        url: "/apartados/abonar",
        type: "post",
        dataType: "json",
        data: {
            id_apartado: $("#id_apartado_abono").val(),
            monto_abono: montoAbono.toFixed(2),
            fecha_abono: $("#fecha_abono").val(),
            tipo_pago: $("#tipo_pago_abono").val(),
            observaciones: $("#observaciones_abono").val(),
        },
        success: function (data) {
            if (data.lSuccess) {
                $("#modalAbono").modal("hide");
                swal.fire({
                    title: "Apartados",
                    text: data.cMensaje,
                    icon: "success",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
                $("#gridApartados").bootstrapTable("refresh");
            } else {
                swal.fire({
                    title: "Error",
                    text: data.cMensaje,
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            }
        },
        error: function () {
            swal.fire({
                title: "Error",
                text: "Ocurrió un error al registrar el abono.",
                icon: "error",
                showConfirmButton: true,
                confirmButtonText: "Aceptar",
            });
        },
    });
});

$("#btnSaveNombreApartado").on("click", function (e) {
    e.preventDefault();
    $.ajax({
        url: "/apartados/cambiarNombre",  
        type: "post",
        dataType: "json",
        data: {
            id_apartado: $("#id_apartado_nombre").val(),
            nombre_apartado: $("#nombre-apartado").val(),
            id_cliente: $("#cliente-apartado").val(),
        },  
        success: function (data) {
            if (data.lSuccess) {
                $("#modalNombreApartado").modal("hide");
                swal.fire({
                    title: "Apartados",
                    text: data.cMensaje,
                    icon: "success",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
                $("#gridApartados").bootstrapTable("refresh");
            } else {
                swal.fire({
                    title: "Error",
                    text: data.cMensaje,
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            }
        },
        error: function () {
            swal.fire({
                title: "Error",
                text: "Ocurrió un error al cambiar el nombre del apartado.",
                icon: "error",
                showConfirmButton: true,
                confirmButtonText: "Aceptar",
            });
        },
    });
});

function enviarPdfWhatsApp(id, telefonoCliente) {
    const telefonoInicial = normalizarTelefonoMx(telefonoCliente || '');

    swal.fire({
        title: "Confirmar envío de historial de abonos a WhatsApp",
        html: '\n            <div style="text-align:left; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">\n                <div style="font-size:13px; color:#475569; margin-bottom:6px;">Número de WhatsApp</div>\n                <div>\n                    <input id="telefonoWhatsapp" class="swal2-input" style="margin:0; width:100%; height:40px; border:1px solid #cbd5e1; border-radius:8px;" maxlength="10" value="' + telefonoInicial + '" placeholder="999 999 9999" />\n                </div>\n                <small style="display:block; margin-top:8px; color:#64748b;">Ingresa 10 dígitos.</small>\n            </div>\n        ',
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, enviar",
        cancelButtonText: "Cancelar",
        focusConfirm: false,
        preConfirm: () => {
            const telefonoCapturado = document.getElementById('telefonoWhatsapp').value;
            const telefono = normalizarTelefonoMx(telefonoCapturado);

            if (!telefono || telefono.length !== 10) {
                swal.showValidationMessage('Ingresa un número válido de 10 dígitos.');
                return false;
            }

            return telefono;
        }
    }).then((result) => {
        if (!result.isConfirmed) return;

        $.ajax({
            url: "/apartados/openWA",
            type: "post",
            dataType: "json",
            data: {
                id_apartado: id,
                telefono: result.value,
            },
            beforeSend: function () {
                swal.fire({
                    title: "Enviando...",
                    text: "Por favor espera mientras se envía el PDF",
                    icon: "info",
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        swal.showLoading();
                    }
                });
            },
            success: function (data) {
                if (data.lSuccess) {
                    swal.fire({
                        title: "Apartados",
                        text: data.cMensaje,
                        icon: "success",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                } else {
                    swal.fire({
                        title: "Error",
                        text: data.cMensaje,
                        icon: "error",
                        showConfirmButton: true,
                        confirmButtonText: "Aceptar",
                    });
                }
            },
            error: function (xhr) {
                swal.fire({
                    title: "Error",
                    text: (xhr.responseJSON && xhr.responseJSON.cMensaje) || "Ocurrió un error al enviar el mensaje de WhatsApp.",
                    icon: "error",
                    showConfirmButton: true,
                    confirmButtonText: "Aceptar",
                });
            },
        });
    });
}
