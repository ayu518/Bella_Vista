
<?php
require_once "db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare(
        "SELECT id, full_name, email, password, role
         FROM users
         WHERE email = ?
         LIMIT 1"
    );

    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user['password'])) {

        if (!in_array($user['role'], ['admin', 'manager', 'kitchen'], true)) {

            $error = "You are not authorized to access the Staff Portal.";

        } else {

            session_regenerate_id(true);

            $_SESSION['staff_id'] = $user['id'];
            $_SESSION['staff_name'] = $user['full_name'];
            $_SESSION['staff_role'] = $user['role'];

            if ($user['role'] === 'kitchen') {
                header("Location: kitchen/dashboard.php");
            } else {
                header("Location: admin/dashboard.php");
            }

            exit;
        }

    } else {
        $error = "Incorrect email or password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Staff Login | Bella Vista Dining</title>

<link rel="stylesheet" href="assets/style.css">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    font-family: Arial, sans-serif;
    background: #f7f3ed;
    color: #403126;
}

/* NAVIGATION */

.login-navbar {
    position: relative;
    z-index: 2;
    width: 100%;
    padding: 18px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #fffdf9;
    border-bottom: 1px solid #e8dfd3;
    box-shadow: 0 2px 12px rgba(50, 35, 20, 0.05);
}

.login-logo {
    font-family: Georgia, serif;
    color: #513729;
    font-size: 23px;
    font-weight: bold;
    letter-spacing: 1px;
}

.login-logo span {
    display: block;
    margin-top: 4px;
    color: #a1846b;
    font-family: Arial, sans-serif;
    font-size: 9px;
    font-weight: normal;
    letter-spacing: 3px;
}

.login-home {
    padding: 10px 19px;
    color: #68452f;
    border: 1px solid #d9cabb;
    border-radius: 5px;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
    transition: 0.2s;
}

.login-home:hover {
    background: #513729;
    border-color: #513729;
    color: white;
}

/* LOGIN BACKGROUND */

.login-section {
    position: relative;
    flex: 1;
    min-height: 650px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 65px 20px;

    background:
        linear-gradient(
            rgba(39, 27, 19, 0.63),
            rgba(39, 27, 19, 0.72)
        ),
        url("https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=2000&q=85")
        center/cover no-repeat;
}

/* LOGIN CARD */

.login-card {
    position: relative;
    width: 100%;
    max-width: 450px;
    padding: 45px 42px;
    background: #fffdf9;
    border: 1px solid rgba(255, 255, 255, 0.5);
    border-radius: 12px;
    box-shadow: 0 18px 55px rgba(0, 0, 0, 0.25);
}

/* LOGIN HEADING */

.login-heading {
    text-align: center;
    margin-bottom: 32px;
}

.login-icon {
    width: 62px;
    height: 62px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    background: #f1e8dd;
    border: 1px solid #e5d5c3;
    border-radius: 50%;
    color: #68452f;
    font-size: 25px;
}

.login-heading small {
    display: block;
    margin-bottom: 12px;
    color: #a47756;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 3px;
}

.login-heading h1 {
    margin-bottom: 12px;
    color: #513729;
    font-family: Georgia, serif;
    font-size: 34px;
    font-weight: normal;
}

.login-heading p {
    color: #8a796e;
    font-size: 13px;
    line-height: 1.8;
}

/* ERROR MESSAGE */

.login-error {
    margin-bottom: 22px;
    padding: 13px 15px;
    background: #fbe8e6;
    color: #8b2923;
    border: 1px solid #f0ceca;
    border-radius: 6px;
    font-size: 13px;
    line-height: 1.5;
    text-align: center;
}

/* LOGIN FORM */

.login-form label {
    display: block;
    margin: 19px 0 8px;
    color: #5d493c;
    font-size: 13px;
    font-weight: bold;
}

.login-form input {
    display: block;
    width: 100%;
    height: 49px;
    padding: 0 15px;
    background: #faf8f4;
    border: 1px solid #ded4c9;
    border-radius: 6px;
    color: #493a32;
    font-family: Arial, sans-serif;
    font-size: 14px;
    outline: none;
    transition: 0.2s;
}

.login-form input::placeholder {
    color: #b0a399;
}

.login-form input:focus {
    background: white;
    border-color: #a47756;
    box-shadow: 0 0 0 3px rgba(164, 119, 86, 0.12);
}

/* SIGN IN BUTTON */

.login-button {
    display: block;
    width: 100%;
    height: 49px;
    margin-top: 29px;
    background: #513729;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
    transition: 0.2s;
}

.login-button:hover {
    background: #805638;
    transform: translateY(-1px);
    box-shadow: 0 5px 12px rgba(81, 55, 41, 0.15);
}

/* BACK TO HOMEPAGE */

.login-back {
    margin-top: 25px;
    padding-top: 20px;
    border-top: 1px solid #eee5da;
    text-align: center;
}

.login-back a {
    color: #8a6b52;
    font-size: 13px;
    text-decoration: none;
    transition: 0.2s;
}

.login-back a:hover {
    color: #513729;
    text-decoration: underline;
}

/* FOOTER */

.login-footer {
    padding: 19px 15px;
    background: #fffdf9;
    border-top: 1px solid #e8dfd3;
    color: #9b8a7c;
    font-size: 11px;
    text-align: center;
}

/* RESPONSIVE DESIGN */

@media (max-width: 600px) {

    .login-navbar {
        padding: 16px 5%;
    }

    .login-logo {
        font-size: 18px;
    }

    .login-home {
        padding: 9px 13px;
        font-size: 12px;
    }

    .login-section {
        min-height: 600px;
        padding: 40px 18px;
    }

    .login-card {
        padding: 35px 25px;
    }

    .login-heading h1 {
        font-size: 29px;
    }
}

@media (max-width: 360px) {

    .login-logo {
        font-size: 16px;
    }

    .login-home {
        padding: 8px 10px;
    }

    .login-card {
        padding: 30px 20px;
    }
}
</style>
</head>

<body>

<!-- NAVIGATION -->

<header class="login-navbar">

    <div class="login-logo">
        BELLA VISTA DINING
        <span>FARM · TABLE · COMFORT</span>
    </div>

    <a href="landing.php" class="login-home">
        ← Home
    </a>

</header>

<!-- LOGIN SECTION -->

<main class="login-section">

    <div class="login-card">

        <div class="login-heading">

            <div class="login-icon">♙</div>

            <small>STAFF ACCESS</small>

            <h1>Welcome Back</h1>

            <p>
                Sign in to access the Bella Vista Dining
                restaurant management system.
            </p>

        </div>

        <?php if ($error !== ""): ?>

            <div class="login-error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php" class="login-form">

            <label for="email">Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                required
                placeholder="Enter your email address"
                autocomplete="username"
                value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            >

            <label for="password">Password</label>

            <input
                type="password"
                id="password"
                name="password"
                required
                placeholder="Enter your password"
                autocomplete="current-password"
            >

            <button type="submit" class="login-button">
                Sign In to Staff Portal
            </button>

        </form>

        <div class="login-back">
            <a href="landing.php">
                ← Return to Bella Vista Homepage
            </a>
        </div>

    </div>

</main>

<!-- FOOTER -->

<footer class="login-footer">
    © <?= date("Y") ?> Bella Vista Dining. All Rights Reserved.
</footer>

</body>
</html>
