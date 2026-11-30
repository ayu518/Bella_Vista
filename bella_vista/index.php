
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Welcome | Bella Vista Dining</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #49372b;
        }

        .welcome-page {
            min-height: 100vh;
            min-height: 100dvh;
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 25px;

            background-image:
                linear-gradient(
                    rgba(48, 35, 27, 0.48),
                    rgba(48, 35, 27, 0.58)
                ),
                url("https://images.unsplash.com/photo-1756831567129-a7f9e6ecb436?auto=format&fit=crop&w=3000&q=95");

            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }

        .staff-portal {
            position: absolute;
            top: 25px;
            right: 30px;
            text-decoration: none;
            color: #fffaf2;
            border: 1px solid rgba(243, 231, 212, 0.8);
            padding: 11px 22px;
            border-radius: 5px;
            font-size: 13px;
            letter-spacing: 1px;
            transition: 0.3s ease;
        }

        .staff-portal:hover {
            background: #f3e7d4;
            color: #513729;
        }

        .welcome-content {
            width: 100%;
            max-width: 850px;
            color: #fffaf2;
        }

        .welcome-logo {
            font-family: Georgia, serif;
            font-size: clamp(36px, 6vw, 68px);
            font-weight: normal;
            letter-spacing: 5px;
            margin-bottom: 8px;
        }

        .welcome-subtitle {
            font-size: 12px;
            letter-spacing: 6px;
            color: #e6d4bc;
            margin-bottom: 35px;
        }

        .welcome-heading {
            font-family: Georgia, serif;
            font-size: clamp(25px, 4vw, 42px);
            font-weight: normal;
            font-style: italic;
            line-height: 1.4;
            margin-bottom: 38px;
            color: #fffaf2;
        }

        .dine-button {
            display: inline-block;
            text-decoration: none;
            background: #f3e7d4;
            color: #513729;
            padding: 17px 48px;
            border: 1px solid #e4d0b5;
            border-radius: 5px;
            font-family: Georgia, serif;
            font-size: 16px;
            letter-spacing: 3px;
            transition: 0.3s ease;
        }

        .dine-button:hover {
            background: #513729;
            color: #fffaf2;
            border-color: #f3e7d4;
            transform: translateY(-3px);
        }

        .welcome-tagline {
            margin-top: 35px;
            color: #e6d4bc;
            font-size: 12px;
            letter-spacing: 2px;
        }

        @media (max-width: 600px) {
            .staff-portal {
                top: 18px;
                right: 18px;
                padding: 9px 14px;
                font-size: 11px;
            }

            .welcome-logo {
                letter-spacing: 3px;
            }

            .welcome-subtitle {
                letter-spacing: 4px;
            }

            .dine-button {
                padding: 15px 32px;
                font-size: 14px;
            }

            .welcome-tagline {
                font-size: 10px;
            }
        }
    </style>
</head>

<body>

    <main class="welcome-page">

        <a href="login.php" class="staff-portal">
            STAFF PORTAL
        </a>

        <div class="welcome-content">

            <h1 class="welcome-logo">
                BELLA VISTA
            </h1>

            <p class="welcome-subtitle">
                FARM · TABLE · COMFORT
            </p>

            <h2 class="welcome-heading">
                Familiar flavors, elevated for the table.
            </h2>

            <a href="landing.php" class="dine-button">
                DINE WITH US
            </a>

            <p class="welcome-tagline">
                Fresh Roots · Refined Plates
            </p>

        </div>

    </main>

</body>
</html>
