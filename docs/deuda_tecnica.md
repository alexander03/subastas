# Deuda técnica: sistema de subastas (backend)

Revisión del 22/12/2026. Las pruebas se hicieron sobre una copia de la base (`db_subastas_test`); la base original no se modificó.

- **Prioridad:** 🔴 crítica · 🟠 alta · 🟡 media · ⚪ baja.
- **Tipo:** *Fallo* (se comporta mal) o *Decidir* (falta definir la regla de negocio).
- **Fixed:** lo corregido lleva ✅ con la fecha y el texto ~~tachado~~; vacío significa pendiente.
- **Foco actual:** lógica de la subasta (sección 1). Los críticos de seguridad ya están resueltos; el resto de seguridad y el front quedan pospuestos.

## 1. Lógica de la subasta

### 1.1 Pujas (`BidController::store`)

| ID | Prio. | Tipo | Problema | Fixed |
|---|---|---|---|---|
| ~~L-01~~ | 🔴 | Fallo | ~~Gana la **última** puja, no la más alta. Con 900 y luego 1, el ganador queda con 1.~~<br><sub>Solución: cada puja debe superar a la mayor, así que la última es la más alta.</sub> | ✅ 26/12/2026 |
| ~~L-02~~ | 🔴 | Fallo | ~~No hay monto mínimo: se aceptan 1 (precio base 500, referencia 1000), montos iguales y negativos.~~<br><sub>Solución: monto numérico, mayor que cero y que la puja más alta. El mínimo de la primera sigue en L-06.</sub> | ✅ 26/12/2026 |
| ~~L-03~~ | 🔴 | Fallo | ~~Puede pujar quien no está inscrito, e incluso quien tiene la inscripción rechazada.~~<br><sub>Solución: exige una inscripción aprobada para ese bien.</sub> | ✅ 26/12/2026 |
| ~~L-04~~ | 🟡 | Fallo | ~~Pujar sobre un bien inexistente, o de un proceso borrado, da 500. Un monto con texto también.~~<br><sub>Solución: valida la entrada; bien inexistente responde 404.</sub> | ✅ 26/12/2026 |
| ~~L-05~~ | ⚪ | Fallo | ~~Una puja rechazada por el estado del bien responde 200 con un texto, no con un error 4xx.~~<br><sub>Solución: responde 422.</sub> | ✅ 26/12/2026 |
| ~~L-06~~ | 🟡 | Decidir | ~~¿Hay incremento mínimo entre pujas? ¿La primera parte del precio base o del valor de referencia?~~<br><sub>Solución: **supuesto:** la primera puja parte de `preciobase` (o del valor de referencia si no hay); incremento en `SUBASTA_INCREMENTO_MINIMO`, hoy 0.</sub> | ✅ 26/12/2026 |
| ~~L-22~~ | 🟠 | Fallo | ~~Los procesos con modalidad `Viva Voz` (sin la "A") se trataban como electrónicos.~~<br><sub>Solución: se reconocen las dos formas.</sub> | ✅ 26/12/2026 |

### 1.2 Inicio y cierre (`BienController`, comandos de contador)

