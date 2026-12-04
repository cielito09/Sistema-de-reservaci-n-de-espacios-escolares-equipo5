
<?php
session_start();
require_once __DIR__ . '/../config/conexion.php';

$msg = "";
$err = "";
$sec = $_GET['seccion'] ?? 'inicio';
$edit = $_GET['editar'] ?? null;
$tipos = ['Aula', 'Sala de cómputo', 'Biblioteca', 'Cancha', 'Sala audiovisual'];

function limpiar($dato) {
    return htmlspecialchars($dato ?? '', ENT_QUOTES, 'UTF-8');
}

function historial($pdo, $id, $accion, $detalle) {
    $sql = "INSERT INTO historial_reservas (id_reserva, accion, detalle) VALUES (?, ?, ?)";
    $pdo->prepare($sql)->execute([$id, $accion, $detalle]);
}

try {
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $act = $_POST['accion'] ?? '';

        if ($act == 'crear_espacio' || $act == 'editar_espacio') {
            $nom = trim($_POST['nombre']);
            $tipo = $_POST['tipo'];
            $cap = (int) $_POST['capacidad'];
            $ubi = trim($_POST['ubicacion']);

            if (!in_array($tipo, $tipos)) {
                throw new Exception("Tipo de espacio no válido.");
            }

            if ($act == 'crear_espacio') {
                $sql = "INSERT INTO espacios (nombre, tipo, capacidad, ubicacion) VALUES (?, ?, ?, ?)";
                $pdo->prepare($sql)->execute([$nom, $tipo, $cap, $ubi]);
                $msg = "Espacio registrado correctamente.";
            } else {
                $sql = "UPDATE espacios SET nombre=?, tipo=?, capacidad=?, ubicacion=? WHERE id_espacio=?";
                $pdo->prepare($sql)->execute([$nom, $tipo, $cap, $ubi, $_POST['id_espacio']]);
                $msg = "Espacio actualizado correctamente.";
            }
        }

        if ($act == 'eliminar_espacio') {
            $pdo->prepare("DELETE FROM espacios WHERE id_espacio=?")->execute([(int) $_POST['id_espacio']]);
            $msg = "Espacio eliminado.";
        }

        if ($act == 'crear_usuario') {
            $sql = "INSERT INTO usuarios (nombre, correo, contraseña) VALUES (?, ?, ?)";
            $pdo->prepare($sql)->execute([
                trim($_POST['nombre']),
                trim($_POST['correo']),
                password_hash($_POST['contraseña'], PASSWORD_DEFAULT)
            ]);
            $msg = "Usuario registrado correctamente.";
        }

        if ($act == 'eliminar_usuario') {
            $pdo->prepare("DELETE FROM usuarios WHERE id_usuario=?")->execute([(int) $_POST['id_usuario']]);
            $msg = "Usuario eliminado.";
        }

        if ($act == 'crear_reserva' || $act == 'editar_reserva') {
            $id = (int) ($_POST['id_reserva'] ?? 0);
            $usr = (int) $_POST['id_usuario'];
            $esp = (int) $_POST['id_espacio'];
            $fec = $_POST['fecha'];
            $ini = $_POST['hora_inicio'];
            $fin = $_POST['hora_fin'];
            $mot = trim($_POST['motivo']);

            if ($ini >= $fin) {
                throw new Exception("La hora de inicio debe ser menor a la hora final.");
            }

            $sql = "SELECT COUNT(*) FROM reservas WHERE id_espacio=? AND fecha=? AND estado<>'Cancelada' AND hora_inicio<? AND hora_fin>?";
            $datos = [$esp, $fec, $fin, $ini];

            if ($act == 'editar_reserva') {
                $sql .= " AND id_reserva<>?";
                $datos[] = $id;
            }

            $consulta = $pdo->prepare($sql);
            $consulta->execute($datos);

            if ($consulta->fetchColumn() > 0) {
                throw new Exception("Ese horario ya está ocupado.");
            }

            if ($act == 'crear_reserva') {
                $sql = "INSERT INTO reservas (id_usuario, id_espacio, fecha, hora_inicio, hora_fin, motivo) VALUES (?, ?, ?, ?, ?, ?)";
                $pdo->prepare($sql)->execute([$usr, $esp, $fec, $ini, $fin, $mot]);
                historial($pdo, $pdo->lastInsertId(), 'Registrada', 'Nueva reservación.');
                $msg = "Reservación guardada correctamente.";
            } else {
                $sql = "UPDATE reservas SET id_usuario=?, id_espacio=?, fecha=?, hora_inicio=?, hora_fin=?, motivo=? WHERE id_reserva=?";
                $pdo->prepare($sql)->execute([$usr, $esp, $fec, $ini, $fin, $mot, $id]);
                historial($pdo, $id, 'Modificada', 'Reservación actualizada.');
                $msg = "Reservación actualizada correctamente.";
            }
        }

        if ($act == 'cancelar_reserva') {
            $id = (int) $_POST['id_reserva'];
            $sql = "UPDATE reservas SET estado='Cancelada' WHERE id_reserva=? AND estado<>'Cancelada'";
            $consulta = $pdo->prepare($sql);
            $consulta->execute([$id]);

            if ($consulta->rowCount() > 0) {
                historial($pdo, $id, 'Cancelada', 'Reservación cancelada.');
                $msg = "Reservación cancelada correctamente.";
            } else {
                $err = "La reservación ya estaba cancelada o no existe.";
            }
        }

        if ($act == 'eliminar_reserva') {
            $id = (int) $_POST['id_reserva'];
            $pdo->prepare("DELETE FROM historial_reservas WHERE id_reserva=?")->execute([$id]);
            $pdo->prepare("DELETE FROM reservas WHERE id_reserva=?")->execute([$id]);
            $msg = "Reservación eliminada.";
        }
    }
} catch (PDOException $e) {
    $err = $e->getCode() == '23000' ? "Correo duplicado o existen registros relacionados." : "Error de base de datos.";
} catch (Exception $e) {
    $err = $e->getMessage();
}

