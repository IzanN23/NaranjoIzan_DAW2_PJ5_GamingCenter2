# Hidden Arena · PJ2 Ampliem Gaming Center

Hidden Arena es la aplicación que usa el personal de nuestro gaming center. En la primera versión (PJ5) era solo una **foto en tiempo real del local**: qué puestos están libres, cuáles ocupados y quién los ocupó. En esta ampliación (PJ2) le hemos añadido todo lo que necesita un local de verdad:

- **Personal con roles** (administrador, gerente, gamemaster y mantenimiento), que el admin crea, edita y **elimina**.
- **Gestión de salas** (con su imagen), **módulos** y **puestos**.
- **Inventario real**: los puestos no aparecen de la nada; se dan de alta en el almacén y desde ahí se meten en los módulos.
- **Mantenimiento**: si un puesto se avería, se retira de producción y, cuando está reparado, vuelve a cualquier módulo.
- **Reservas anticipadas** con comprobación de que no se solapan. Mientras dura una reserva, el puesto aparece como **ocupado**.
- **Histórico ampliado**: ocupaciones por un lado y, por otro, todas las reservas, averías, movimientos de puestos y cambios.

Está hecha con PHP procedural y PDO, MySQL, HTML, CSS y JavaScript, más SweetAlert2 para los avisos y Font Awesome para los iconos. Estas dos librerías se cargan desde internet, así que para verlas bien hace falta conexión.

---

## Cómo ponerlo en marcha

1. Copiamos la carpeta del proyecto dentro de `www` de Wamp.
2. Arrancamos Wamp y, en phpMyAdmin, importamos [`sql/db_pj2_ampliem_GamingCenter.sql`](sql/db_pj2_ampliem_GamingCenter.sql). El script borra la base de datos `db_pj2_ampliem_gamingcenter` si ya existe y la vuelve a crear con todas las tablas y los datos de prueba.
3. Comprobamos que [`bd/conexion.php`](bd/conexion.php) coincide con nuestro MySQL (por defecto `localhost`, usuario `root` y sin contraseña).
4. Abrimos `http://localhost/<carpeta-del-proyecto>/`. El `index.php` nos manda al login.

> Las reservas de prueba se crean con `CURDATE()` y `NOW()`, así que **el día que importes el script** ya habrá puestos con una reserva en curso (salen como ocupados) y otros reservados para más tarde. Si lo pruebas otro día, vuelve a importar el script.

---

## Roles y usuarios de prueba

**La contraseña de todos es `1234`.**

| Usuario | Rol | Qué puede hacer |
|---|---|---|
| `admin` | Administrador | Todo lo de gestión: usuarios, salas, módulos e inventario. También hace reservas y el cierre de local. No ocupa ni libera puestos. |
| `laura`, `nerea` | Gerente | Reservas (puede cancelar las de cualquiera), cierre de local y consultar el histórico. |
| `izan`, `hao`, `enric`, `dani`, `paula` | Gamemaster | Ocupar y liberar puestos (uno a uno o toda la sala), hacer reservas y cancelar las suyas. |
| `marc`, `sergio` | Mantenimiento | Inventario: meter y retirar puestos de los módulos, marcar averías y reparaciones. |

El rol se mira **en la base de datos en cada página** (en `includes/proteger.php`), no solo en la sesión. Si el admin cambia el rol de alguien o lo elimina, se nota en su siguiente clic. Esconder un botón no basta: todos los procesos vuelven a comprobar el rol con `permitirRoles()`.

---

## Modelo de datos

```
salas 1──N modulos 1──N puestos (id_modulo NULL = en el almacén)
                         │
                         ├──N ocupaciones ──N:1 usuarios
                         └──N reservas    ──N:1 usuarios
historial ──N:1 usuarios
```

| Tabla | Para qué |
|---|---|
| `usuarios` | El personal. `rol` es `admin`, `gerente`, `gamemaster` o `mantenimiento`. |
| `salas` | Nombre, tipo (`pc`, `consola`, `vip`) e `imagen` (solo el nombre del fichero, que está en `img/salas/`). |
| `modulos` | Grupo de puestos dentro de una sala (Squad, Dúo, Party o Solo) con su `capacidad` máxima. |
| `puestos` | **El inventario.** Cada fila es un puesto físico. `id_modulo` NULL quiere decir que está en el almacén. `estado` (`lliure`/`ocupat`) dice si alguien está jugando y `operativo` (`operatiu`/`averiat`) si funciona. |
| `ocupaciones` | Quién ocupó un puesto y cuándo. Si `fecha_fin` es NULL, sigue jugando. |
| `reservas` | Puesto, cliente, día, hora de inicio y de fin, y estado (`activa` o `cancelada`). |
| `historial` | Todo lo que no es una ocupación: reservas, cancelaciones, averías, reparaciones, movimientos de puestos y cambios en usuarios, salas y módulos. La descripción se guarda en texto, así se sigue leyendo aunque luego se borre el puesto o la sala. |

