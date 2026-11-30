
<?php
require_once "db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["full_name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if ($name === "" || $email === "" || $password === "" || $confirmPassword === "") {
        $error = "Please complete all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    } else {
        $check = $conn->prepare(
            "SELECT id FROM customer_accounts WHERE email = ? LIMIT 1"
        );

        if ($check) {
            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $error = "This email is already registered.";
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $conn->prepare(
                    "INSERT INTO customer_accounts (full_name, email, password)
                     VALUES (?, ?, ?)"
                );

                if ($stmt) {
                    $stmt->bind_param("sss", $name, $email, $hashedPassword);

                    if ($stmt->execute()) {
                        $stmt->close();
                        $check->close();

                        header("Location: customer_login.php?registered=1");
                        exit;
                    } else {
                        $error = "Unable to create your account. Please try again.";
                    }

                    $stmt->close();
                } else {
                    $error = "Unable to create your account. Please try again.";
                }
            }

            $check->close();
        } else {
            $error = "Unable to process your registration. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Registration | Bella Vista Dining</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 18px;
            color: #493A32;

            background:
                linear-gradient(
                    rgba(35, 25, 18, 0.58),
                    rgba(35, 25, 18, 0.68)
                ),
                url("https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=1920&q=85");

            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
        }

        .register-box {
            width: 100%;
            max-width: 460px;
            background: rgba(255, 253, 249, 0.97);
            padding: 40px 42px;
            border-radius: 12px;
            box-shadow: 0 15px 45px rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }

        .brand {
            text-align: center;
            margin-bottom: 28px;
        }

        .brand h1 {
            font-family: Georgia, serif;
            font-size: 32px;
            font-weight: normal;
            color: #513729;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .brand-tagline {
            color: #A1846B;
            font-size: 10px;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        .divider {
            width: 55px;
            height: 2px;
            background: #A1846B;
            margin: 22px auto;
        }

        .subtitle {
            text-align: center;
            color: #78675A;
            font-size: 14px;
            margin-bottom: 25px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 17px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: bold;
            color: #493A32;
        }

        input {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #DCCFC2;
            border-radius: 6px;
            background: #FFFEFC;
            color: #493A32;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        input:focus {
            border-color: #8B674B;
            box-shadow: 0 0 0 3px rgba(139, 103, 75, 0.12);
        }

        input::placeholder {
            color: #B3A69B;
        }

        .register-button {
            width: 100%;
            padding: 14px;
            margin-top: 10px;
            background: #78543A;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 0.5px;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s;
        }

        .register-button:hover {
            background: #513729;
            transform: translateY(-1px);
        }

        .message {
            padding: 12px 14px;
            margin-bottom: 20px;
            border-radius: 6px;
            background: #FBEAEA;
            color: #9B3030;
            border: 1px solid #EBCACA;
            font-size: 13px;
            text-align: center;
            line-height: 1.5;
        }

        .links {
            text-align: center;
            margin-top: 23px;
            font-size: 13px;
            line-height: 2.2;
            color: #78675A;
        }

        .links a {
            color: #78543A;
            font-weight: bold;
            text-decoration: none;
        }

        .links a:hover {
            color: #513729;
            text-decoration: underline;
        }

        .back-link {
            display: inline-block;
            margin-top: 8px;
            font-weight: normal !important;
        }

        @media (max-width: 480px) {
            .register-box {
                padding: 32px 24px;
            }

            .brand h1 {
                font-size: 28px;
            }

            body {
                background-attachment: scroll;
            }
        }
    </style>
</head>

<body>

    <div class="register-box">

        <div class="brand">
            <h1>Bella Vista Dining</h1>
            <p class="brand-tagline">Farm · Table · Soul</p>
            <div class="divider"></div>
        </div>

        <p class="subtitle">
            Create an account and enjoy a more convenient dining experience.
        </p>

        <?php if ($error): ?>
            <div class="message">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">
                <label for="full_name">Full Name</label>
                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    placeholder="Enter your full name"
                    value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your email address"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="At least 8 characters"
                    minlength="8"
                    required
                >
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Re-enter your password"
                    minlength="8"
                    required
                >
            </div>

            <button type="submit" class="register-button">
                CREATE ACCOUNT
            </button>

        </form>

        <div class="links">
            Already have an account?
            <a href="customer_login.php">Sign In</a>

            <br>

            <a href="landing.php" class="back-link">
                ← Back to Home
            </a>
        </div>

    </div>

</body>
</html>
