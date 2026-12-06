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

$err = '';
$ok = '';

if (isset($_POST['recover_password'])) {
    $email = trim($_POST['email'] ?? '');
    $q = $_POST['security_question'] ?? '';
    $ans = strtolower(trim($_POST['security_answer'] ?? ''));
    $newPass = $_POST['new_password'] ?? '';
    $confPass = $_POST['confirm_password'] ?? '';

    $st = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $st->execute([$email]);
    $u = $st->fetch();

    $validQuestion = $u
        and in_array($q, $questions, true)
        and hash_equals($u['security_question'], $q)
        and password_verify($ans, $u['security_answer']);

    if (!$validQuestion) {
        $err = "Email, selected question, or answer is incorrect.";
    } elseif (strlen($newPass) < 6 or $newPass !== $confPass) {
        $err = "New password must be at least 6 characters and match confirmation.";
    } else {
        $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $upd->execute([password_hash($newPass, PASSWORD_DEFAULT), $u['id']]);
        $ok = "Password updated! You can now sign in with your new password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - AniDirect Canlaon</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-stone-100 min-h-screen flex flex-col justify-center items-center p-4 font-sans text-stone-800">
    <a href="index.php" class="text-2xl font-extrabold text-emerald-900 mb-5">
        🌱 AniDirect <span class="text-xs bg-emerald-800 text-white px-2 py-0.5 rounded-full">Canlaon</span>
    </a>

    <div class="w-full max-w-md bg-white rounded-2xl shadow border border-stone-200 p-6 text-sm space-y-4">
        <div>
            <h1 class="text-xl font-extrabold text-stone-900">Forgot Password</h1>
            <p class="text-xs text-stone-500 mt-0.5">Select your security question and enter your answer to reset your password.</p>
        </div>

        <?php if ($err): ?>
            <div class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs">
                <?= htmlspecialchars($err) ?>
            </div>
        <?php endif; ?>

        <?php if ($ok): ?>
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-medium space-y-2">
                <p><?= htmlspecialchars($ok) ?></p>
                <a href="auth.php?tab=login" class="inline-block font-bold underline">→ Go to Sign In</a>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-3">
            <div>
                <label class="block font-semibold mb-1">Registered Email</label>
                <input type="email" name="email" required class="w-full px-3 py-2 border rounded-xl">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-xs">Security Question</label>
                <select name="security_question" required class="w-full px-3 py-2 border rounded-xl bg-white text-xs">
                    <?php foreach ($questions as $q): ?>
                        <option value="<?= htmlspecialchars($q) ?>"><?= htmlspecialchars($q) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-xs">Your Answer</label>
                <input type="text" name="security_answer" required class="w-full px-3 py-2 border rounded-xl text-xs">
            </div>
            <div class="grid grid-cols-2 gap-2 pt-1">
                <div>
                    <label class="block font-semibold mb-1 text-xs">New Password</label>
                    <input type="password" name="new_password" required minlength="6" class="w-full px-3 py-2 border rounded-xl">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-xs">Confirm Password</label>
                    <input type="password" name="confirm_password" required minlength="6" class="w-full px-3 py-2 border rounded-xl">
                </div>
            </div>
            <button name="recover_password" class="w-full bg-amber-600 hover:bg-amber-700 text-white font-bold py-2.5 rounded-xl cursor-pointer">
                Reset Password
            </button>
        </form>

        <div class="flex justify-between text-xs text-stone-600 pt-1">
            <a href="auth.php?tab=login" class="hover:text-stone-900 font-semibold">← Back to Sign In</a>
            <a href="index.php" class="hover:text-stone-900">Home</a>
        </div>
    </div>
</body>
</html>