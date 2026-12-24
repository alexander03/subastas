<?php

/*
|--------------------------------------------------------------------------
| Diccionario de permisos
|--------------------------------------------------------------------------
| La clave es la columna "ruta" de opcionmenus. Un tipo de usuario tiene el
| permiso si tiene acceso a esa opción (tabla accesos). Los tipos marcados con
| es_administrador tienen todos. Las rutas lo exigen con "permiso:<clave>".
*/

return [
    'grupomenu'   => ['nombre' => 'Grupo Menu', 'descripcion' => 'Crear, editar y borrar grupos de menú.'],
    'opcionmenu'  => ['nombre' => 'Opcion Menu', 'descripcion' => 'Crear, editar y borrar opciones de menú.'],
    'tipousuario' => ['nombre' => 'Tipo Usuario', 'descripcion' => 'Gestionar tipos de usuario y sus permisos.'],
    'usuario'     => ['nombre' => 'Usuarios', 'descripcion' => 'Listar, ver, editar y borrar usuarios de otros.'],
    'categorias'  => ['nombre' => 'Categorías', 'descripcion' => 'Crear, editar y borrar categorías.'],
    'productos'   => ['nombre' => 'Productos', 'descripcion' => 'Crear, editar y borrar productos.'],
    'procesos'    => ['nombre' => 'Procesos', 'descripcion' => 'Registrar y editar procesos, sus etapas y bases.'],
    'subastas'    => ['nombre' => 'Subastas', 'descripcion' => 'Gestionar bienes, conducir la subasta y revisar inscripciones de otros.'],
    'slider'      => ['nombre' => 'Slider', 'descripcion' => 'Gestionar el slider.'],
    'empresa'     => ['nombre' => 'Empresa', 'descripcion' => 'Gestionar empresas.'],
    'contacto'    => ['nombre' => 'Contacto', 'descripcion' => 'Ver y gestionar los mensajes de contacto.'],
];