**Por qué separamos `modulos` y `puestos`:** en el PJ5 cada fila de `modulos` era un puesto. Para tener inventario hacía falta distinguir el grupo (el módulo, que está en una sala) de la máquina (el puesto, que puede moverse entre módulos o estar en el almacén).

### Datos de prueba

- **10 usuarios** de los 4 roles.
- **9 salas**, cada una con su imagen.
- **34 módulos**. Dos tienen hueco libre para poder probar a añadir puestos: el *Dúo B* de la Sala 2 (su PC-18 se averió) y la *Zona Solo* de la Sala 4 (capacidad 3 con 2 puestos).
- **98 puestos**: 90 en producción, 5 de repuesto en el almacén (PC-41, PC-42, MND-13, VR-07 y VIP-23) y 3 averiados (PC-18, VR-06 y SIM-13).
- **41 ocupaciones**: 36 terminadas y 5 en curso.
- **14 reservas**: pasadas, en curso ahora, para más tarde hoy, para los próximos días y alguna cancelada.
- **16 eventos** en el historial de actividad.

---

## Cómo funciona cada parte (y cómo probarla)

### 1. Usuarios (admin) · `vistas/usuarios.php`

CRUD completo. El mismo formulario sirve para crear y para editar (`usuarios.php?editar=5` lo rellena con los datos del usuario).

- **Los usuarios se eliminan, no se deshabilitan.** Como `ocupaciones`, `reservas` e `historial` tienen una clave foránea a `usuarios`, al borrar hacemos lo de los apuntes: **primero los hijos, después el padre**, todo en una transacción. A los hijos no los borramos: les ponemos `id_usuario = NULL` para no perder el historial, que sale como *"Usuario eliminado"*.
- No se puede eliminar a alguien que tiene puestos ocupados ahora mismo, ni el admin se puede borrar a sí mismo o quitarse el rol de admin.
- Al editar, si la contraseña se deja vacía, se queda la que tenía.

**Probar:** entra como `admin`, crea un usuario, edítalo (sale un SweetAlert antes de guardar) y elimina a `paula`. Después, en el histórico, sus registros siguen ahí. Prueba también a eliminar a `izan`: no te deja porque tiene un puesto ocupado.

### 2. Salas con imagen (admin) · `vistas/gestion_salas.php`

La imagen se sube como en los apuntes: formulario con `enctype="multipart/form-data"` y `MAX_FILE_SIZE`, y en el proceso:

1. Se mira el código de error de `$_FILES`.
2. Se comprueba el tamaño (2 MB) también en el servidor.
3. Se comprueba la extensión con `pathinfo()` (solo `jpg`, `jpeg`, `png` y `webp`).
4. Se comprueba con `getimagesize()` que **de verdad** es una imagen, porque `['type']` lo manda el navegador y se puede falsificar.
5. Se le pone un nombre nuevo con `uniqid()` y se mueve con `move_uploaded_file()` a `img/salas/`.

Al cambiar la imagen, la vieja se borra del disco si ninguna otra sala la usa. Una sala solo se puede eliminar si no tiene módulos.

**Probar:** edita la Sala 1 y cámbiale la imagen; se ve en el panel y en la cabecera de la sala. Intenta subir un `.php` o un `.txt` renombrado a `.png`: lo rechaza.

### 3. Módulos (admin) · `vistas/gestion_modulos.php`

Crear, editar y eliminar módulos. El listado usa `GROUP_CONCAT` para enseñar los códigos de los puestos de cada módulo y un `HAVING` para el filtro *"con hueco libre"*.

- La capacidad no puede bajar por debajo de los puestos que ya tiene.
- Al eliminar un módulo, **sus puestos vuelven al almacén** (no desaparecen del inventario). No se deja si tiene puestos ocupados o reservas pendientes.

### 4. Inventario y mantenimiento (admin y mantenimiento) · `vistas/inventario.php`

