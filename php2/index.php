
<?php
session_start();
require_once __DIR__ . '/../config/conexion.php';

$mensaje = "";
$error = "";

$seccion = $_GET['seccion'] ?? 'inicio';
$editar = $_GET['editar'] ?? null;

$tipos = ['Aula', 'Sala de cómputo', 'Biblioteca', 'Cancha', 'Sala audiovisual'];

function limpiar($dato) {
    return htmlspecialchars($dato ?? '', ENT_QUOTES, 'UTF-8');
}

// ESPACIOS Y RESERVACIONES

function guardarHistorial($pdo, $id, $accion, $detalle) {
    $sql = "INSERT INTO historial_reservas (id_reserva, accion, detalle)
            VALUES (?, ?, ?)";
    $pdo->prepare($sql)->execute([$id, $accion, $detalle]);
}

try {
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {

        $accion = $_POST['accion'] ?? '';

        // REGISTRAR ESPACIO
        if ($accion == 'crear_espacio' || $accion == 'editar_espacio') {

            $nombre = trim($_POST['nombre']);
            $tipo = $_POST['tipo'];
            $capacidad = (int) $_POST['capacidad'];
            $ubicacion = trim($_POST['ubicacion']);

            if (!in_array($tipo, $tipos)) {
                throw new Exception("Selecciona un tipo válido.");
            }

            if ($accion == 'crear_espacio') {
                $sql = "INSERT INTO espacios (nombre, tipo, capacidad, ubicacion)
                        VALUES (?, ?, ?, ?)";
                $mensaje = "Espacio registrado correctamente.";
                $datos = [$nombre, $tipo, $capacidad, $ubicacion];
            } else {
                $sql = "UPDATE espacios SET nombre=?, tipo=?, capacidad=?, ubicacion=?
                        WHERE id_espacio=?";
                $mensaje = "Espacio actualizado correctamente.";
                $datos = [$nombre, $tipo, $capacidad, $ubicacion, $_POST['id_espacio']];
            }

            $pdo->prepare($sql)->execute($datos);
        }

        // REGISTRAR USUARIO
        if ($accion == 'crear_usuario') {
            $sql = "INSERT INTO usuarios (nombre, correo, contraseña)
                    VALUES (?, ?, ?)";

            $pdo->prepare($sql)->execute([
                trim($_POST['nombre']),
                trim($_POST['correo']),
                password_hash($_POST['contraseña'], PASSWORD_DEFAULT)
            ]);

            $mensaje = "Usuario registrado correctamente.";
        }

        // REGISTRAR O EDITAR RESERVACIÓN
        if ($accion == 'crear_reserva' || $accion == 'editar_reserva') {

            $id = (int) ($_POST['id_reserva'] ?? 0);
            $usuario = (int) $_POST['id_usuario'];
            $espacio = (int) $_POST['id_espacio'];
            $fecha = $_POST['fecha'];
            $inicio = $_POST['hora_inicio'];
            $fin = $_POST['hora_fin'];
            $motivo = trim($_POST['motivo']);

            if ($inicio >= $fin) {
                throw new Exception("La hora inicial debe ser menor que la final.");
            }

            $sql = "SELECT COUNT(*) FROM reservas
                    WHERE id_espacio = ? AND fecha = ?
                    AND estado <> 'Cancelada'
                    AND hora_inicio < ? AND hora_fin > ?";

            $datos = [$espacio, $fecha, $fin, $inicio];

            if ($accion == 'editar_reserva') {
                $sql .= " AND id_reserva <> ?";
                $datos[] = $id;
            }

            $consulta = $pdo->prepare($sql);
            $consulta->execute($datos);

            if ($consulta->fetchColumn() > 0) {
                throw new Exception("El espacio ya está reservado en ese horario.");
            }

            if ($accion == 'crear_reserva') {
                $sql = "INSERT INTO reservas
                        (id_usuario, id_espacio, fecha, hora_inicio, hora_fin, motivo)
                        VALUES (?, ?, ?, ?, ?, ?)";

                $pdo->prepare($sql)->execute([
                    $usuario, $espacio, $fecha, $inicio, $fin, $motivo
                ]);

                $id = $pdo->lastInsertId();
                guardarHistorial($pdo, $id, 'Registrada', 'Nueva reservación.');

                $mensaje = "Reservación registrada correctamente.";

            } else {
                $sql = "UPDATE reservas SET id_usuario=?, id_espacio=?,
                        fecha=?, hora_inicio=?, hora_fin=?, motivo=?
                        WHERE id_reserva=?";

                $pdo->prepare($sql)->execute([
                    $usuario, $espacio, $fecha, $inicio, $fin, $motivo, $id
                ]);

                guardarHistorial($pdo, $id, 'Modificada', 'Reservación actualizada.');
                $mensaje = "Reservación modificada correctamente.";
            }
        }

        // CANCELAR RESERVACIÓN
        if ($accion == 'cancelar_reserva') {
            $id = (int) $_POST['id_reserva'];

            $pdo->prepare("UPDATE reservas SET estado='Cancelada'
                           WHERE id_reserva=?")->execute([$id]);

            guardarHistorial($pdo, $id, 'Cancelada', 'Reservación cancelada.');
            $mensaje = "Reservación cancelada.";
        }
    }

} catch (PDOException $e) {
    $error = $e->getCode() == '23000'
        ? "El correo ya está registrado o hay datos relacionados incorrectos."
        : "Ocurrió un problema con la base de datos.";
} catch (Exception $e) {
    $error = $e->getMessage();
}

// CONSULTAS

$espacios = $pdo->query("SELECT * FROM espacios ORDER BY id_espacio DESC")->fetchAll();

$usuarios = $pdo->query("SELECT id_usuario, nombre, correo
                         FROM usuarios ORDER BY nombre")->fetchAll();

$reservas = $pdo->query("
    SELECT r.*, u.nombre AS usuario, e.nombre AS espacio
    FROM reservas r
    JOIN usuarios u ON r.id_usuario = u.id_usuario
    JOIN espacios e ON r.id_espacio = e.id_espacio
    ORDER BY r.fecha DESC
")->fetchAll();

$historial = $pdo->query("
    SELECT h.*, u.nombre AS usuario
    FROM historial_reservas h
    LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario
    ORDER BY h.fecha_cambio DESC
")->fetchAll();

$espacioEditar = null;
$reservaEditar = null;

if (isset($_GET['editar_espacio'])) {
    $consulta = $pdo->prepare("SELECT * FROM espacios WHERE id_espacio=?");
    $consulta->execute([(int) $_GET['editar_espacio']]);
    $espacioEditar = $consulta->fetch();
}

if ($editar) {
    $consulta = $pdo->prepare("SELECT * FROM reservas WHERE id_reserva=?");
    $consulta->execute([(int) $editar]);
    $reservaEditar = $consulta->fetch();
}

$totalEspacios = count($espacios);
$totalUsuarios = count($usuarios);
$totalReservas = count($reservas);
$reservasActivas = count(array_filter($reservas, fn($r) => $r['estado'] != 'Cancelada'));
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reservación de Espacios Escolares</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/estilos.css">
</head>

<body>

<!-- ENCABEZADO -->
<nav class="navbar bg-dark navbar-dark">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <img src="../img2/logo.png" alt="Logo CECyTE" width="45" height="45"
                 style="object-fit:contain" onerror="this.style.display='none'">
            <span class="ms-2">RESERVACIÓN ESCOLAR</span>
        </a>
        <span class="navbar-text text-white">Control de espacios escolares</span>
    </div>
</nav>

<div class="container-fluid">
<div class="row">

    <!-- MENÚ -->
    <aside class="col-md-2 sidebar p-3">
        <h6 class="text-secondary mb-3">MENÚ PRINCIPAL</h6>

        <a href="index.php?seccion=inicio" class="<?= $seccion == 'inicio' ? 'activo' : '' ?>">Inicio</a>
        <a href="index.php?seccion=espacios" class="<?= $seccion == 'espacios' ? 'activo' : '' ?>">Espacios</a>
        <a href="index.php?seccion=reservas" class="<?= $seccion == 'reservas' ? 'activo' : '' ?>">Reservaciones</a>
        <a href="index.php?seccion=usuarios" class="<?= $seccion == 'usuarios' ? 'activo' : '' ?>">Usuarios</a>
        <a href="index.php?seccion=historial" class="<?= $seccion == 'historial' ? 'activo' : '' ?>">Historial</a>
    </aside>

    <!-- CONTENIDO -->
    <main class="col-md-10 contenido">

        <?php if ($mensaje): ?>
            <div class="alert alert-success"><?= limpiar($mensaje) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= limpiar($error) ?></div>
        <?php endif; ?>

        <?php if ($seccion == 'inicio'): ?>

            <h2>Panel principal</h2>
            <p class="text-secondary">Resumen del sistema de reservaciones.</p>

            <div class="row g-3">
                <?php
                $datos = [
                    ['Espacios registrados', $totalEspacios],
                    ['Usuarios registrados', $totalUsuarios],
                    ['Total de reservas', $totalReservas],
                    ['Reservas activas', $reservasActivas]
                ];
                foreach ($datos as $dato):
                ?>
                    <div class="col-md-3">
                        <div class="card tarjeta-resumen shadow-sm p-3">
                            <h6><?= $dato[0] ?></h6>
                            <p class="numero"><?= $dato[1] ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="card shadow-sm mt-4 p-3">
                <h5>Bienvenido al sistema</h5>
                <p>Desde el menú puedes administrar los espacios, usuarios y reservaciones escolares.</p>
            </div>

        <?php elseif ($seccion == 'espacios'): ?>

            <h2>Administración de espacios</h2>

            <div class="card shadow-sm p-3 my-3">
                <h5><?= $espacioEditar ? 'Modificar espacio' : 'Registrar espacio' ?></h5>

                <form method="POST" class="row g-3">
                    <input type="hidden" name="accion" value="<?= $espacioEditar ? 'editar_espacio' : 'crear_espacio' ?>">

                    <?php if ($espacioEditar): ?>
                        <input type="hidden" name="id_espacio" value="<?= $espacioEditar['id_espacio'] ?>">
                    <?php endif; ?>

                    <div class="col-md-6">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" class="form-control"
                               value="<?= limpiar($espacioEditar['nombre'] ?? '') ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Tipo</label>
                        <select name="tipo" class="form-select" required>
                            <option value="">Selecciona un tipo</option>
                            <?php foreach ($tipos as $tipo): ?>
                                <option value="<?= limpiar($tipo) ?>"
                                    <?= ($espacioEditar['tipo'] ?? '') == $tipo ? 'selected' : '' ?>>
                                    <?= limpiar($tipo) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Capacidad</label>
                        <input type="number" name="capacidad" min="1" class="form-control"
                               value="<?= limpiar($espacioEditar['capacidad'] ?? '') ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Ubicación</label>
                        <input type="text" name="ubicacion" class="form-control"
                               value="<?= limpiar($espacioEditar['ubicacion'] ?? '') ?>" required>
                    </div>

                    <div class="col-12">
                        <button class="btn btn-primary"><?= $espacioEditar ? 'Guardar cambios' : 'Registrar espacio' ?></button>
                        <?php if ($espacioEditar): ?>
                            <a href="index.php?seccion=espacios" class="btn btn-secondary">Cancelar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <h5>Espacios registrados</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th><th>Nombre</th><th>Tipo</th><th>Capacidad</th><th>Ubicación</th><th>Estado</th><th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($espacios as $e): ?>
                            <tr>
                                <td><?= $e['id_espacio'] ?></td>
                                <td><?= limpiar($e['nombre']) ?></td>
                                <td><?= limpiar($e['tipo']) ?></td>
                                <td><?= $e['capacidad'] ?></td>
                                <td><?= limpiar($e['ubicacion']) ?></td>
                                <td><?= limpiar($e['estado']) ?></td>
                                <td>
                                    <a class="btn btn-sm btn-warning" href="index.php?seccion=espacios&editar_espacio=<?= $e['id_espacio'] ?>">Editar</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($seccion == 'usuarios'): ?>

            <h2>Administración de usuarios</h2>

            <div class="card shadow-sm p-3 my-3">
                <h5>Registrar usuario</h5>
                <form method="POST" class="row g-3">
                    <input type="hidden" name="accion" value="crear_usuario">

                    <div class="col-md-4">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" class="form-control" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Correo</label>
                        <input type="email" name="correo" class="form-control" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Contraseña</label>
                        <input type="password" name="contraseña" class="form-control" minlength="6" required>
                    </div>

                    <div class="col-12">
                        <button class="btn btn-primary">Guardar usuario</button>
                    </div>
                </form>
            </div>

            <h5>Usuarios registrados</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead class="table-dark">
                        <tr><th>ID</th><th>Nombre</th><th>Correo</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u): ?>
                            <tr>
                                <td><?= $u['id_usuario'] ?></td>
                                <td><?= limpiar($u['nombre']) ?></td>
                                <td><?= limpiar($u['correo']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($seccion == 'reservas'): ?>

            <h2>Administración de reservaciones</h2>

            <?php if ($reservaEditar): ?>
                <div class="card shadow-sm p-3 my-3">
                    <h5>Modificar reservación</h5>
                    <form method="POST" class="row g-3">
                        <input type="hidden" name="accion" value="editar_reserva">
                        <input type="hidden" name="id_reserva" value="<?= $reservaEditar['id_reserva'] ?>">

                        <div class="col-md-6">
                            <label class="form-label">Usuario</label>
                            <select name="id_usuario" class="form-select" required>
                                <?php foreach ($usuarios as $u): ?>
                                    <option value="<?= $u['id_usuario'] ?>" <?= $u['id_usuario'] == $reservaEditar['id_usuario'] ? 'selected' : '' ?>>
                                        <?= limpiar($u['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Espacio</label>
                            <select name="id_espacio" class="form-select" required>
                                <?php foreach ($espacios as $e): ?>
                                    <option value="<?= $e['id_espacio'] ?>" <?= $e['id_espacio'] == $reservaEditar['id_espacio'] ? 'selected' : '' ?>>
                                        <?= limpiar($e['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Fecha</label>
                            <input type="date" name="fecha" class="form-control" value="<?= limpiar($reservaEditar['fecha']) ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Hora inicial</label>
                            <input type="time" name="hora_inicio" class="form-control" value="<?= limpiar($reservaEditar['hora_inicio']) ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Hora final</label>
                            <input type="time" name="hora_fin" class="form-control" value="<?= limpiar($reservaEditar['hora_fin']) ?>" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Motivo</label>
                            <textarea name="motivo" class="form-control" required><?= limpiar($reservaEditar['motivo']) ?></textarea>
                        </div>

                        <div class="col-12">
                            <button class="btn btn-primary">Actualizar</button>
                            <a href="index.php?seccion=reservas" class="btn btn-secondary">Cancelar</a>
                        </div>
                    </form>
                </div>

            <?php else: ?>

                <div class="card shadow-sm p-3 my-3">
                    <h5>Registrar reservación</h5>

                    <?php if (!$usuarios || !$espacios): ?>
                        <div class="alert alert-warning">Primero registra un usuario y un espacio.</div>
                    <?php else: ?>
                        <form method="POST" class="row g-3">
                            <input type="hidden" name="accion" value="crear_reserva">

                            <div class="col-md-6">
                                <label class="form-label">Usuario</label>
                                <select name="id_usuario" class="form-select" required>
                                    <option value="">Selecciona un usuario</option>
                                    <?php foreach ($usuarios as $u): ?>
                                        <option value="<?= $u['id_usuario'] ?>"><?= limpiar($u['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Espacio</label>
                                <select name="id_espacio" class="form-select" required>
                                    <option value="">Selecciona un espacio</option>
                                    <?php foreach ($espacios as $e): ?>
                                        <?php if ($e['estado'] == 'Disponible'): ?>
                                            <option value="<?= $e['id_espacio'] ?>"><?= limpiar($e['nombre']) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Fecha</label>
                                <input type="date" name="fecha" min="<?= date('Y-m-d') ?>" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Hora inicial</label>
                                <input type="time" name="hora_inicio" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Hora final</label>
                                <input type="time" name="hora_fin" class="form-control" required>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Motivo</label>
                                <textarea name="motivo" class="form-control" required></textarea>
                            </div>

                            <div class="col-12">
                                <button class="btn btn-primary">Registrar reservación</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <h5>Reservaciones registradas</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th><th>Usuario</th><th>Espacio</th><th>Fecha</th><th>Horario</th><th>Motivo</th><th>Estado</th><th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reservas as $r): ?>
                            <tr>
                                <td><?= $r['id_reserva'] ?></td>
                                <td><?= limpiar($r['usuario']) ?></td>
                                <td><?= limpiar($r['espacio']) ?></td>
                                <td><?= limpiar($r['fecha']) ?></td>
                                <td><?= substr($r['hora_inicio'], 0, 5) ?> a <?= substr($r['hora_fin'], 0, 5) ?></td>
                                <td><?= limpiar($r['motivo']) ?></td>
                                <td><?= limpiar($r['estado']) ?></td>
                                <td>
                                    <?php if ($r['estado'] != 'Cancelada'): ?>
                                        <a class="btn btn-sm btn-warning mb-1" href="index.php?seccion=reservas&editar=<?= $r['id_reserva'] ?>">Editar</a>

                                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Cancelar esta reservación?')">
                                            <input type="hidden" name="accion" value="cancelar_reserva">
                                            <input type="hidden" name="id_reserva" value="<?= $r['id_reserva'] ?>">
                                            <button class="btn btn-sm btn-danger">Cancelar</button>
                                        </form>
                                    <?php else: ?>
                                        Cancelada
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($seccion == 'historial'): ?>

            <h2>Historial de movimientos</h2>
            <p class="text-secondary">Registros y cambios de las reservaciones.</p>

            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th><th>Reservación</th><th>Acción</th><th>Detalle</th><th>Usuario</th><th>Fecha</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historial as $h): ?>
                            <tr>
                                <td><?= $h['id_historial'] ?></td>
                                <td><?= $h['id_reserva'] ?></td>
                                <td><?= limpiar($h['accion']) ?></td>
                                <td><?= limpiar($h['detalle']) ?></td>
                                <td><?= limpiar($h['usuario'] ?? 'No especificado') ?></td>
                                <td><?= limpiar($h['fecha_cambio']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>
            <div class="alert alert-warning">La sección no existe.</div>
        <?php endif; ?>

        <footer class="text-center text-secondary mt-5">
            Sistema de Reservación de Espacios Escolares
        </footer>

    </main>
</div>
</div>

<script src="../js2/validaciones.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>