$espacios = $pdo->query("SELECT * FROM espacios ORDER BY id_espacio DESC")->fetchAll();
$usuarios = $pdo->query("SELECT id_usuario, nombre, correo FROM usuarios ORDER BY nombre")->fetchAll();

$reservas = $pdo->query("SELECT r.*, u.nombre AS usuario, e.nombre AS espacio
FROM reservas r
JOIN usuarios u ON r.id_usuario=u.id_usuario
JOIN espacios e ON r.id_espacio=e.id_espacio
ORDER BY r.fecha DESC")->fetchAll();

$historial = $pdo->query("SELECT h.*, u.nombre AS usuario
FROM historial_reservas h
LEFT JOIN usuarios u ON h.id_usuario=u.id_usuario
ORDER BY h.fecha_cambio DESC")->fetchAll();

$espEditar = null;
if (isset($_GET['editar_espacio'])) {
    $consulta = $pdo->prepare("SELECT * FROM espacios WHERE id_espacio=?");
    $consulta->execute([(int) $_GET['editar_espacio']]);
    $espEditar = $consulta->fetch();
}

$resEditar = null;
if ($edit) {
    $consulta = $pdo->prepare("SELECT * FROM reservas WHERE id_reserva=?");
    $consulta->execute([(int) $edit]);
    $resEditar = $consulta->fetch();
}

$activas = 0;
foreach ($reservas as $r) {
    if ($r['estado'] != 'Cancelada') {
        $activas++;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reservación de Espacios</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../css/estilos.css">
</head>
<body>

<nav class="navbar navbar-dark">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <img src="../img2/cecyte.png" alt="Logo CECyTE" width="45" height="45" style="object-fit:contain">
            <span class="ms-2">RESERVACIÓN ESCOLAR</span>
        </a>
        <span class="navbar-text text-white">Control de espacios</span>
    </div>
</nav>

<div class="container-fluid">
<div class="row">

<aside class="col-md-2 sidebar p-3">
    <h6 class="text-secondary mb-3">MENÚ</h6>
    <a href="index.php?seccion=inicio" class="<?= $sec == 'inicio' ? 'activo' : '' ?>">Inicio</a>
    <a href="index.php?seccion=espacios" class="<?= $sec == 'espacios' ? 'activo' : '' ?>">Espacios</a>
    <a href="index.php?seccion=reservas" class="<?= $sec == 'reservas' ? 'activo' : '' ?>">Reservaciones</a>
    <a href="index.php?seccion=usuarios" class="<?= $sec == 'usuarios' ? 'activo' : '' ?>">Usuarios</a>
    <a href="index.php?seccion=historial" class="<?= $sec == 'historial' ? 'activo' : '' ?>">Historial</a>
</aside>

<main class="col-md-10 contenido">

<?php if ($msg): ?>
    <div class="alert alert-success"><?= limpiar($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="alert alert-danger"><?= limpiar($err) ?></div>
<?php endif; ?>

<?php if ($sec == 'inicio'): ?>

<h2>Panel principal</h2>
<p class="text-secondary">Resumen general</p>
<div class="row g-3">
    <div class="col-md-3"><div class="card tarjeta-resumen shadow-sm p-3"><h6>Espacios</h6><p class="numero"><?= count($espacios) ?></p></div></div>
    <div class="col-md-3"><div class="card tarjeta-resumen shadow-sm p-3"><h6>Usuarios</h6><p class="numero"><?= count($usuarios) ?></p></div></div>
    <div class="col-md-3"><div class="card tarjeta-resumen shadow-sm p-3"><h6>Total reservas</h6><p class="numero"><?= count($reservas) ?></p></div></div>
    <div class="col-md-3"><div class="card tarjeta-resumen shadow-sm p-3"><h6>Activas</h6><p class="numero"><?= $activas ?></p></div></div>
</div>

<?php elseif ($sec == 'espacios'): ?>

<h2>Espacios</h2>
<div class="card shadow-sm p-3 my-3">
    <h5><?= $espEditar ? 'Editar espacio' : 'Nuevo espacio' ?></h5>
    <form method="POST" class="row g-3">
        <input type="hidden" name="accion" value="<?= $espEditar ? 'editar_espacio' : 'crear_espacio' ?>">
        <?php if ($espEditar): ?>
            <input type="hidden" name="id_espacio" value="<?= $espEditar['id_espacio'] ?>">
        <?php endif; ?>
        <div class="col-md-6">
            <label class="form-label">Nombre</label>
            <input name="nombre" class="form-control" value="<?= limpiar($espEditar['nombre'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
            <label class="form-label">Tipo</label>
            <select name="tipo" class="form-select" required>
                <option value="">Selecciona...</option>
                <?php foreach ($tipos as $t): ?>
                    <option value="<?= limpiar($t) ?>" <?= ($espEditar['tipo'] ?? '') == $t ? 'selected' : '' ?>><?= limpiar($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label">Capacidad</label>
            <input type="number" name="capacidad" min="1" class="form-control" value="<?= limpiar($espEditar['capacidad'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
            <label class="form-label">Ubicación</label>
            <input name="ubicacion" class="form-control" value="<?= limpiar($espEditar['ubicacion'] ?? '') ?>" required>
        </div>
        <div class="col-12">
            <button class="btn btn-primary"><?= $espEditar ? 'Guardar cambios' : 'Registrar' ?></button>
            <?php if ($espEditar): ?>
                <a href="index.php?seccion=espacios" class="btn btn-secondary">Cancelar</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="table-responsive">
<table class="table table-bordered table-striped">
<thead class="table-dark">
<tr><th>ID</th><th>Nombre</th><th>Tipo</th><th>Capacidad</th><th>Ubicación</th><th>Estado</th><th>Acciones</th></tr>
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
        <a class="btn btn-sm btn-warning mb-1" href="index.php?seccion=espacios&editar_espacio=<?= $e['id_espacio'] ?>">Editar</a>
        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar espacio?')">
            <input type="hidden" name="accion" value="eliminar_espacio">
            <input type="hidden" name="id_espacio" value="<?= $e['id_espacio'] ?>">
            <button class="btn btn-sm btn-danger">Eliminar</button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php elseif ($sec == 'usuarios'): ?>

<h2>Usuarios</h2>
<div class="card shadow-sm p-3 my-3">
    <h5>Registrar usuario</h5>
    <form method="POST" class="row g-3">
        <input type="hidden" name="accion" value="crear_usuario">
        <div class="col-md-4"><label class="form-label">Nombre</label><input name="nombre" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label">Correo</label><input type="email" name="correo" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label">Contraseña</label><input type="password" name="contraseña" class="form-control" minlength="6" required></div>
        <div class="col-12"><button class="btn btn-primary">Guardar</button></div>
    </form>
</div>

<div class="table-responsive">
<table class="table table-bordered table-striped">
<thead class="table-dark"><tr><th>ID</th><th>Nombre</th><th>Correo</th><th>Acciones</th></tr></thead>
<tbody>
<?php foreach ($usuarios as $u): ?>
<tr>
    <td><?= $u['id_usuario'] ?></td>
    <td><?= limpiar($u['nombre']) ?></td>
    <td><?= limpiar($u['correo']) ?></td>
    <td>
        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar usuario?')">
            <input type="hidden" name="accion" value="eliminar_usuario">
            <input type="hidden" name="id_usuario" value="<?= $u['id_usuario'] ?>">
            <button class="btn btn-sm btn-danger">Eliminar</button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php elseif ($sec == 'reservas'): ?>

<h2>Reservaciones</h2>
<div class="card shadow-sm p-3 my-3">
    <h5><?= $resEditar ? 'Modificar reservación' : 'Nueva reservación' ?></h5>
    <?php if (!$resEditar && (!$usuarios || !$espacios)): ?>
        <div class="alert alert-warning">Registra primero un usuario y un espacio.</div>
    <?php else: ?>
    <form method="POST" class="row g-3">
        <input type="hidden" name="accion" value="<?= $resEditar ? 'editar_reserva' : 'crear_reserva' ?>">
        <?php if ($resEditar): ?>
            <input type="hidden" name="id_reserva" value="<?= $resEditar['id_reserva'] ?>">
        <?php endif; ?>
        <div class="col-md-6">
            <label class="form-label">Usuario</label>
            <select name="id_usuario" class="form-select" required>
                <option value="">Selecciona usuario</option>
                <?php foreach ($usuarios as $u): ?>
                    <option value="<?= $u['id_usuario'] ?>" <?= ($resEditar['id_usuario'] ?? '') == $u['id_usuario'] ? 'selected' : '' ?>><?= limpiar($u['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label">Espacio</label>
            <select name="id_espacio" class="form-select" required>
                <option value="">Selecciona espacio</option>
                <?php foreach ($espacios as $e): ?>
                    <?php if ($resEditar || $e['estado'] == 'Disponible'): ?>
                        <option value="<?= $e['id_espacio'] ?>" <?= ($resEditar['id_espacio'] ?? '') == $e['id_espacio'] ? 'selected' : '' ?>><?= limpiar($e['nombre']) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4"><label class="form-label">Fecha</label><input type="date" name="fecha" class="form-control" <?= !$resEditar ? 'min="' . date('Y-m-d') . '"' : '' ?> value="<?= limpiar($resEditar['fecha'] ?? '') ?>" required></div>
        <div class="col-md-4"><label class="form-label">Hora inicio</label><input type="time" name="hora_inicio" class="form-control" value="<?= limpiar($resEditar['hora_inicio'] ?? '') ?>" required></div>
        <div class="col-md-4"><label class="form-label">Hora fin</label><input type="time" name="hora_fin" class="form-control" value="<?= limpiar($resEditar['hora_fin'] ?? '') ?>" required></div>
        <div class="col-12"><label class="form-label">Motivo</label><textarea name="motivo" class="form-control" required><?= limpiar($resEditar['motivo'] ?? '') ?></textarea></div>
        <div class="col-12">
            <button class="btn btn-primary"><?= $resEditar ? 'Actualizar' : 'Reservar' ?></button>
            <?php if ($resEditar): ?>
                <a href="index.php?seccion=reservas" class="btn btn-secondary">Cancelar edición</a>
            <?php endif; ?>
        </div>
    </form>
    <?php endif; ?>
</div>

<div class="table-responsive">
<table class="table table-bordered table-striped">
<thead class="table-dark">
<tr><th>ID</th><th>Usuario</th><th>Espacio</th><th>Fecha</th><th>Horario</th><th>Motivo</th><th>Estado</th><th>Acciones</th></tr>
</thead>
<tbody>
<?php foreach ($reservas as $r): ?>
<tr>
    <td><?= $r['id_reserva'] ?></td>
    <td><?= limpiar($r['usuario']) ?></td>
    <td><?= limpiar($r['espacio']) ?></td>
    <td><?= limpiar($r['fecha']) ?></td>
    <td><?= substr($r['hora_inicio'], 0, 5) ?> - <?= substr($r['hora_fin'], 0, 5) ?></td>
    <td><?= limpiar($r['motivo']) ?></td>
    <td><?= limpiar($r['estado']) ?></td>
    <td>
        <?php if ($r['estado'] != 'Cancelada'): ?>
            <a class="btn btn-sm btn-warning mb-1" href="index.php?seccion=reservas&editar=<?= $r['id_reserva'] ?>">Editar</a>
            <form method="POST" class="d-inline" onsubmit="return confirm('¿Cancelar esta reservación?')">
                <input type="hidden" name="accion" value="cancelar_reserva">
                <input type="hidden" name="id_reserva" value="<?= $r['id_reserva'] ?>">
                <button class="btn btn-sm btn-danger mb-1">Cancelar</button>
            </form>
        <?php endif; ?>
        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar definitivamente?')">
            <input type="hidden" name="accion" value="eliminar_reserva">
            <input type="hidden" name="id_reserva" value="<?= $r['id_reserva'] ?>">
            <button class="btn btn-sm btn-dark mb-1">Eliminar</button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php elseif ($sec == 'historial'): ?>

<h2>Historial</h2>
<div class="table-responsive">
<table class="table table-bordered table-striped">
<thead class="table-dark">
<tr><th>ID</th><th>Reserva</th><th>Acción</th><th>Detalle</th><th>Usuario</th><th>Fecha</th></tr>
</thead>
<tbody>
<?php foreach ($historial as $h): ?>
<tr>
    <td><?= $h['id_historial'] ?></td>
    <td><?= $h['id_reserva'] ?></td>
    <td><?= limpiar($h['accion']) ?></td>
    <td><?= limpiar($h['detalle']) ?></td>
    <td><?= limpiar($h['usuario'] ?? 'N/A') ?></td>
    <td><?= limpiar($h['fecha_cambio']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php else: ?>
<div class="alert alert-warning">Sección no encontrada.</div>
<?php endif; ?>

<footer class="text-center text-secondary mt-5">Sistema de Reservación de Espacios Escolares</footer>
</main>
</div>
</div>

<script src="../js2/validaciones.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