| ID | Prio. | Tipo | Problema | Fixed |
|---|---|---|---|---|
| ~~L-07~~ | 🟠 | Decidir | ~~Se puede iniciar la subasta 6 días antes de su etapa, o con la etapa ya vencida. Las fechas de la etapa 3 no se revisan.~~<br><sub>Solución: **supuesto:** solo se inicia dentro de las fechas de la etapa 3 (`SUBASTA_RESPETAR_FECHAS`).</sub> | ✅ 26/12/2026 |
| ~~L-08~~ | 🟠 | Fallo | ~~Electrónica sin pujas: nunca termina, queda en `E`. Falta definir el caso "desierta".~~<br><sub>Solución: **supuesto:** sin pujas queda desierta (`F` sin ganador) al vencer la etapa 3; sin etapa, a los `SUBASTA_MINUTOS_SIN_PUJAS`.</sub> | ✅ 26/12/2026 |
| ~~L-09~~ | 🟠 | Fallo | ~~Un bien finalizado se puede volver a `P` con `PUT /api/bien/{id}`. Al reiniciarlo conserva el ganador anterior.~~<br><sub>Solución: un bien en subasta o finalizado no se puede editar, y el estado no se cambia a mano.</sub> | ✅ 26/12/2026 |
| ~~L-10~~ | 🟡 | Fallo | ~~Si se borra el proceso en plena subasta, el bien queda en `E` para siempre.~~<br><sub>Solución: no se puede borrar un proceso con un bien en subasta.</sub> | ✅ 26/12/2026 |
| ~~L-11~~ | 🟡 | Fallo | ~~Electrónica sin `tiempo`: responde 200 "Tiempo del proceso es nulo" y no inicia. Debería validarse al registrar.~~<br><sub>Solución: `tiempo` es obligatorio al registrar; si falta, iniciar responde 422.</sub> | ✅ 26/12/2026 |
| ~~L-12~~ | 🟡 | Fallo | ~~Viva voz sin `tiempo`: el botón de conteo no hace nada.~~<br><sub>Solución: igual que L-11: el conteo responde 422.</sub> | ✅ 26/12/2026 |
| ~~L-13~~ | 🟡 | Decidir | ~~Se puede usar el inicio manual en un proceso "Electrónica".~~<br><sub>Solución: **supuesto:** cada modalidad usa solo su forma de inicio.</sub> | ✅ 26/12/2026 |
| ~~L-14~~ | ⚪ | Decidir | ~~Con `tiempo = 3` cierra en el cuarto tick. Se acepta una puja con el contador en 0 antes de ese tick.~~<br><sub>Solución: **supuesto:** cierra al llegar el contador a 0.</sub> | ✅ 26/12/2026 |
| ~~L-15~~ | ⚪ | Decidir | ~~El proceso sigue en `P` aunque todos sus bienes hayan finalizado.~~<br><sub>Solución: no se toca `proceso.situacion` (no se conocen sus valores); la API añade `subasta_finalizada`.</sub> | ✅ 26/12/2026 |

Comportamiento que parece intencional, a confirmar: en viva voz, sin pujas el bien espera el cierre manual, y una puja durante el conteo lo detiene.

### 1.3 Ganador

| ID | Prio. | Tipo | Problema | Fixed |
|---|---|---|---|---|
| ~~L-16~~ | 🟠 | Fallo | ~~El PDF de ganadores da 500 si un bien finalizó sin pujas pero tiene inscritos (`procesoGanadores.blade.php:244`).~~<br><sub>Solución: el PDF muestra "Sin pujas".</sub> | ✅ 26/12/2026 |
| ~~L-17~~ | 🟠 | Fallo | ~~El PDF de ganadores repite al ganador una vez por cada inscrito, incluidos los rechazados.~~<br><sub>Solución: una sola fila por bien, sin cruzar con inscripciones.</sub> | ✅ 26/12/2026 |
| ~~L-18~~ | 🟡 | Fallo | ~~`obtenerGanadorProceso` sin `bien_id` devuelve vacío; hay que enviar `0`.~~<br><sub>Solución: los filtros vacíos se ignoran.</sub> | ✅ 26/12/2026 |

### 1.4 Cambios durante una subasta (`update2`, `BienController`)

| ID | Prio. | Tipo | Problema | Fixed |
|---|---|---|---|---|
| ~~L-19~~ | 🟠 | Fallo | ~~Editar el proceso puede quitar un bien que está en subasta y con pujas.~~<br><sub>Solución: no se edita un proceso con un bien en subasta ni se quita un bien ya subastado.</sub> | ✅ 26/12/2026 |
| ~~L-20~~ | 🟠 | Fallo | ~~Se puede cambiar la garantía y el tiempo en plena subasta.~~<br><sub>Solución: la edición se bloquea durante la subasta.</sub> | ✅ 26/12/2026 |
| ~~L-21~~ | 🟠 | Fallo | ~~`DELETE /api/bien/{id}` borra un bien en subasta.~~<br><sub>Solución: solo se borran bienes pendientes.</sub> | ✅ 26/12/2026 |

### 1.5 Pruebas en vivo

- Pujas simultáneas probadas (26/12/2026): 80 peticiones de 8 en 8, ninguna aceptada fuera de orden.
- Sin probar: la entrega de eventos en tiempo real (en las pruebas solo van al log).
- Los contadores corren con `php artisan proceso:reloj` bajo supervisor (ver `despliegue.md`). Falta montarlo en el servidor.

## 2. Integridad de datos y registro de procesos

