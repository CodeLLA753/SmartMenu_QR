CREATE TABLE IF NOT EXISTS configuracion_limpieza_solicitudes (
    id_restaurante INT PRIMARY KEY,
    limpieza_automatica BOOLEAN NOT NULL DEFAULT FALSE,
    dias_retencion SMALLINT UNSIGNED NOT NULL DEFAULT 90,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (id_restaurante)
        REFERENCES restaurantes(id_restaurante)
) ENGINE=InnoDB;
