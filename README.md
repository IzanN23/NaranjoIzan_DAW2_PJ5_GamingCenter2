# Hidden Arena · PJ2 Ampliem Gaming Center

Hidden Arena es la aplicación que usa el personal de un gaming center para controlar el local: qué puestos están libres, ocupados o reservados, quién los usa y todo lo que pasa en el día a día. Incluye:

- **Personal con roles** (administrador, gerente, gamemaster y mantenimiento), que el admin crea, edita y **elimina**.
- **Gestión de salas** (con su imagen), **módulos** y **puestos**.
- **Inventario real**: los puestos no aparecen de la nada; se dan de alta en el almacén y desde ahí se meten en los módulos.
- **Mantenimiento**: si un puesto se avería, se retira de producción y, cuando está reparado, vuelve a cualquier módulo.
- **Reservas anticipadas** con comprobación de que no se solapan. Mientras dura una reserva, el puesto aparece como **ocupado**.
- **Histórico**: ocupaciones por un lado y, por otro, todas las reservas, averías, movimientos de puestos y cambios.
- **Diseño neón homogéneo y responsive**: todas las pantallas siguen el mismo estilo, y en tablet y móvil las tablas se convierten en tarjetas.

Está hecha con PHP procedural y PDO, MySQL, HTML, CSS y JavaScript, más SweetAlert2 para los avisos y Font Awesome para los iconos. Estas dos librerías se cargan desde internet, así que para verlas bien hace falta conexión.

---

## Qué he hecho en este proyecto

Resumen de todo lo que he añadido o cambiado para cumplir el enunciado. Cada punto se explica con detalle más abajo.

### Base de datos · `sql/db_pj2_ampliem_gamingCenter.sql`

- He rehecho el modelo: la antigua tabla de puestos se ha separado en **`modulos`** (el grupo, dentro de una sala) y **`puestos`** (la máquina física, que se puede mover o estar en el almacén).
- **Tablas nuevas:** `reservas` (día, franja horaria y estado) e `historial` (reservas, averías, reparaciones, movimientos y cambios).
- **`usuarios`** con columna `rol`: admin, gerente, gamemaster y mantenimiento.
- **`salas`** con columna `imagen`.
- **`puestos`** con dos estados por separado: uso (`lliure`/`ocupat`) y funcionamiento (`operatiu`/`averiat`).
- **Datos de prueba completos y variados:** usuarios de todos los roles, salas con imagen, módulos, puestos en producción, en el almacén y averiados, ocupaciones, reservas y eventos del historial.

### Funcionalidades nuevas

| Requisito del enunciado | Dónde está |
|---|---|
| CRUD de usuarios con roles (se **eliminan**, no se deshabilitan) | `vistas/usuarios.php` + `procs/usuarios_proc.php` |
| CRUD de salas con **imagen** que se puede cambiar | `vistas/gestion_salas.php` + `procs/salas_proc.php` |
| CRUD de módulos | `vistas/gestion_modulos.php` + `procs/modulos_proc.php` |
| CRUD de puestos e **inventario**: no se crean de la nada, se intercambian entre módulos | `vistas/inventario.php` + `procs/puestos_proc.php` |
| **Mantenimiento**: retirar un puesto averiado de producción y volver a ponerlo en cualquier módulo | `vistas/inventario.php` + `procs/puestos_proc.php` |
| **Reservas** de un día y una franja horaria, comprobando que son viables | `vistas/reservas.php` + `procs/reservas_proc.php` |
| Una reserva se ve como **ocupación** durante su franja | `estadoPuesto()` en `includes/funciones.php` |
| **Histórico** adaptado: ocupaciones y actividad en dos pestañas | `vistas/historico.php` |
| Cambios (UPDATE) confirmados con **SweetAlert** | `pedirConfirmacion()` en `js/script.js` |
| **Filtros sumativos** por varios campos en todos los listados | Todas las vistas de listado (`WHERE 1=1` + `AND`) |

