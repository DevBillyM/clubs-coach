<?php
// Log in, make or join a squad, reset a password, log out.
require __DIR__ . '/inc/auth.php'; require __DIR__ . '/inc/view.php'; require __DIR__ . '/inc/export.php';
$do = is_string($_REQUEST['do'] ?? null) ? $_REQUEST['do'] : 'login'; $err = $ok = '';
$in = fn($k, $n = 190) => mb_substr(trim(is_string($_REQUEST[$k] ?? null) ? $_REQUEST[$k] : ''), 0, $n);
$go = in_array($in('go'), ['index.php', 'squad.php', 'live.php', 'formation.php', 'train.php', 'compare.php', 'ea.php', 'player.php', 'build.php'], true) ? $in('go') : 'squad.php';
$invite = is_token($in('invite')) ? $in('invite') : ''; $squad = $invite ? q('SELECT * FROM squads WHERE invite=?', [$invite])->fetch() : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = mb_strtolower($in('email')); $pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($do === 'logout') { log_out(); header('Location: index.php'); exit; }
    if ($do === 'delete' && ($me = me())) {
        if (!password_verify($pass, $me['pass'])) { http_response_code(403); $err = 'That password is wrong, so nothing was deleted.'; $do = 'nothing'; }
        else {
            $sid = (int)$me['squad_id'];
            q('DELETE FROM answers WHERE user_id=?', [$me['id']]); q('DELETE FROM builds WHERE user_id=?', [$me['id']]); q('UPDATE squad_players SET user_id=NULL WHERE user_id=?', [$me['id']]); q('DELETE FROM users WHERE id=?', [$me['id']]);
            if (!q('SELECT 1 FROM users WHERE squad_id=?', [$sid])->fetchColumn()) {
                foreach (q('SELECT id, token, video FROM reviews WHERE squad_id=?', [$sid])->fetchAll() as $x) delete_review($x);
                q('DELETE f FROM live_feed f JOIN lives l ON l.id=f.live_id WHERE l.squad_id=?', [$sid]); foreach (['lives', 'squad_players', 'ea_matches', 'insights', 'builds'] as $t) q("DELETE FROM $t WHERE squad_id=?", [$sid]); q('DELETE FROM squads WHERE id=?', [$sid]);
            }
            log_out(); header('Location: index.php'); exit;
        }
    }
    if ($do === 'login') {
        $u = q('SELECT *, locked_until > NOW() AS locked FROM users WHERE email=?', [$email])->fetch();
        if ($u && $u['locked']) $err = 'Too many wrong passwords. Wait 15 minutes, then log in again.';
        elseif (!password_verify($pass, $u['pass'] ?? '$2y$10$usesomesillystringforsalt0000000000000000000000000000000')) {
            if ($u) q('UPDATE users SET locked_until=IF(fails>=7, NOW() + INTERVAL 15 MINUTE, NULL), fails=IF(fails>=7,0,fails+1) WHERE id=?', [$u['id']]);
            $err = 'That email and password don\'t match.';
        } else { q('UPDATE users SET fails=0, locked_until=NULL WHERE id=?', [$u['id']]); log_in((int)$u['id']); header("Location: $go"); exit; }
    }
    if ($do === 'join') {
        $name = $in('squad', 60);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = "That email address doesn't look right.";
        elseif (strlen($pass) < 10 || strlen($pass) > 72) $err = 'Use a password between 10 and 72 characters.';
        elseif ($in('invite') !== '' && !$squad) $err = 'That invite link has expired. Ask for a new one.';
        elseif (!$squad && $name === '') $err = 'Give your squad a name.';
        elseif (q('SELECT 1 FROM users WHERE email=?', [$email])->fetchColumn()) $err = 'There is already an account with that email. Log in instead.';
        else {
            db()->beginTransaction();
            if (!$squad) { q('INSERT INTO squads (name,invite,created_at) VALUES (?,?,NOW())', [$name, bin2hex(random_bytes(16))]); $sid = (int)db()->lastInsertId(); } else $sid = (int)$squad['id'];
            q('INSERT INTO users (email,pass,squad_id,created_at) VALUES (?,?,?,NOW())', [$email, password_hash($pass, PASSWORD_DEFAULT), $sid]); $uid = (int)db()->lastInsertId();
            db()->commit(); log_in($uid); header('Location: squad.php'); exit;
        }
    }
    if ($do === 'forgot') {
        if (SMTP_HOST === '') $err = "Email isn't set up on this site yet, so it can't send a reset link. Ask whoever runs it.";
        else {
            $u = q('SELECT id FROM users WHERE email=? AND (reset_until IS NULL OR reset_until < NOW() + INTERVAL 55 MINUTE)', [$email])->fetch();
            if ($u) {
                $key = bin2hex(random_bytes(32)); q('UPDATE users SET reset_hash=?, reset_until=NOW() + INTERVAL 1 HOUR WHERE id=?', [hash('sha256', $key), $u['id']]);
                try { send_mail([$email], 'Reset your Clubs Coach password', "Use this link to set a new password. It works for one hour.\n\n" . base_url() . "/account.php?do=reset&key=$key\n\nIf you didn't ask for this, ignore it."); } catch (Throwable $e) { error_log($e->getMessage()); }
            }
            $ok = 'If that email has an account, a reset link is on its way.';
        }
    }
    if ($do === 'reset') {
        $u = q('SELECT id FROM users WHERE reset_hash=? AND reset_until > NOW()', [hash('sha256', $in('key'))])->fetch();
        if (!$u) $err = 'That reset link has expired. Ask for a new one.';
        elseif (strlen($pass) < 10 || strlen($pass) > 72) $err = 'Use a password between 10 and 72 characters.';
        else { q('UPDATE users SET pass=?, reset_hash=NULL, reset_until=NULL, fails=0, locked_until=NULL WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]); log_in((int)$u['id']); header('Location: squad.php'); exit; }
    }
} elseif (me() && !$squad) { header('Location: squad.php'); exit; }
if ($do === 'nothing') { page_top('Not deleted'); echo '<main class="container slim"><h1>Not deleted</h1><div class="note bad" role="alert">' . e($err) . '</div><a class="btn btn-main" href="squad.php">Back to squad</a></main>'; page_end(); exit; }
if (!in_array($do, ['login', 'join', 'forgot', 'reset'], true)) $do = 'login';
$head = ['login' => 'Log in', 'join' => $squad ? 'Join ' . $squad['name'] : 'Make your squad', 'forgot' => 'Reset your password', 'reset' => 'Set a new password'][$do];
page_top($head); ?>
<main class="container slim"><h1><?= e($head) ?></h1>
<?php if ($do === 'join'): ?><p class="lead"><?= $squad ? 'Your matches, stats and targets, all in one place.' : 'Everyone\'s history in one place, so the advice is about how you really play.' ?></p><?php endif ?>
<?php if ($squad && me()): ?><div class="note">You're already in <?= e(me()['squad']) ?>. Log out first if you want to join with another email.</div><?php endif ?>
<?php if ($err): ?><div class="note bad" role="alert"><?= e($err) ?></div><?php endif ?><?php if ($ok): ?><div class="note" role="status"><?= e($ok) ?></div><?php endif ?>
<form method="post" action="account.php" class="stack"><input type="hidden" name="do" value="<?= $do ?>"><input type="hidden" name="go" value="<?= e($go) ?>">
<?php if ($squad): ?><input type="hidden" name="invite" value="<?= e($invite) ?>"><?php endif ?><?php if ($do === 'reset'): ?><input type="hidden" name="key" value="<?= e($in('key')) ?>"><?php endif ?>
<?php if ($do === 'join' && !$squad): ?><div><label for="squad">Squad name</label><input class="form-control" id="squad" name="squad" maxlength="60" required value="<?= e($in('squad', 60)) ?>"></div><?php endif ?>
<?php if ($do !== 'reset'): ?><div><label for="email">Email</label><input class="form-control" type="email" id="email" name="email" maxlength="190" autocomplete="email" required value="<?= e($in('email')) ?>"></div><?php endif ?>
<?php if ($do !== 'forgot'): ?><div><label for="password">Password</label><input class="form-control" type="password" id="password" name="password" autocomplete="<?= $do === 'login' ? 'current-password' : 'new-password' ?>" required><?php if ($do !== 'login'): ?><p class="hint">At least 10 characters. Don't reuse one from somewhere else.</p><?php endif ?></div><?php endif ?>
<button class="btn btn-main"><?= ['login' => 'Log in', 'join' => $squad ? 'Join squad' : 'Make squad', 'forgot' => 'Send reset link', 'reset' => 'Save password'][$do] ?></button></form>
<p class="nudge"><?php if ($do === 'login'): ?><a href="account.php?do=join">Make a squad</a> or <a href="account.php?do=forgot">reset your password</a><?php else: ?><a href="account.php">Log in instead</a><?php endif ?></p></main><?php page_end();