| ID | Prio. | Problema | Fixed |
|---|---|---|---|
| ~~D-01~~ | 🟠 | ~~`store2` y `update2` no usan transacción: si fallan a la mitad, queda un proceso incompleto.~~<br><sub>Solución: ambos usan transacción.</sub> | ✅ 26/12/2026 |
| ~~D-02~~ | 🟠 | ~~`ProcesoRequest` admite `garantia: null`, pero la columna no. Da 500 y deja el registro a medias.~~<br><sub>Solución: `garantia` es obligatoria y numérica.</sub> | ✅ 26/12/2026 |
| ~~D-03~~ | 🟠 | ~~`ProcesoRequest` no valida los campos de `process` ni de `stages`: un nombre o una fecha que falte da 500.~~<br><sub>Solución: `ProcesoRequest` valida proceso y etapas.</sub> | ✅ 26/12/2026 |
| ~~D-04~~ | 🟠 | ~~Quitar un bien de una subasta rompe el PDF de bienes (500), también el listado general.~~<br><sub>Solución: los PDF y listados excluyen los bienes borrados.</sub> | ✅ 26/12/2026 |
| ~~D-05~~ | 🟡 | ~~Se aceptan `products: []`, ids de producto inexistentes (se omiten sin aviso) y fecha de fin anterior a la de inicio.~~<br><sub>Solución: exige al menos un producto existente y fechas coherentes.</sub> | ✅ 26/12/2026 |
| ~~D-06~~ | 🟡 | ~~`update2` da 500 con un `id` inexistente o con una etapa de un tipo que el proceso no tenía.~~<br><sub>Solución: id inexistente responde 404 y la etapa que falta se crea.</sub> | ✅ 26/12/2026 |
| ~~D-07~~ | 🟡 | ~~Borrar un proceso deja vivos sus bienes y etapas.~~<br><sub>Solución: se borran también sus bienes y etapas.</sub> | ✅ 26/12/2026 |
| ~~D-08~~ | 🟡 | ~~Se acepta una inscripción repetida del mismo usuario al mismo bien (y duplica el registro en `bases`).~~<br><sub>Solución: rechaza la inscripción repetida (salvo que la anterior esté rechazada) y no duplica `bases`.</sub> | ✅ 26/12/2026 |
| ~~D-09~~ | 🟡 | ~~Productos: se acepta `valor` negativo; un `valor` con texto o una `situacion` de más de 1 carácter da 500.~~<br><sub>Solución: valida `valor` y `situacion`.</sub> | ✅ 26/12/2026 |
| ~~D-10~~ | 🟡 | ~~`POST /api/tipousuario/acceso` con un dato mal formado da 500 y **borra los accesos que tenía** el perfil.~~<br><sub>Solución: valida la lista, usa transacción y solo deja asignar permisos que quien lo hace ya tiene.</sub> | ✅ 23/12/2026 |
| ~~D-11~~ | 🟠 | ~~Registrar o editar una subasta sin `products` daba `Undefined property: stdClass::$products`.~~<br><sub>Solución: `ProcesoRequest` valida la petición y responde 422 indicando lo que falta.</sub> | ✅ 22/12/2026 |
| ~~D-12~~ | 🟡 | ~~Inscribirse en un proceso sin etapa de inscripción daba 500.~~<br><sub>Solución: responde 422.</sub> | ✅ 26/12/2026 |

## 3. Errores y respuestas de la API

| ID | Prio. | Problema | Fixed |
|---|---|---|---|
| ~~E-01~~ | 🟡 | ~~Ids inexistentes dan 500 en vez de 404 en casi todos los recursos (ver y editar). Borrar responde 200 "No encontrado".~~<br><sub>Solución: responden 404, también al borrar.</sub> | ✅ 26/12/2026 |
| ~~E-02~~ | 🟡 | ~~Crear sin datos da 500 en categoría, tipo de usuario, grupo de menú, opción de menú, acceso, bases, etapa y bien.~~<br><sub>Solución: validación en cada alta; responde 422.</sub> | ✅ 26/12/2026 |
| ~~E-03~~ | 🟡 | ~~`GET /api/procesosListaPDF` sin fechas da 500.~~<br><sub>Solución: las fechas son opcionales.</sub> | ✅ 26/12/2026 |
| ~~E-04~~ | 🟡 | ~~`GET /api/bien/{id}` da 500 si su proceso está borrado.~~<br><sub>Solución: tolera el proceso borrado.</sub> | ✅ 26/12/2026 |
| ~~E-05~~ | ⚪ | ~~`PUT /api/slider/{id}` apunta a un método que no existe (la edición está en `actualizar-slider`).~~<br><sub>Solución: `PUT` funciona en slider, producto, inscripción y grupo de menú.</sub> | ✅ 26/12/2026 |
| ~~E-06~~ | ⚪ | ~~Login con contraseña incorrecta responde 200 en vez de 401.~~<br><sub>Solución: responde 401.</sub> | ✅ 26/12/2026 |
| ~~E-07~~ | ⚪ | ~~Registrar un email repetido o un usuario sin nombres da 500.~~<br><sub>Solución: valida campos obligatorios y email único; responde 422.</sub> | ✅ 26/12/2026 |