| Acción | Quién | Qué hace |
|---|---|---|
| Dar de alta | admin | Crea un puesto nuevo. **Siempre entra en el almacén.** |
| Añadir a módulo | admin, mantenimiento | Mete un puesto del almacén en un módulo con hueco. |
| Retirar | admin, mantenimiento | Devuelve el puesto al almacén (si está libre y sin reservas pendientes). |
| Avería | admin, mantenimiento | Lo retira **de producción**: sale de su módulo, queda `averiat` y se cancelan sus reservas pendientes. El motivo se pide en un SweetAlert. |
| Marcar reparado | admin, mantenimiento | Vuelve a estar operativo en el almacén, listo para **cualquier** módulo. |
| Editar / Eliminar | admin | Solo puestos del almacén. Eliminar solo si nunca se ha usado (para no perder historial). |

**La regla del inventario** está en `procs/puestos_proc.php`: solo se puede añadir a un módulo un puesto que **existe, está en el almacén y funciona**, y solo si el módulo tiene hueco. El `UPDATE` repite esas condiciones en el `WHERE` y miramos `rowCount()`, y la fila del módulo se bloquea con `SELECT ... FOR UPDATE` dentro de la transacción para que dos personas no llenen a la vez el último hueco.

**Probar (como `marc`):** marca el PC-02 como averiado. Ya no sale en la Sala 1 y en el histórico aparece la avería con el motivo. Después marca el PC-18 como reparado y añádelo al *Dúo B* de la Sala 2. Intenta añadir un puesto averiado o meter algo en un módulo lleno: no te deja.

### 5. Reservas (gamemaster, gerente y admin) · `vistas/reservas.php`

Se reserva **un puesto** para **un día y una franja horaria**. Antes de guardar, el servidor comprueba que sea **viable**:

1. Los datos son correctos: fecha real (`checkdate`), fin después del inicio, dentro del horario del local (09:00 a 23:00) y no en el pasado.
2. El puesto existe, está en un módulo y está operativo.
3. **No se solapa con otra reserva activa del mismo puesto ese día.** Dos franjas se pisan si una empieza antes de que acabe la otra y acaba después de que empiece:
   ```sql
   hora_inicio < :fin_nueva AND hora_fin > :inicio_nueva
   ```
4. Si es para hoy y el puesto está ocupado ahora mismo, no deja reservarlo para la próxima hora.

Todo va en una transacción con el puesto bloqueado (`FOR UPDATE`), así dos reservas a la vez del mismo puesto no se pueden colar las dos.

Cancelar es un `UPDATE` del estado (la reserva no se borra). Un gamemaster solo cancela las suyas; el gerente y el admin, cualquiera.

**Probar (como `izan`):** reserva MND-09 mañana de 20:00 a 22:00. Te dice que no es viable porque choca con la *Liga de simulación* (18:00 a 21:00). De 21:00 a 22:00 sí te deja.

### 6. Reserva = ocupación · `includes/funciones.php`

En la sala, cada puesto tiene uno de estos estados:

| Estado | Cuándo |
|---|---|
| **Libre** (verde) | Nadie juega y no tiene reservas hoy. |
| **Reservado** (amarillo) | Libre ahora, pero tiene una reserva **más tarde hoy**. Se puede ocupar, pero el SweetAlert avisa de la hora. |
| **Ocupado** (rojo) | Un gamemaster lo ha ocupado **o hay una reserva en su franja horaria ahora mismo**. |
| **Averiado** (gris) | Fuera de producción. |

Lo calcula `estadoPuesto()` con dos subconsultas (`SQL_COLUMNAS_RESERVA`) que miran las reservas de hoy de cada puesto. Durante una reserva no hay que hacer nada a mano: en cuanto empieza su franja, el puesto sale ocupado (en la sala, en el panel y en *Ocupados*), y cuando acaba vuelve a salir libre. "Ocupar todos los puestos libres" se salta los que tienen reservas hoy.

**Probar:** al importar el script, PC-08 (Sala 1) y VR-01 (Sala 6) salen **ocupados por una reserva** y VIP-12 y VIP-13 (Sala 9) salen **reservados**. Si intentas ocupar el PC-08, te dice que está ocupado por la reserva de Marta López. En *Ocupados* puedes filtrar por "Reserva en curso".

### 7. Filtros sumativos y SweetAlert

Todos los listados (usuarios, salas, módulos, inventario, reservas, ocupados e histórico) tienen varios filtros que se **suman**. Empezamos con `WHERE 1=1`, cada filtro rellenado añade un `AND ... = ?` y su valor va al array `$datos` en el mismo orden. Así se pueden combinar todos sin escribir una consulta para cada combinación, y siempre con consultas preparadas.

Todas las modificaciones (editar), eliminaciones, cancelaciones, retiradas, averías y el cierre de local pasan por un **SweetAlert de confirmación**. Los formularios llevan `data-confirmacion`, `data-titulo` y `data-texto`, y `script.js` los valida primero y, si todo está bien, pide la confirmación. El resultado (éxito o error) lo deja el proceso en `$_SESSION` y se enseña también en un SweetAlert.

