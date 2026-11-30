
<?php
require_once "db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {
        $error = "Please enter your email and password.";
    } else {
        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password
             FROM customer_accounts
             WHERE email = ?
             LIMIT 1"
        );

        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows === 1) {
                $stmt->bind_result($id, $name, $accountEmail, $hashedPassword);
                $stmt->fetch();

                if (password_verify($password, $hashedPassword)) {
                    session_regenerate_id(true);

                    $_SESSION["customer_id"] = $id;
                    $_SESSION["customer_name"] = $name;
                    $_SESSION["customer_email"] = $accountEmail;

                    header("Location: landing.php");
                    exit;
                }
            }

            $stmt->close();
        }

        $error = "Incorrect email or password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Login | Bella Vista Dining</title>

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

        .login-box {
            width: 100%;
            max-width: 440px;
            background: rgba(255, 253, 249, 0.97);
            padding: 45px 42px;
            border-radius: 12px;
            box-shadow: 0 15px 45px rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }

        .brand {
            text-align: center;
            margin-bottom: 30px;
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
            margin-bottom: 28px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 19px;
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
            padding: 14px 15px;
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

        .login-button {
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

        .login-button:hover {
            background: #513729;
            transform: translateY(-1px);
        }

        .message {
            padding: 12px 14px;
            margin-bottom: 20px;
            border-radius: 6px;
            font-size: 13px;
            text-align: center;
            line-height: 1.5;
        }

        .error {
            background: #FBEAEA;
            color: #9B3030;
            border: 1px solid #EBCACA;
        }

        .success {
            background: #EAF4E8;
            color: #38633A;
            border: 1px solid #D0E5CE;
        }

        .links {
            text-align: center;
            margin-top: 25px;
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
            .login-box {
                padding: 35px 25px;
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

    <div class="login-box">

        <div class="brand">
            <h1>Bella Vista Dining</h1>
            <p class="brand-tagline">Farm · Table · Soul</p>
            <div class="divider"></div>
        </div>

        <p class="subtitle">
            Welcome back. Sign in to continue your dining experience.
        </p>

        <?php if (isset($_GET["registered"])): ?>
            <div class="message success">
                Account created successfully! You can now log in.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">
                <label for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your email address"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                >
            </div>

            <button type="submit" class="login-button">
                SIGN IN
            </button>

        </form>

        <div class="links">
            Don't have an account?
            <a href="customer_register.php">Create an Account</a>

            <br>

            <a href="landing.php" class="back-link">
                ← Back to Home
            </a>
        </div>

    </div>

</body>
</html>
