<?php
session_start();
require 'db.php';

if (!empty($_SESSION['user'])) {
    header("Location: index.php");
    exit;
}

$questions = [
    "What's my pet's name?",
    "What is my mother's favorite food?",
    "What is my favorite sport?",
];

$tab = (($_GET['tab'] ?? 'login') === 'register') ? 'register' : 'login';
$err = '';
$ok = '';

// Sign Up
if (isset($_POST['register'])) {
    $tab = 'register';
    $name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = ($_POST['role'] ?? 'buyer') === 'farmer' ? 'farmer' : 'buyer';
    $loc = trim($_POST['farm_or_address'] ?? '');
    $pass = $_POST['password'] ?? '';
    $conf = $_POST['confirm_password'] ?? '';
    $q = $_POST['security_question'] ?? '';
    $ans = strtolower(trim($_POST['security_answer'] ?? ''));

    if (!$name or !$email or !$loc or !in_array($q, $questions, true) or !$ans) {
        $err = "Complete all fields, select a security question, and enter your answer.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = "Enter a valid email address.";
    } elseif (strlen($pass) < 6 or $pass !== $conf) {
        $err = "Password must be at least 6 characters and match confirmation.";
    } else {
        $st = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $st->execute([$email]);
        if ($st->fetch()) {
            $err = "Email is already registered.";
        } else {
            $ins = $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, farm_or_address, security_question, security_answer) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $ins->execute([
                $name,
                $email,
                password_hash($pass, PASSWORD_DEFAULT),
                $role,
                $loc,
                $q,
                password_hash($ans, PASSWORD_DEFAULT),
            ]);
            $ok = "Account created! Sign in now.";
            $tab = 'login';
        }
    }
}

// Sign In
if (isset($_POST['login'])) {
    $tab = 'login';
    $st = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $st->execute([trim($_POST['email'] ?? '')]);
    $u = $st->fetch();
    if ($u and password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        $_SESSION['user'] = [
            'id' => (int)$u['id'],
            'name' => $u['full_name'],
            'email' => $u['email'],
            'role' => $u['role'],
            'location' => $u['farm_or_address'],
        ];
        header("Location: index.php");
        exit;
    }
    $err = "Invalid email or password.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account - AniDirect Canlaon</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-stone-100 min-h-screen flex flex-col justify-center items-center p-4 font-sans text-stone-800">
    <a href="index.php" class="text-2xl font-extrabold text-emerald-900 mb-5">
        🌱 AniDirect <span class="text-xs bg-emerald-800 text-white px-2 py-0.5 rounded-full">Canlaon</span>
    </a>

    <div class="w-full max-w-md bg-white rounded-2xl shadow border border-stone-200 overflow-hidden">
        <div class="grid grid-cols-2 border-b text-xs font-bold">
            <a href="?tab=login" class="py-3 text-center <?= $tab === 'login' ? 'bg-emerald-900 text-white' : 'bg-stone-50 text-stone-600' ?>">Sign In</a>
            <a href="?tab=register" class="py-3 text-center <?= $tab === 'register' ? 'bg-emerald-900 text-white' : 'bg-stone-50 text-stone-600' ?>">Sign Up</a>
        </div>

        <div class="p-6 text-sm space-y-4">
            <?php if ($err): ?><div class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs"><?= htmlspecialchars($err) ?></div><?php endif; ?>
            <?php if ($ok): ?><div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-medium"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

            <?php if ($tab === 'login'): ?>
                <form method="POST" class="space-y-3">
                    <div><label class="block font-semibold mb-1">Email</label><input type="email" name="email" required class="w-full px-3 py-2 border rounded-xl"></div>
                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="font-semibold">Password</label>
                            <a href="forget.php" class="text-xs text-amber-700 hover:underline font-semibold">Forgot password?</a>
                        </div>
                        <input type="password" name="password" required class="w-full px-3 py-2 border rounded-xl">
                    </div>
                    <button name="login" class="w-full bg-emerald-800 hover:bg-emerald-900 text-white font-bold py-2.5 rounded-xl cursor-pointer">Sign In</button>
                </form>

            <?php else: ?>
                <form method="POST" class="space-y-2.5">
                    <div class="grid grid-cols-2 gap-2">
                        <div><label class="block font-semibold mb-1">Role</label><select name="role" class="w-full px-3 py-2 border rounded-xl bg-white"><option value="buyer">Buyer</option><option value="farmer">Farmer</option></select></div>
                        <div><label class="block font-semibold mb-1">Full Name</label><input type="text" name="full_name" required class="w-full px-3 py-2 border rounded-xl"></div>
                    </div>
                    <div><label class="block font-semibold mb-1">Email</label><input type="email" name="email" required class="w-full px-3 py-2 border rounded-xl"></div>
                    <div><label class="block font-semibold mb-1">Barangay / Farm</label><input type="text" name="farm_or_address" required placeholder="Brgy. Bucalan, Canlaon" class="w-full px-3 py-2 border rounded-xl"></div>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label class="block font-semibold mb-1">Password</label><input type="password" name="password" required minlength="6" class="w-full px-3 py-2 border rounded-xl"></div>
                        <div><label class="block font-semibold mb-1">Confirm</label><input type="password" name="confirm_password" required minlength="6" class="w-full px-3 py-2 border rounded-xl"></div>
                    </div>
                    <div class="pt-2 border-t space-y-2">
                        <label class="block text-xs font-bold text-emerald-900">Choose One Security Question</label>
                        <select name="security_question" required class="w-full px-3 py-2 border rounded-xl bg-white text-xs">
                            <?php foreach ($questions as $q): ?>
                                <option value="<?= htmlspecialchars($q) ?>"><?= htmlspecialchars($q) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="security_answer" required placeholder="Your answer" class="w-full px-3 py-2 border rounded-xl text-xs">
                    </div>
                    <button name="register" class="w-full bg-emerald-800 hover:bg-emerald-900 text-white font-bold py-2.5 rounded-xl cursor-pointer">Create Account</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <a href="index.php" class="mt-4 text-xs text-stone-600 hover:text-stone-900">← Back to Home</a>
</body>
</html>