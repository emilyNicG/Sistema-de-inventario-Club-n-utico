<?php
// config/queries.php
// Reemplaza las vistas SQL (vista_stock, vista_movimientos, vista_stock_bajo)
// Compatible con hosting sin permisos para crear vistas

define('SQL_VISTA_STOCK',
    "SELECT
        p.id_producto,
        p.codigo,
        p.nombre,
        c.nombre AS categoria,
        u.simbolo AS unidad_medida,
        COALESCE(ini.total_inicial,0) AS stock_inicial,
        COALESCE(ing.total_ingresos,0) AS total_ingresos,
        COALESCE(sal.total_salidas,0) AS total_salidas,
        COALESCE(ini.total_inicial,0) + COALESCE(ing.total_ingresos,0) - COALESCE(sal.total_salidas,0) AS stock_actual,
        p.activo
    FROM productos p
    JOIN categorias c ON p.id_categoria = c.id_categoria
    JOIN unidades_medida u ON p.id_unidad = u.id_unidad
    LEFT JOIN (SELECT id_producto, SUM(stock) AS total_inicial FROM inventario_inicial GROUP BY id_producto) ini ON ini.id_producto = p.id_producto
    LEFT JOIN (SELECT id_producto, SUM(cantidad) AS total_ingresos FROM ingresos WHERE activo=1 GROUP BY id_producto) ing ON ing.id_producto = p.id_producto
    LEFT JOIN (SELECT id_producto, SUM(cantidad) AS total_salidas FROM salidas WHERE activo=1 GROUP BY id_producto) sal ON sal.id_producto = p.id_producto
    WHERE p.activo = 1"
);

define('SQL_VISTA_MOVIMIENTOS',
    "SELECT 'Ingreso' AS tipo_movimiento, i.fecha, p.codigo, p.nombre AS producto,
        c.nombre AS categoria, i.cantidad, u.simbolo AS unidad,
        NULL AS pedido_por, i.observacion AS detalle, us.usuario AS registrado_por
    FROM ingresos i
    JOIN productos p ON i.id_producto = p.id_producto
    JOIN categorias c ON p.id_categoria = c.id_categoria
    JOIN unidades_medida u ON p.id_unidad = u.id_unidad
    LEFT JOIN usuarios us ON i.registrado_por = us.id_usuario
    WHERE i.activo = 1
    UNION ALL
    SELECT 'Salida' AS tipo_movimiento, s.fecha, p.codigo, p.nombre AS producto,
        c.nombre AS categoria, s.cantidad, u.simbolo AS unidad,
        s.pedido_por, s.uso AS detalle, us.usuario AS registrado_por
    FROM salidas s
    JOIN productos p ON s.id_producto = p.id_producto
    JOIN categorias c ON p.id_categoria = c.id_categoria
    JOIN unidades_medida u ON p.id_unidad = u.id_unidad
    LEFT JOIN usuarios us ON s.registrado_por = us.id_usuario
    WHERE s.activo = 1"
);

define('SQL_VISTA_STOCK_BAJO',
    "SELECT
        p.id_producto, p.codigo, p.nombre,
        c.nombre AS categoria, u.simbolo AS unidad_medida,
        COALESCE(ini.total_inicial,0) AS stock_inicial,
        COALESCE(ing.total_ingresos,0) AS total_ingresos,
        COALESCE(sal.total_salidas,0) AS total_salidas,
        COALESCE(ini.total_inicial,0) + COALESCE(ing.total_ingresos,0) - COALESCE(sal.total_salidas,0) AS stock_actual,
        p.activo
    FROM productos p
    JOIN categorias c ON p.id_categoria = c.id_categoria
    JOIN unidades_medida u ON p.id_unidad = u.id_unidad
    LEFT JOIN (SELECT id_producto, SUM(stock) AS total_inicial FROM inventario_inicial GROUP BY id_producto) ini ON ini.id_producto = p.id_producto
    LEFT JOIN (SELECT id_producto, SUM(cantidad) AS total_ingresos FROM ingresos WHERE activo=1 GROUP BY id_producto) ing ON ing.id_producto = p.id_producto
    LEFT JOIN (SELECT id_producto, SUM(cantidad) AS total_salidas FROM salidas WHERE activo=1 GROUP BY id_producto) sal ON sal.id_producto = p.id_producto
    WHERE p.activo = 1
    HAVING stock_actual <= 5
    ORDER BY stock_actual ASC"
);