### Cambios en las pantallas que ya existían

- **Panel (`dashboard.php`):** una barra de botones de gestión que cambia según el rol, la miniatura de cada sala y los contadores de libres y ocupados, que ya tienen en cuenta las reservas.
- **Sala (`sala.php`):**
  - La imagen de la sala en la cabecera y los puestos agrupados en cajas por módulo.
  - Una leyenda con los 4 estados: libre, reservado, ocupado y averiado.
  - Botones para ocupar o liberar todos los puestos de la sala.
- **Ocupados (`ocupados.php`):** filtros por sala, gamemaster y origen (manual o reserva en curso), y el cierre de local solo para admin y gerente.
- **Procesos de ocupar, liberar y cierre de local:** adaptados al nuevo modelo y a las reservas, con transacciones y con registro en el historial.
- **He eliminado** la pantalla y los procesos antiguos de gamemasters y módulos: `gamemaster.php`, `crear_gamemaster_proc.php` y `gestionar_modulo_proc.php`. Ahora los sustituyen los CRUD nuevos.

### Seguridad y sesiones

- **`includes/proteger.php`** (nuevo): lo incluyen todas las páginas privadas. Comprueba la sesión, lee el usuario y su rol **de la base de datos** en cada página, crea el token de los formularios y tiene `permitirRoles()`.
- Todos los formularios POST llevan un **token** que se comprueba con `hash_equals()`.
- **`includes/avisos.php`** (nuevo): pasa los mensajes de éxito o error de `$_SESSION` a los SweetAlert.
- **Validación doble** en todos los formularios nuevos: en JavaScript, para avisar al momento, y en PHP.

### Diseño, responsive y mockup

- **Estilo neón homogéneo** en todas las pantallas, con un color por sección.
- **Responsive con cambios claros:** en tablet y en móvil las tablas pasan a ser tarjetas, y los formularios, botones y cabeceras se reorganizan.
- **Mockup actualizado** en Figma con todas las pantallas nuevas, en versión de escritorio y de móvil: `documentacion/HIDDEN Izan.fig`.

---

## Cómo ponerlo en marcha

1. Copiamos la carpeta del proyecto dentro de `www` de Wamp.
2. Arrancamos Wamp y, en phpMyAdmin, importamos [`sql/db_pj2_ampliem_gamingCenter.sql`](sql/db_pj2_ampliem_gamingCenter.sql). El script borra la base de datos `db_pj2_ampliem_gamingcenter` si ya existe y la vuelve a crear con todas las tablas y los datos de prueba.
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
| `izan`, `hao`, `enric`, `dani`, `paula` | Gamemaster | Ocupar y liberar puestos (uno a uno o toda la sala), hacer reservas y cancelar las suyas. Consultar el inventario, meter y retirar puestos de los módulos y ampliar un módulo lleno. |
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

**Por qué separamos `modulos` y `puestos`:** para tener inventario hace falta distinguir el grupo (el módulo, que está en una sala) de la máquina (el puesto, que puede moverse entre módulos o estar en el almacén).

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

### 4. Inventario y mantenimiento (admin, mantenimiento y gamemaster) · `vistas/inventario.php`

| Acción | Quién | Qué hace |
|---|---|---|
| Dar de alta | admin | Crea un puesto nuevo. **Siempre entra en el almacén.** |
| Añadir a módulo | admin, mantenimiento, gamemaster | Mete un puesto del almacén en un módulo. Si está lleno, admin y gamemaster lo amplían (máximo 10). |
| Retirar | admin, mantenimiento, gamemaster | Devuelve el puesto al almacén (si está libre y sin reservas pendientes). |
| Avería | admin, mantenimiento | Lo retira **de producción**: sale de su módulo, queda `averiat` y se cancelan sus reservas pendientes. El motivo se pide en un SweetAlert. |
| Marcar reparado | admin, mantenimiento | Vuelve a estar operativo en el almacén, listo para **cualquier** módulo. |
| Editar / Eliminar | admin | Solo puestos del almacén. Eliminar solo si nunca se ha usado (para no perder historial). |

