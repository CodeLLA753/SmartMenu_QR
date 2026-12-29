<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartMenu QR</title>
    <link rel="stylesheet" href="/smartmenu_qr/assets/css/admin.css?v=15">

    <style>
        .inicio {
            display: grid;
            place-items: center;
            min-height: 100vh;
            padding: 24px;
        }

        .inicio-card {
            width: min(100%, 660px);
            padding: clamp(26px, 6vw, 48px);
            background:
                radial-gradient(ellipse at 100% 0, rgba(197, 157, 101, .08), transparent 48%),
                var(--tarjeta);
            border: 1px solid var(--borde);
            border-radius: 18px;
            box-shadow: var(--sombra);
        }

        .inicio-marca {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 34px;
            color: var(--secundario);
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .inicio-marca::before {
            width: 8px;
            height: 8px;
            background: var(--dorado);
            border-radius: 50%;
            content: "";
        }

        .inicio-card h1 {
            margin: 0 0 12px;
            color: var(--texto);
            font-size: clamp(32px, 7vw, 46px);
            letter-spacing: -1.2px;
            line-height: 1.1;
        }

        .inicio-card p {
            max-width: 480px;
            margin: 0;
            color: var(--secundario);
            font-size: 15px;
            line-height: 1.7;
        }

        .inicio-acciones {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-top: 28px;
        }

        .inicio-acciones .btn {
            min-height: 44px;
            padding: 12px 20px;
        }

        .inicio-nota {
            color: var(--secundario);
            font-size: 12px;
        }

        @media (max-width: 520px) {
            .inicio {
                padding: 16px;
            }

            .inicio-marca {
                margin-bottom: 26px;
            }

            .inicio-acciones {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>
    <main class="inicio">
        <section class="inicio-card" aria-labelledby="inicio-titulo">
            <div class="inicio-marca">Menús y pedidos por QR</div>
            <h1 id="inicio-titulo">SmartMenu QR</h1>
            <p>
                Sistema de gestión de menús y pedidos mediante códigos QR.
            </p>
            <div class="inicio-acciones">
                <a class="btn" href="admin/login.php">Iniciar sesión</a>
                <span class="inicio-nota">Acceso al panel de administración</span>
            </div>
        </section>
    </main>
</body>

</html>