### 8. Histórico · `vistas/historico.php`

Dos pestañas:

- **Ocupaciones**: como antes, con filtros por sala, gamemaster, tipo de módulo, puesto y día.
- **Reservas, averías y cambios**: la tabla `historial`, con filtros por tipo de evento, usuario, día y búsqueda de texto (puesto, sala, cliente...). Arriba sale un resumen con cuántos eventos hay de cada tipo.

Cada proceso que cambia algo llama a `registrarHistorial()` **dentro de la misma transacción**, así nunca queda un cambio sin su registro ni un registro sin su cambio.

---

## Seguridad

- **Consultas preparadas con PDO** en todo lo que lleva datos del usuario. Lo único que se concatena al SQL son trozos fijos escritos por nosotros (como `SQL_COLUMNAS_RESERVA` o los `AND` de los filtros), nunca valores.
- **XSS:** todo lo que se pinta pasa por `escapar()` (`htmlspecialchars`).
- **Contraseñas** con `password_hash()` y `password_verify()`. El mensaje de error del login es el mismo si falla el usuario o la contraseña.
- **Sesiones:** `session_regenerate_id(true)` al entrar, cabeceras *no-cache* en páginas privadas y en el logout, y si el usuario ya no existe en la BD se cierra su sesión.
- **Permisos por rol en el servidor** en cada vista y cada proceso (`permitirRoles()`).
- **Formularios POST con token:** todas las acciones que cambian datos van por POST y llevan un token de sesión que se comprueba con `hash_equals()`.
- **Validación doble:** JavaScript avisa al momento, pero PHP lo vuelve a comprobar todo.
- **Subida de imágenes:** extensión en lista blanca, `getimagesize()`, tamaño máximo, nombre nuevo con `uniqid()` y nunca un `.php`.
- **Transacciones** en todo lo que toca más de una tabla, y `UPDATE ... WHERE estado = 'lliure'` + `rowCount()` o `FOR UPDATE` para cuando dos personas pulsan a la vez.

---

## Estructura de carpetas

```
├── index.php                 → nos manda al login
├── bd/conexion.php           → la conexión PDO
├── sql/
│   ├── db_pj2_ampliem_GamingCenter.sql   → script de esta ampliación (el que hay que importar)
│   └── db_pj5_gamingCenter.sql           → script de la versión anterior
├── includes/
│   ├── proteger.php          → sesión, usuario y rol desde la BD, token y permitirRoles()
│   ├── funciones.php         → funciones y constantes (estado del puesto, imágenes, historial...)
│   ├── avisos.php            → mensajes de éxito/error para los SweetAlert
│   └── tarjeta_puesto.php    → el HTML de la tarjeta de un puesto
├── vistas/
│   ├── login.php, dashboard.php, sala.php, ocupados.php, historico.php
│   ├── reservas.php          → reservas anticipadas
│   ├── inventario.php        → inventario y mantenimiento
│   ├── gestion_salas.php, gestion_modulos.php, usuarios.php   → CRUD del admin
├── procs/
│   ├── login_proc.php, logout.php
│   ├── cambiar_estado_proc.php, gestionar_sala_proc.php, cierre_local_proc.php
│   ├── reservas_proc.php, puestos_proc.php
│   └── salas_proc.php, modulos_proc.php, usuarios_proc.php
├── js/script.js              → validaciones, filtros y confirmaciones SweetAlert
├── css/                      → styles.css (escritorio) y responsive.css (tablet y móvil)
├── img/                      → imágenes de los puestos, logos, vídeo y img/salas/ (imágenes de las salas)
└── documentacion/            → Gantt, plantilla de daily meeting y mockup de Figma
```

Las **vistas** solo leen de la base de datos y pintan la página. Los **procesos** son los que cambian datos y, al acabar, nos devuelven a la vista con `header('Location: ...')` y `exit()`.

---

## Proyecto base (PJ5) y equipo

La versión anterior la hicimos en grupo: **Izan Naranjo** (coordinador), **Dani Mayorov** (impulsor), **Enric Venanci** (finalizador) y **Jun Hao Xiang** (support). Esta ampliación (PJ2) parte de esa base.

## Documentación

- [Diagrama de Gantt](documentacion/Diagrama_de_Gantt_PJ5_F5_GamingCenter.xlsx)
- [Plantilla de daily meeting](documentacion/Plantilla%20Scrum%20daily%20meeting%20-%20Grupo%202%20(DAW2).xlsx)
- [Mockup en Figma](documentacion/HIDDEN.fig)