**La regla del inventario** está en `procs/puestos_proc.php`: solo se puede añadir a un módulo un puesto que **existe, está en el almacén y funciona**, y solo si el módulo tiene hueco. El `UPDATE` repite esas condiciones en el `WHERE` y miramos `rowCount()`, y la fila del módulo se bloquea con `SELECT ... FOR UPDATE` dentro de la transacción para que dos personas no llenen a la vez el último hueco.

**Probar (como `marc`):** marca el PC-02 como averiado. Ya no sale en la Sala 1 y en el histórico aparece la avería con el motivo. Después marca el PC-18 como reparado y añádelo al *Dúo B* de la Sala 2. Con mantenimiento no se puede meter nada en un módulo lleno.

**Probar (como `izan`):** en el inventario, filtra por *Almacén* y añade el PC-41 a un Dúo lleno: pasa de 2 a 3 puestos.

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

- **Ocupaciones**: con filtros por sala, gamemaster, tipo de módulo, puesto y día.
- **Reservas, averías y cambios**: la tabla `historial`, con filtros por tipo de evento, usuario, día y búsqueda de texto (puesto, sala, cliente...). Arriba sale un resumen con cuántos eventos hay de cada tipo.

Cada proceso que cambia algo llama a `registrarHistorial()` **dentro de la misma transacción**, así nunca queda un cambio sin su registro ni un registro sin su cambio.

---

## Diseño y responsive

Toda la aplicación sigue el mismo estilo oscuro con neón, el de las tarjetas del panel. Todo el CSS está en un solo fichero, `css/styles.css`: primero el diseño de escritorio y al final los cambios para pantallas pequeñas (`@media`).

### Un color por pantalla

Cada pantalla de gestión lleva en el `<body>` la clase `pagina-gestion` y una clase de sección:

| Pantalla | Clase | Color |
|---|---|---|
| Inventario y mantenimiento | `seccion-inventario` | Verde |
| Reservas | `seccion-reservas` | Amarillo |
| Usuarios | `seccion-usuarios` | Naranja |
| Módulos | `seccion-modulos` | Morado |
| Salas e Histórico | `seccion-salas`, `seccion-historico` | Azul |

La clase de sección solo define tres variables CSS: `--neon`, `--neon-suave` y `--neon-fondo`. Todas las reglas de `.pagina-gestion` usan esas variables para el borde y el brillo de las cajas, las esquinas marcadas, el título, los títulos de las tablas y el botón principal. Así, cambiando un color en un sitio, cambia toda la pantalla. Es la misma idea que `.tarjeta-pc`, `.tarjeta-consola` y `.tarjeta-vip` del panel.

### Detalles de cada pantalla

- **Salas:** cada sala es una tarjeta con su imagen grande arriba, del color de su tipo. La rejilla usa `grid-template-columns: repeat(auto-fill, minmax(260px, 1fr))`, así que se colocan tantas columnas como quepan sin escribir ningún `@media`.
- **Reservas:** el estado sale en una etiqueta de color (pendiente, en curso, finalizada o cancelada). "En curso" lleva un punto que parpadea con una animación `@keyframes`. Las reservas de hoy llevan una raya amarilla y la etiqueta *Hoy*. Arriba hay contadores de hoy, en curso y pendientes.
- **Usuarios:** cada usuario tiene un círculo con sus iniciales del color de su rol. Las iniciales se sacan con `mb_substr()`, para no romper las letras con tilde. Arriba hay un contador por rol, hecho con `GROUP BY rol`.
- **Botones de acción:** van dentro de un `div.grupo-acciones` con `display: flex`, en una sola línea y con su icono.

### Qué cambia al hacer la pantalla pequeña

