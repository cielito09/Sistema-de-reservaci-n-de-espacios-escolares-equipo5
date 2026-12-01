// Validacion rapida del formulario de reserva antes de mandar a PHP
document.addEventListener("DOMContentLoaded", function () {
    const form = document.getElementById("formReserva");
    if (!form) return;

    form.addEventListener("submit", function (e) {
        const fecha = form.querySelector("[name='fecha']").value;
        const inicio = form.querySelector("[name='hora_inicio']").value;
        const fin = form.querySelector("[name='hora_fin']").value;

        if (fecha && inicio && fin && inicio >= fin) {
            e.preventDefault();
            alert("La hora de inicio debe ser menor que la hora de fin.");
        }
    });
});