## 4. Seguridad

Permisos: `config/permisos.php` define las claves (la `ruta` de cada opción de menú); un tipo de usuario tiene un permiso si tiene acceso a esa opción. `tipousuarios.es_administrador` tiene todos y `es_registro` es el tipo que recibe quien se registra. Las rutas lo exigen con `permiso:<clave>`. APIs: `GET /api/permiso`, `GET /api/tipousuario/{id}/permisos`, `POST /api/tipousuario/acceso`; `login` y `authenticate` devuelven `permisos`.

| ID | Prio. | Problema | Fixed |
|---|---|---|---|
| ~~S-01~~ | 🔴 | ~~`/api/usuario` no pide token: permite listar, cambiar contraseñas, borrar y crear usuarios con `tipousuario_id = 1`.~~<br><sub>Solución: pide token. Cada uno ve y edita su perfil; para actuar sobre otros se requiere el permiso `usuario`. El registro sigue público y asigna el tipo de registro. Solo un administrador puede nombrar, editar o borrar administradores.</sub> | ✅ 23/12/2026 |
| ~~S-02~~ | 🔴 | ~~No hay control por rol: un usuario de tipo 2 puede aprobar su propia inscripción, modificar bienes, borrar productos y crear empresas.~~<br><sub>Solución: sistema de permisos en base (migración `2026_12_23_000000`). Cada escritura exige su permiso; el participante solo gestiona sus inscripciones y bases, y no puede aprobarse.</sub> | ✅ 23/12/2026 |
| ~~S-03~~ | 🔴 | ~~Se puede pujar a nombre de otro usuario (`user_id` llega en la petición).~~<br><sub>Solución: solo se puede pujar en nombre propio; en otro caso responde 403.</sub> | ✅ 23/12/2026 |
| ~~S-04~~ | 🟠 | ~~El código de recuperación de contraseña no caduca y no se borra al usarlo.~~<br><sub>Solución: vence en una hora, se usa una vez y las rutas admiten 10 intentos por minuto.</sub> | ✅ 26/12/2026 |
| ~~S-05~~ | 🟠 | ~~`/api/inscripcionesByUser` sin token devuelve las inscripciones de todos.~~<br><sub>Solución: pide token y cada uno ve solo las suyas.</sub> | ✅ 26/12/2026 |
| S-06 | 🔴 | `extra.md` se retiró de la rama `permisos-por-base` (26/12/2026), pero **sigue en `main`** y sus contraseñas y DNI están en el historial público. Falta cambiar las contraseñas. |  |
| ~~S-07~~ | 🟠 | ~~Un participante autenticado puede leer inscripciones, bases y pujas de otros (`GET /api/inscripcion`, `/api/bases`, `/api/bids`).~~<br><sub>Solución: inscripciones y bases solo propias; en pujas solo se ven los nombres.</sub> | ✅ 26/12/2026 |
| ~~S-08~~ | 🔴 | ~~Con solo el permiso `usuario` o `tipousuario` se podía superar el propio nivel: crear o tomar cuentas con más permisos, o quitar, renombrar y borrar permisos de otros tipos.~~<br><sub>Solución: quien no es administrador solo gestiona tipos y usuarios que no tengan más permisos que los suyos.</sub> | ✅ 23/12/2026 |
| ~~S-09~~ | 🔴 | ~~La lista de pujas y los eventos en tiempo real enviaban DNI, teléfono, email y dirección de cada postor.~~<br><sub>Solución: solo viajan id, nombres y apellidos.</sub> | ✅ 26/12/2026 |
| ~~S-10~~ | 🟠 | ~~`/api/procesosPorUsuario/{id}` respondía sin token.~~<br><sub>Solución: pide token y ser el propio usuario o tener `procesos`.</sub> | ✅ 26/12/2026 |
| ~~S-11~~ | 🟡 | ~~Los PDF son públicos; el de participantes lista nombres y estado de inscripción. Decidir si debe pedir token.~~<br><sub>Solución: el PDF de participantes pide token y permiso `subastas`.</sub> | ✅ 26/12/2026 |