| Ancho | Qué pasa |
|---|---|
| Más de 1024 px | Tablas normales y formularios en una fila. |
| Hasta 1024 px (tablet) | El título de la página sube a su propia línea. Los formularios pasan a dos columnas. **Las tablas se convierten en tarjetas, de dos en dos.** |
| Hasta 768 px (móvil) | Una tarjeta por fila. La cabecera va en columna. Los botones ocupan todo el ancho y son más altos para pulsarlos con el dedo. Los contadores van en una rejilla de 2. |

**Cómo se hace lo de las tablas en tarjetas:** con CSS se esconde el `thead`, el `tbody` pasa a ser un `grid` y cada `tr` se convierte en una tarjeta (`display: flex` en columna). Para que cada dato siga diciendo de qué columna es, cada celda enseña delante el título con `content: attr(data-label)`. Ese atributo `data-label` lo pone una función al final de `js/script.js`: recorre las tablas con `querySelectorAll` y copia el texto de cada `<th>` en las celdas de su misma columna. Así no hay que escribirlo a mano en todas las vistas.

**Probar:** abre Inventario o Reservas y haz la ventana del navegador más estrecha, o usa el modo móvil de las herramientas de desarrollador (F12). Por debajo de 1024 px las filas pasan a ser tarjetas.

---

## Seguridad

- **Consultas preparadas con PDO** en todo lo que lleva datos del usuario. Lo único que se concatena al SQL son trozos fijos escritos por nosotros (como `SQL_COLUMNAS_RESERVA` o los `AND` de los filtros), nunca valores.
- **XSS:** todo lo que se pinta pasa por `escapar()` (`htmlspecialchars`).
- **Contraseñas** con `password_hash()` y `password_verify()`. El mensaje de error del login es el mismo si falla el usuario o la contraseña.
- **Sesiones:** `session_regenerate_id(true)` al entrar, cabeceras *no-cache* en páginas privadas y en el logout, y si el usuario ya no existe en la BD se cierra su sesión.
- **Permisos por rol en el servidor** en cada vista y cada proceso (`permitirRoles()`).
- **Formularios POST con token:** las acciones de gestión (crear, editar, eliminar, reservar, cancelar, averías, cierre de local...) van por POST y llevan un token de sesión que se comprueba con `hash_equals()`. Ocupar o liberar un puesto desde su tarjeta es un enlace (GET) que se confirma con un SweetAlert, y el proceso comprueba el rol y que solo lo libere el gamemaster que lo ocupó.
- **Validación doble:** JavaScript avisa al momento, pero PHP lo vuelve a comprobar todo.
- **Subida de imágenes:** extensión en lista blanca, `getimagesize()`, tamaño máximo, nombre nuevo con `uniqid()` y nunca un `.php`.
- **Transacciones** en todo lo que toca más de una tabla, y `UPDATE ... WHERE estado = 'lliure'` + `rowCount()` o `FOR UPDATE` para cuando dos personas pulsan a la vez.

---

## Estructura de carpetas

```
├── index.php                 → nos manda al login
├── bd/conexion.php           → la conexión PDO
├── sql/
│   └── db_pj2_ampliem_gamingCenter.sql   → base de datos con los datos de prueba (la que hay que importar)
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
├── js/script.js              → validaciones, filtros, confirmaciones SweetAlert y etiquetas de las tablas en móvil
├── css/                      → styles.css (escritorio y, al final, tablet y móvil)
├── img/                      → imágenes de los puestos, logos, vídeo y img/salas/ (imágenes de las salas)
└── documentacion/            → mockup de Figma
```

Las **vistas** solo leen de la base de datos y pintan la página. Los **procesos** son los que cambian datos y, al acabar, nos devuelven a la vista con `header('Location: ...')` y `exit()`.

---

## Documentación

- [Mockup en Figma](documentacion/HIDDEN%20Izan.fig): pantallas de escritorio y de móvil con todas las funcionalidades (panel, sala, reservas, inventario, usuarios, salas, módulos, ocupados, histórico y avisos SweetAlert).

## Autor

**Izan Naranjo** · DAW2