Falta confirmar en el front: que envíe el token en `/api/usuario`, que el `user_id` de la puja sea el del usuario conectado y que oculte o deshabilite lo que el usuario no tiene en `permisos`.

## 5. Definiciones pendientes

| ID | Tema | Fixed |
|---|---|---|
| P-01 | La `situacion` del producto (`P`, `F`, `M`) no está definida y el backend no decide nada con ella. Confirmar si el front la usa. El backend ya solo admite esas tres. |  |
| ~~P-02~~ | ~~`inscripcions.situacion` tiene registros con `E`, que no está documentado y en el PDF sale como "Rechazado".~~<br><sub>Solución: la API solo admite `P`, `A`, `R`; el PDF muestra "Sin definir (E)". Quedan 2 registros antiguos.</sub> | ✅ 26/12/2026 |
| ~~P-03~~ | ~~Correo de destino del formulario de contacto (ver `cambios_subasta.md`, punto 9).~~<br><sub>Solución: **supuesto:** se envía a `CONTACT_MAIL_TO`; hay que poner la dirección.</sub> | ✅ 26/12/2026 |
| ~~P-04~~ | ~~Al aprobar o rechazar una inscripción no se envía correo al participante. Decidir si debe enviarse.~~<br><sub>Solución: **supuesto:** se envía al aprobar o rechazar, salvo `notificar=false`.</sub> | ✅ 26/12/2026 |

Estados ya conocidos: bienes `P` pendiente, `E` en subasta, `F` finalizada; inscripciones `P` pendiente, `A` aprobada, `R` rechazada.

## 6. Pruebas e infraestructura

| ID | Prio. | Problema | Fixed |
|---|---|---|---|
| ~~T-01~~ | 🟠 | ~~No hay tests reales: solo los dos de ejemplo.~~<br><sub>Solución: `PermisosTest` y `SubastaTest`, 40 casos. La base se crea con `sh tests/crear_base_test.sh`.</sub> | ✅ 26/12/2026 |
| ~~T-02~~ | 🟡 | ~~`phpunit.xml` no define una base de pruebas; un test que escriba usaría la del `.env`.~~<br><sub>Solución: apunta a `db_subastas_test` y los tests fallan si la base no termina en `_test`.</sub> | ✅ 23/12/2026 |
| T-03 | ⚪ | Front no revisado (no está en este repositorio). |  |
| T-04 | ⚪ | Correos probados con Mailpit (23/12/2026) sobre la copia de la base: inscripción, notificar, primer voucher, recuperar contraseña y aviso de cierre envían bien. Falta probar con el SMTP real. |  |
| T-05 | ⚪ | `APP_NAME` ya está en local y en `.env.example`. Falta `APP_URL` y `APP_NAME` en el servidor. |  |
| T-06 | 🟡 | `MAIL_HOST` y `MAIL_FROM_ADDRESS` son por entorno. En local apuntan a Mailpit (`127.0.0.1:1025`); revisar los valores del servidor. |  |
| ~~T-07~~ | 🟡 | ~~En local no salían correos: `MAIL_HOST=mailhog` no existía y faltaba el remitente.~~<br><sub>Solución: el `.env` local apunta a Mailpit (`127.0.0.1:1025`) y tiene remitente.</sub> | ✅ 23/12/2026 |
| T-08 | 🟠 | Ejecutar `php artisan migrate` en cada entorno junto con este código: sin la migración no hay administradores y el registro falla. La migración retira al tipo de registro sus accesos de gestión. Hecho en local (23/12/2026); faltan los demás. |  |

## Lo que queda (depende de terceros)

1. **Urgente:** cambiar las contraseñas publicadas (S-06) y pasar el repositorio a privado.
2. Confirmar los **supuestos** de L-06, L-07, L-08, L-13, L-14, P-03 y P-04, y el significado de P-01.
3. Servidor: T-04, T-05, T-06, T-08 y supervisor para los contadores (ver `despliegue.md`).
4. Front (T-03): los rechazos de puja y de subasta responden 403/404/422; login fallido 401; `inscripcionesByUser`, `procesosPorUsuario` y el PDF de participantes piden token; en las pujas el usuario trae solo nombres; el registro de procesos exige los campos completos.
